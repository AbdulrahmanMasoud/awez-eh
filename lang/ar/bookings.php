<?php

declare(strict_types=1);

return [
    'attributes' => [
        'scheduled_at' => 'الميعاد', 'note' => 'الملاحظة', 'address_note' => 'العنوان', 'lat' => 'خط العرض', 'lng' => 'خط الطول',
        'estimated_price' => 'السعر المتوقع', 'request_reply_id' => 'الرد على الطلب', 'reason' => 'السبب', 'status' => 'الحالة',
        'trade_id' => 'الحرفة', 'photos' => 'الصور', 'photos.*' => 'الصورة', 'eta_minutes' => 'وقت الوصول', 'price' => 'السعر',
    ],
    'statuses' => [
        'requested' => 'مستني رد',
        'confirmed' => 'متأكد',
        'declined' => 'مرفوض',
        'on_the_way' => 'في الطريق',
        'in_progress' => 'شغال',
        'completed' => 'تم',
        'cancelled_by_resident' => 'الساكن لغاه',
        'cancelled_by_counterpart' => 'الطرف التاني لغاه',
        'no_show' => 'الساكن ماجاش',
    ],
    'kinds' => [
        'property_viewing' => 'معاينة عقار',
        'service_visit' => 'زيارة صنايعي',
    ],
    'actors' => [
        'resident' => 'الساكن',
        'counterpart' => 'صاحب الإعلان',
        'platform' => 'المنصة',
        'system' => 'النظام',
    ],
    'lead_channels' => [
        'chat' => 'محادثة',
        'viewing' => 'معاينة',
    ],
    'event_kinds' => [
        'status' => 'تغيير حالة',
        'rescheduled' => 'تغيير ميعاد',
    ],
    'notifications' => [
        'requested' => ['title' => 'طلب حجز جديد', 'body' => 'فيه طلب حجز جديد على «:subject». رد عليه.'],
        'confirmed' => ['title' => 'الحجز اتأكد', 'body' => 'حجزك على «:subject» اتأكد.'],
        'declined' => ['title' => 'الحجز اترفض', 'body' => 'حجزك على «:subject» اترفض.'],
        'unanswered' => ['title' => 'محدش رد على الحجز', 'body' => 'الحجز على «:subject» اتقفل عشان محدش رد عليه في وقته.'],
        'on_the_way' => ['title' => 'الصنايعي في الطريق', 'body' => '«:subject» في الطريق ليك.'],
        'started' => ['title' => 'الشغل بدأ', 'body' => 'الشغل بدأ في حجز «:subject».'],
        'completed' => ['title' => 'الحجز خلص', 'body' => 'حجز «:subject» خلص.'],
        'cancelled_by_resident' => ['title' => 'الحجز اتلغى', 'body' => 'الساكن لغى الحجز على «:subject».'],
        'cancelled_by_counterpart' => ['title' => 'الحجز اتلغى', 'body' => 'الحجز على «:subject» اتلغى.'],
        'no_show' => ['title' => 'ميعاد فات', 'body' => 'اتسجل إنك ماحضرتش ميعاد «:subject».'],
        'urgent_unanswered' => ['title' => 'مفيش صنايعي متاح دلوقتي', 'body' => 'محدش قدر ياخد طلبك المستعجل. اكتب طلبك في «عاوز إيه» والصنايعية هيردوا عليك.'],
        'rescheduled' => ['title' => 'ميعاد الحجز اتغير', 'body' => 'ميعاد الحجز على «:subject» اتغير. شوف الميعاد الجديد.'],
    ],

    // "A craftsman in 30 minutes" (step 3.3).
    'urgent' => [
        'answers' => ['offer' => 'عرض', 'decline' => 'رفض', 'timeout' => 'مردّش'],
        'notifications' => [
            'asked' => ['title' => 'طلب مستعجل قريب منك', 'body' => 'فيه ساكن محتاج :trade دلوقتي. رد خلال دقايق.'],
            'offered' => ['title' => 'جالك عرض', 'body' => 'فيه :trade بعت عرض على طلبك المستعجل. شوفه واختار.'],
            'accepted' => ['title' => 'الساكن اختارك', 'body' => 'عرضك على الطلب المستعجل اتقبل. اتحرك دلوقتي.'],
            'taken' => ['title' => 'الطلب اتاخد', 'body' => 'الساكن اختار صنايعي تاني للطلب المستعجل.'],
            'withdrawn' => ['title' => 'الطلب المستعجل اتقفل', 'body' => 'الطلب المستعجل مبقاش محتاج حد.'],
        ],
    ],
];
