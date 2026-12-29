<?php

namespace App\Trade\Services;

use App\Models\User;
use App\Trade\Models\Blocklist;
use App\Trade\Models\Capacity;
use App\Trade\Models\Company;
use App\Trade\Models\Invitation;
use App\Trade\Models\Match;
use App\Trade\Models\MatchFeedback;
use App\Trade\Models\MatchReason;
use App\Trade\Models\Product;
use App\Trade\Models\Rfq;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * موتور تطبیق (بخش ۵.۵ سند) — همیشه قابل توضیح.
 *
 * لایهٔ ۱: فیلتر سخت (احراز، تحریم/بلاک‌لیست، ظرفیت، دسته).
 * لایهٔ ۲: امتیاز نرم با وزن‌های قابل تنظیم در config/trade.php + دلیل به‌ازای هر عامل.
 * لایهٔ ۳ (تطبیق معنایی/برداری) در فاز ۲ روی همین خروجی سوار می‌شود.
 */
class MatchingService
{
    public function weights(): array
    {
        return config('trade.matching.weights', []);
    }

    /**
     * اجرای تطبیق برای یک استعلام و ساخت رکوردهای Match + MatchReason.
     * returs: کاندیدهای مرتب‌شده (فقط hard_pass) + هشدار تک‌منبعی.
     */
    public function run(Rfq $rfq): array
    {
        $requiredQty = (float) ($rfq->items->sum(fn ($i) => (float) $i->quantity) ?: 0);
        $weights = $this->weights();

        $companies = Company::query()
            ->where('verification_status', 'verified')
            ->with(['products'])
            ->get();

        $blockedIds = Blocklist::query()
            ->whereIn('severity', ['conditional', 'banned'])
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->pluck('company_id')
            ->all();

        $matches = new Collection();

        DB::transaction(function () use ($rfq, $companies, $blockedIds, $requiredQty, $weights, &$matches) {
            // اجرای دوباره یعنی پاک‌کردن قبلی‌های وضعیت candidate (تاریخچه در feedback می‌ماند).
            Match::query()->where('rfq_id', $rfq->id)->where('status', 'candidate')->delete();

            foreach ($companies as $company) {
                [$hardPass, $hardReasons] = $this->hardFilter($rfq, $company, $blockedIds, $requiredQty);
                if (! $hardPass) {
                    continue;
                }

                [$score, $reasons] = $this->softScore($rfq, $company, $weights);

                $match = Match::query()->create([
                    'rfq_id' => $rfq->id,
                    'company_id' => $company->id,
                    'hard_pass' => true,
                    'score' => round($score, 2),
                    'status' => 'candidate',
                ]);

                foreach ($reasons as $reason) {
                    MatchReason::query()->create([
                        'match_id' => $match->id,
                        'factor' => $reason['factor'],
                        'weight' => $reason['weight'],
                        'points' => $reason['points'],
                        'note' => $reason['note'],
                    ]);
                }

                $matches->push($match);
            }

            // رتبه‌بندی نزولی بر اساس امتیاز
            $sorted = $matches->sortByDesc('score')->values();
            foreach ($sorted as $index => $match) {
                $match->update(['rank' => $index + 1]);
            }
            $matches = $sorted;
        });

        return [
            'matches' => $matches,
            'single_source_risk' => $matches->count() < (int) config('trade.matching.min_candidates_warning', 3),
            'candidate_count' => $matches->count(),
        ];
    }

    /** لایهٔ ۱ — فیلتر سخت. خروجی: [عبور؟, دلایل رد] */
    private function hardFilter(Rfq $rfq, Company $company, array $blockedIds, float $requiredQty): array
    {
        $reasons = [];

        if (in_array($company->id, $blockedIds, true)) {
            $reasons[] = 'در فهرست محدودیت/مسدودی (blocklist)';
        }

        $categoryProduct = $company->products->where('category_id', $rfq->category_id)->first();
        if (! $categoryProduct) {
            $reasons[] = 'محصولی در دستهٔ استعلام ندارد';
        }

        $capacity = Capacity::query()
            ->where('company_id', $company->id)
            ->where('category_id', $rfq->category_id)
            ->first();

        if ($capacity && $requiredQty > 0) {
            $free = (float) $capacity->capacity_monthly - (float) $capacity->used_monthly;
            if ($free < $requiredQty) {
                $reasons[] = 'ظرفیت آزاد کافی نیست (' . $free . ' از ' . $requiredQty . ')';
            }
        }

        return [$reasons === [], $reasons];
    }

    /** لایهٔ ۲ — امتیاز نرم با دلیل. خروجی: [امتیاز کل, دلایل] */
    private function softScore(Rfq $rfq, Company $company, array $weights): array
    {
        $factors = [
            'category_hs' => ['weight' => $weights['category_hs'] ?? 25, 'ratio' => 0.0, 'note' => ''],
            'spec' => ['weight' => $weights['spec'] ?? 20, 'ratio' => 0.0, 'note' => ''],
            'certificates' => ['weight' => $weights['certificates'] ?? 12, 'ratio' => 0.0, 'note' => ''],
            'performance' => ['weight' => $weights['performance'] ?? 12, 'ratio' => 0.0, 'note' => ''],
            'capacity_leadtime' => ['weight' => $weights['capacity_leadtime'] ?? 10, 'ratio' => 0.0, 'note' => ''],
            'logistics' => ['weight' => $weights['logistics'] ?? 8, 'ratio' => 0.0, 'note' => ''],
            'price_history' => ['weight' => $weights['price_history'] ?? 8, 'ratio' => 0.0, 'note' => ''],
            'profile_quality' => ['weight' => $weights['profile_quality'] ?? 5, 'ratio' => 0.0, 'note' => ''],
        ];

        $products = $company->products->where('category_id', $rfq->category_id);
        $product = $products->first();

        // دسته و کد HS
        if ($product) {
            $factors['category_hs']['ratio'] = $rfq->hs_code_id && $product->hs_code_id === $rfq->hs_code_id ? 1.0 : 0.7;
            $factors['category_hs']['note'] = $rfq->hs_code_id && $product->hs_code_id === $rfq->hs_code_id
                ? 'دسته و کد HS یکسان'
                : 'دسته یکسان (کد HS متفاوت/نامشخص)';
        }

        // مشخصات فنی: پوشش کلیدهای spec استعلام در عنوان/توضیح محصول (MVP ساده؛ معنایی در فاز ۲)
        $specKeys = [];
        foreach ($rfq->items as $item) {
            $specKeys = [...$specKeys, ...array_keys($item->spec ?? [])];
        }
        if ($specKeys && $product) {
            $haystack = mb_strtolower($product->title . ' ' . ($product->description ?? ''));
            $hit = 0;
            foreach (array_unique($specKeys) as $key) {
                if (str_contains($haystack, mb_strtolower((string) $key))) {
                    $hit++;
                }
            }
            $factors['spec']['ratio'] = $hit / count(array_unique($specKeys));
            $factors['spec']['note'] = $hit . ' از ' . count(array_unique($specKeys)) . ' مشخصهٔ کلیدی یافت شد';
        } else {
            $factors['spec']['ratio'] = 0.5;
            $factors['spec']['note'] = 'استعلام مشخصهٔ ساخت‌یافته ندارد';
        }

        // گواهینامه‌ها (MVP: از روی محصولات دسته)
        $certCount = $product ? $product->certificates()->count() : 0;
        $factors['certificates']['ratio'] = min(1.0, $certCount / 2);
        $factors['certificates']['note'] = $certCount > 0 ? $certCount . ' گواهینامهٔ ثبت‌شده' : 'گواهینامه‌ای ثبت نشده';

        // عملکرد: trust_score از ۰ تا ۱۰۰
        $factors['performance']['ratio'] = ((int) $company->trust_score) / 100;
        $factors['performance']['note'] = 'امتیاز اعتماد ' . $company->trust_score . ' از ۱۰۰';

        // ظرفیت و زمان تحویل (محصول نمونه)
        $factors['capacity_leadtime']['ratio'] = $product && $product->lead_time_days ? 0.8 : 0.4;
        $factors['capacity_leadtime']['note'] = $product?->lead_time_days
            ? 'زمان تحویل اعلامی ' . $product->lead_time_days . ' روز'
            : 'زمان تحویل اعلام نشده';

        // لجستیک: مبدأ داخلی پیش‌فرض ۰.۶ (جزئیات بندر در فاز ۲)
        $factors['logistics']['ratio'] = $company->country === 'IR' ? 0.6 : 0.4;
        $factors['logistics']['note'] = 'کشور مبدأ: ' . $company->country;

        // قیمت تاریخی: MVP میانه (دادهٔ واقعی در فاز ۲ از trade_price_benchmarks)
        $factors['price_history']['ratio'] = 0.5;
        $factors['price_history']['note'] = 'دادهٔ تاریخی کافی نیست (خنثی)';

        // کیفیت پروفایل
        $filled = collect([$company->legal_name, $company->national_id, $company->trade_license_no, $company->tax_id])
            ->filter()->count();
        $factors['profile_quality']['ratio'] = $filled / 4;
        $factors['profile_quality']['note'] = $filled . ' از ۴ فیلد هویتی کامل';

        $total = 0.0;
        $reasons = [];
        foreach ($factors as $key => $f) {
            $points = round($f['weight'] * $f['ratio'], 2);
            $total += $points;
            $reasons[] = [
                'factor' => $key,
                'weight' => (int) $f['weight'],
                'points' => $points,
                'note' => $f['note'],
            ];
        }

        return [$total, $reasons];
    }

    /** دعوت یک کاندید به ارسال پیشنهاد. */
    public function invite(Match $match, User $broker, ?string $message = null): Invitation
    {
        $match->update([
            'status' => 'invited',
            'invited_by' => $broker->id,
            'invited_at' => now(),
        ]);

        return Invitation::query()->create([
            'rfq_id' => $match->rfq_id,
            'company_id' => $match->company_id,
            'invited_by' => $broker->id,
            'message' => $message,
            'status' => $match->rfq?->quote_deadline ? 'pending' : 'pending',
            'expires_at' => $match->rfq?->quote_deadline,
        ]);
    }

    /** نادیده‌گرفتن کاندید با دلیل — بازخورد یادگیری مدل. */
    public function ignore(Match $match, User $broker, string $reason): void
    {
        DB::transaction(function () use ($match, $broker, $reason) {
            $match->update(['status' => 'ignored', 'ignored_reason' => $reason]);
            MatchFeedback::query()->create([
                'match_id' => $match->id,
                'broker_id' => $broker->id,
                'decision' => 'ignored',
                'reason' => $reason,
                'created_at' => now(),
            ]);
        });
    }
}
