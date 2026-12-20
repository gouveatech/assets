<?php
declare(strict_types=1);

namespace GouveaTech\Assets;

/** Publishes content-addressed files first and replaces the manifest atomically last. */
final class AssetPublisher
{
    private const REPLACE_ATTEMPTS = 12;

    private readonly string $publicDirectory;

    public function __construct(string $publicDirectory, private readonly string $manifestName = 'asset-manifest.json')
    {
        // Windows reserves a device name with any extension chain ("nul.v1.json" is still NUL).
        $manifestStem = strtolower(explode('.', $manifestName, 2)[0]);
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\.json\z/D', $manifestName) !== 1
            || in_array($manifestStem, ['con', 'prn', 'aux', 'nul', 'com1', 'com2', 'com3', 'com4', 'com5', 'com6', 'com7', 'com8', 'com9', 'lpt1', 'lpt2', 'lpt3', 'lpt4', 'lpt5', 'lpt6', 'lpt7', 'lpt8', 'lpt9'], true)
        ) {
            throw new AssetException('The manifest filename must be a safe file name.');
        }
        if (!DirectoryGuard::isPlainDirectory($publicDirectory)) {
            throw new AssetException('The publication directory must be an existing real directory, not a link or junction.');
        }
        $root = realpath($publicDirectory);
        if ($root === false || !is_dir($root)) {
            throw new AssetException('The publication directory must already exist.');
        }
        $this->publicDirectory = $root;
    }

    public function publish(AssetBuild $build): AssetManifest
    {
        $json = $build->manifestJson();
        if (strlen($json) > AssetManifest::MAX_FILE_BYTES) {
            throw new AssetException('The asset manifest exceeds the size the runtime loader accepts.');
        }
        $manifest = AssetManifest::fromJson($json);

        $this->assertDirectoryUnchanged();
        $manifestPath = $this->publicDirectory . DIRECTORY_SEPARATOR . $this->manifestName;
        clearstatcache(true, $manifestPath);
        if (is_link($manifestPath)) {
            throw new AssetException('The manifest target must not be a symbolic link.');
        }
        if (file_exists($manifestPath)) {
            AssetManifest::load($manifestPath, false);
        }

        foreach ($build->all() as $asset) {
            $this->assertDirectoryUnchanged();
            $this->writeContentAddressed($asset->record->path, $asset->content());
        }

        // Every referenced file must be present and byte-exact before the manifest can point at it.
        $this->assertDirectoryUnchanged();
        $manifest->verifyIntegrity($this->publicDirectory);
        $this->writeAtomic($manifestPath, $json, true);

        return $manifest;
    }

    /** The directory validated at construction must still be that same real, non-link directory. */
    private function assertDirectoryUnchanged(): void
    {
        clearstatcache(true, $this->publicDirectory);
        $current = realpath($this->publicDirectory);
        if ($current === false || !DirectoryGuard::isPlainDirectory($this->publicDirectory) || !is_dir($current)
            || (DIRECTORY_SEPARATOR === '\\'
                ? strcasecmp($current, $this->publicDirectory) !== 0
                : $current !== $this->publicDirectory)
        ) {
            throw new AssetException('The publication directory changed during publication.');
        }
    }

    private function writeContentAddressed(string $fileName, string $content): void
    {
        if (preg_match('/\A[a-f0-9]{64}\.[a-z0-9]{2,5}\z/D', $fileName) !== 1) {
            throw new AssetException('The compiled asset filename is invalid.');
        }
        $target = $this->publicDirectory . DIRECTORY_SEPARATOR . $fileName;
        clearstatcache(true, $target);
        if (is_link($target)) {
            throw new AssetException('A content-addressed asset target is a symbolic link.');
        }
        if (file_exists($target)) {
            $this->assertExistingBytes($target, $content);
            return;
        }

        if (!$this->writeAtomic($target, $content, false)) {
            $this->assertExistingBytes($target, $content);
        }
    }

    private function assertExistingBytes(string $path, string $expected): void
    {
        clearstatcache(true, $path);
        $before = @lstat($path);
        if (!is_array($before) || is_link($path) || ($before['mode'] & 0170000) !== 0100000
            || $before['size'] !== strlen($expected)
        ) {
            throw new AssetException('A content-addressed asset target is unsafe.');
        }
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            throw new AssetException('A content-addressed asset target could not be read.');
        }
        try {
            $opened = fstat($handle);
            clearstatcache(true, $path);
            $current = @lstat($path);
            if (!is_array($opened) || !is_array($current) || is_link($path)
                || !$this->sameFile($before, $opened) || !$this->sameFile($opened, $current)
            ) {
                throw new AssetException('A content-addressed asset target changed while being opened.');
            }
            $existing = stream_get_contents($handle, strlen($expected) + 1);
            $after = fstat($handle);
            clearstatcache(true, $path);
            $pathAfter = @lstat($path);
            if (!is_string($existing) || !is_array($after) || !is_array($pathAfter) || is_link($path)
                || !$this->sameFile($opened, $after) || !$this->sameFile($opened, $pathAfter)
            ) {
                throw new AssetException('A content-addressed asset target changed while being read.');
            }
            if (!hash_equals($expected, $existing) || strlen($existing) !== strlen($expected)) {
                throw new AssetException('A content-addressed asset target has conflicting bytes.');
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<array-key, mixed> $left
     * @param array<array-key, mixed> $right
     */
    private function sameFile(array $left, array $right): bool
    {
        $leftMode = $left['mode'] ?? null;
        $rightMode = $right['mode'] ?? null;
        if (!is_int($leftMode) || !is_int($rightMode)
            || ($leftMode & 0170000) !== 0100000 || ($rightMode & 0170000) !== 0100000
        ) {
            return false;
        }
        foreach (['dev', 'ino', 'size', 'mtime', 'ctime'] as $field) {
            $leftValue = $left[$field] ?? null;
            $rightValue = $right[$field] ?? null;
            if (is_int($leftValue) && is_int($rightValue) && $leftValue !== 0 && $rightValue !== 0
                && $leftValue !== $rightValue
            ) {
                return false;
            }
        }

        return true;
    }

    /** Return false when an identical target won a concurrent creation race. */
    private function writeAtomic(string $target, string $content, bool $replace): bool
    {
        $temporary = dirname($target) . DIRECTORY_SEPARATOR . '.gt-assets-' . bin2hex(random_bytes(16)) . '.tmp';
        $handle = @fopen($temporary, 'x+b');
        if (!is_resource($handle)) {
            throw new AssetException('A temporary publication file could not be created.');
        }

        try {
            $offset = 0;
            $length = strlen($content);
            while ($offset < $length) {
                $written = fwrite($handle, substr($content, $offset, 1_048_576));
                if (!is_int($written) || $written < 1) {
                    throw new AssetException('A publication file could not be written completely.');
                }
                $offset += $written;
            }
            if (!fflush($handle)) {
                throw new AssetException('A publication file could not be flushed.');
            }
            if (function_exists('fsync') && !fsync($handle)) {
                throw new AssetException('A publication file could not be synchronized.');
            }
        } catch (\Throwable $failure) {
            fclose($handle);
            @unlink($temporary);
            if ($failure instanceof AssetException) {
                throw $failure;
            }
            throw new AssetException('A publication file could not be written.');
        }
        fclose($handle);

        clearstatcache(true, $target);
        if (!$replace && file_exists($target)) {
            @unlink($temporary);
            return false;
        }
        if (!$replace) {
            if (@link($temporary, $target)) {
                @unlink($temporary);
                return true;
            }
            @unlink($temporary);
            if (file_exists($target) || is_link($target)) {
                return false;
            }
            throw new AssetException('A content-addressed asset could not be published atomically.');
        }
        // Windows can refuse a rename onto a file that another process is replacing or reading at this
        // very moment. The failure is transient and the old file stays intact, so retry a bounded number of times.
        for ($attempt = 0; $attempt < self::REPLACE_ATTEMPTS; ++$attempt) {
            if (@rename($temporary, $target)) {
                return true;
            }
            usleep(5_000 * ($attempt + 1));
            clearstatcache(true, $target);
        }
        @unlink($temporary);
        throw new AssetException('A publication file could not be atomically replaced.');
    }
}
