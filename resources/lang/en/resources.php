<?php

return [
    'shop-categories' => [
        'label' => 'Category',
        'plural' => 'Categories',
        'search' => 'Search and social',
        'fields' => [
            'title' => 'Title',
            // the relation: the form's select and the list's column
            'parent' => 'Parent category',
            'description' => 'Description',
            'image_id' => 'Picture',
            'seo_title' => 'Title for search',
            'seo_description' => 'Description for search',
        ],
    ],
    'shop-products' => [
        'label' => 'Product',
        'plural' => 'Products',
        'tabs' => [
            'main' => 'Main',
            'variants' => 'Variants',
            'characteristics' => 'Characteristics',
            'sections' => 'Sections',
            'photos' => 'Photos',
            'related' => 'Related',
            'search' => 'Search and social',
        ],
        'fields' => [
            'title' => 'Title',
            'category' => 'Category',
            'summary' => 'Short description',
            'body' => 'Description',
            'variants' => 'Variants and prices',
            'characteristics' => 'Characteristics',
            'sections' => [
                'label' => 'Sections of the page',
                'fields' => [
                    'title' => 'Section title',
                    'text' => 'Text',
                ],
            ],
            'gallery' => 'Photos',
            'image_id' => 'Main picture',
            'is_featured' => 'Best seller',
            'related' => 'Related goods',
            'weight_g' => 'Weight of a pack, g',
            'seo_title' => 'Title for search',
            'seo_description' => 'Description for search',
        ],
        'rows' => [
            'variants' => [
                'units' => 'Packs in a box',
                'label' => 'Or a name',
                'sku' => 'SKU',
                'price' => 'Price',
                'old_price' => 'Old price',
                'is_active' => 'On sale',
                'in_stock' => 'In stock',
                'characteristics' => 'Characteristics',
            ],
        ],
        'columns' => [
            'price' => 'Price',
        ],
        'hints' => [
            'related' => 'Shown under this product. With none ticked, the goods of its category are shown.',
            'variants' => 'The first variant on sale is the one the page opens with. The old price is shown crossed out.',
        ],
    ],
    'shop-characteristics' => [
        'label' => 'Characteristic',
        'plural' => 'Characteristics',
        'kinds' => [
            'choice' => 'A choice of values',
            'number' => 'A number',
            'flag' => 'Yes or no',
        ],
        'fields' => [
            'name' => 'Name',
            'kind' => 'What it is',
            'unit' => 'Unit',
            'options' => [
                'label' => 'Values',
                'fields' => [
                    'name' => 'Value',
                    'color' => 'Colour',
                ],
            ],
            'of_variant' => 'Differs by variant',
            'is_multiple' => 'Several values',
            'categories' => 'Categories',
            'is_filter' => 'A filter for buyers',
            'is_shown' => 'Show on the product\'s page',
            'code' => 'Name in the address',
        ],
        'hints' => [
            'kind' => 'It stays as it is once goods have it.',
            'unit' => 'Shown after the number: cm, kg, l.',
            'options' => 'Drag them into the order buyers see. A colour is needed only for swatches.',
            'of_variant' => 'As a size or a colour: each variant of a product has its own. It stays as it is once goods have it.',
            'is_multiple' => 'A product may have more than one of the values.',
            'categories' => 'With their subcategories. With none ticked, goods of every category have it.',
            'code' => 'Left empty, it is made from the name. It stays as it is once goods have it.',
        ],
        'confirm' => [
            'delete' => ':count product has this characteristic and will lose it.|:count products have this characteristic and will lose it.',
            'delete_unused' => 'No goods have this characteristic.',
            'values_heading' => 'Take the values off the goods?',
            'values' => ':count product has a value you removed and will lose it.|:count products have a value you removed and will lose it.',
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
