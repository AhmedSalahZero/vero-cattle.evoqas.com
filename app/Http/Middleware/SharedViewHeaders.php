<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// ══════════════════════════════════════════════════════════════════
//  SharedViewHeaders — answers for the public share-link pages
//
//  The address of a share link holds a secret, so every answer says:
//    • search engines: do not index, follow or keep a copy
//    • browsers and proxies: do not store the page (the figures are live)
//    • when the viewer follows a link out of the page, do not send the address along
// ══════════════════════════════════════════════════════════════════

class SharedViewHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
