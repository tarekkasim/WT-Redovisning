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
            abort_if($request->routeIs(
                'migrationGuide',
                'demo.*',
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
}
