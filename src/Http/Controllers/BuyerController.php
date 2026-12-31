<?php

namespace HataShop\Http\Controllers;

use HataShop\Http\Middleware\KnowsBuyer;
use HataShop\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What fills in the order form of who is signed in (`KnowsBuyer::filledIn()`); nothing for a guest.
 */
class BuyerController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = KnowsBuyer::filledInUser($request);

        if ($user === null) {
            return response()->json((object) []);
        }

        $customer = Customer::of($user);
        $method = $customer->deliveryMethod();

        return response()->json([
            'name' => $user->name,
            'phone' => $customer->phone,
            'email' => $user->email,
            'delivery_method' => $method?->key,
            'delivery' => $method === null ? null : $customer->delivery,
        ]);
    }
}
