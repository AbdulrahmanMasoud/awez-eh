<?php

declare(strict_types=1);

return [
    // The common reasons a moderator gives, in the reject form beside free text.
    'rejection_reasons' => [
        'unclear_photos' => 'الصور مش واضحة.',
        'missing_details' => 'البيانات ناقصة.',
        'wrong_price' => 'السعر مش منطقي.',
        'duplicate' => 'الإعلان متكرر.',
        'wrong_category' => 'القسم أو النوع غلط.',
        'contact_in_text' => 'فيه رقم تليفون أو وسيلة تواصل في الوصف.',
        'other' => 'سبب تاني',
    ],

    'report_reasons' => [
        'fake' => 'إعلان وهمي',
        'scam' => 'نصب',
        'spam' => 'تكرار أو إزعاج',
        'wrong_price' => 'السعر غلط',
        'offensive' => 'كلام مسيء',
        'other' => 'سبب تاني',
    ],

    'notifications' => [
        'report_reviewed' => [
            'title' => 'راجعنا بلاغك',
            'body' => 'شكرًا إنك بلّغت. فريقنا راجع البلاغ واتصرف حسب قواعد التطبيق.',
        ],
    ],
];
