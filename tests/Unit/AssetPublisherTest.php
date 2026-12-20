<?php
declare(strict_types=1);

namespace GouveaTech\Assets\Tests\Unit;

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetException;
use GouveaTech\Assets\AssetManifest;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\AssetUrlResolver;
use GouveaTech\Assets\HtmlAssetRenderer;
use GouveaTech\Assets\ImportMap;
use PHPUnit\Framework\TestCase;

final class AssetPublisherTest extends TestCase
{
    private string $root;
    private string $sources;
    private string $public;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-assets-publish-' . bin2hex(random_bytes(8));
        $this->sources = $this->root . DIRECTORY_SEPARATOR . 'sources';
        $this->public = $this->root . DIRECTORY_SEPARATOR . 'public';
        self::assertTrue(mkdir($this->sources, 0777, true));
        self::assertTrue(mkdir($this->public));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testPublisherWritesHashedFilesAndLoadsVerifiedManifest(): void
    {
        $this->writeSources('red');
        $build = $this->build();
        $publisher = new AssetPublisher($this->public);

        $manifest = $publisher->publish($build);
        $manifestPath = $this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json';
        $loaded = AssetManifest::load($manifestPath);

        self::assertSame($build->manifestJson(), file_get_contents($manifestPath));
        self::assertSame($manifest->get('app.css')->sha256, $loaded->get('app.css')->sha256);
        self::assertSame(hash('sha256', 'body { color: red; }'), $loaded->get('app.css')->sha256);
        self::assertFileExists($this->public . DIRECTORY_SEPARATOR . $loaded->get('app.css')->path);
        self::assertSame([], glob($this->public . DIRECTORY_SEPARATOR . '.gt-assets-*.tmp') ?: []);

        $publisher->publish($build);
        self::assertSame($build->manifestJson(), file_get_contents($manifestPath));
    }

    public function testReplacingManifestIsAtomicAndLeavesAValidNewGeneration(): void
    {
        $this->writeSources('red');
        $publisher = new AssetPublisher($this->public);
        $old = $this->build();
        $publisher->publish($old);
        $oldManifest = file_get_contents($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');

        $this->writeSources('blue');
        $new = $this->build();
        $publisher->publish($new);
        $newManifest = file_get_contents($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');

        self::assertNotSame($oldManifest, $newManifest);
        self::assertSame($new->manifestJson(), $newManifest);
        self::assertSame(hash('sha256', 'body { color: blue; }'), AssetManifest::load(
            $this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json',
        )->get('app.css')->sha256);
    }

    public function testInterruptedPublicationKeepsPreviousManifestCurrent(): void
    {
        $this->writeSources('red');
        $publisher = new AssetPublisher($this->public);
        $previous = $publisher->publish($this->build());
        $previousJson = file_get_contents($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');

        $this->writeSources('blue');
        $this->write('brand.woff2', "\\x00\\x01new synthetic font bytes");
        $next = $this->build();
        $conflict = $this->public . DIRECTORY_SEPARATOR . $next->get('brand.font')->record->path;
        self::assertSame(strlen('conflicting bytes'), file_put_contents($conflict, 'conflicting bytes'));

        $this->assertThrows(
            AssetException::class,
            static fn () => $publisher->publish($next),
            'A conflict must interrupt publication before the manifest is replaced.',
        );

        self::assertSame($previousJson, file_get_contents($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json'));
        self::assertSame($previous->get('app.css')->sha256, AssetManifest::load(
            $this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json',
        )->get('app.css')->sha256);
        self::assertSame('conflicting bytes', file_get_contents($conflict));
    }

    public function testTamperingAndConflictingHashedFilesAreRejectedWithoutOverwrite(): void
    {
        $this->writeSources('red');
        $build = $this->build();
        $record = $build->get('app.css')->record;
        $target = $this->public . DIRECTORY_SEPARATOR . $record->path;
        self::assertSame(strlen('different'), file_put_contents($target, 'different'));

        try {
            (new AssetPublisher($this->public))->publish($build);
            self::fail('A content-addressed collision must be refused.');
        } catch (AssetException) {
            self::assertSame('different', file_get_contents($target));
            self::assertFileDoesNotExist($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');
        }

        unlink($target);
        (new AssetPublisher($this->public))->publish($build);
        file_put_contents($target, 'tampered');
        $this->assertThrows(
            AssetException::class,
            fn () => AssetManifest::load($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json'),
            'Manifest integrity checks must detect modified bytes.',
        );
    }

    public function testMalformedExistingManifestAndSymlinkTargetsAreNotOverwritten(): void
    {
        $this->writeSources('red');
        $manifestPath = $this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json';
        file_put_contents($manifestPath, 'owner data');
        try {
            (new AssetPublisher($this->public))->publish($this->build());
            self::fail('An unrelated manifest target must not be overwritten.');
        } catch (AssetException) {
            self::assertSame('owner data', file_get_contents($manifestPath));
            $publishedAssets = array_filter(
                glob($this->public . DIRECTORY_SEPARATOR . '*') ?: [],
                static fn (string $path): bool => preg_match('/\\A[a-f0-9]{64}\\.[a-z0-9]{2,5}\\z/D', basename($path)) === 1,
            );
            self::assertSame([], array_values($publishedAssets));
        }

        unlink($manifestPath);
        $outside = $this->root . DIRECTORY_SEPARATOR . 'outside.json';
        file_put_contents($outside, 'outside data');
        if (!@symlink($outside, $manifestPath)) {
            self::assertFileDoesNotExist($manifestPath);
            self::assertSame('outside data', file_get_contents($outside));
            self::markTestSkipped('The current Windows runner does not permit unprivileged symlink creation.');
        }
        try {
            (new AssetPublisher($this->public))->publish($this->build());
            self::fail('A symlink manifest target must be rejected.');
        } catch (AssetException) {
            self::assertSame('outside data', file_get_contents($outside));
        }
    }

    public function testManifestFileNamesCannotUseWindowsDeviceNames(): void
    {
        $this->assertThrows(
            AssetException::class,
            fn () => new AssetPublisher($this->public, 'NUL.json'),
            'Windows device names must not be accepted as manifest files.',
        );
    }

    public function testContentAddressedSymlinkIsNotFollowedOrOverwritten(): void
    {
        $this->writeSources('red');
        $build = $this->build();
        $target = $this->public . DIRECTORY_SEPARATOR . $build->get('app.css')->record->path;
        $outside = $this->root . DIRECTORY_SEPARATOR . 'outside.css';
        self::assertSame(strlen('owner data'), file_put_contents($outside, 'owner data'));
        if (!@symlink($outside, $target)) {
            self::assertFileDoesNotExist($target);
            self::assertSame('owner data', file_get_contents($outside));
            self::markTestSkipped('The current Windows runner does not permit unprivileged symlink creation.');
        }

        $this->assertThrows(
            AssetException::class,
            fn () => (new AssetPublisher($this->public))->publish($build),
            'A symlink at a content-addressed name must be rejected.',
        );
        self::assertSame('owner data', file_get_contents($outside));
    }

    public function testUrlsCdnImportMapAndHtmlAreSafeForStrictCsp(): void
    {
        $this->writeSources('red');
        $build = $this->build();
        (new AssetPublisher($this->public))->publish($build);
        $manifest = AssetManifest::load($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');
        $urls = new AssetUrlResolver($manifest, '/static/assets');
        $cdn = new AssetUrlResolver($manifest, '/unused', 'https://cdn.example.test/assets');
        $html = new HtmlAssetRenderer($urls);

        self::assertSame('/static/assets/' . $manifest->get('app.css')->path, $urls->url('app.css'));
        self::assertSame('https://cdn.example.test/assets/' . $manifest->get('app')->path, $cdn->url('app'));
        self::assertStringContainsString('integrity="sha256-', $html->stylesheet('app.css'));
        self::assertStringContainsString('type="module"', $html->moduleScript('app'));
        self::assertStringContainsString('nonce="Y2lwaGVyZWQtY29ycmVjdC1ub25jZQ=="', $html->moduleScript('app', 'Y2lwaGVyZWQtY29ycmVjdC1ub25jZQ=='));
        self::assertStringNotContainsString('export const', $html->moduleScript('app'));
        self::assertStringContainsString('type="font/woff2"', $html->preloadFont('brand.font'));
        self::assertStringContainsString('nonce="Y2lwaGVyZWQtY29ycmVjdC1ub25jZQ=="', $html->importMap('Y2lwaGVyZWQtY29ycmVjdC1ub25jZQ=='));

        $json = $urls->importMap()->toJson();
        self::assertStringContainsString('"app": "/static/assets/' . $manifest->get('app')->path . '"', $json);
        self::assertSame(['app'], array_keys($urls->importMap()->imports()));
        self::assertStringNotContainsString('</script', strtolower($json));
    }

    public function testUnsafeUrlPrefixesImportMapValuesAndNoncesAreRejected(): void
    {
        $this->writeSources('red');
        (new AssetPublisher($this->public))->publish($this->build());
        $manifest = AssetManifest::load($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');

        foreach (['/assets/../secret', '/assets%2f..', '/assets?x=1', '//evil.example.test'] as $prefix) {
            $this->assertThrows(
                AssetException::class,
                static fn () => new AssetUrlResolver($manifest, $prefix),
                'Unsafe URL prefixes must be rejected.',
            );
        }
        foreach (['javascript:alert(1)', 'https://user@cdn.example.test/a.js', 'https://cdn.example.test/%2e%2e/a.js', 'https://cdn.example.test/a.js?x=1'] as $url) {
            $this->assertThrows(
                AssetException::class,
                static fn () => new ImportMap(['app' => $url]),
                'Unsafe import map URLs must be rejected.',
            );
        }
        $this->assertThrows(
            AssetException::class,
            static fn () => (new ImportMap(['app' => '/assets/app.js']))->scriptTag('x" onload="alert(1)'),
            'A malformed CSP nonce must be rejected.',
        );
        $this->assertThrows(
            AssetException::class,
            static fn () => (new ImportMap(['app' => '/assets/app.js']))->scriptTag('nonce_with_url_safe_chars'),
            'A non-standard Base64 CSP nonce must be rejected.',
        );
        $this->assertThrows(
            AssetException::class,
            static fn () => new AssetUrlResolver($manifest, '/assets', 'http://cdn.example.test/assets'),
            'CDN URLs must use HTTPS.',
        );
        foreach (["/assets/\xFF", "/assets/\xC3"] as $prefix) {
            $this->assertThrows(
                AssetException::class,
                static fn () => new AssetUrlResolver($manifest, $prefix),
                'Invalid UTF-8 URL prefixes must be rejected.',
            );
        }
        $this->assertThrows(
            AssetException::class,
            static fn () => new ImportMap(['app' => "/assets/\xFF.js"]),
            'Invalid UTF-8 ImportMap URLs must be rejected.',
        );
    }

    public function testManifestRejectsDependencyCyclesBeforePublication(): void
    {
        $sha = hash('sha256', 'x');
        $integrity = 'sha256-' . base64_encode((string) hex2bin($sha));
        $entry = static fn (string $dependency): array => [
            'type' => 'javascript',
            'path' => $sha . '.js',
            'sha256' => $sha,
            'integrity' => $integrity,
            'size' => 1,
            'dependencies' => [$dependency],
        ];
        $json = json_encode([
            'format' => 'gouveatech-assets',
            'version' => 1,
            'assets' => ['first' => $entry('second'), 'second' => $entry('first')],
        ], JSON_THROW_ON_ERROR);

        $this->assertThrows(
            AssetException::class,
            static fn () => AssetManifest::fromJson($json),
            'A hand-crafted manifest cycle must be rejected.',
        );
    }

    public function testConcurrentPublishersLeaveOneWholeVerifiedManifest(): void
    {
        $this->write('alpha.png', str_repeat("\xA1", 2 * 1024 * 1024));
        $this->write('beta.png', str_repeat("\xB2", 2 * 1024 * 1024));
        $gate = $this->root . DIRECTORY_SEPARATOR . 'release.gate';
        $processes = [];
        $readyFiles = [];
        try {
            foreach (['alpha.png', 'beta.png'] as $source) {
                $ready = $this->root . DIRECTORY_SEPARATOR . $source . '.ready';
                $readyFiles[] = $ready;
                $pipes = [];
                $process = proc_open(
                    [PHP_BINARY, __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Fixture' . DIRECTORY_SEPARATOR . 'concurrent-publish.php', $this->public, $this->sources, $source, $gate, $ready],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                );
                self::assertIsResource($process);
                fclose($pipes[0]);
                $processes[] = [$process, $pipes];
            }

            $deadline = microtime(true) + 10;
            while (microtime(true) < $deadline && count(array_filter($readyFiles, 'file_exists')) !== 2) {
                usleep(10000);
            }
            self::assertCount(2, array_filter($readyFiles, 'file_exists'), 'Both publisher processes should reach the barrier.');
            file_put_contents($gate, 'go');

            foreach ($processes as [$process, $pipes]) {
                $stdout = stream_get_contents($pipes[1]);
                $stderr = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                self::assertSame(0, proc_close($process), trim((string) $stdout . ' ' . (string) $stderr));
            }

            $manifest = AssetManifest::load($this->public . DIRECTORY_SEPARATOR . 'asset-manifest.json');
            $record = $manifest->get('image');
            self::assertContains($record->sha256, [
                hash('sha256', str_repeat("\xA1", 2 * 1024 * 1024)),
                hash('sha256', str_repeat("\xB2", 2 * 1024 * 1024)),
            ]);
        } finally {
            file_put_contents($gate, 'go');
            foreach ($processes as [$process, $pipes]) {
                if (is_resource($process)) {
                    @proc_terminate($process);
                    foreach ([1, 2] as $index) {
                        if (isset($pipes[$index]) && is_resource($pipes[$index])) {
                            @fclose($pipes[$index]);
                        }
                    }
                    @proc_close($process);
                }
            }
        }
    }

    private function build(): \GouveaTech\Assets\AssetBuild
    {
        $catalog = (new AssetCatalog())
            ->add(new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet))
            ->add(new AssetDefinition('app', 'app.mjs', AssetType::JavaScript))
            ->add(new AssetDefinition('brand.font', 'brand.woff2', AssetType::Font));

        return (new AssetCompiler($this->sources))->compile($catalog);
    }

    private function writeSources(string $color): void
    {
        $this->write('app.css', 'body { color: ' . $color . '; }');
        $this->write('app.mjs', 'export const answer = 42;');
        $this->write('brand.woff2', "\x00\x01synthetic font bytes");
    }

    private function write(string $relativePath, string $content): void
    {
        $path = $this->sources . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        self::assertSame(strlen($content), file_put_contents($path, $content));
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            @unlink($directory);
            return;
        }
        foreach (new \DirectoryIterator($directory) as $file) {
            if ($file->isDot()) {
                continue;
            }
            if ($file->isDir() && !$file->isLink()) {
                $this->removeTree($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($directory);
    }

    /** @param class-string<\Throwable> $exceptionClass @param callable(): mixed $operation */
    private function assertThrows(string $exceptionClass, callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (\Throwable $failure) {
            self::assertInstanceOf($exceptionClass, $failure);

            return;
        }
        self::fail($message);
    }
}
