<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Parity port of legacy app/Http/Middleware/CheckLangMiddleware.php lines 12-52.
 */
class CheckLangMiddleware
{
    /**
     * Resolve the request locale from the `lang` header.
     *
     * - `lang: ar|en`  -> that locale.
     * - header missing -> `en` (historical default, preserved for existing clients).
     * - unsupported value -> application default (`config('app.locale')`, currently `ar`).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lang = $request->header('lang', 'en');
        $lang = is_string($lang) ? strtolower(trim($lang)) : '';

        $languages = (array) config('app.supported_locales', ['en', 'ar']);

        if ($lang !== '' && in_array($lang, $languages, true)) {
            $locale = $lang;
        } else {
            $locale = (string) config('app.locale');
        }

        App::setLocale($locale);
        try {
            Carbon::setLocale($locale);
        } catch (\Throwable) {
            // Carbon locale data missing: API text stays translated anyway.
        }

        return $next($request);
    }
}
