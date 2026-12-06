<?php

declare(strict_types=1);

return [
    'categories' => [
        'furniture' => 'Furniture', 'appliances' => 'Home appliances', 'electronics' => 'Electronics', 'mobiles' => 'Mobiles',
        'vehicles' => 'Cars and motorbikes', 'clothes' => 'Clothes', 'kids' => 'Kids', 'books' => 'Books', 'other' => 'Other',
    ],
    'conditions' => ['new' => 'New', 'like_new' => 'Like new', 'good' => 'Good', 'fair' => 'Used, with flaws'],

    // What a moderator gives beside the common reasons (moderation.rejection_reasons).
    'rejection_reasons' => [
        'prohibited_item' => 'This may not be sold here. Not allowed: :items.',
        'not_second_hand' => 'This is not a second-hand item: this section is for residents\' used things, not a shop\'s stock.',
        'service_not_item' => 'This is a service, not an item for sale. Services belong under craftsmen and services.',
    ],

    'notifications' => [
        'approve' => ['title' => 'Your listing is live', 'body' => 'Your item “:title” is now public.'],
        'reject' => ['title' => 'Your listing needs changes', 'body' => 'Your item “:title” was not published. See why, edit it and send it again.'],
        'take_down' => ['title' => 'Your listing was taken down', 'body' => 'Your item “:title” is no longer public. See why, edit it and send it again.'],
    ],

    'attributes' => [
        'category' => 'category', 'category.*' => 'category', 'title' => 'title', 'description' => 'description', 'price' => 'price',
        'negotiable' => 'negotiable', 'condition' => 'condition', 'district_id' => 'district', 'lat' => 'latitude', 'lng' => 'longitude',
        'radius_m' => 'radius', 'photos' => 'photos', 'photos.*' => 'photo', 'submit' => 'send to review',
        'price_min' => 'lowest price', 'price_max' => 'highest price', 'sort' => 'sort',
    ],
];
