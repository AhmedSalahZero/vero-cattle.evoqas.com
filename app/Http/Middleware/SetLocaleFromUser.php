<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes server-side messages (flash banners, validation texts from lang/{en,ar})
 * follow the language the user picked with the EN/AR toggle (users.language).
 * The Vue screens translate themselves in the browser; this covers the texts
 * that are produced by Laravel (e.g. "Farm created.").
 */
class SetLocaleFromUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $language = $request->user()?->language;

        if (in_array($language, config('app.supported_locales', ['en', 'ar']), true)) {
            App::setLocale($language);
        }

        return $next($request);
    }
}
