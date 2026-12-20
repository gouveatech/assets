<?php
declare(strict_types=1);

use Fixture\Tenants;
use GouveaTech\Assets\AssetManifest;
use GouveaTech\Assets\AssetType;
use GouveaTech\Assets\AssetUrlResolver;
use GouveaTech\Assets\HtmlAssetRenderer;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\DesignSystem\Mode;
use GouveaTech\DesignSystem\ThemeSet;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Factory\SapiRequestFactory;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Mvc\Controller\ControllerResponder;
use GouveaTech\Mvc\Provider\MvcServiceProvider;
use GouveaTech\Mvc\View\MvcConfiguration;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$publicAssets = $root . '/build/public';
// Runtime: load the manifest once without re-hashing (the build verified it); no compiler is ever constructed here.
$manifest = AssetManifest::load($publicAssets . '/asset-manifest.json', false);
$urls = new AssetUrlResolver($manifest, '/assets');
$html = new HtmlAssetRenderer($urls);

$application = new Application(new ConfigRepository(['app' => ['name' => 'assets-browser-homologation']]));
$http = new HttpServiceProvider(
    configureRoutes: static function (Router $router, $container) use ($manifest, $html, $urls, $publicAssets): void {
        $responses = $container->get(ResponseFactory::class);
        // MVC registers after HTTP, so resolve its responder lazily at dispatch time.
        $views = static fn (): ControllerResponder => $container->get(ControllerResponder::class);
        $streams = $container->get(StreamFactoryInterface::class);

        $router->get('/', static function (ServerRequestInterface $request) use ($views, $html, $manifest): ResponseInterface {
            $query = $request->getQueryParams();
            $theme = in_array($query['theme'] ?? 'auto', ['light', 'dark'], true) ? (string) $query['theme'] : 'auto';
            $tenantParam = (string) ($query['tenant'] ?? 'none');
            $tenants = match ($tenantParam) { 'alpha' => ['alpha'], 'beta' => ['beta'], 'both' => ['alpha', 'beta'], default => [] };
            $control = (string) ($query['control'] ?? '');
            $nonce = base64_encode(random_bytes(18));

            $styles = $html->stylesheet('design/system.css') . $html->stylesheet('site.css');
            foreach ($tenants as $id) {
                $styles .= $html->stylesheet('tenant/' . $id . '.css');
            }
            $importMap = $html->importMap($nonce);
            $moduleScript = $html->moduleScript('app', $nonce);
            $controlMarkup = '';
            if ($control === 'badcss') {
                $styles = str_replace('integrity="sha256-', 'integrity="sha256-AAAA', $styles);
            } elseif ($control === 'badmodule') {
                $moduleScript = str_replace('integrity="sha256-', 'integrity="sha256-AAAA', $moduleScript);
            } elseif ($control === 'noimportmap') {
                $importMap = '';
            } elseif ($control === 'inline') {
                $controlMarkup = '<script>document.documentElement.dataset.inline = "ran";</script><p id="inline-style" style="color: red">inline style</p>';
            }
            $attributes = ($theme === 'auto' ? '' : 'data-gt-theme="' . $theme . '"');
            $collector = '<script nonce="' . $nonce . '">window.__csp = [];'
                . 'document.addEventListener("securitypolicyviolation", function (e) { window.__csp.push(e.effectiveDirective); });</script>';

            return $views()->viewWithoutLayout('pages.home', [
                'title' => 'Assets browser homologation',
                'htmlAttributes' => $attributes,
                'collector' => $collector,
                'styles' => $styles,
                'importMap' => $importMap,
                'moduleScript' => $moduleScript,
                'controlMarkup' => $controlMarkup,
                'tenants' => $tenants,
            ], 200, [
                'Content-Security-Policy' => "default-src 'none'; style-src 'self'; script-src 'nonce-{$nonce}'; "
                    . "frame-ancestors 'self'; base-uri 'none'; form-action 'none'",
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store',
            ]);
        });

        $router->get('/assets/{file}', static function ($request, array $parameters) use ($manifest, $responses, $streams, $publicAssets): ResponseInterface {
            foreach ($manifest->all() as $record) {
                if ($record->path === $parameters['file']) {
                    $bytes = (string) file_get_contents($publicAssets . '/' . $record->path);
                    if (hash('sha256', $bytes) !== $record->sha256) {
                        return $responses->text('integrity failure', 500);
                    }

                    return $responses->stream($streams->createStream($bytes), 200, $record->type->mimeType($record->extension), [
                        'Cache-Control' => 'public, max-age=31536000, immutable',
                        'X-Content-Type-Options' => 'nosniff',
                    ]);
                }
            }

            return $responses->text('not found', 404);
        });

        $router->get('/__manifest', static fn () => $responses->json(array_map(
            static fn ($record): array => $record->toArray() + ['name' => $record->name],
            $manifest->all(),
        )));

        $router->get('/__expected', static function (ServerRequestInterface $request) use ($responses): ResponseInterface {
            $mode = (($request->getQueryParams()['theme'] ?? 'light') === 'dark') ? Mode::Dark : Mode::Light;
            $rgb = static fn (string $hex): string => sscanf(ltrim($hex, '#'), '%02x%02x%02x', $r, $g, $b) === 3 ? "rgb($r, $g, $b)" : '';
            $theme = ThemeSet::defaults()->theme($mode);
            $out = [
                'page' => $rgb($theme->color('--gt-color-page')->toHex()),
                'text' => $rgb($theme->color('--gt-color-text')->toHex()),
                'button' => $rgb($theme->color('--gt-color-action-bg')->toHex()),
                'radius' => '8px',
                'tenants' => [],
            ];
            foreach (Tenants::all() as $id => $tenant) {
                $out['tenants'][$id] = [
                    'button' => $rgb($tenant->differences($mode)['--gt-color-action-bg']),
                    'radius' => $id === 'alpha' ? '16px' : '4px',
                ];
            }

            return $responses->json($out);
        });

        $router->get('/__harness', static function (ServerRequestInterface $request) use ($responses): ResponseInterface {
            $nonce = base64_encode(random_bytes(18));
            $query = (string) ($request->getServerParams()['QUERY_STRING'] ?? '');
            $widths = [1920, 1440, 1366, 1280, 1024, 768, 390];
            $frames = '';
            foreach ($widths as $width) {
                $frames .= '<iframe id="f' . $width . '" title="' . $width . '" width="' . $width . '" height="900" style="display:block;border:0" src="/?'
                    . htmlspecialchars($query, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></iframe>';
            }
            $script = 'window.addEventListener("load",function(){setTimeout(function(){var r=[];'
                . 'for(var w of ' . json_encode($widths) . '){var f=document.getElementById("f"+w),d=f.contentDocument,e=d.documentElement,b=d.body,cs=getComputedStyle(b);'
                . 'function g(id){var el=d.getElementById(id);return el?{bg:getComputedStyle(el).backgroundColor,radius:getComputedStyle(el).borderRadius,color:getComputedStyle(el).color}:null}'
                . 'r.push({w:w,iw:e.clientWidth,sw:e.scrollWidth,bg:cs.backgroundColor,color:cs.color,csp:f.contentWindow.__csp||[],module:e.dataset.module||"",moduleText:(d.getElementById("module-status")||{}).textContent,'
                . 'inline:e.dataset.inline||"",base:g("base-button"),alpha:g("button-alpha"),beta:g("button-beta"),sheets:d.styleSheets.length});}'
                . 'document.getElementById("out").textContent=JSON.stringify(r);},700);});';

            return $responses->html('<!doctype html><html lang="en"><head><meta charset="utf-8"><title>harness</title></head><body>'
                . $frames . '<pre id="out"></pre><script nonce="' . $nonce . '">' . $script . '</script></body></html>', 200, [
                'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; frame-src 'self'",
            ]);
        });
    },
    debug: false,
);
$application->registerProvider($http);
$application->registerProvider(new MvcServiceProvider(new MvcConfiguration([$root . '/views'])));
$application->boot();
try {
    $container = $application->container();
    $http->kernel()->handleGlobalsAndEmit(
        $container->get(SapiRequestFactory::class),
        $container->get(SapiResponseEmitter::class),
    );
} finally {
    $application->shutdown();
}
