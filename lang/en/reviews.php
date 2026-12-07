<?php

declare(strict_types=1);

return [
    'attributes' => ['rating' => 'rating', 'comment' => 'comment', 'reply' => 'reply'],
    'notifications' => [
        'received' => ['title' => 'New review', 'body' => 'A resident rated your work :rating out of 5.'],
        'answered' => ['title' => 'An answer to your review', 'body' => '":name" answered your review.'],
    ],
];
