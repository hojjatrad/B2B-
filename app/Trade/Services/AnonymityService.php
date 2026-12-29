<?php

namespace App\Trade\Services;

use App\Models\User;
use App\Trade\Models\AnonymityAccessLog;
use App\Trade\Models\AnonymityMap;
use App\Trade\Models\Company;
use App\Trade\Models\Quote;
use App\Trade\Models\Rfq;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * سرویس بینامی (بخش ۶ سند) — قلب امنیتی محصول.
 *
 * قواعد:
 *  - خریدار هرگز company_id/نام/تماس تأمین‌کننده را نمی‌بیند؛ فقط کد عمومی (SUP-XXXX).
 *  - شمارهٔ پیشنهاد و کد عمومی تصادفی و مستقل از ترتیب ثبت‌اند (جلوگیری از همبستگی).
 *  - ترتیب نمایش به‌صورت تصادفی (shuffle) تعیین می‌شود.
 *  - نتیجهٔ استعلام تا وقتی حداقل N پیشنهاد تأییدشده نباشد به خریدار نشان داده نمی‌شود.
 *  - هر دسترسی به نقشهٔ هویت با دلیل ثبت می‌شود و افشا دو‌نفره است.
 */
class AnonymityService
{
    public function minQuotes(): int
    {
        return (int) config('trade.min_quotes_to_show', 3);
    }

    /** شمارهٔ عمومی پیشنهاد: تصادفی، مستقل از ترتیب ثبت. */
    public function generateQuoteNumber(): string
    {
        do {
            $number = 'Q-' . now()->format('Y') . '-' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        } while (Quote::query()->where('quote_number', $number)->exists());

        return $number;
    }

    /** کد عمومی تأمین‌کننده در یک استعلام (SUP-8F31). */
    public function generatePublicCode(): string
    {
        do {
            $code = 'SUP-' . strtoupper(Str::random(4));
        } while (AnonymityMap::query()->where('public_code', $code)->exists());

        return $code;
    }

    /**
     * صدور نقشهٔ هویت برای مجموعه پیشنهادهای یک استعلام.
     * ترتیب نمایش تصادفی است تا از روی ترتیب، هویت حدس زده نشود.
     */
    public function issueForQuotes(iterable $quotes): Collection
    {
        $quotes = collect($quotes);
        $orders = $quotes->keys()->shuffle()->values();

        return DB::transaction(function () use ($quotes, $orders) {
            $maps = new Collection();
            foreach ($quotes as $i => $quote) {
                $maps->push(AnonymityMap::query()->firstOrCreate(
                    ['quote_id' => $quote->id, 'company_id' => $quote->company_id],
                    [
                        'public_code' => $this->generatePublicCode(),
                        'display_order' => $orders[$i],
                        'created_at' => now(),
                    ]
                ));
            }

            return $maps;
        });
    }

    /** آیا نتیجهٔ استعلام را می‌توان به خریدار نشان داد؟ (قاعدهٔ حداقل سه پیشنهاد) */
    public function canRevealToBuyer(Rfq $rfq): bool
    {
        $count = Quote::query()
            ->where('rfq_id', $rfq->id)
            ->whereIn('status', ['approved', 'sent', 'won'])
            ->count();

        return $count >= $this->minQuotes();
    }

    /**
     * نمای عمومی یک پیشنهاد برای خریدار — بدون هیچ فیلد هویتی.
     * فایل‌ها فقط نام عمومی («مدرک همراه ۱») می‌گیرند، هرگز نام اصلی فایل تأمین‌کننده.
     */
    public function publicView(Quote $quote): array
    {
        $map = $quote->anonymity;

        return [
            'quote_number' => $quote->quote_number,
            'supplier_code' => $map?->public_code ?? 'SUP-XXXX',
            'display_order' => $map?->display_order ?? 0,
            'currency' => $quote->currency,
            'unit_price' => $quote->unit_price,
            'total_price' => $quote->total_price,
            'incoterm' => $quote->incoterm,
            'lead_time_days' => $quote->lead_time_days,
            'valid_until' => $quote->valid_until,
            'payment_terms' => $quote->payment_terms,
            'items' => $quote->items->map(fn ($item) => [
                'title' => $item->rfqItem?->title,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'note' => $item->note,
            ])->all(),
        ];
    }

    /** نمای مرتب‌شدهٔ همهٔ پیشنهادها برای خریدار (با قاعدهٔ حداقل سه پیشنهاد). */
    public function buyerListing(Rfq $rfq): array
    {
        if (! $this->canRevealToBuyer($rfq)) {
            return [
                'revealed' => false,
                'message' => 'پیشنهادها پس از دریافت حداقل ' . $this->minQuotes() . ' پیشنهاد قابل مقایسه نمایش داده می‌شوند.',
                'quotes' => [],
            ];
        }

        $quotes = Quote::query()
            ->where('rfq_id', $rfq->id)
            ->whereIn('status', ['approved', 'sent', 'won'])
            ->with(['anonymity', 'items.rfqItem'])
            ->get()
            ->sortBy(fn (Quote $q) => $q->anonymity?->display_order ?? PHP_INT_MAX)
            ->values();

        return [
            'revealed' => true,
            'quotes' => $quotes->map(fn (Quote $q) => $this->publicView($q))->all(),
        ];
    }

    /**
     * افشای هویت واقعی — فقط با دلیل، فقط دو‌نفره، و همیشه با لاگ غیرقابل‌حذف.
     */
    public function reveal(AnonymityMap $map, User $actor, string $reason, User $secondApprover, ?string $ip = null): Company
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('افشای هویت بدون دلیل مجاز نیست.');
        }
        if ($secondApprover->id === $actor->id) {
            throw new InvalidArgumentException('افشای هویت باید با تأیید دو شخص متفاوت انجام شود.');
        }

        AnonymityAccessLog::query()->create([
            'map_id' => $map->id,
            'user_id' => $actor->id,
            'action' => 'reveal',
            'reason' => $reason,
            'ip' => $ip,
            'user_agent' => request()?->userAgent(),
            'created_at' => now(),
        ]);

        AnonymityAccessLog::query()->create([
            'map_id' => $map->id,
            'user_id' => $secondApprover->id,
            'action' => 'reveal_approved_by',
            'reason' => $reason,
            'ip' => $ip,
            'created_at' => now(),
        ]);

        return $map->company;
    }

    /** ثبت هر مشاهدهٔ نقشهٔ هویت (حتی بدون افشا) — برای حسابرسی. */
    public function logAccess(AnonymityMap $map, User $actor, string $action = 'view', ?string $reason = null): void
    {
        AnonymityAccessLog::query()->create([
            'map_id' => $map->id,
            'user_id' => $actor->id,
            'action' => $action,
            'reason' => $reason,
            'ip' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * فیلتر تماس مستقیم در متن پیام/سند: ایمیل، تلفن (با ارقام فارسی و فاصله‌گذاری)،
     * آدرس سایت و آیدی شبکه‌های اجتماعی. خروجی: متن پاک‌شده + پرچم تخلف احتمالی.
     */
    public function sanitizeText(string $text): array
    {
        $normalized = $this->normalizeDigits($text);
        $flagged = false;

        $patterns = [
            '/[\w.+-]+@[\w-]+\.[\w.]+/',                                   // ایمیل
            '/(https?:\/\/|www\.)[^\s]+/',                                  // لینک
            '/(\+?\d[\d\s\-()]{7,}\d)/',                                    // تلفن با فاصله/خط تیره
            '/@[\w]{4,}/',                                                  // آیدی شبکه اجتماعی
            '/\b(telegram|whatsapp|wa\.me|t\.me)\b/i',                      // نام پیام‌رسان‌ها
        ];

        $clean = $normalized;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $clean)) {
                $flagged = true;
            }
            $clean = preg_replace($pattern, '[حذف شد]', $clean);
        }

        return ['clean' => $clean, 'flagged' => $flagged];
    }

    private function normalizeDigits(string $text): string
    {
        $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

        return str_replace([...$fa, ...$ar], range(0, 9), $text);
    }
}
