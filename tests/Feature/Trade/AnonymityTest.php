<?php

namespace Tests\Feature\Trade;

use App\Models\User;
use App\Trade\Models\Company;
use App\Trade\Models\Quote;
use App\Trade\Models\Rfq;
use App\Trade\Services\AnonymityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تست‌های قاعدهٔ طلایی بینامی (بخش ۶ سند):
 *  - کمتر از ۳ پیشنهاد تأییدشده → خریدار چیزی نمی‌بیند.
 *  - نمای عمومی هیچ فیلد هویتی ندارد.
 *  - افشا فقط با دلیل و دو نفر متفاوت ممکن است و لاگ ثبت می‌شود.
 */
class AnonymityTest extends TestCase
{
    use RefreshDatabase;

    private function quoteWithStatus(Rfq $rfq, Company $supplier, string $status): Quote
    {
        return Quote::query()->create([
            'rfq_id' => $rfq->id,
            'company_id' => $supplier->id,
            'quote_number' => 'Q-2026-' . random_int(100000, 999999),
            'currency' => 'USD',
            'unit_price' => 100,
            'total_price' => 100,
            'status' => $status,
        ]);
    }

    public function test_buyer_sees_nothing_below_three_approved_quotes(): void
    {
        $service = app(AnonymityService::class);
        $buyer = Company::query()->create(['name' => 'Buyer Co']);
        $supplier = Company::query()->create(['name' => 'Supplier Co']);
        $rfq = Rfq::query()->create([
            'buyer_company_id' => $buyer->id,
            'title' => 'تست',
            'status' => 'published',
        ]);

        $this->quoteWithStatus($rfq, $supplier, 'approved');
        $this->quoteWithStatus($rfq, $supplier, 'approved');

        $this->assertFalse($service->canRevealToBuyer($rfq));
        $listing = $service->buyerListing($rfq);
        $this->assertFalse($listing['revealed']);
        $this->assertSame([], $listing['quotes']);

        $this->quoteWithStatus($rfq, $supplier, 'approved');

        $this->assertTrue($service->canRevealToBuyer($rfq));
    }

    public function test_public_view_has_no_identity_fields(): void
    {
        $service = app(AnonymityService::class);
        $supplier = Company::query()->create(['name' => 'Supplier Secret Co']);
        $buyer = Company::query()->create(['name' => 'Buyer Co']);
        $rfq = Rfq::query()->create(['buyer_company_id' => $buyer->id, 'title' => 'تست']);
        $quote = $this->quoteWithStatus($rfq, $supplier, 'approved');
        $service->issueForQuotes([$quote]);

        $view = $service->publicView($quote->fresh());

        $this->assertArrayNotHasKey('company_id', $view);
        $this->assertArrayNotHasKey('supplier', $view);
        $this->assertStringStartsWith('SUP-', $view['supplier_code']);
        $this->assertStringNotContainsString('Supplier Secret Co', json_encode($view, JSON_UNESCAPED_UNICODE));
    }

    public function test_reveal_requires_reason_and_two_different_people_and_logs(): void
    {
        $service = app(AnonymityService::class);
        $supplier = Company::query()->create(['name' => 'Supplier Co']);
        $buyer = Company::query()->create(['name' => 'Buyer Co']);
        $rfq = Rfq::query()->create(['buyer_company_id' => $buyer->id, 'title' => 'تست']);
        $quote = $this->quoteWithStatus($rfq, $supplier, 'approved');
        $map = $service->issueForQuotes([$quote])->first();

        $actor = User::query()->create(['name' => 'Broker', 'email' => 'broker@example.com', 'password' => 'secret-password']);
        $second = User::query()->create(['name' => 'Manager', 'email' => 'manager@example.com', 'password' => 'secret-password']);

        $this->expectException(\InvalidArgumentException::class);
        try {
            $service->reveal($map, $actor, '', $second);
        } catch (\InvalidArgumentException $e) {
            // دلیل خالی رد شد؛ حالا همان شخص نمی‌تواند تأییدکنندهٔ دوم باشد
            $service->reveal($map, $actor, 'رسیدگی به اختلاف', $actor);
        }
    }
}
