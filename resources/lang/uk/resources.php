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
];
