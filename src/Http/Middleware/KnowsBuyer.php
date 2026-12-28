<?php

namespace HataShop\Http\Middleware;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Http\Middleware\LookUpContent;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who is signed in, for the shop's requests outside the "web" group. The session is only read: its own answer is thrown
 * away, so no cookie goes out. Whatever fails here means a guest, since an order is never refused because of an account.
 */
class KnowsBuyer
{
    private const string ATTRIBUTE = 'hata-shop.buyer';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // a request without a cookie of either kind cannot be a signed-in user's
        if (Hata::features()->active('customer-accounts') && LookUpContent::mayBeSignedIn($request)) {
            $request->attributes->set(self::ATTRIBUTE, rescue(fn (): ?HataUser => $this->read($request)));
        }

        return $next($request);
    }

    /**
     * The buyer of a request that came through this middleware.
     */
    public static function user(Request $request): ?HataUser
    {
        $user = $request->attributes->get(self::ATTRIBUTE);

        return $user instanceof HataUser ? $user : null;
    }

    /**
     * The signed-in user when the shop treats them as a buyer: not who has yet to confirm the email, and not who sees the
     * orders in the admin, since a manager types in orders for buyers who phone.
     */
    public static function signedIn(): ?HataUser
    {
        $user = Hata::features()->active('customer-accounts') ? Auth::user() : null;

        return $user instanceof HataUser && $user->hasVerifiedEmail() && ! $user->can('shop-orders.view') ? $user : null;
    }

    private function read(Request $request): ?HataUser
    {
        $buyer = null;

        app(Pipeline::class)->send($request)
            ->through([EncryptCookies::class, StartSession::class, AuthenticateSession::class])
            ->then(function () use (&$buyer): Response {
                $buyer = self::signedIn();

                return new Response;
            });

        return $buyer;
    }
}
