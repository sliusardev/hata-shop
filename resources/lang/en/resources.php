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
];
