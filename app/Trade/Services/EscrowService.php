<?php

namespace App\Trade\Services;

use App\Models\User;
use App\Trade\Models\Deal;
use App\Trade\Models\Escrow;
use App\Trade\Models\EscrowMilestone;
use App\Trade\Models\EscrowTransaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * حساب امانی و آزادسازی مرحله‌ای (بخش ۵.۱۰ سند).
 *
 * قواعد:
 *  - پول فقط از همین سرویس جابه‌جا می‌شود؛ هیچ کنترلری موجودی را مستقیم تغییر نمی‌دهد.
 *  - مبلغ‌ها عدد صحیح در واحد پول پایه‌اند.
 *  - هر تراکنش کلید یکتا دارد (idempotency) — تلاش دوباره، تراکنش دوم نمی‌سازد.
 *  - آزادسازی مرحله فقط با رویداد مشخص معامله و (طبق config) تأیید دوم نفر.
 */
class EscrowService
{
    /** ساخت حساب امانی معامله + مراحل پیش‌فرض آزادسازی. */
    public function open(Deal $deal, int $amountMinor, string $currency): Escrow
    {
        return DB::transaction(function () use ($deal, $amountMinor, $currency) {
            $escrow = Escrow::query()->create([
                'deal_id' => $deal->id,
                'currency' => $currency,
                'amount' => $amountMinor,
                'held_amount' => 0,
                'released_amount' => 0,
                'status' => 'open',
            ]);

            $templates = config('trade.escrow.default_milestones', []);
            $allocated = 0;
            foreach ($templates as $index => $tpl) {
                $amount = $index === count($templates) - 1
                    ? $amountMinor - $allocated // آخرین مرحله گردترین را می‌گیرد تا جمع دقیق شود
                    : (int) round($amountMinor * ((float) $tpl['percent']) / 100);
                $allocated += $amount;

                EscrowMilestone::query()->create([
                    'escrow_id' => $escrow->id,
                    'name' => $tpl['name'],
                    'amount' => $amount,
                    'trigger_event' => $tpl['trigger_event'],
                    'status' => 'pending',
                ]);
            }

            return $escrow;
        });
    }

    /** واریز به امانی (دریافت از خریدار) — با کلید یکتا. */
    public function fund(Escrow $escrow, int $amountMinor, string $idempotencyKey, User $actor, ?string $reference = null): EscrowTransaction
    {
        if ($existing = EscrowTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($escrow, $amountMinor, $idempotencyKey, $actor, $reference) {
            $txn = EscrowTransaction::query()->create([
                'escrow_id' => $escrow->id,
                'direction' => 'credit',
                'amount' => $amountMinor,
                'idempotency_key' => $idempotencyKey,
                'reference' => $reference,
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            $escrow->increment('held_amount', $amountMinor);
            $escrow->update(['status' => 'funded']);

            return $txn;
        });
    }

    /**
     * آزادسازی یک مرحله پس از تحقق رویدادش (مثلاً ارائهٔ بارنامه).
     * کلید یکتا = escrow-{id}-milestone-{id} تا دوبار آزاد نشود.
     */
    public function releaseMilestone(EscrowMilestone $milestone, User $actor, ?User $secondApprover = null, ?string $triggerEvent = null): EscrowTransaction
    {
        $escrow = $milestone->escrow;

        if ($triggerEvent !== null && $triggerEvent !== $milestone->trigger_event) {
            throw new InvalidArgumentException('رویداد فعال‌ساز این مرحله هنوز رخ نداده است.');
        }
        if ($milestone->status === 'released') {
            throw new InvalidArgumentException('این مرحله قبلاً آزاد شده است.');
        }
        if (config('trade.escrow.dual_approval', true)) {
            if (! $secondApprover || $secondApprover->id === $actor->id) {
                throw new InvalidArgumentException('آزادسازی وجه نیازمند تأیید دوم نفر متفاوت است.');
            }
        }
        if ((int) $escrow->held_amount < (int) $milestone->amount) {
            throw new InvalidArgumentException('موجودی امانی برای این آزادسازی کافی نیست.');
        }

        $idempotencyKey = 'escrow-' . $escrow->id . '-milestone-' . $milestone->id;
        if ($existing = EscrowTransaction::query()->where('idempotency_key', $idempotencyKey)->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($escrow, $milestone, $actor, $idempotencyKey) {
            $txn = EscrowTransaction::query()->create([
                'escrow_id' => $escrow->id,
                'milestone_id' => $milestone->id,
                'direction' => 'debit',
                'amount' => (int) $milestone->amount,
                'idempotency_key' => $idempotencyKey,
                'reference' => 'milestone:' . $milestone->trigger_event,
                'actor_id' => $actor->id,
                'created_at' => now(),
            ]);

            $milestone->update([
                'status' => 'released',
                'released_by' => $actor->id,
                'released_at' => now(),
            ]);

            $escrow->decrement('held_amount', (int) $milestone->amount);
            $escrow->increment('released_amount', (int) $milestone->amount);
            $escrow->update([
                'status' => (int) $escrow->fresh()->held_amount === 0 ? 'released' : 'partially_released',
            ]);

            return $txn;
        });
    }
}
