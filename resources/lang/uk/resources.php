<?php

return [
    'shop-categories' => [
        'label' => 'Категорія',
        'plural' => 'Категорії',
        'fields' => [
            'title' => 'Назва',
            // the relation: the form's select and the list's column
            'parent' => 'Батьківська категорія',
            'description' => 'Опис',
            'image_id' => 'Зображення',
        ],
    ],
    'shop-products' => [
        'label' => 'Товар',
        'plural' => 'Товари',
        'tabs' => [
            'main' => 'Основне',
            'variants' => 'Варіанти',
            'sections' => 'Розділи',
            'photos' => 'Фото',
        ],
        'fields' => [
            'title' => 'Назва',
            'category' => 'Категорія',
            'summary' => 'Короткий опис',
            'body' => 'Опис',
            'variants' => 'Варіанти й ціни',
            'sections' => [
                'label' => 'Розділи сторінки',
                'fields' => [
                    'title' => 'Назва розділу',
                    'text' => 'Текст',
                ],
            ],
            'gallery' => 'Фото',
            'image_id' => 'Головне зображення',
            'is_featured' => 'Рекомендований',
            'weight_g' => 'Вага упаковки, г',
        ],
        'rows' => [
            'variants' => [
                'units' => 'Упаковок у ящику',
                'label' => 'Або назва',
                'sku' => 'Артикул',
                'price' => 'Ціна',
                'old_price' => 'Стара ціна',
                'is_active' => 'У продажу',
            ],
        ],
        'columns' => [
            'price' => 'Ціна',
        ],
        'hints' => [
            'variants' => 'Сторінка товару відкривається з першим варіантом у продажу. Стара ціна показується закресленою.',
        ],
    ],
    'shop-orders' => [
        'label' => 'Замовлення',
        'plural' => 'Замовлення',
        'fields' => [
            'number' => 'Номер',
            'goods' => 'Товари',
            'status' => 'Статус',
            'created_at' => 'Дата',
            'name' => 'Покупець',
            'phone' => 'Телефон',
            'total' => 'Сума',
            'delivery_method' => 'Доставка',
            'source' => 'Звідки',
        ],
    ],
];
