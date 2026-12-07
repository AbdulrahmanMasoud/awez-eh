<?php

declare(strict_types=1);

return [
    'units' => ['visit' => 'per visit', 'hour' => 'per hour', 'job' => 'per job', 'square_meter' => 'per square metre'],

    'verification' => [
        'unverified' => 'Not verified',
        'pending' => 'Verification requested',
        'verified' => 'Verified',
        'rejected' => 'Verification refused',
    ],

    // The common reasons a moderator gives for refusing a verification, beside free text.
    'verification_rejection_reasons' => [
        'unclear_photo' => 'The photo of the ID is not clear.',
        'name_mismatch' => 'The name on the ID does not match the profile.',
        'expired_id' => 'The ID has expired.',
        'other' => 'Another reason',
    ],

    'notifications' => [
        'approve' => ['title' => 'Your profile is live', 'body' => 'Your profile ":title" is now visible to everyone.'],
        'reject' => ['title' => 'Your profile needs changes', 'body' => 'Your profile ":title" was not published. See why, change it and send it again.'],
        'take_down' => ['title' => 'Your profile was taken down', 'body' => 'Your profile ":title" is no longer visible. See why, change it and send it again.'],
    ],

    'verification_notifications' => [
        'verified' => ['title' => 'You are verified', 'body' => 'The verified badge now shows on your profile.'],
        'rejected' => ['title' => 'Your verification was refused', 'body' => 'See why, and send the request again with clearer photos.'],
    ],

    'availability_notifications' => [
        'ended' => ['title' => '"Available now" was turned off', 'body' => ':hours hour passed without renewing it. Turn it on again if you are still available.|:hours hours passed without renewing it. Turn it on again if you are still available.'],
    ],

    'validation' => [
        'image_required' => 'Send a photo of the :attribute.',
        'price_range' => 'The higher price must be at least the lower price.',
    ],

    'attributes' => [
        'available' => 'available now', 'display_name' => 'name', 'bio' => 'bio', 'trade_ids' => 'trades', 'trade_ids.*' => 'trade',
        'primary_trade_id' => 'primary trade', 'prices' => 'price list', 'prices.*.label' => 'service name',
        'prices.*.price_from' => 'price', 'prices.*.price_to' => 'higher price', 'prices.*.unit' => 'price unit',
        'district_id' => 'district', 'lat' => 'latitude', 'lng' => 'longitude', 'service_radius_km' => 'service radius',
        'years_experience' => 'years of experience', 'avatar' => 'picture', 'work_photos' => 'work photos',
        'work_photos.*' => 'photo', 'submit' => 'send to review', 'trade_id' => 'trades', 'trade_id.*' => 'trade',
        'verified' => 'verified', 'sort' => 'sort', 'id_front' => 'front of the ID', 'id_back' => 'back of the ID',
        'holding_id' => 'photo holding the ID',
    ],
    'badges' => [
        'verified' => 'Verified',
        'quick_reply' => 'Quick to answer',
        'many_jobs' => 'Many jobs done',
        'top_rated' => 'Top rated',
    ],
];
