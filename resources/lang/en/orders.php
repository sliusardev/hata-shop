<?php

return [
    'sections' => ['goods' => 'Goods', 'buyer' => 'Buyer and delivery', 'summary' => 'Order', 'history' => 'History'],
    'summary' => ['placed' => 'Placed', 'source' => 'Source', 'language' => 'Language'],
    'source' => ['cart' => 'Cart', 'quick' => 'Buy now'],
    'history' => ['placed' => 'Placed', 'corrected' => 'Corrected by the buyer', 'goods' => 'Goods changed', 'erased' => 'Buyer\'s data erased'],
    'total' => 'Total',
    'call' => 'Call',
    'write' => 'Write',
    'payment' => 'Payment',
    'comment' => 'Comment',
    'bell' => ['title' => 'New order', 'body' => '№ :number, :total', 'open' => 'Open'],
    'messages' => ['team' => 'New order, for the team', 'customer' => 'Order received, for the buyer'],
    'placeholders' => ['number' => 'Order number', 'total' => 'Total', 'name' => 'Buyer\'s name', 'phone' => 'Phone', 'delivery' => 'Delivery', 'payment' => 'Payment method'],
    'status' => ['new' => 'New', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
    'tabs' => ['all' => 'All', 'new' => 'New', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped', 'completed' => 'Completed', 'cancelled' => 'Cancelled'],
    'export' => ['number' => 'Number', 'created_at' => 'Date', 'status' => 'Status', 'name' => 'Buyer', 'phone' => 'Phone', 'email' => 'Email', 'goods' => 'Goods', 'total' => 'Total', 'currency' => 'Currency', 'delivery' => 'Delivery', 'payment' => 'Payment', 'source' => 'Source', 'comment' => 'Comment', 'manager_note' => 'Manager\'s note'],
    'widgets' => ['waiting' => 'New orders', 'month_orders' => 'Orders this month', 'month_sum' => 'Sales this month', 'by_day' => 'Orders over 30 days', 'orders' => 'Orders', 'latest' => 'Latest orders'],
    'status_field' => 'Status',
    'note' => 'Manager\'s note',
    'actions' => ['change_goods' => 'Change goods', 'goods_saved' => 'The goods are saved', 'confirm' => 'Confirm', 'save' => 'Save', 'stale' => 'The order has been changed meanwhile', 'ship' => 'Mark as shipped', 'complete' => 'Mark as completed', 'change_status' => 'Change status', 'note' => 'Note', 'changed' => 'The status is changed', 'saved' => 'The note is saved', 'note_stale' => 'Someone else has changed the note meanwhile. Copy your text, close this and open it again.', 'erase' => 'Erase the buyer\'s data', 'erase_text' => 'The name, phone, email, delivery, comment, note and the log of messages are erased for good. The number, goods and sums stay. What was already sent to email or messengers stays there.', 'erased' => 'The buyer\'s data is erased'],
    'goods' => [
        'item' => 'Product',
        'qty' => 'Quantity',
        'errors' => [
            'empty' => 'Leave at least one product. To drop everything, cancel the order.',
            'many' => 'An order holds up to 50 lines.',
            'quantity' => 'A quantity is a whole number from 1 to 999.',
            'gone' => 'This product is not sold now.',
        ],
    ],
];
