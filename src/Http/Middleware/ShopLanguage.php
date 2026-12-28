<?php

namespace HataShop\Http\Middleware;

use Closure;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request of the shop's own endpoints is in the language its address names, and its answer is nobody else's.
 */
class ShopLanguage
{
    public function __construct(private readonly ContentLocales $locales) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->route()?->parameter('locale');

        abort_unless(is_string($code) && $this->locales->isActive($code), 404);

        $request->route()->forgetParameter('locale');
        $this->locales->setCurrent($code);
        app()->setLocale($code);
        app('translator')->setFallback($this->locales->interfaceDefault());

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
