<?php

use HataShop\Resources\CategoryResource;
use HataShop\Resources\ProductResource;

return [

    /*
    |--------------------------------------------------------------------------
    | Currency
    |--------------------------------------------------------------------------
    |
    | The one currency of every price, an ISO 4217 code.
    |
    */

    'currency' => 'UAH',

    /*
    |--------------------------------------------------------------------------
    | Address of the catalogue
    |--------------------------------------------------------------------------
    |
    | The first part of every address of the catalogue, per content language:
    | /catalog, /catalog/<category>, /catalog/<category>/<product>. A language
    | left out has no catalogue.
    |
    */

    'catalog_bases' => [
        'en' => 'catalog',
        'uk' => 'kataloh',
        'ru' => 'katalog',
    ],

    /*
    |--------------------------------------------------------------------------
    | Delivery
    |--------------------------------------------------------------------------
    |
    | The delivery methods a buyer is offered, in this order, by their keys. With
    | one the choice is not shown; with none an order has no delivery.
    |
    */

    'delivery' => ['nova-poshta', 'ukrposhta'],

    /*
    |--------------------------------------------------------------------------
    | Resources
    |--------------------------------------------------------------------------
    |
    | What the panel shows and the public site draws. A site that changes one
    | extends the package's class and names its own here.
    |
    */

    'resources' => [
        'categories' => CategoryResource::class,
        'products' => ProductResource::class,
    ],

];
