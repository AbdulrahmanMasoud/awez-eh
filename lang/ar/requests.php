<?php

declare(strict_types=1);

return [
    'areas' => [
        'real_estate' => 'عقارات', 'services' => 'صنايعية وخدمات', 'places' => 'مطاعم ومحلات', 'marketplace' => 'مستعمل', 'other' => 'حاجة تانية',
    ],
    'statuses' => ['open' => 'مفتوح', 'closed' => 'مقفول', 'expired' => 'مدته خلصت'],
    'match_reasons' => [
        'provider' => 'صنايعي من نفس الحرفة ونطاق شغله واصل للطلب',
        'place' => 'صاحب مكان من نفس القسم في نفس المنطقة أو قريب منها',
        'property' => 'صاحب عقار معروض في نفس المنطقة أو قريب منها',
    ],

    // The reasons an admin gives for closing a request, beside free text.
    'close_reasons' => [
        'abuse' => 'الطلب فيه إساءة أو كلام مش مناسب.',
        'spam' => 'الطلب متكرر أو إعلان.',
        'not_a_request' => 'ده مش طلب. لو عندك حاجة تعرضها ضيفها في قسمها.',
        'contact_details' => 'الطلب فيه بيانات تواصل. التواصل بيكون من الردود.',
        'other' => 'سبب تاني',
    ],

    'validation' => [
        'no_phone' => 'متكتبش رقم موبايل هنا. اللي هيرد عليك هتقدر تكلمه من ملفه أو من الشات.',
        'no_link' => 'متكتبش لينك أو إيميل هنا. التواصل بيكون من الملف أو من الشات.',
    ],

    'notifications' => [
        'matched' => ['title' => 'طلب جديد يناسبك'],
        'replied' => ['title' => 'حد رد على طلبك'],
        'closed_by_admin' => ['title' => 'طلبك اتقفل', 'body' => 'الإدارة قفلت طلبك. شوف السبب.'],
    ],

    'attributes' => [
        'area' => 'نوع الطلب', 'trade_id' => 'الحرفة', 'place_category_id' => 'القسم', 'body' => 'نص الطلب', 'budget' => 'الميزانية',
        'district_id' => 'المنطقة', 'lat' => 'خط العرض', 'lng' => 'خط الطول', 'photos' => 'الصور', 'photos.*' => 'الصورة',
        'offered_price' => 'السعر المعروض', 'q' => 'البحث',
    ],
];
