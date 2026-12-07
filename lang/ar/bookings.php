<?php

declare(strict_types=1);

return [
    'attributes' => [
        'scheduled_at' => 'الميعاد', 'note' => 'الملاحظة', 'address_note' => 'العنوان', 'lat' => 'خط العرض', 'lng' => 'خط الطول',
        'estimated_price' => 'السعر المتوقع', 'request_reply_id' => 'الرد على الطلب', 'reason' => 'السبب', 'status' => 'الحالة',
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
];
