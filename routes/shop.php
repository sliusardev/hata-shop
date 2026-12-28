<?php

use HataShop\Http\Controllers\AccountController;
use HataShop\Http\Controllers\BuyerController;
use HataShop\Http\Controllers\DeliveryController;
use HataShop\Http\Controllers\OrderController;
use HataShop\Http\Controllers\QuoteController;
use HataShop\Http\Middleware\KnowsBuyer;
use HataShop\Http\Middleware\ShopLanguage;
use HataShop\Http\Middleware\ShopRequest;
use Illuminate\Support\Facades\Route;

/*
| What the shop's script asks. Without the "web" middleware: no session, no cookies, no CSRF token; `ShopRequest` holds
| to this site's own pages instead.
*/
Route::prefix('_shop/{locale}')->middleware([ShopLanguage::class, ShopRequest::class])->name('hata-shop.')->group(function () {
    Route::post('quote', QuoteController::class)->name('quote');
    // these two know who is signed in
    Route::post('orders', OrderController::class)->middleware(KnowsBuyer::class)->name('orders');
    Route::get('buyer', BuyerController::class)->middleware(KnowsBuyer::class)->name('buyer');
    Route::get('delivery/{method}/{field}', DeliveryController::class)->where(['method' => '[a-z0-9.-]+', 'field' => '[a-z_]+'])->name('delivery');
});

/*
| The forms of the buyer's account: plain POSTs with the session and a CSRF token. Their limit has a name: one without is
| shared with the link that confirms the email.
*/
Route::prefix('_shop/{locale}/account')->middleware(['web', 'auth', 'verified', ShopLanguage::class, 'throttle:10,1,shop-account'])->controller(AccountController::class)->name('hata-shop.account.')->group(function () {
    foreach (['details', 'email', 'password', 'confirm', 'delete'] as $form) {
        Route::post($form, $form)->name($form);
    }
});
