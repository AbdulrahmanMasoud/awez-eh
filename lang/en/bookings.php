<?php

declare(strict_types=1);

return [
    'attributes' => [
        'scheduled_at' => 'time', 'note' => 'note', 'address_note' => 'address', 'lat' => 'latitude', 'lng' => 'longitude',
        'estimated_price' => 'expected price', 'request_reply_id' => 'reply to the request', 'reason' => 'reason', 'status' => 'status',
    ],
    'statuses' => [
        'requested' => 'Waiting for an answer',
        'confirmed' => 'Confirmed',
        'declined' => 'Declined',
        'on_the_way' => 'On the way',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'cancelled_by_resident' => 'Cancelled by the resident',
        'cancelled_by_counterpart' => 'Cancelled by the other side',
        'no_show' => 'The resident did not come',
    ],
    'kinds' => [
        'property_viewing' => 'Property viewing',
        'service_visit' => 'Visit of a craftsman',
    ],
    'actors' => [
        'resident' => 'The resident',
        'counterpart' => 'The advertiser',
        'platform' => 'The platform',
        'system' => 'The system',
    ],
    'lead_channels' => [
        'chat' => 'Chat',
        'viewing' => 'Viewing',
    ],
    'event_kinds' => [
        'status' => 'Status changed',
        'rescheduled' => 'New time',
    ],
];
