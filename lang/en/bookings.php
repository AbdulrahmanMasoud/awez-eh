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
    'notifications' => [
        'requested' => ['title' => 'New booking request', 'body' => 'There is a new booking request for ":subject". Answer it.'],
        'confirmed' => ['title' => 'Booking confirmed', 'body' => 'Your booking for ":subject" is confirmed.'],
        'declined' => ['title' => 'Booking declined', 'body' => 'Your booking for ":subject" was declined.'],
        'unanswered' => ['title' => 'Nobody answered the booking', 'body' => 'The booking for ":subject" was closed because nobody answered it in time.'],
        'on_the_way' => ['title' => 'The craftsman is on the way', 'body' => '":subject" is on the way to you.'],
        'started' => ['title' => 'Work started', 'body' => 'Work started on the booking for ":subject".'],
        'completed' => ['title' => 'Booking completed', 'body' => 'The booking for ":subject" is completed.'],
        'cancelled_by_resident' => ['title' => 'Booking cancelled', 'body' => 'The resident cancelled the booking for ":subject".'],
        'cancelled_by_counterpart' => ['title' => 'Booking cancelled', 'body' => 'The booking for ":subject" was cancelled.'],
        'no_show' => ['title' => 'Missed appointment', 'body' => 'It was recorded that you did not come to the appointment for ":subject".'],
        'rescheduled' => ['title' => 'Booking time changed', 'body' => 'The time of the booking for ":subject" changed. See the new time.'],
    ],
];
