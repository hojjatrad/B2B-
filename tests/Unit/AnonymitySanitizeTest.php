<?php

namespace Tests\Unit;

use App\Trade\Services\AnonymityService;
use Tests\TestCase;

/**
 * فیلتر تماس در پیام‌ها (بخش ۵.۸ سند): تلفن با ارقام فارسی و فاصله هم باید گرفته شود.
 */
class AnonymitySanitizeTest extends TestCase
{
    public function test_persian_digit_phone_is_flagged_and_removed(): void
    {
        $service = new AnonymityService();

        $result = $service->sanitizeText('برای هماهنگی با ۰۹۱۲ ۳۴۵ ۶۷۸۹ تماس بگیرید');

        $this->assertTrue($result['flagged']);
        $this->assertStringNotContainsString('0912', $result['clean']);
    }

    public function test_email_and_telegram_handle_are_flagged(): void
    {
        $service = new AnonymityService();

        $this->assertTrue($service->sanitizeText('ایمیل من seller@example.com است')['flagged']);
        $this->assertTrue($service->sanitizeText('در تلگرام با @sellerco در ارتباط باشیم')['flagged']);
    }

    public function test_normal_business_text_passes(): void
    {
        $service = new AnonymityService();

        $result = $service->sanitizeText('لطفاً زمان تحویل را برای محمولهٔ بعدی تأیید کنید.');

        $this->assertFalse($result['flagged']);
    }
}
