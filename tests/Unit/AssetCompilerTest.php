<?php
declare(strict_types=1);

namespace GouveaTech\Assets\Tests\Unit;

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetException;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\Integration\MinifyAdapter;
use GouveaTech\Assets\MinifierInterface;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Minify\Minifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AssetCompilerTest extends TestCase
{
    private string $root;
    private string $sources;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-assets-test-' . bin2hex(random_bytes(8));
        $this->sources = $this->root . DIRECTORY_SEPARATOR . 'sources';
        self::assertTrue(mkdir($this->sources, 0777, true));
        self::assertTrue(mkdir($this->root . DIRECTORY_SEPARATOR . 'public'));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    public function testHashManifestAndNamesAreDeterministicAcrossCatalogOrder(): void
    {
        $this->write('app.css', 'body { color: red; }');
        $this->write('app.js', 'export const answer = 42;');
        $this->write('images/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $definitions = [
            new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet),
            new AssetDefinition('app', 'app.js', AssetType::JavaScript, ['logo']),
            new AssetDefinition('logo', 'images/logo.svg', AssetType::Image),
        ];
        $first = new AssetCatalog();
        foreach ($definitions as $definition) {
            $first->add($definition);
        }
        $second = new AssetCatalog();
        foreach (array_reverse($definitions) as $definition) {
            $second->add($definition);
        }

        $firstBuild = (new AssetCompiler($this->sources))->compile($first);
        $secondBuild = (new AssetCompiler($this->sources))->compile($second);

        self::assertSame($firstBuild->manifestJson(), $secondBuild->manifestJson());
        self::assertSame(hash('sha256', 'body { color: red; }'), $firstBuild->get('app.css')->record->sha256);
        self::assertSame(hash('sha256', 'body { color: red; }') . '.css', $firstBuild->get('app.css')->record->path);
        self::assertSame(
            'sha256-' . base64_encode((string) hex2bin(hash('sha256', 'body { color: red; }'))),
            $firstBuild->get('app.css')->record->integrity,
        );
        self::assertStringNotContainsString($this->sources, $firstBuild->manifestJson());
    }

    public function testContentChangesProduceDifferentCacheBustingUrls(): void
    {
        $this->write('app.css', 'body { color: red; }');
        $catalog = (new AssetCatalog())->add(new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet));
        $before = (new AssetCompiler($this->sources))->compile($catalog)->get('app.css')->record;

        $this->write('app.css', 'body { color: blue; }');
        $after = (new AssetCompiler($this->sources))->compile($catalog)->get('app.css')->record;

        self::assertNotSame($before->path, $after->path);
        self::assertNotSame($before->sha256, $after->sha256);
    }

    public function testDependenciesAreValidatedAndOrderedDeterministically(): void
    {
        $this->write('base.js', 'export const base = true;');
        $this->write('app.js', 'import { base } from "base"; export { base };');
        $catalog = (new AssetCatalog())
            ->add(new AssetDefinition('app', 'app.js', AssetType::JavaScript, ['base']))
            ->add(new AssetDefinition('base', 'base.js', AssetType::JavaScript));

        self::assertSame(['base', 'app'], array_map(
            static fn (AssetDefinition $asset): string => $asset->name,
            $catalog->ordered(),
        ));
        self::assertCount(2, (new AssetCompiler($this->sources))->compile($catalog)->all());

        $missing = (new AssetCatalog())->add(new AssetDefinition('app', 'app.js', AssetType::JavaScript, ['missing']));
        $this->assertThrows(
            AssetException::class,
            fn () => (new AssetCompiler($this->sources))->compile($missing),
            'Missing dependencies must fail the build.',
        );

        $cycle = (new AssetCatalog())
            ->add(new AssetDefinition('first', 'base.js', AssetType::JavaScript, ['second']))
            ->add(new AssetDefinition('second', 'app.js', AssetType::JavaScript, ['first']));
        $this->assertThrows(AssetException::class, static fn () => $cycle->ordered(), 'Dependency cycles must fail deterministically.');
    }

    public function testMinifyAdapterOnlyMinifiesCssAndJavaScript(): void
    {
        self::assertSame('0.1.2', \GouveaTech\Minify\Minify::VERSION);
        $this->write('app.css', 'body { margin: 0; color: #000000; }');
        $this->write('app.mjs', 'export const answer = 42 ;');
        $this->write('image.png', "\x00\x01\xfe\xff");
        $catalog = (new AssetCatalog())
            ->add(new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet, [], true))
            ->add(new AssetDefinition('app', 'app.mjs', AssetType::JavaScript, [], true))
            ->add(new AssetDefinition('image', 'image.png', AssetType::Image));

        $build = (new AssetCompiler($this->sources, new MinifyAdapter(new Minifier())))->compile($catalog);

        self::assertSame('body{margin:0;color:#000}', $build->get('app.css')->content());
        self::assertStringNotContainsString(' ;', $build->get('app')->content());
        self::assertSame("\x00\x01\xfe\xff", $build->get('image')->content());
        self::assertSame(hash('sha256', $build->get('app.css')->content()), $build->get('app.css')->record->sha256);
    }

    public function testRequestedMinificationFailsClosedWithoutProviderOrOnProviderError(): void
    {
        $this->write('app.css', 'body { color: red; }');
        $catalog = (new AssetCatalog())->add(new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet, [], true));

        try {
            (new AssetCompiler($this->sources))->compile($catalog);
            self::fail('Requested minification must require an explicit provider.');
        } catch (AssetException $exception) {
            self::assertSame('Minification was requested without a configured minifier.', $exception->getMessage());
        }

        $failing = new class implements MinifierInterface {
            public function minify(AssetType $type, string $content): string
            {
                throw new RuntimeException('private source path must not escape');
            }
        };
        try {
            (new AssetCompiler($this->sources, $failing))->compile($catalog);
            self::fail('Minifier failures must stop compilation.');
        } catch (AssetException $exception) {
            self::assertSame('The asset could not be minified.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public function testUnsafeNamesPathsAndTypeMismatchesAreRejected(): void
    {
        foreach (['../secret', 'app?x=1', 'app%2fsecret', 'app" onload=x'] as $name) {
            $this->assertThrows(
                InvalidArgumentException::class,
                static fn () => new AssetDefinition($name, 'app.css', AssetType::Stylesheet),
                'Unsafe asset names must be rejected.',
            );
        }
        foreach (['../secret.css', 'folder/../../secret.css', 'C:/secret.css', 'folder\\secret.css', 'a%2e%2e/b.css', 'assets:private.css', 'folder/a.css.', 'NUL.css'] as $path) {
            $this->assertThrows(
                InvalidArgumentException::class,
                static fn () => new AssetDefinition('app', $path, AssetType::Stylesheet),
                'Unsafe source paths must be rejected.',
            );
        }

        $this->assertThrows(
            InvalidArgumentException::class,
            static fn () => new AssetDefinition('image', 'image.png', AssetType::Image, [], true),
            'Binary formats must never reach a minifier.',
        );
    }

    public function testUnicodeSourcePathAndLargeBinaryContentArePreserved(): void
    {
        $bytes = str_repeat("\x00\xff\x10\x80", 512 * 1024);
        $this->write('imagens/ícone-日本語.png', $bytes);
        $catalog = (new AssetCatalog())->add(new AssetDefinition('brand.icon', 'imagens/ícone-日本語.png', AssetType::Image));
        $build = (new AssetCompiler($this->sources))->compile($catalog);

        self::assertSame($bytes, $build->get('brand.icon')->content());
        self::assertSame(strlen($bytes), $build->get('brand.icon')->record->size);
    }

    public function testFilesystemRootSourceRootStillResolvesDeclaredFiles(): void
    {
        $this->write('app.css', 'body { color: red; }');
        $filesystemRoot = DIRECTORY_SEPARATOR === '\\' ? substr($this->root, 0, 3) : DIRECTORY_SEPARATOR;
        $resolvedRoot = realpath($filesystemRoot);
        self::assertIsString($resolvedRoot);
        $absoluteFile = realpath($this->sources . DIRECTORY_SEPARATOR . 'app.css');
        self::assertIsString($absoluteFile);
        $relative = ltrim(substr($absoluteFile, strlen($resolvedRoot)), '\\/');
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
        $catalog = (new AssetCatalog())->add(new AssetDefinition('app.css', $relative, AssetType::Stylesheet));

        $build = (new AssetCompiler($filesystemRoot))->compile($catalog);

        self::assertSame('body { color: red; }', $build->get('app.css')->content());
    }

    public function testSourceSymlinkEscapeIsRejected(): void
    {
        $outside = $this->root . DIRECTORY_SEPARATOR . 'outside.css';
        file_put_contents($outside, 'body { color: red; }');
        $link = $this->sources . DIRECTORY_SEPARATOR . 'escape.css';
        if (!@symlink($outside, $link)) {
            self::assertFileDoesNotExist($link);
            self::assertSame('body { color: red; }', file_get_contents($outside));
            self::markTestSkipped('The current Windows runner does not permit unprivileged symlink creation.');
        }

        $catalog = (new AssetCatalog())->add(new AssetDefinition('escape', 'escape.css', AssetType::Stylesheet));
        $this->assertThrows(
            AssetException::class,
            fn () => (new AssetCompiler($this->sources))->compile($catalog),
            'A symlink outside the source root must be rejected.',
        );

        $outsideDirectory = $this->root . DIRECTORY_SEPARATOR . 'outside-assets';
        self::assertTrue(mkdir($outsideDirectory));
        self::assertSame(strlen('body { color: blue; }'), file_put_contents($outsideDirectory . DIRECTORY_SEPARATOR . 'private.css', 'body { color: blue; }'));
        $directoryLink = $this->sources . DIRECTORY_SEPARATOR . 'linked';
        self::assertTrue(symlink($outsideDirectory, $directoryLink));
        $directoryCatalog = (new AssetCatalog())->add(new AssetDefinition('linked', 'linked/private.css', AssetType::Stylesheet));
        $this->assertThrows(
            AssetException::class,
            fn () => (new AssetCompiler($this->sources))->compile($directoryCatalog),
            'A symlinked source directory must be rejected.',
        );
    }

    public function testSourceAndAggregateSizeLimitsAreEnforced(): void
    {
        $this->write('a.png', str_repeat('a', 100));
        $catalog = (new AssetCatalog())->add(new AssetDefinition('a', 'a.png', AssetType::Image));
        $this->assertThrows(
            AssetException::class,
            fn () => (new AssetCompiler($this->sources, maxAssetBytes: 99, maxTotalBytes: 99))->compile($catalog),
            'Per-asset size limits must be enforced.',
        );

        $this->write('b.png', str_repeat('b', 60));
        $catalog->add(new AssetDefinition('b', 'b.png', AssetType::Image));
        $this->assertThrows(
            AssetException::class,
            fn () => (new AssetCompiler($this->sources, maxAssetBytes: 100, maxTotalBytes: 100))->compile($catalog),
            'Aggregate size limits must be enforced.',
        );
    }

    public function testFailedMinificationDoesNotPublishPartialFilesOrManifest(): void
    {
        $this->write('app.css', 'body { color: red; }');
        $plain = (new AssetCatalog())->add(new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet));
        $public = $this->root . DIRECTORY_SEPARATOR . 'public';
        $publisher = new AssetPublisher($public);
        $publisher->publish((new AssetCompiler($this->sources))->compile($plain));
        $manifestBefore = file_get_contents($public . DIRECTORY_SEPARATOR . 'asset-manifest.json');
        $filesBefore = $this->fileNames($public);

        $minified = (new AssetCatalog())->add(new AssetDefinition('app.css', 'app.css', AssetType::Stylesheet, [], true));
        $failing = new class implements MinifierInterface {
            public function minify(AssetType $type, string $content): string
            {
                throw new RuntimeException('synthetic minifier error');
            }
        };
        try {
            (new AssetCompiler($this->sources, $failing))->compile($minified);
            self::fail('A minifier failure must abort before publication.');
        } catch (AssetException) {
            self::assertSame($manifestBefore, file_get_contents($public . DIRECTORY_SEPARATOR . 'asset-manifest.json'));
            self::assertSame($filesBefore, $this->fileNames($public));
        }
    }

    private function write(string $relativePath, string $content): void
    {
        $path = $this->sources . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $directory = dirname($path);
        if (!is_dir($directory)) {
            self::assertTrue(mkdir($directory, 0777, true));
        }
        self::assertSame(strlen($content), file_put_contents($path, $content));
    }

    /** @return list<string> */
    private function fileNames(string $directory): array
    {
        $names = [];
        foreach (new \DirectoryIterator($directory) as $file) {
            if (!$file->isDot()) {
                $names[] = $file->getFilename();
            }
        }
        sort($names, SORT_STRING);

        return $names;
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
