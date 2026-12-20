<?php
declare(strict_types=1);

namespace GouveaTech\Assets\Tests\Unit;

use GouveaTech\Assets\AssetBuild;
use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetException;
use GouveaTech\Assets\AssetManifest;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetRecord;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\AssetUrlResolver;
use GouveaTech\Assets\BuiltAsset;
use GouveaTech\Assets\HtmlAssetRenderer;
use GouveaTech\Assets\ImportMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Regressions and adversarial cases from the independent GT-FRAMEWORK-014 audit. */
final class AssetAuditRegressionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-assets-audit-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->root . DIRECTORY_SEPARATOR . 'public', 0777, true));
        self::assertTrue(mkdir($this->root . DIRECTORY_SEPARATOR . 'sources'));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testImportMapRejectsProtocolRelativeUrls(): void
    {
        foreach (['//evil.example.test/a.js', '///evil.example.test/a.js', '//a.js'] as $url) {
            $this->assertThrows(AssetException::class, static fn () => new ImportMap(['app' => $url]));
        }
        self::assertSame(['app' => '/assets/a.js'], (new ImportMap(['app' => '/assets/a.js']))->imports());
    }

    public function testManifestNamesReservedOnWindowsAreRejectedWithAnyExtensionChain(): void
    {
        foreach (['nul.v1.json', 'con.x.json', 'AUX.a.b.json', 'com1.m.json', 'lpt9.x.json', 'prn..json'] as $name) {
            $this->assertThrows(AssetException::class, fn () => new AssetPublisher($this->public(), $name));
        }
        foreach (['asset-manifest.json', 'v1.nul.json', 'console.json', 'a.json'] as $name) {
            self::assertInstanceOf(AssetPublisher::class, new AssetPublisher($this->public(), $name));
        }
    }

    public function testPublisherRefusesToPublishAManifestTheLoaderCannotRead(): void
    {
        $built = [];
        for ($index = 0; $index < 8000; ++$index) {
            $content = 'asset ' . $index;
            $sha = hash('sha256', $content);
            $built[] = new BuiltAsset(new AssetRecord(
                'bulk/' . str_pad((string) $index, 150, 'x', STR_PAD_LEFT),
                AssetType::Image,
                $sha . '.png',
                $sha,
                'sha256-' . base64_encode((string) hex2bin($sha)),
                strlen($content),
                [],
                'png',
            ), $content);
        }
        $build = new AssetBuild($built);
        self::assertGreaterThan(AssetManifest::MAX_FILE_BYTES, strlen($build->manifestJson()));

        $this->assertThrows(AssetException::class, fn () => (new AssetPublisher($this->public()))->publish($build));
        self::assertSame([], $this->listing($this->public()), 'Nothing may be written for an unloadable manifest.');
    }

    public function testPublisherDetectsItsDirectoryBeingReplacedBeforeWriting(): void
    {
        $this->write('a.css', 'body{}');
        $publisher = new AssetPublisher($this->public());
        $build = $this->buildOne();
        $moved = $this->root . DIRECTORY_SEPARATOR . 'public-moved';
        self::assertTrue(rename($this->public(), $moved));

        $this->assertThrows(AssetException::class, static fn () => $publisher->publish($build));
        self::assertDirectoryDoesNotExist($this->public());
        self::assertSame([], $this->listing($moved));
    }

    public function testSymlinkedPublicationDirectoryIsNotFollowedEvenWithATrailingSeparator(): void
    {
        $target = $this->root . DIRECTORY_SEPARATOR . 'elsewhere';
        self::assertTrue(mkdir($target));
        $link = $this->root . DIRECTORY_SEPARATOR . 'linked-public';
        if (!@symlink($target, $link)) {
            self::markTestSkipped('The current Windows runner does not permit unprivileged symlink creation.');
        }

        foreach ([$link, $link . DIRECTORY_SEPARATOR] as $path) {
            $this->assertThrows(AssetException::class, static fn () => new AssetPublisher($path));
            $this->assertThrows(AssetException::class, static fn () => new AssetCompiler($path));
            $this->assertThrows(AssetException::class, static fn () => AssetManifest::fromJson(
                '{"format":"gouveatech-assets","version":1,"assets":{}}',
            )->verifyIntegrity($path));
        }
        self::assertSame([], $this->listing($target));
    }

    public function testWindowsJunctionsAreTreatedLikeSymlinksForConfiguredDirectories(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('NTFS junctions exist only on Windows.');
        }
        $target = $this->root . DIRECTORY_SEPARATOR . 'junction-target';
        $junction = $this->root . DIRECTORY_SEPARATOR . 'junction';
        self::assertTrue(mkdir($target));
        $output = [];
        $status = 1;
        exec('cmd /c mklink /J ' . escapeshellarg($junction) . ' ' . escapeshellarg($target) . ' 2>&1', $output, $status);
        if ($status !== 0) {
            self::markTestSkipped('This Windows runner cannot create junctions.');
        }

        try {
            $this->assertThrows(AssetException::class, static fn () => new AssetPublisher($junction));
            $this->assertThrows(AssetException::class, static fn () => new AssetCompiler($junction));
            $this->assertThrows(AssetException::class, static fn () => AssetManifest::fromJson(
                '{"format":"gouveatech-assets","version":1,"assets":{}}',
            )->verifyIntegrity($junction));
        } finally {
            exec('cmd /c rmdir ' . escapeshellarg($junction));
        }
        self::assertSame([], $this->listing($target));
    }

    public function testSwappingPublicationDirectoryForASymlinkAfterConstructionWritesNothingThere(): void
    {
        $this->write('a.css', 'body{}');
        $publisher = new AssetPublisher($this->public());
        $build = $this->buildOne();
        $outside = $this->root . DIRECTORY_SEPARATOR . 'outside';
        self::assertTrue(mkdir($outside));
        $moved = $this->root . DIRECTORY_SEPARATOR . 'public-moved';
        self::assertTrue(rename($this->public(), $moved));
        if (!@symlink($outside, $this->public())) {
            self::markTestSkipped('The current Windows runner does not permit unprivileged symlink creation.');
        }

        $this->assertThrows(AssetException::class, static fn () => $publisher->publish($build));
        self::assertSame([], $this->listing($outside));
        @unlink($this->public());
    }

    /** @return iterable<string, array{string}> */
    public static function tamperedManifests(): iterable
    {
        $sha = hash('sha256', 'x');
        $integrity = 'sha256-' . base64_encode((string) hex2bin($sha));
        $entry = ['type' => 'stylesheet', 'path' => $sha . '.css', 'sha256' => $sha, 'integrity' => $integrity, 'size' => 1, 'dependencies' => []];
        $wrap = static fn (array $assets): string => (string) json_encode(['format' => 'gouveatech-assets', 'version' => 1, 'assets' => (object) $assets]);

        yield 'path traversal' => [$wrap(['a' => ['path' => '../' . $sha . '.css'] + $entry])];
        yield 'path with directory' => [$wrap(['a' => ['path' => 'x/' . $sha . '.css'] + $entry])];
        yield 'path not the digest' => [$wrap(['a' => ['path' => str_repeat('a', 64) . '.css'] + $entry])];
        yield 'extension does not match type' => [$wrap(['a' => ['type' => 'javascript'] + $entry])];
        yield 'double extension' => [$wrap(['a' => ['path' => $sha . '.css.php'] + $entry])];
        yield 'wrong integrity' => [$wrap(['a' => ['integrity' => 'sha256-' . base64_encode(str_repeat("\0", 32))] + $entry])];
        yield 'sha384 integrity' => [$wrap(['a' => ['integrity' => 'sha384-AAAA'] + $entry])];
        yield 'uppercase digest' => [$wrap(['a' => ['sha256' => strtoupper($sha)] + $entry])];
        yield 'negative size' => [$wrap(['a' => ['size' => -1] + $entry])];
        yield 'float size' => [$wrap(['a' => ['size' => 1.5] + $entry])];
        yield 'string size' => [$wrap(['a' => ['size' => '1'] + $entry])];
        yield 'missing dependency' => [$wrap(['a' => ['dependencies' => ['ghost']] + $entry])];
        yield 'dependency object' => [$wrap(['a' => ['dependencies' => (object) ['x' => 'a']] + $entry])];
        yield 'dependency traversal' => [$wrap(['a' => ['dependencies' => ['../x']] + $entry])];
        yield 'case-folded duplicate' => [$wrap(['a' => $entry, 'A' => $entry])];
        yield 'name with quote' => [$wrap(['a"onload=x' => $entry])];
        yield 'name with traversal' => [$wrap(['../a' => $entry])];
        yield 'assets is a list' => ['{"format":"gouveatech-assets","version":1,"assets":[]}'];
        yield 'wrong version' => ['{"format":"gouveatech-assets","version":2,"assets":{}}'];
        yield 'wrong format' => ['{"format":"other","version":1,"assets":{}}'];
        yield 'not json' => ['{"format":'];
        yield 'json scalar' => ['"gouveatech-assets"'];
        yield 'excessive depth' => [str_repeat('[', 40) . str_repeat(']', 40)];
    }

    #[DataProvider('tamperedManifests')]
    public function testTamperedManifestsAreRejected(string $json): void
    {
        $this->assertThrows(AssetException::class, static fn () => AssetManifest::fromJson($json));
    }

    public function testRuntimeLoadWithoutFileVerificationNeverReadsPublishedBytes(): void
    {
        $this->write('a.css', 'body{}');
        $manifest = (new AssetPublisher($this->public()))->publish($this->buildOne());
        $path = $this->public() . DIRECTORY_SEPARATOR . $manifest->get('a.css')->path;
        self::assertTrue(unlink($path));

        self::assertSame('a.css', AssetManifest::load($this->public() . DIRECTORY_SEPARATOR . 'asset-manifest.json', false)->get('a.css')->name);
        $this->assertThrows(AssetException::class, fn () => AssetManifest::load($this->public() . DIRECTORY_SEPARATOR . 'asset-manifest.json'));
    }

    public function testRendererOutputIsAttributeSafeAndTypeChecked(): void
    {
        $this->write('a.css', 'body{}');
        $this->write('a.mjs', 'export {}');
        $catalog = (new AssetCatalog())
            ->add(new AssetDefinition('a.css', 'a.css', AssetType::Stylesheet))
            ->add(new AssetDefinition('a', 'a.mjs', AssetType::JavaScript));
        $manifest = (new AssetPublisher($this->public()))->publish((new AssetCompiler($this->root . DIRECTORY_SEPARATOR . 'sources'))->compile($catalog));
        $renderer = new HtmlAssetRenderer(new AssetUrlResolver($manifest, '/assets', 'https://cdn.example.test:8443/v1'));
        $nonce = base64_encode(random_bytes(24));

        $link = $renderer->stylesheet('a.css');
        self::assertMatchesRegularExpression('#^<link rel="stylesheet" href="https://cdn\.example\.test:8443/v1/[a-f0-9]{64}\.css" integrity="sha256-[A-Za-z0-9+/]{43}=" crossorigin="anonymous">$#', $link);
        $module = $renderer->moduleScript('a', $nonce);
        self::assertStringContainsString('nonce="' . $nonce . '"', $module);
        self::assertStringNotContainsString("'", $renderer->importMap($nonce));
        self::assertStringNotContainsString('unsafe-inline', $module . $link);
        $this->assertThrows(AssetException::class, static fn () => $renderer->stylesheet('a'));
        $this->assertThrows(AssetException::class, static fn () => $renderer->moduleScript('a.css'));
        $this->assertThrows(AssetException::class, static fn () => $renderer->moduleScript('a', 'bad"nonce'));
        $this->assertThrows(AssetException::class, static fn () => $renderer->stylesheet('missing"><script>'));
    }

    public function testMimeTypesCoverEveryExtensionAndDefaultToNoGuessing(): void
    {
        $expected = [
            'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
            'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/vnd.microsoft.icon',
            'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
            'eot' => 'application/vnd.ms-fontobject',
        ];
        foreach (AssetType::cases() as $type) {
            foreach ($type->extensions() as $extension) {
                self::assertSame($expected[$extension], $type->mimeType($extension), $extension);
            }
        }
        $this->assertThrows(AssetException::class, static fn () => AssetType::Image->mimeType('php'));
    }

    public function testSourceNamesWithStreamsDevicesAndControlCharactersAreRejected(): void
    {
        foreach (["a\0.css", "a\n.css", 'a.css::$DATA', 'a.css:stream', 'a/NUL.x.css', 'a/aux.css', 'a/LPT1.min.css', '/etc/passwd', '\\\\server\\share\\a.css', 'a/.css.', 'a/./b.css'] as $path) {
            try {
                new AssetDefinition('a', $path, AssetType::Stylesheet);
                self::fail('The unsafe source path was accepted: ' . json_encode($path));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testCatalogRejectsMissingDependenciesCyclesAndCaseCollisions(): void
    {
        $this->assertThrows(AssetException::class, static fn () => (new AssetCatalog())
            ->add(new AssetDefinition('a', 'a.css', AssetType::Stylesheet, ['ghost']))->ordered());
        $this->assertThrows(AssetException::class, static fn () => (new AssetCatalog())
            ->add(new AssetDefinition('a', 'a.css', AssetType::Stylesheet, ['b']))
            ->add(new AssetDefinition('b', 'b.css', AssetType::Stylesheet, ['c']))
            ->add(new AssetDefinition('c', 'c.css', AssetType::Stylesheet, ['a']))->ordered());
        $this->assertThrows(\InvalidArgumentException::class, static fn () => (new AssetCatalog())
            ->add(new AssetDefinition('Brand', 'a.css', AssetType::Stylesheet))
            ->add(new AssetDefinition('brand', 'b.css', AssetType::Stylesheet)));
    }

    public function testBinaryBytesSurviveCompilationAndPublicationUnchanged(): void
    {
        $bytes = implode('', array_map('chr', range(0, 255))) . "\r\n\xEF\xBB\xBF\xFF\xFE";
        $this->write('all.png', $bytes);
        $catalog = (new AssetCatalog())->add(new AssetDefinition('all', 'all.png', AssetType::Image));
        $manifest = (new AssetPublisher($this->public()))->publish(
            (new AssetCompiler($this->root . DIRECTORY_SEPARATOR . 'sources'))->compile($catalog),
        );
        $record = $manifest->get('all');
        self::assertSame($bytes, file_get_contents($this->public() . DIRECTORY_SEPARATOR . $record->path));
        self::assertSame(hash('sha256', $bytes), $record->sha256);
        self::assertSame('sha256-' . base64_encode(hash('sha256', $bytes, true)), $record->integrity);
    }

    public function testRepublishingIdenticalInputProducesByteIdenticalManifestAndNoNewFiles(): void
    {
        $this->write('a.css', 'body{}');
        $publisher = new AssetPublisher($this->public());
        $publisher->publish($this->buildOne());
        $first = file_get_contents($this->public() . DIRECTORY_SEPARATOR . 'asset-manifest.json');
        $listing = $this->listing($this->public());
        $publisher->publish($this->buildOne());

        self::assertSame($first, file_get_contents($this->public() . DIRECTORY_SEPARATOR . 'asset-manifest.json'));
        self::assertSame($listing, $this->listing($this->public()));
        self::assertSame([], array_filter($listing, static fn (string $file): bool => str_ends_with($file, '.tmp')));
    }

    private function public(): string
    {
        return $this->root . DIRECTORY_SEPARATOR . 'public';
    }

    private function buildOne(): AssetBuild
    {
        $catalog = (new AssetCatalog())->add(new AssetDefinition('a.css', 'a.css', AssetType::Stylesheet));

        return (new AssetCompiler($this->root . DIRECTORY_SEPARATOR . 'sources'))->compile($catalog);
    }

    private function write(string $name, string $content): void
    {
        self::assertSame(strlen($content), file_put_contents($this->root . DIRECTORY_SEPARATOR . 'sources' . DIRECTORY_SEPARATOR . $name, $content));
    }

    /** @return list<string> */
    private function listing(string $directory): array
    {
        $files = [];
        foreach (new \DirectoryIterator($directory) as $file) {
            if (!$file->isDot()) {
                $files[] = $file->getFilename();
            }
        }
        sort($files);

        return $files;
    }

    private function removeTree(string $directory): void
    {
        if (is_link($directory) || !is_dir($directory)) {
            @unlink($directory);
            return;
        }
        foreach (new \DirectoryIterator($directory) as $file) {
            if (!$file->isDot()) {
                $file->isDir() && !$file->isLink() ? $this->removeTree($file->getPathname()) : @unlink($file->getPathname());
            }
        }
        @rmdir($directory);
    }

    /** @param class-string<\Throwable> $exceptionClass @param callable(): mixed $operation */
    private function assertThrows(string $exceptionClass, callable $operation): void
    {
        try {
            $operation();
        } catch (\Throwable $failure) {
            self::assertInstanceOf($exceptionClass, $failure);

            return;
        }
        self::fail('The operation was expected to fail.');
    }
}
