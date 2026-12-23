<?php

namespace HataShop\Http\Controllers;

use Hata\Inbox\MaskedIp;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Shop;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What to offer while the buyer types a city or a branch. Never an error the buyer has to see: with no options the field
 * takes what is typed.
 */
class DeliveryController
{
    private const int PER_MINUTE = 60;

    public function __invoke(Request $request, RateLimiter $limiter, string $method, string $field): JsonResponse
    {
        $delivery = array_find(Shop::deliveryMethods()->enabled(), fn (DeliveryMethod $enabled): bool => $enabled->key === $method);

        abort_if(! Shop::sells() || $delivery === null || ! $delivery->suggests($field), 404);

        $visitor = 'hata-shop-delivery:'.hash_hmac('sha256', MaskedIp::visitor($request->ip()), (string) config('app.key'));

        if (rescue(fn (): bool => $limiter->hit($visitor, 60) > self::PER_MINUTE, false)) {
            return response()->json(['options' => []], 429);
        }

        $query = $request->query('q');
        $refs = $request->query('refs');

        return response()->json(['options' => $delivery->suggest(
            $field,
            is_string($query) && mb_check_encoding($query, 'UTF-8') ? trim($query) : '',
            array_filter(is_array($refs) ? $refs : [], is_string(...)),
            app()->getLocale(),
        )]);
    }
}
