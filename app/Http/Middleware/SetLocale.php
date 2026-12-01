<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public site's language: oz.locale (Indonesian) unless the visitor picked another
 * (the `locale` cookie, set by the ID/EN switch). English is also the
 * fallback for any line without an Indonesian translation. The admin and
 * studio panels don't run this, so they stay on the English app default.
 */
class SetLocale
{
    public const SUPPORTED = ['id', 'en'];

    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie(self::COOKIE);

        app()->setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : config('oz.locale'));

        return $next($request);
    }
}
