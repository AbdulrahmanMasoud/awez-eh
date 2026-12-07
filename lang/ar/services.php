<?php

declare(strict_types=1);

return [
    'units' => ['visit' => 'الزيارة', 'hour' => 'الساعة', 'job' => 'المقطوعية', 'square_meter' => 'المتر المربع'],

    'verification' => [
        'unverified' => 'مش موثّق',
        'pending' => 'طلب توثيق مستني',
        'verified' => 'موثّق',
        'rejected' => 'طلب التوثيق اترفض',
    ],

    // The common reasons a moderator gives for refusing a verification, beside free text.
    'verification_rejection_reasons' => [
        'unclear_photo' => 'صورة البطاقة مش واضحة.',
        'name_mismatch' => 'الاسم في البطاقة مش مطابق لاسم الملف.',
        'expired_id' => 'البطاقة منتهية.',
        'other' => 'سبب تاني',
    ],

    'notifications' => [
        'approve' => ['title' => 'ملفك اتنشر', 'body' => 'ملفك «:title» بقى ظاهر للناس.'],
        'reject' => ['title' => 'ملفك محتاج تعديل', 'body' => 'ملفك «:title» ما اتنشرش. شوف السبب، عدّل وابعته تاني.'],
        'take_down' => ['title' => 'ملفك اتشال', 'body' => 'ملفك «:title» مبقاش ظاهر للناس. شوف السبب، عدّل وابعته تاني.'],
    ],

    'verification_notifications' => [
        'verified' => ['title' => 'ملفك اتوثّق', 'body' => 'علامة التوثيق بقت ظاهرة على ملفك.'],
        'rejected' => ['title' => 'طلب التوثيق اترفض', 'body' => 'شوف السبب وابعت الطلب تاني بصور أوضح.'],
    ],

    'availability_notifications' => [
        'ended' => ['title' => 'وضع «متاح دلوقتي» اتقفل', 'body' => 'عدّى :hours ساعة من غير تجديد. افتحه تاني لو لسه متاح.|عدّت :hours ساعات من غير تجديد. افتحه تاني لو لسه متاح.'],
    ],

    'validation' => [
        'image_required' => 'ابعت صورة :attribute.',
        'price_range' => 'السعر الأعلى لازم يكون أكبر من أو يساوي السعر الأقل.',
    ],

    'attributes' => [
        'available' => 'متاح دلوقتي', 'display_name' => 'الاسم', 'bio' => 'النبذة', 'trade_ids' => 'الحرف', 'trade_ids.*' => 'الحرفة',
        'primary_trade_id' => 'الحرفة الأساسية', 'prices' => 'قائمة الأسعار', 'prices.*.label' => 'اسم الخدمة',
        'prices.*.price_from' => 'السعر', 'prices.*.price_to' => 'السعر الأعلى', 'prices.*.unit' => 'وحدة السعر',
        'district_id' => 'المنطقة', 'lat' => 'خط العرض', 'lng' => 'خط الطول', 'service_radius_km' => 'نطاق الشغل',
        'years_experience' => 'سنين الخبرة', 'avatar' => 'الصورة الشخصية', 'work_photos' => 'صور الشغل',
        'work_photos.*' => 'الصورة', 'submit' => 'إرسال للمراجعة', 'trade_id' => 'الحرف', 'trade_id.*' => 'الحرفة',
        'verified' => 'موثّق', 'sort' => 'الترتيب', 'id_front' => 'وش البطاقة', 'id_back' => 'ضهر البطاقة',
        'holding_id' => 'وإنت ماسك البطاقة',
    ],
    'badges' => [
        'verified' => 'موثّق',
        'quick_reply' => 'بيرد بسرعة',
        'many_jobs' => 'شغلانات كتير',
        'top_rated' => 'تقييم عالي',
    ],
];
