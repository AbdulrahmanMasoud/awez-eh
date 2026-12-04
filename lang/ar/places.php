<?php

declare(strict_types=1);

return [
    'weekdays' => ['الأحد', 'الاتنين', 'التلات', 'الأربع', 'الخميس', 'الجمعة', 'السبت'],

    // A place's next change, as the app shows it beside "open" or "closed".
    'opening' => [
        'always' => 'مفتوح 24 ساعة',
        'closed' => 'مقفول',
        'closes_at' => 'يقفل :time',
        'closes_on' => 'يقفل :day :time',
        'opens_at' => 'يفتح :time',
        'opens_tomorrow_at' => 'يفتح بكرة :time',
        'opens_on' => 'يفتح :day :time',
        'am' => 'ص',
        'pm' => 'م',
    ],

    'claim_statuses' => [
        'pending' => 'مستني المراجعة',
        'approved' => 'اتقبل',
        'rejected' => 'اترفض',
    ],

    // The common reasons a moderator gives for refusing a claim, beside free text.
    'claim_rejection_reasons' => [
        'unclear_proof' => 'صورة الإثبات مش واضحة.',
        'proof_of_another_place' => 'الإثبات مش للمكان ده.',
        'not_the_owner' => 'الإثبات ما بيوضحش إنك صاحب المكان.',
        'other' => 'سبب تاني',
        'claimed_by_another' => 'المكان اتسجّل باسم صاحبه بعد مراجعة طلب تاني.',
    ],

    'notifications' => [
        'approve' => ['title' => 'مكانك اتنشر', 'body' => '«:title» بقى ظاهر للناس.'],
        'reject' => ['title' => 'مكانك محتاج تعديل', 'body' => '«:title» ما اتنشرش. شوف السبب، عدّل وابعته تاني.'],
        'take_down' => ['title' => 'مكانك اتشال', 'body' => '«:title» مبقاش ظاهر للناس. شوف السبب، عدّل وابعته تاني.'],
    ],

    'claim_notifications' => [
        'approved' => ['title' => 'المكان بقى باسمك', 'body' => 'طلب ملكية «:title» اتقبل. تقدر تعدّل المواعيد وتضيف أصناف وعروض.'],
        'rejected' => ['title' => 'طلب الملكية اترفض', 'body' => 'طلب ملكية «:title» اترفض. شوف السبب وابعت طلب تاني بإثبات أوضح.'],
    ],

    'validation' => [
        'phone' => 'اكتب رقم تليفون مصري صحيح، موبايل أو أرضي.',
        'whatsapp' => 'اكتب رقم موبايل مصري صحيح للواتساب.',
        'proof_required' => 'ابعت صورة إثبات واحدة على الأقل.',
    ],

    'attributes' => [
        'name' => 'الاسم', 'description' => 'الوصف', 'category_id' => 'التصنيف', 'district_id' => 'المنطقة',
        'address_note' => 'العنوان', 'lat' => 'خط العرض', 'lng' => 'خط الطول', 'radius_m' => 'المسافة',
        'phone' => 'التليفون', 'whatsapp' => 'الواتساب', 'delivers' => 'التوصيل', 'logo' => 'اللوجو',
        'cover' => 'صورة الغلاف', 'photos' => 'الصور', 'photos.*' => 'الصورة', 'submit' => 'إرسال للمراجعة',
        'hours' => 'المواعيد', 'hours.*.weekday' => 'اليوم', 'hours.*.opens_at' => 'وقت الفتح',
        'hours.*.closes_at' => 'وقت القفل', 'open_now' => 'مفتوح دلوقتي', 'has_offers' => 'فيه عروض',
        'sort' => 'الترتيب', 'section' => 'القسم', 'price' => 'السعر', 'is_available' => 'متاح', 'photo' => 'الصورة',
        'items' => 'الأصناف', 'items.*' => 'الصنف', 'title' => 'عنوان العرض', 'starts_at' => 'بداية العرض',
        'ends_at' => 'نهاية العرض', 'note' => 'الملاحظة', 'proof' => 'صور الإثبات', 'proof.*' => 'صورة الإثبات',
    ],
];
