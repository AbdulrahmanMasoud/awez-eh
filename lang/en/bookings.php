<?php

declare(strict_types=1);

return [
    'attributes' => [
        'scheduled_at' => 'time', 'note' => 'note', 'address_note' => 'address', 'lat' => 'latitude', 'lng' => 'longitude',
        'estimated_price' => 'expected price', 'request_reply_id' => 'reply to the request', 'reason' => 'reason', 'status' => 'status',
        'trade_id' => 'trade', 'photos' => 'photos', 'photos.*' => 'photo', 'eta_minutes' => 'time to arrive', 'price' => 'price',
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
        'urgent_unanswered' => ['title' => 'No craftsman is free right now', 'body' => 'Nobody could take your urgent request. Write it as a request and craftsmen will answer you.'],
        'rescheduled' => ['title' => 'Booking time changed', 'body' => 'The time of the booking for ":subject" changed. See the new time.'],
    ],

    // "A craftsman in 30 minutes" (step 3.3).
    'urgent' => [
        'answers' => ['offer' => 'Offer', 'decline' => 'Declined', 'timeout' => 'No answer'],
        'notifications' => [
            'asked' => ['title' => 'An urgent job near you', 'body' => 'A resident needs a :trade now. Answer within minutes.'],
            'offered' => ['title' => 'You have an offer', 'body' => 'A :trade made an offer on your urgent request. See it and choose.'],
            'accepted' => ['title' => 'The resident chose you', 'body' => 'Your offer on the urgent request was accepted. Go now.'],
            'taken' => ['title' => 'The job was taken', 'body' => 'The resident chose another craftsman for the urgent request.'],
            'withdrawn' => ['title' => 'The urgent request is closed', 'body' => 'The urgent request no longer needs anyone.'],
        ],
    ],
];
