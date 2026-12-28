<?php

return [
    'shop-categories' => [
        'label' => 'Category',
        'plural' => 'Categories',
        'fields' => [
            'title' => 'Title',
            // the relation: the form's select and the list's column
            'parent' => 'Parent category',
            'description' => 'Description',
            'image_id' => 'Picture',
        ],
    ],
    'shop-products' => [
        'label' => 'Product',
        'plural' => 'Products',
        'tabs' => [
            'main' => 'Main',
            'variants' => 'Variants',
            'sections' => 'Sections',
            'photos' => 'Photos',
        ],
        'fields' => [
            'title' => 'Title',
            'category' => 'Category',
            'summary' => 'Short description',
            'body' => 'Description',
            'variants' => 'Variants and prices',
            'sections' => [
                'label' => 'Sections of the page',
                'fields' => [
                    'title' => 'Section title',
                    'text' => 'Text',
                ],
            ],
            'gallery' => 'Photos',
            'image_id' => 'Main picture',
            'is_featured' => 'Featured',
            'weight_g' => 'Weight of a pack, g',
        ],
        'rows' => [
            'variants' => [
                'units' => 'Packs in a box',
                'label' => 'Or a name',
                'sku' => 'SKU',
                'price' => 'Price',
                'old_price' => 'Old price',
                'is_active' => 'On sale',
            ],
        ],
        'columns' => [
            'price' => 'Price',
        ],
        'hints' => [
            'variants' => 'The first variant on sale is the one the page opens with. The old price is shown crossed out.',
        ],
    ],
    'shop-orders' => [
        'label' => 'Order',
        'plural' => 'Orders',
        'fields' => [
            'number' => 'Number',
            'goods' => 'Goods',
            'status' => 'Status',
            'created_at' => 'Date',
            'name' => 'Buyer',
            'phone' => 'Phone',
            'total' => 'Total',
            'delivery_method' => 'Delivery',
            'source' => 'Source',
        ],
    ],
];
