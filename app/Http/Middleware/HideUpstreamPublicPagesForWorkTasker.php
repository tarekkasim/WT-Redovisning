<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Do not present the original operator's public content as WT's own.
 * WT is a restricted preview until its own terms and public pages are ready.
 */
final class HideUpstreamPublicPagesForWorkTasker
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.brand_name') === 'WT Redovisning') {
            // Native demo routes may only be exposed on the isolated, synthetic container.
            if ($request->routeIs('demo.*')) {
                abort_unless($this->isDisposablePreview(), 404);

                return $next($request);
            }

            abort_if($request->routeIs(
                'migrationGuide',
                'waitlist',
                'register',
                'legal.*',
                'security',
                'security.policy',
                'security.txt',
                'security.legacy',
                'status',
                'changelog',
                'changelog.feed',
                'roadmap',
                'alternative',
                'industries',
                'industry',
                'developers.home',
                'developers.reference',
                'developers.tag',
                'developers.guide',
                'developers.changelog',
            ), 404);
        }

        return $next($request);
    }

    private function isDisposablePreview(): bool
    {
        return config('app.wt_disposable_preview') === true
            && config('app.env') === 'staging'
            && config('database.connections.pgsql.host') === '/run/wt-preview-pg'
            && config('database.connections.pgsql.database') === 'nonox_demo_render'
            && config('database.connections.demo.host') === '/run/wt-preview-pg'
            && config('database.connections.demo.database') === 'nonox_demo_render_demo';
    }
}
