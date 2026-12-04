<?php

declare(strict_types=1);

return [
    'weekdays' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],

    // A place's next change, as the app shows it beside "open" or "closed".
    'opening' => [
        'always' => 'Open 24 hours',
        'closed' => 'Closed',
        'closes_at' => 'Closes :time',
        'closes_on' => 'Closes :day :time',
        'opens_at' => 'Opens :time',
        'opens_tomorrow_at' => 'Opens tomorrow :time',
        'opens_on' => 'Opens :day :time',
        'am' => 'AM',
        'pm' => 'PM',
    ],

    'claim_statuses' => [
        'pending' => 'Waiting for review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    // The common reasons a moderator gives for refusing a claim, beside free text.
    'claim_rejection_reasons' => [
        'unclear_proof' => 'The proof photo is not clear.',
        'proof_of_another_place' => 'The proof is not of this place.',
        'not_the_owner' => 'The proof does not show that you own the place.',
        'other' => 'Another reason',
        'claimed_by_another' => 'The place was given to its owner after another claim was reviewed.',
    ],

    'notifications' => [
        'approve' => ['title' => 'Your place is published', 'body' => '":title" is now visible to everyone.'],
        'reject' => ['title' => 'Your place needs changes', 'body' => '":title" was not published. See the reason, edit it and send it again.'],
        'take_down' => ['title' => 'Your place was taken down', 'body' => '":title" is no longer visible. See the reason, edit it and send it again.'],
    ],

    'claim_notifications' => [
        'approved' => ['title' => 'The place is yours', 'body' => 'Your claim of ":title" was approved. You can edit its hours and add items and offers.'],
        'rejected' => ['title' => 'Your claim was rejected', 'body' => 'Your claim of ":title" was rejected. See the reason and claim again with clearer proof.'],
    ],

    'validation' => [
        'phone' => 'Enter a valid Egyptian phone number, mobile or landline.',
        'whatsapp' => 'Enter a valid Egyptian mobile number for WhatsApp.',
        'proof_required' => 'Send at least one photo of proof.',
    ],

    'attributes' => [
        'name' => 'name', 'description' => 'description', 'category_id' => 'category', 'district_id' => 'district',
        'address_note' => 'address', 'lat' => 'latitude', 'lng' => 'longitude', 'radius_m' => 'radius',
        'phone' => 'phone', 'whatsapp' => 'WhatsApp', 'delivers' => 'delivery', 'logo' => 'logo',
        'cover' => 'cover', 'photos' => 'photos', 'photos.*' => 'photo', 'submit' => 'submit',
        'hours' => 'hours', 'hours.*.weekday' => 'weekday', 'hours.*.opens_at' => 'opening time',
        'hours.*.closes_at' => 'closing time', 'open_now' => 'open now', 'has_offers' => 'has offers',
        'sort' => 'sort', 'section' => 'section', 'price' => 'price', 'is_available' => 'available', 'photo' => 'photo',
        'items' => 'items', 'items.*' => 'item', 'title' => 'offer title', 'starts_at' => 'offer start',
        'ends_at' => 'offer end', 'note' => 'note', 'proof' => 'proof photos', 'proof.*' => 'proof photo',
    ],
];
