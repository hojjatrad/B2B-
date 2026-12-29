<?php
// منطق خالص دامنهٔ تجارت — بدون I/O، کاملاً تست‌پذیر.
// پورت PHP از mvp/src/domain.js (همان رفتار و همان خروجی‌ها).

declare(strict_types=1);

const MATCH_WEIGHTS = [
    'category_hs' => 25,       // تطابق دسته و کد HS
    'spec' => 20,              // تطابق مشخصات فنی و استاندارد
    'certificates' => 12,      // گواهینامه‌های مورد نیاز مقصد
    'performance' => 12,       // سابقهٔ عملکرد
    'capacity_leadtime' => 10, // ظرفیت آزاد و زمان تحویل
    'logistics' => 8,          // نزدیکی لجستیکی (بندر/مرز)
    'price_history' => 8,      // سطح قیمت تاریخی نسبت به میانهٔ دسته
    'profile_quality' => 5,    // کیفیت و کامل بودن پروفایل و مدارک
];

const MIN_QUOTES_TO_SHOW = 3;

const DEFAULT_ESCROW_MILESTONES = [
    ['name' => 'پیش‌پرداخت', 'trigger_event' => 'advance', 'percent' => 30],
    ['name' => 'آمادهٔ حمل', 'trigger_event' => 'ready', 'percent' => 40],
    ['name' => 'ارائهٔ بارنامه', 'trigger_event' => 'bl_issued', 'percent' => 20],
    ['name' => 'تأیید تحویل', 'trigger_event' => 'delivered', 'percent' => 10],
];

function round2(float $n): float
{
    return round($n + PHP_FLOAT_EPSILON, 2);
}

// ---------------------------------------------------------------- بینامی

/** شمارهٔ عمومی پیشنهاد: تصادفی و مستقل از ترتیب ثبت (جلوگیری از همبستگی). */
function generateQuoteNumber(?callable $exists = null, ?int $year = null): string
{
    $exists ??= static fn ($n) => false;
    $year ??= (int) gmdate('Y');
    do {
        $number = 'Q-' . $year . '-' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    } while ($exists($number));
    return $number;
}

/** کد عمومی تأمین‌کننده در یک استعلام (SUP-8F31). */
function generatePublicCode(?callable $exists = null): string
{
    $exists ??= static fn ($c) => false;
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $code = 'SUP-';
        for ($i = 0; $i < 4; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
    } while ($exists($code));
    return $code;
}

function normalizeDigits(string $text): string
{
    return strtr($text, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

/**
 * فیلتر تماس مستقیم در متن پیام/سند: ایمیل، تلفن (با ارقام فارسی و فاصله‌گذاری)،
 * لینک، آیدی شبکه‌های اجتماعی و نام پیام‌رسان‌ها.
 */
function sanitizeText(string $text): array
{
    $clean = normalizeDigits($text);
    $flagged = false;
    $patterns = [
        '/[\w.+-]+@[\w-]+\.[\w.]+/',            // ایمیل
        '/(https?:\/\/|www\.)[^\s]+/',          // لینک
        '/(\+?\d[\d\s\-()]{7,}\d)/',            // تلفن با فاصله/خط تیره
        '/(^|\s)@[\w]{4,}/',                    // آیدی شبکهٔ اجتماعی
        '/\b(telegram|whatsapp|wa\.me|t\.me)\b/i', // نام پیام‌رسان‌ها
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $clean) === 1) {
            $flagged = true;
        }
        $replaced = preg_replace($pattern, '[حذف شد]', $clean);
        if ($replaced !== null) {
            $clean = $replaced;
        }
    }
    return ['clean' => $clean, 'flagged' => $flagged];
}

// ---------------------------------------------------------------- تطبیق

/** نسبت پوشش کلیدهای مشخصات استعلام در متن محصول (MVP ساده؛ معنایی در فاز ۲). */
function specHitRatio(array $specKeys, $haystack): ?float
{
    $keys = array_values(array_unique($specKeys));
    if (!$keys) {
        return null;
    }
    $text = mb_strtolower((string) ($haystack ?? ''));
    $hit = 0;
    foreach ($keys as $k) {
        if (mb_strpos($text, mb_strtolower((string) $k)) !== false) {
            $hit++;
        }
    }
    return $hit / count($keys);
}

/**
 * تطبیق یک شرکت با یک استعلام.
 * enrich: { product, certCount, capacityFree, blocked, requiredQty, specKeys, profileFilled }
 * خروجی: { hardPass, hardReasons, score, reasons[{factor,weight,points,note}] }
 */
function computeMatch(array $rfq, array $company, array $enrich = []): array
{
    $hardReasons = [];
    $product = $enrich['product'] ?? null;

    if (($company['verification_status'] ?? null) !== 'verified') {
        $hardReasons[] = 'احراز هویت شرکت کامل نیست';
    }
    if (!empty($enrich['blocked'])) {
        $hardReasons[] = 'در فهرست محدودیت/مسدودی (blocklist) است';
    }
    if (!$product) {
        $hardReasons[] = 'محصولی در دستهٔ استعلام ندارد';
    } elseif (isset($rfq['category_id']) && (string) ($product['category_id'] ?? '') !== (string) $rfq['category_id']) {
        $hardReasons[] = 'دستهٔ محصول با دستهٔ استعلام یکی نیست';
    }
    if (isset($enrich['capacityFree']) && ($enrich['requiredQty'] ?? 0) > 0 && $enrich['capacityFree'] < $enrich['requiredQty']) {
        $hardReasons[] = 'ظرفیت آزاد کافی نیست (' . $enrich['capacityFree'] . ' از ' . $enrich['requiredQty'] . ')';
    }

    if ($hardReasons) {
        return ['hardPass' => false, 'hardReasons' => $hardReasons, 'score' => 0.0, 'reasons' => []];
    }

    $factors = [];
    foreach (MATCH_WEIGHTS as $key => $weight) {
        $factors[$key] = ['weight' => $weight, 'ratio' => 0.0, 'note' => ''];
    }

    $hsMatch = isset($rfq['hs_code_id']) && (string) ($product['hs_code_id'] ?? '') === (string) $rfq['hs_code_id'];
    $factors['category_hs']['ratio'] = $hsMatch ? 1.0 : 0.7;
    $factors['category_hs']['note'] = $hsMatch ? 'دسته و کد HS یکسان' : 'دسته یکسان (کد HS متفاوت/نامشخص)';

    $hitRatio = specHitRatio($enrich['specKeys'] ?? [], (($product['title'] ?? '') . ' ' . ($product['description'] ?? '')));
    if ($hitRatio === null) {
        $factors['spec']['ratio'] = 0.5;
        $factors['spec']['note'] = 'استعلام مشخصهٔ ساخت‌یافته ندارد';
    } else {
        $factors['spec']['ratio'] = $hitRatio;
        $factors['spec']['note'] = 'پوشش مشخصات: ' . (int) round($hitRatio * 100) . '٪';
    }

    $certCount = (int) ($enrich['certCount'] ?? 0);
    $factors['certificates']['ratio'] = min(1.0, $certCount / 2);
    $factors['certificates']['note'] = $certCount > 0 ? $certCount . ' گواهینامهٔ ثبت‌شده' : 'گواهینامه‌ای ثبت نشده';

    $factors['performance']['ratio'] = min(1.0, max(0.0, ((float) ($company['trust_score'] ?? 0)) / 100));
    $factors['performance']['note'] = 'امتیاز اعتماد ' . ($company['trust_score'] ?? 0) . ' از ۱۰۰';

    $factors['capacity_leadtime']['ratio'] = !empty($product['lead_time_days']) ? 0.8 : 0.4;
    $factors['capacity_leadtime']['note'] = !empty($product['lead_time_days'])
        ? 'زمان تحویل اعلامی ' . $product['lead_time_days'] . ' روز'
        : 'زمان تحویل اعلام نشده';

    $factors['logistics']['ratio'] = (($company['country'] ?? null) === 'IR') ? 0.6 : 0.4;
    $factors['logistics']['note'] = 'کشور مبدأ: ' . ($company['country'] ?? '');

    $factors['price_history']['ratio'] = 0.5;
    $factors['price_history']['note'] = 'دادهٔ تاریخی کافی نیست (خنثی)';

    $filled = (int) ($enrich['profileFilled'] ?? 0);
    $factors['profile_quality']['ratio'] = min(1.0, $filled / 4);
    $factors['profile_quality']['note'] = $filled . ' از ۴ فیلد هویتی کامل';

    $total = 0.0;
    $reasons = [];
    foreach ($factors as $key => $f) {
        $points = round2($f['weight'] * $f['ratio']);
        $total += $points;
        $reasons[] = ['factor' => $key, 'weight' => $f['weight'], 'points' => $points, 'note' => $f['note']];
    }

    return ['hardPass' => true, 'hardReasons' => [], 'score' => round2($total), 'reasons' => $reasons];
}

// ---------------------------------------------------------------- بهای تمام‌شده

/**
 * بهای تمام‌شده در مقصد: کالا + کرایه + بیمه + عوارض روی CIF
 * + ترخیص/انبار/بازرسی/تأمین مالی + ضریب ریسک — همه با تبدیل ارز (fx_rate).
 */
function landedCost(array $quote, array $costs = []): array
{
    $unitPrice = (float) ($quote['unit_price'] ?? 0);
    $quantity = (float) ($quote['quantity'] ?? $quote['total_quantity'] ?? 0);
    $fx = (float) ($costs['fx_rate'] ?? 1);

    $lines = [
        'goods' => round2($unitPrice * $fx),
        'freight' => round2(((float) ($costs['freight'] ?? 0)) * $fx),
        'insurance' => round2(((float) ($costs['insurance'] ?? 0)) * $fx),
    ];
    $lines['duty'] = round2(($lines['goods'] + $lines['freight'] + $lines['insurance']) * ((float) ($costs['duty_rate'] ?? 0)));
    $lines['clearance'] = round2(((float) ($costs['clearance'] ?? 0)) * $fx);
    $lines['warehousing'] = round2(((float) ($costs['warehousing'] ?? 0)) * $fx);
    $lines['inspection'] = round2(((float) ($costs['inspection'] ?? 0)) * $fx);
    $lines['financing'] = round2(((float) ($costs['financing'] ?? 0)) * $fx);

    $subtotal = array_sum($lines);
    $lines['risk'] = round2($subtotal * ((float) ($costs['risk_factor'] ?? 0)));

    $unitLanded = round2(array_sum($lines));
    return [
        'lines' => $lines,
        'unit_landed' => $unitLanded,
        'total_landed' => round2($unitLanded * $quantity),
        'quantity' => $quantity,
        'currency' => $quote['currency'] ?? null,
        'fx_rate' => $fx,
    ];
}

/** رتبه‌بندی بر پایهٔ بهای تمام‌شده با پرچم «قیمت غیرعادی پایین» (>۳۵٪ زیر میانه). */
function rankByLanded(array $entries): array
{
    $rows = [];
    foreach ($entries as $e) {
        $row = $e;
        $row['landed'] = landedCost($e['quote'], $e['costs'] ?? []);
        $row['anomaly_low'] = false;
        $rows[] = $row;
    }
    usort($rows, static fn ($a, $b) => $a['landed']['unit_landed'] <=> $b['landed']['unit_landed']);

    if (count($rows) >= 3) {
        $values = array_column($rows, 'landed');
        $values = array_map(static fn ($l) => $l['unit_landed'], $values);
        sort($values);
        $median = $values[(int) floor(count($values) / 2)];
        foreach ($rows as &$row) {
            $row['anomaly_low'] = $median > 0 && $row['landed']['unit_landed'] < $median * 0.65;
        }
        unset($row);
    }
    return $rows;
}

// ---------------------------------------------------------------- امانی

/** تقسیم مبلغ امانی بین مراحل آزادسازی — جمع دقیقاً برابر مبلغ کل می‌شود. */
function splitEscrow(int $amountMinor, ?array $templates = null): array
{
    $templates ??= DEFAULT_ESCROW_MILESTONES;
    $total = $amountMinor;
    $allocated = 0;
    $out = [];
    $count = count($templates);
    foreach ($templates as $i => $tpl) {
        $amount = ($i === $count - 1)
            ? $total - $allocated
            : (int) round(($total * (float) $tpl['percent']) / 100);
        $allocated += $amount;
        $out[] = ['name' => $tpl['name'], 'trigger_event' => $tpl['trigger_event'], 'amount' => $amount];
    }
    return $out;
}

// ---------------------------------------------------------------- قرارداد

function stableStringify($value): string
{
    if ($value === null || !is_array($value)) {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'null';
    }
    if (array_is_list($value)) {
        return '[' . implode(',', array_map(static fn ($v) => stableStringify($v), $value)) . ']';
    }
    $keys = array_keys($value);
    sort($keys, SORT_STRING);
    $parts = [];
    foreach ($keys as $k) {
        $parts[] = json_encode((string) $k, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . ':' . stableStringify($value[$k]);
    }
    return '{' . implode(',', $parts) . '}';
}

function payloadHash(array $payload): string
{
    return hash('sha256', stableStringify($payload));
}

function signatureHash(string $versionHash, $companyId, int $timestampSec): string
{
    return hash('sha256', $versionHash . '|' . $companyId . '|' . $timestampSec);
}

/** هشدار مغایرت دو قرارداد پشت‌به‌پشت (مقدار/ارز متفاوت یا فروش زیر خرید). */
function detectContractMismatch(array $supplyPayload = [], array $salePayload = []): array
{
    $warnings = [];
    if (isset($supplyPayload['quantity'], $salePayload['quantity'])
        && (float) $supplyPayload['quantity'] !== (float) $salePayload['quantity']) {
        $warnings[] = 'مقدار دو قرارداد متفاوت است: تأمین ' . $supplyPayload['quantity']
            . ' در برابر فروش ' . $salePayload['quantity'];
    }
    if (!empty($supplyPayload['currency']) && !empty($salePayload['currency'])
        && $supplyPayload['currency'] !== $salePayload['currency']) {
        $warnings[] = 'ارز دو قرارداد متفاوت است — نرخ تبدیل در قرارداد ثبت شود.';
    }
    if ((float) ($salePayload['amount'] ?? 0) < (float) ($supplyPayload['amount'] ?? 0)) {
        $warnings[] = 'قیمت فروش از قیمت خرید کمتر است — معامله زیان‌ده می‌شود.';
    }
    return $warnings;
}

// ------------------------------------------------------- کیفیت استعلام / پیش‌نویس پیشنهاد

function rfqQualityWarnings(array $rfq, array $items = []): array
{
    $warnings = [];
    if (!$items) {
        $warnings[] = 'استعلام هیچ قلمی ندارد.';
    }
    if (empty($rfq['destination_country'])) {
        $warnings[] = 'کشور مقصد مشخص نیست — قیمت حمل و مدارک قابل محاسبه نیست.';
    }
    if (empty($rfq['incoterm'])) {
        $warnings[] = 'اینکوترم مشخص نیست (FOB/CIF/DAP…).';
    }
    if (empty($rfq['currency'])) {
        $warnings[] = 'ارز استعلام مشخص نیست.';
    }
    if (!empty($rfq['quote_deadline'])) {
        $deadline = strtotime((string) $rfq['quote_deadline']);
        if ($deadline !== false && $deadline < time()) {
            $warnings[] = 'مهلت دریافت پیشنهاد گذشته است.';
        }
    }
    foreach ($items as $item) {
        if (!((float) ($item['quantity'] ?? 0) > 0)) {
            $warnings[] = 'مقدار قلم «' . ($item['title'] ?? '') . '» معتبر نیست.';
        }
        $spec = $item['spec'] ?? null;
        if (is_string($spec)) {
            $decoded = json_decode($spec, true);
            $spec = is_array($decoded) ? $decoded : [];
        }
        $specKeys = is_array($spec) ? array_keys($spec) : [];
        if (!$specKeys) {
            $warnings[] = 'قلم «' . ($item['title'] ?? '') . '» مشخصهٔ فنی ساخت‌یافته ندارد — قیمت‌ها دقیق نخواهند بود.';
        }
    }
    return $warnings;
}

/** پیش‌نویس خودکار پیشنهاد از کاتالوگ تأمین‌کننده (تأیید انسانی الزامی است). */
function suggestQuoteDraft(?array $product, ?array $rfqItem): ?array
{
    if (!$product) {
        return null;
    }
    $min = isset($product['price_min']) ? (float) $product['price_min'] : null;
    $max = isset($product['price_max']) ? (float) $product['price_max'] : null;
    if ($min !== null && $max !== null) {
        $unitPrice = round2(($min + $max) / 2);
    } else {
        $unitPrice = $min ?? $max;
    }
    return [
        'unit_price' => $unitPrice,
        'lead_time_days' => $product['lead_time_days'] ?? null,
        'currency' => $product['currency'] ?? 'USD',
        'note' => 'پیش‌نویس خودکار از کاتالوگ — پیش از ارسال بازبینی کنید.',
        'rfq_item_id' => $rfqItem['id'] ?? null,
        'quantity' => $rfqItem['quantity'] ?? null,
    ];
}
