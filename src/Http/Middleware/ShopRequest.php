<?php

namespace HataShop\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request of the shop's script that changes something comes from a page of this site and as JSON, which a form on another
 * site cannot send.
 */
class ShopRequest
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && (! $request->isJson() || ! self::isOwn($request))) {
            return response()->json(['error' => 'origin'], 403);
        }

        return $next($request);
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
