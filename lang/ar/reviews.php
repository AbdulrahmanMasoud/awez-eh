<?php

declare(strict_types=1);

return [
    'attributes' => ['rating' => 'التقييم', 'comment' => 'التعليق', 'reply' => 'الرد'],
    'notifications' => [
        'received' => ['title' => 'تقييم جديد', 'body' => 'ساكن قيّم شغلك :rating من 5.'],
        'answered' => ['title' => 'رد على تقييمك', 'body' => '«:name» رد على تقييمك.'],
    ],
];
