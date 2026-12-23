<?php

namespace HataShop\Http\Middleware;

use Closure;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request of the shop's script: in the language its address names, and, when it changes something, from a page of this
 * site and as JSON, which a form on another site cannot send.
 */
class ShopRequest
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

        if (! $request->isMethodSafe() && (! $request->isJson() || ! self::isOwn($request))) {
            return response()->json(['error' => 'origin'], 403);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /**
     * Told by what a page's script cannot forge: `Sec-Fetch-Site`, else the host of `Origin`.
     */
    private static function isOwn(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');

        if ($site !== null) {
            return $site === 'same-origin';
        }

        $origin = parse_url((string) $request->headers->get('Origin'));

        return is_array($origin) && isset($origin['host'])
            && strtolower($origin['host'].(isset($origin['port']) ? ":{$origin['port']}" : '')) === strtolower($request->getHttpHost());
    }
}
