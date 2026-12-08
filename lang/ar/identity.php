<?php

declare(strict_types=1);

return [
    // Stored as the name of a deleted account, in the default locale (DECISIONS 72).
    'deleted_account_name' => 'حساب محذوف',
    // A new account whose provider gave no name.
    'default_name' => 'مستخدم عاوز إيه',
    // Phone confirmation on WhatsApp (step 4.3b): the message the app pre-fills, and our replies.
    'whatsapp' => [
        'message' => 'كود تأكيد عاوز إيه: :code',
        'sign_in_message' => 'كود دخول عاوز إيه: :code',
        'replies' => [
            'confirmed' => 'تم تأكيد رقمك ✅ ارجع لتطبيق «عاوز إيه».',
            'code_unknown' => 'الكود ده مش صحيح أو انتهت صلاحيته. اطلب كود جديد من التطبيق وابعته تاني.',
            'sender_mismatch' => 'الكود ده مطلوب لرقم تاني. ابعته من الرقم اللي كتبته في التطبيق، أو ابدأ التأكيد من جديد.',
            'phone_taken' => 'الرقم ده مؤكَّد على حساب تاني في «عاوز إيه».',
            'too_many_attempts' => 'محاولات كتير. استنى ساعة وبعدين اطلب كود جديد من التطبيق.',
            'unsupported_number' => 'التأكيد متاح لأرقام الموبايل المصرية بس.',
            'other' => 'أهلًا بيك في «عاوز إيه» 👋 الرقم ده لتأكيد أرقام الموبايل بس. كل اللي محتاجه هتلاقيه في التطبيق.',
        ],
    ],
];
