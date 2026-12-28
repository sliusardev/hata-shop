<?php

use HataShop\Http\Controllers\BuyerController;
use HataShop\Http\Controllers\DeliveryController;
use HataShop\Http\Controllers\OrderController;
use HataShop\Http\Controllers\QuoteController;
use HataShop\Http\Middleware\KnowsBuyer;
use HataShop\Http\Middleware\ShopRequest;
use Illuminate\Support\Facades\Route;

/*
| What the shop's script asks. Without the "web" middleware: no session, no cookies, no CSRF token; `ShopRequest` holds
| to this site's own pages instead.
*/
Route::prefix('_shop/{locale}')->middleware(ShopRequest::class)->name('hata-shop.')->group(function () {
    Route::post('quote', QuoteController::class)->name('quote');
    // these two know who is signed in
    Route::post('orders', OrderController::class)->middleware(KnowsBuyer::class)->name('orders');
    Route::get('buyer', BuyerController::class)->middleware(KnowsBuyer::class)->name('buyer');
    Route::get('delivery/{method}/{field}', DeliveryController::class)->where(['method' => '[a-z0-9.-]+', 'field' => '[a-z_]+'])->name('delivery');
});
