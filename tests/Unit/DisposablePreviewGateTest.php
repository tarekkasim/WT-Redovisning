<?php

declare(strict_types=1);

use App\Http\Middleware\HideUpstreamPublicPagesForWorkTasker;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

function disposablePreviewRequest(string $name): Request
{
    $request = Request::create('/prova');
    $route = new Route(['GET'], 'prova', fn () => response('ok'));
    $route->name($name);
    $request->setRouteResolver(fn () => $route);

    return $request;
}

beforeEach(function () {
    config([
        'app.brand_name' => 'WT Redovisning',
        'app.env' => 'staging',
        'app.wt_disposable_preview' => true,
        'database.connections.pgsql.host' => '/run/wt-preview-pg',
        'database.connections.pgsql.database' => 'nonox_demo_render',
        'database.connections.demo.host' => '/run/wt-preview-pg',
        'database.connections.demo.database' => 'nonox_demo_render_demo',
    ]);
});

it('allows native demo routes only in the explicitly enabled disposable local configuration', function () {
    $response = (new HideUpstreamPublicPagesForWorkTasker)->handle(disposablePreviewRequest('demo.show'), fn () => response('ok'));

    expect($response->getStatusCode())->toBe(200);
});

it('keeps demo routes hidden when a preview boundary is missing', function (string $key, mixed $value) {
    config([$key => $value]);

    expect(fn () => (new HideUpstreamPublicPagesForWorkTasker)->handle(disposablePreviewRequest('demo.show'), fn () => response('ok')))
        ->toThrow(NotFoundHttpException::class);
})->with([
    ['app.wt_disposable_preview', false],
    ['app.env', 'production'],
    ['database.connections.pgsql.host', 'external.example.invalid'],
    ['database.connections.pgsql.database', 'nonox'],
    ['database.connections.demo.host', 'external.example.invalid'],
    ['database.connections.demo.database', 'nonox_demo'],
]);

it('does not unhide upstream legal pages in a disposable preview', function () {
    expect(fn () => (new HideUpstreamPublicPagesForWorkTasker)->handle(disposablePreviewRequest('legal.terms'), fn () => response('ok')))
        ->toThrow(NotFoundHttpException::class);
});
