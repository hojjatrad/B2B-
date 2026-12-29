<?php

/**
 * پیکربندی دامنهٔ تجارت (بازارگاه B2B صادرات‌محور).
 * وزن‌های تطبیق از پنل مدیریت قابل تنظیم‌اند؛ مقادیر زیر پیش‌فرض سند بخش ۵.۵ است.
 */
return [
    // ارز پایهٔ سیستم — همهٔ مبلغ‌های مالی عدد صحیح در این واحد ذخیره می‌شوند.
    'base_currency' => env('TRADE_BASE_CURRENCY', 'IRT'),

    // قاعدهٔ حداقل پیشنهاد (بخش ۶ سند): نتیجه تا رسیدن به این تعداد به خریدار نشان داده نمی‌شود.
    'min_quotes_to_show' => (int) env('TRADE_MIN_QUOTES', 3),

    // بینامی
    'anonymity' => [
        'enforce' => env('TRADE_ANONYMITY_ENFORCE', true),
        // افشای هویت همیشه دو‌نفره است (Four-eyes) و دلیل الزامی دارد.
        'dual_approval_for_reveal' => true,
    ],

    // وزن‌های امتیاز نرم تطبیق — مجموع ۱۰۰ (بخش ۵.۵ سند).
    'matching' => [
        'weights' => [
            'category_hs' => 25,       // تطابق دسته و کد HS
            'spec' => 20,              // تطابق مشخصات فنی و استاندارد
            'certificates' => 12,      // گواهینامه‌های مورد نیاز مقصد
            'performance' => 12,       // سابقهٔ عملکرد
            'capacity_leadtime' => 10, // ظرفیت آزاد و زمان تحویل
            'logistics' => 8,          // نزدیکی لجستیکی (بندر/مرز)
            'price_history' => 8,      // سطح قیمت تاریخی نسبت به میانهٔ دسته
            'profile_quality' => 5,    // کیفیت و کامل بودن پروفایل و مدارک
        ],
        // اگر برای یک دسته/مقصد کمتر از این تعداد کاندید واجد شرط باشد، هشدار «ریسک تک‌منبعی» صادر می‌شود.
        'min_candidates_warning' => 3,
    ],

    // حاشیهٔ پیش‌فرض مدل پشت‌به‌پشت (درصد) — سنجهٔ هدف سند: ۴ تا ۱۰٪.
    'default_margin_percent' => 7.0,

    // امانی: آزادسازی وجه نیازمند تأیید دوم است.
    'escrow' => [
        'dual_approval' => env('ESCROW_DUAL_APPROVAL', true),
        // مراحل آزادسازی پیش‌فرض: پیش‌پرداخت / آمادهٔ حمل / بارنامه / تحویل
        'default_milestones' => [
            ['name' => 'پیش‌پرداخت', 'trigger_event' => 'advance', 'percent' => 30],
            ['name' => 'آمادهٔ حمل', 'trigger_event' => 'ready', 'percent' => 40],
            ['name' => 'ارائهٔ بارنامه', 'trigger_event' => 'bl_issued', 'percent' => 20],
            ['name' => 'تأیید تحویل', 'trigger_event' => 'delivered', 'percent' => 10],
        ],
    ],

    // ارزهای مجاز قرارداد
    'currencies' => ['IRT', 'USD', 'EUR', 'AED', 'OMR', 'IQD'],
];
