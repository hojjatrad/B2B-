<?php

namespace Tests\Feature\Trade;

use App\Trade\Models\Category;
use App\Trade\Models\Company;
use App\Trade\Models\Rfq;
use App\Trade\Services\MatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تطبیق (بخش ۵.۵): فیلتر سخت + امتیاز با دلیل.
 */
class MatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_or_wrong_category_supplier_is_filtered_out(): void
    {
        $service = app(MatchingService::class);
        $buyer = Company::query()->create(['name' => 'Buyer']);
        $category = Category::query()->create([
            'name_fa' => 'فولاد', 'slug' => 'steel-test', 'is_active' => true,
        ]);
        $rfq = Rfq::query()->create([
            'buyer_company_id' => $buyer->id,
            'title' => 'ورق گالوانیزه',
            'category_id' => $category->id,
            'status' => 'published',
        ]);
        $rfq->items()->create(['title' => 'ورق', 'quantity' => 100, 'unit' => 'ton']);

        // تأمین‌کنندهٔ تأییدنشده با محصول درست‌دسته → نباید کاندید شود
        $unverified = Company::query()->create(['name' => 'Unverified', 'verification_status' => 'pending']);
        $unverified->products()->create([
            'category_id' => $category->id, 'title' => 'ورق گالوانیزه', 'status' => 'active',
        ]);

        // تأمین‌کنندهٔ احرازشده بدون محصول در این دسته → حذف
        Company::query()->create(['name' => 'WrongCat', 'verification_status' => 'verified']);

        // تأمین‌کنندهٔ احرازشدهٔ درست → کاندید با دلیل
        $good = Company::query()->create(['name' => 'Good', 'verification_status' => 'verified', 'trust_score' => 80]);
        $good->products()->create([
            'category_id' => $category->id, 'title' => 'ورق گالوانیزه', 'status' => 'active', 'lead_time_days' => 21,
        ]);

        $result = $service->run($rfq);

        $this->assertSame(1, $result['candidate_count']);
        $match = $result['matches']->first();
        $this->assertSame($good->id, $match->company_id);
        $this->assertTrue($result['single_source_risk']);
        $this->assertNotEmpty($match->reasons);
        $this->assertSame(
            collect(config('trade.matching.weights'))->sum(),
            (int) $match->reasons->sum('weight')
        );
    }
}
