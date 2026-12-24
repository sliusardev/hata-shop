<?php

return [
    'menu' => 'Shop',
    'settings' => [
        'title' => 'Shop',
        'delivery' => 'Delivery',
        'delivery_methods' => 'Delivery methods',
        'nova_poshta_key' => 'Nova Poshta API key',
        'nova_poshta_key_help' => 'Left empty, the stored key stays. Cities and branches are offered without one too.',
        'payment' => 'Payment',
        'payment_methods' => 'Payment methods',
        'payment_methods_help' => 'With one, the buyer has nothing to choose. With none, payment is agreed on the phone.',
        'instructions' => ':method: words for the buyer',
        'instructions_help' => 'Shown at checkout, after the order and in the letter. Left empty, the standard words stay.',
        'contacts' => 'Contacts',
        'phones' => 'Shop phones',
        'phones_help' => 'One a line. A buyer sees them in the order form and in the letter.',
    ],
];
