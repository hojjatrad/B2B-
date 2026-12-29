<?php

namespace App\Trade\Services;

use App\Models\User;
use App\Trade\Models\Company;
use App\Trade\Models\Contract;
use App\Trade\Models\ContractSignature;
use App\Trade\Models\ContractVersion;
use App\Trade\Models\Deal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * قرارداد پشت‌به‌پشت (بخش ۵.۹ سند) — مدل «ب» خرید و فروش جدا.
 *
 * از پیشنهاد برنده دو قرارداد ساخته می‌شود:
 *  - تأمین: شرکت ← تأمین‌کننده (مبلغ خرید B)
 *  - فروش:  شرکت ← خریدار (مبلغ فروش S شامل حاشیه)
 * هرگز هیچ‌یک مبلغ/طرف دیگری را نمی‌بیند؛ بینامی ساختاری است.
 *
 * نسخهٔ امضاشده هرگز بازنویسی نمی‌شود؛ تغییر = نسخه/الحاقیهٔ جدید با هش جدا.
 */
class ContractService
{
    public function __construct(private readonly AnonymityService $anonymity)
    {
    }

    /** ساخت دو قرارداد پشت‌به‌پشت از یک معامله. اگر قبلاً ساخته شده‌اند همان‌ها برمی‌گردند. */
    public function buildBackToBack(Deal $deal): array
    {
        return DB::transaction(function () use ($deal) {
            $deal->loadMissing(['quote.rfq', 'parties']);

            $supplier = $deal->parties->firstWhere('role', 'supplier');
            $buyer = $deal->parties->firstWhere('role', 'buyer');
            if (! $supplier || ! $buyer) {
                throw new InvalidArgumentException('معامله باید طرف تأمین‌کننده و خریدار داشته باشد.');
            }

            $supply = Contract::query()->firstOrCreate(
                ['deal_id' => $deal->id, 'party_role' => 'supply'],
                [
                    'contract_number' => $this->number('SUP'),
                    'title' => 'قرارداد تأمین — ' . $deal->title,
                    'language' => 'fa',
                    'status' => 'draft',
                ]
            );

            $sale = Contract::query()->firstOrCreate(
                ['deal_id' => $deal->id, 'party_role' => 'sale'],
                [
                    'contract_number' => $this->number('SALE'),
                    'title' => 'قرارداد فروش — ' . $deal->title,
                    'language' => 'fa',
                    'status' => 'draft',
                ]
            );

            $this->ensureInitialVersion($supply, [
                'party_role' => 'supply',
                'amount' => (float) $deal->buy_price,
                'currency' => $deal->currency,
                'supplier_company_id' => $supplier->company_id,
                'incoterm' => $deal->quote?->incoterm,
            ]);

            $this->ensureInitialVersion($sale, [
                'party_role' => 'sale',
                'amount' => (float) $deal->sell_price,
                'currency' => $deal->currency,
                'buyer_company_id' => $buyer->company_id,
                'incoterm' => $deal->quote?->incoterm,
            ]);

            // لینک متقابل طرفین به قرارداد خودشان
            $supplier->update(['contract_id' => $supply->id]);
            $buyer->update(['contract_id' => $sale->id]);

            return ['supply' => $supply, 'sale' => $sale];
        });
    }

    /** نسخهٔ جدید قرارداد — نسخهٔ قبلی (به‌خصوص امضاشده) دست نمی‌خورد. */
    public function addVersion(Contract $contract, array $payload, ?User $createdBy = null): ContractVersion
    {
        if ($contract->status === 'signed') {
            throw new RuntimeException('قرارداد امضاشده بازنویسی نمی‌شود؛ برای تغییر، الحاقیه بسازید.');
        }

        $next = ((int) $contract->versions()->max('version')) + 1;

        return ContractVersion::query()->create([
            'contract_id' => $contract->id,
            'version' => $next,
            'payload' => $payload,
            'hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE)),
            'created_by' => $createdBy?->id,
            'created_at' => now(),
        ]);
    }

    /** امضای یک طرف با هش سند + مهر زمانی (OTP در MVP؛ گواهی دیجیتال در فاز ۳). */
    public function sign(Contract $contract, Company $signerCompany, ?User $signerUser = null, string $method = 'otp', ?string $ip = null): ContractSignature
    {
        if (! in_array($method, ['otp', 'certificate', 'manual'], true)) {
            throw new InvalidArgumentException('روش امضا نامعتبر است.');
        }

        $latest = $contract->versions()->orderByDesc('version')->first();
        if (! $latest) {
            throw new RuntimeException('قرارداد هنوز نسخه‌ای ندارد.');
        }

        $signature = ContractSignature::query()->create([
            'contract_id' => $contract->id,
            'signer_company_id' => $signerCompany->id,
            'signer_user_id' => $signerUser?->id,
            'method' => $method,
            'hash' => hash('sha256', $latest->hash . '|' . $signerCompany->id . '|' . now()->timestamp),
            'signed_at' => now(),
            'ip' => $ip,
        ]);

        // وقتی هر دو طرف امضا کردند، وضعیت signed می‌شود.
        $signerIds = $contract->signatures()->pluck('signer_company_id')->unique()->count();
        if ($signerIds >= 2 && $contract->status !== 'signed') {
            $contract->update(['status' => 'signed', 'signed_at' => now()]);
        } elseif ($contract->status === 'draft') {
            $contract->update(['status' => 'pending_signature']);
        }

        return $signature;
    }

    /**
     * کنترل مغایرت دو قرارداد: اگر در یکی مقدار/شرایط عوض شود و در دیگری نه، هشدار.
     * (مثلاً ۱۰۰ تن در تأمین و ۹۵ تن در فروش).
     */
    public function detectMismatch(Deal $deal): array
    {
        $warnings = [];
        $contracts = $deal->contracts()->get();

        $payloads = [];
        foreach ($contracts as $contract) {
            $payloads[$contract->party_role] = $contract->versions()->orderByDesc('version')->first()?->payload ?? [];
        }

        $supply = $payloads['supply'] ?? [];
        $sale = $payloads['sale'] ?? [];

        if (isset($supply['quantity'], $sale['quantity']) && (float) $supply['quantity'] !== (float) $sale['quantity']) {
            $warnings[] = 'مقدار دو قرارداد متفاوت است: تأمین ' . $supply['quantity'] . ' در برابر فروش ' . $sale['quantity'];
        }
        if (isset($supply['currency'], $sale['currency']) && $supply['currency'] !== $sale['currency']) {
            $warnings[] = 'ارز دو قرارداد متفاوت است — نرخ تبدیل در قرارداد ثبت شود.';
        }
        if ((float) ($sale['amount'] ?? 0) < (float) ($supply['amount'] ?? 0)) {
            $warnings[] = 'قیمت فروش از قیمت خرید کمتر است — معامله زیان‌ده می‌شود.';
        }

        return $warnings;
    }

    private function ensureInitialVersion(Contract $contract, array $payload): ContractVersion
    {
        $existing = $contract->versions()->orderByDesc('version')->first();
        if ($existing) {
            return $existing;
        }

        return $this->addVersion($contract, $payload);
    }

    private function number(string $prefix): string
    {
        do {
            $number = 'CTR-' . $prefix . '-' . now()->format('Y') . '-' . random_int(100000, 999999);
        } while (Contract::query()->where('contract_number', $number)->exists());

        return $number;
    }
}
