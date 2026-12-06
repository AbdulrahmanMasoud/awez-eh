<?php

declare(strict_types=1);

return [
    'categories' => [
        'furniture' => 'أثاث', 'appliances' => 'أجهزة منزلية', 'electronics' => 'إلكترونيات', 'mobiles' => 'موبايلات',
        'vehicles' => 'عربيات وموتوسيكلات', 'clothes' => 'ملابس', 'kids' => 'مستلزمات أطفال', 'books' => 'كتب', 'other' => 'حاجات تانية',
    ],
    'conditions' => ['new' => 'جديد', 'like_new' => 'زي الجديد', 'good' => 'حالة كويسة', 'fair' => 'مستعمل وفيه عيوب'],

    // What a moderator gives beside the common reasons (moderation.rejection_reasons).
    'rejection_reasons' => [
        'prohibited_item' => 'الحاجة دي ممنوع بيعها هنا. الممنوع: :items.',
        'not_second_hand' => 'ده مش حاجة مستعملة: القسم ده لحاجات السكان المستعملة، مش لبضاعة محل.',
        'service_not_item' => 'ده خدمة مش حاجة تتباع. الخدمات مكانها قسم الصنايعية والخدمات.',
    ],

    'notifications' => [
        'approve' => ['title' => 'إعلانك اتنشر', 'body' => 'إعلان «:title» بقى ظاهر للناس.'],
        'reject' => ['title' => 'إعلانك محتاج تعديل', 'body' => 'إعلان «:title» ما اتنشرش. شوف السبب، عدّل وابعته تاني.'],
        'take_down' => ['title' => 'إعلانك اتشال', 'body' => 'إعلان «:title» مبقاش ظاهر للناس. شوف السبب، عدّل وابعته تاني.'],
    ],

    'attributes' => [
        'category' => 'القسم', 'category.*' => 'القسم', 'title' => 'العنوان', 'description' => 'الوصف', 'price' => 'السعر',
        'negotiable' => 'قابل للتفاوض', 'condition' => 'الحالة', 'district_id' => 'المنطقة', 'lat' => 'خط العرض', 'lng' => 'خط الطول',
        'radius_m' => 'نطاق البحث', 'photos' => 'الصور', 'photos.*' => 'الصورة', 'submit' => 'إرسال للمراجعة',
        'price_min' => 'أقل سعر', 'price_max' => 'أعلى سعر', 'sort' => 'الترتيب',
    ],
];
