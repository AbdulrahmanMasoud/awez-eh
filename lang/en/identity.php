<?php

declare(strict_types=1);

return [
    'deleted_account_name' => 'Deleted account',
    'default_name' => 'Awez Eh user',
    // Phone confirmation on WhatsApp (step 4.3b): the message the app pre-fills, and our replies.
    'whatsapp' => [
        'message' => 'Awez Eh confirmation code: :code',
        'sign_in_message' => 'Awez Eh sign-in code: :code',
        'replies' => [
            'confirmed' => 'Your number is confirmed ✅ Go back to the Awez Eh app.',
            'code_unknown' => 'This code is wrong or has expired. Ask for a new one in the app and send it again.',
            'sender_mismatch' => 'This code was asked for another number. Send it from the number you typed in the app, or start again.',
            'phone_taken' => 'This number is confirmed on another Awez Eh account.',
            'too_many_attempts' => 'Too many attempts. Wait an hour, then ask for a new code in the app.',
            'unsupported_number' => 'Confirmation works for Egyptian mobile numbers only.',
            'other' => 'Welcome to Awez Eh 👋 This number only confirms mobile numbers. Everything else is in the app.',
        ],
    ],
];
