<?php

use HataShop\Resources\CategoryResource;
use HataShop\Resources\CharacteristicResource;
use HataShop\Resources\OrderResource;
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
    | Lists of goods
    |--------------------------------------------------------------------------
    |
    | What Shop > Settings > Catalogue is written over. `filters` is a list of
    | rows (`filter`, `on`, `look`, `open`, `title_<language>`); null is every
    | filter there is. `sorts` are the orders a buyer may choose, `sort` the one a
    | list opens with: `default` (the shop's own), `cheap`, `dear`, `name`, `new`.
    | `unsold` shows goods that are not sold now.
    |
    */

    'catalogue' => [
        'filters' => null,
        'filter_counts' => true,
        'sorts' => ['default', 'cheap', 'dear', 'name', 'new'],
        'sort' => 'default',
        'per_page' => 24,
        'unsold' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Address of the search
    |--------------------------------------------------------------------------
    |
    | Per content language: /search?q=<words>. A language left out has no search.
    |
    */

    'search_bases' => [
        'en' => 'search',
        'uk' => 'poshuk',
        'ru' => 'poisk',
    ],

    /*
    |--------------------------------------------------------------------------
    | Address of the cart
    |--------------------------------------------------------------------------
    |
    | Per content language: /cart, /cart/checkout and, once an order is placed,
    | /cart/<token>. Nothing can be ordered in a language left out.
    |
    */

    'cart_bases' => [
        'en' => 'cart',
        'uk' => 'koshyk',
        'ru' => 'korzina',
    ],

    'checkout_segments' => [
        'en' => 'checkout',
        'uk' => 'oformlennia',
        'ru' => 'oformlenie',
    ],

    /*
    |--------------------------------------------------------------------------
    | Address of the buyer's account
    |--------------------------------------------------------------------------
    |
    | Per content language: /account, /account/<order number> and
    | /account/details. A language left out has no account. The feature
    | "Customer accounts" switches it on.
    |
    */

    'account_bases' => [
        'en' => 'account',
        'uk' => 'kabinet',
        'ru' => 'kabinet',
    ],

    'account_segments' => [
        'en' => 'details',
        'uk' => 'moi-dani',
        'ru' => 'moi-dannye',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ceiling of orders
    |--------------------------------------------------------------------------
    |
    | New orders the whole site takes in a minute, whoever sends them, so a script
    | with many addresses cannot fill the list and the channels; 0 is no ceiling.
    | One visitor may place five in ten minutes.
    |
    */

    'max_orders_per_minute' => 30,

    /*
    |--------------------------------------------------------------------------
    | Check for robots at checkout
    |--------------------------------------------------------------------------
    |
    | An order passes Hata's check for robots (`BotCheck`), once it is set up on
    | "Site security". Switched in the shop's settings, "Orders". A theme's own
    | order forms must draw the widget.
    |
    */

    'bot_check' => false,

    /*
    |--------------------------------------------------------------------------
    | What a buyer agrees to
    |--------------------------------------------------------------------------
    |
    | The pages of the terms and of the privacy policy, per content language, named
    | under the order button; `tick` asks for a ticked box too. Set in the shop's
    | settings, "Orders".
    |
    */

    'terms' => ['terms' => null, 'privacy' => null, 'tick' => false],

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
    | Payment
    |--------------------------------------------------------------------------
    |
    | The payment methods a buyer is offered, in this order: `on-delivery`,
    | `card`, `bank`. With one the choice is not shown; with none an order has no
    | payment method. The shop's settings in the admin are written over this, as
    | over the delivery methods above and the key below.
    |
    */

    'payment' => [],

    // the words of a method by language; a language left out has the shop's own
    'payment_instructions' => [],

    /*
    |--------------------------------------------------------------------------
    | Phones
    |--------------------------------------------------------------------------
    |
    | The phones a buyer may call, one a line, where the site does not give them
    | in code with `Shop::phonesUsing()`.
    |
    */

    'phones' => null,

    /*
    |--------------------------------------------------------------------------
    | Settings of the methods
    |--------------------------------------------------------------------------
    |
    | What a delivery or payment method asks for on the shop's settings page, by
    | its key; what is saved there is written over this. Nova Poshta offers its
    | cities and branches without a key too.
    |
    */

    'delivery_options' => [
        'nova-poshta' => ['key' => env('NOVA_POSHTA_KEY')],
    ],

    'payment_options' => [],

    /*
    |--------------------------------------------------------------------------
    | Letters
    |--------------------------------------------------------------------------
    |
    | Where a buyer's answer to the shop's letter goes; null is the site's own
    | sender.
    |
    */

    'reply_to' => null,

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
        'characteristics' => CharacteristicResource::class,
        'orders' => OrderResource::class,
    ],

];
