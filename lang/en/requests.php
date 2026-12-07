<?php

declare(strict_types=1);

return [
    'areas' => [
        'real_estate' => 'Real estate', 'services' => 'Craftsmen and services', 'places' => 'Restaurants and shops', 'marketplace' => 'Second-hand', 'other' => 'Something else',
    ],
    'statuses' => ['open' => 'Open', 'closed' => 'Closed', 'expired' => 'Expired'],
    'match_reasons' => [
        'provider' => 'A craftsman of the trade whose service radius reaches the request',
        'place' => 'The owner of a place of the category, in the district or near it',
        'property' => 'The owner of a listed property, in the district or near it',
    ],

    // The reasons an admin gives for closing a request, beside free text.
    'close_reasons' => [
        'abuse' => 'The request is abusive or not appropriate.',
        'spam' => 'The request is repeated or an advert.',
        'not_a_request' => 'This is not a request. To offer something, add it in its own section.',
        'contact_details' => 'The request carries contact details. Contact goes through replies.',
        'other' => 'Another reason',
    ],

    'validation' => [
        'no_phone' => 'Do not write a phone number here. You can reach whoever replies through their profile or the chat.',
        'no_link' => 'Do not write a link or an email here. Contact happens through the profile or the chat.',
    ],

    'notifications' => [
        'matched' => ['title' => 'A new request for you'],
        'replied' => ['title' => 'Someone replied to your request'],
        'closed_by_admin' => ['title' => 'Your request was closed', 'body' => 'The team closed your request. See why.'],
    ],

    'attributes' => [
        'area' => 'kind of request', 'trade_id' => 'trade', 'place_category_id' => 'category', 'body' => 'request text', 'budget' => 'budget',
        'district_id' => 'district', 'lat' => 'latitude', 'lng' => 'longitude', 'photos' => 'photos', 'photos.*' => 'photo',
        'offered_price' => 'offered price', 'q' => 'search',
    ],
];
