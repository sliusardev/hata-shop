<?php

namespace HataShop\Http\Controllers;

use HataShop\Cart\CartItems;
use HataShop\Cart\InvalidCart;
use HataShop\Cart\Quote;
use HataShop\Cart\QuoteAnswer;
use HataShop\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the browser's cart costs now.
 */
class QuoteController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_if(! Shop::sells(), 404);

        try {
            $quote = Quote::of(CartItems::read($request->json('items')), app()->getLocale());
        } catch (InvalidCart) {
            return response()->json(['error' => 'invalid', 'errors' => ['items' => __('hata-shop::shop.errors.items')]], 422);
        }

        return response()->json(QuoteAnswer::of($quote));
    }
}
