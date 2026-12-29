<?php

namespace Tests\Feature\Trade;

use App\Models\User;
use App\Trade\Models\Deal;
use App\Trade\Services\EscrowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * امانی (بخش ۵.۱۰): کلید یکتا، آزادسازی دومرحله‌ای با تأیید دوم، جلوگیری از دوبار آزادسازی.
 */
class EscrowTest extends TestCase
{
    use RefreshDatabase;

    public function test_fund_is_idempotent_by_key(): void
    {
        $service = app(EscrowService::class);
        $actor = User::query()->create(['name' => 'Finance', 'email' => 'fin@example.com', 'password' => 'secret-password']);
        $deal = Deal::query()->create(['title' => 'معاملهٔ تست', 'currency' => 'IRT']);
        $escrow = $service->open($deal, 1_000_000, 'IRT');

        $first = $service->fund($escrow, 1_000_000, 'fund-key-1', $actor, 'REF-1');
        $second = $service->fund($escrow, 1_000_000, 'fund-key-1', $actor, 'REF-1');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1_000_000, (int) $escrow->fresh()->held_amount);
    }

    public function test_release_requires_second_approver_and_is_not_repeatable(): void
    {
        $service = app(EscrowService::class);
        $actor = User::query()->create(['name' => 'Finance', 'email' => 'fin2@example.com', 'password' => 'secret-password']);
        $second = User::query()->create(['name' => 'Manager', 'email' => 'mgr2@example.com', 'password' => 'secret-password']);
        $deal = Deal::query()->create(['title' => 'معاملهٔ تست ۲', 'currency' => 'IRT']);
        $escrow = $service->open($deal, 1_000_000, 'IRT');
        $service->fund($escrow, 1_000_000, 'fund-key-2', $actor);

        $milestone = $escrow->milestones()->first();
        $this->assertNotNull($milestone);

        // بدون تأیید دوم نباید آزاد شود
        try {
            $service->releaseMilestone($milestone, $actor, null, $milestone->trigger_event);
            $this->fail('آزادسازی بدون تأیید دوم باید رد می‌شد.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('تأیید دوم', $e->getMessage());
        }

        $txn = $service->releaseMilestone($milestone, $actor, $second, $milestone->trigger_event);
        $this->assertSame('debit', $txn->direction);

        // دوبار آزادسازی همان مرحله ممنوع است
        $this->expectException(\InvalidArgumentException::class);
        $service->releaseMilestone($milestone->fresh(), $actor, $second, $milestone->trigger_event);
    }
}
