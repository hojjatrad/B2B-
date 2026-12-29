<?php

namespace App\Trade\Services;

use App\Trade\Models\Quote;

/**
 * هوش قیمت و مقایسهٔ بهای تمام‌شده (بخش ۵.۷ سند).
 *
 * همهٔ پیشنهادها به یک مبنا آورده می‌شوند: بهای تمام‌شده در مقصد.
 *
 * قیمت کالا (تبدیل ارز با نرخ قفل‌شده)
 * + کرایهٔ حمل تا مقصد + بیمه + حقوق ورودی مقصد (از کد HS)
 * + ترخیص/انبار/بازرسی + تأمین مالی + ضریب ریسک
 * = بهای تمام‌شده در مقصد
 *
 * مرتب‌سازی پیش‌فرض روی همین عدد است، نه روی قیمت خام FOB/CIF.
 */
class LandedCostService
{
    /**
     * @param  array{fright?:float,insurance?:float,duty_rate?:float,clearance?:float,warehousing?:float,inspection?:float,financing?:float,fx_rate?:float,risk_factor?:float}  $costs
     *         مبالغ هزینه‌ها به ارز پیشنهاد؛ duty_rate به‌صورت اعشاری (0.08 = ۸٪).
     * @return array{lines:array<string,float>,unit_landed:float,total_landed:float,currency:string}
     */
    public function calculate(Quote $quote, array $costs = [], float $quantity = 0): array
    {
        $quantity = $quantity > 0 ? $quantity : (float) $quote->items->sum('quantity');
        $unitPrice = (float) $quote->unit_price;
        $fxRate = (float) ($costs['fx_rate'] ?? 1.0);

        $lines = [
            'goods' => round($unitPrice * $fxRate, 2),
            'freight' => round(((float) ($costs['freight'] ?? 0)) * $fxRate, 2),
            'insurance' => round(((float) ($costs['insurance'] ?? 0)) * $fxRate, 2),
        ];

        // حقوق ورودی روی ارزش CIF (کالا + کرایه + بیمه)
        $dutyRate = (float) ($costs['duty_rate'] ?? 0);
        $lines['duty'] = round(($lines['goods'] + $lines['freight'] + $lines['insurance']) * $dutyRate, 2);

        $lines['clearance'] = round(((float) ($costs['clearance'] ?? 0)) * $fxRate, 2);
        $lines['warehousing'] = round(((float) ($costs['warehousing'] ?? 0)) * $fxRate, 2);
        $lines['inspection'] = round(((float) ($costs['inspection'] ?? 0)) * $fxRate, 2);
        $lines['financing'] = round(((float) ($costs['financing'] ?? 0)) * $fxRate, 2);

        $subtotal = array_sum($lines);
        $riskFactor = (float) ($costs['risk_factor'] ?? 0);
        $lines['risk'] = round($subtotal * $riskFactor, 2);

        $unitLanded = round(array_sum($lines), 2);

        return [
            'lines' => $lines,
            'unit_landed' => $unitLanded,
            'total_landed' => round($unitLanded * $quantity, 2),
            'quantity' => $quantity,
            'currency' => $quote->currency,
            'fx_rate' => $fxRate,
        ];
    }

    /**
     * رتبه‌بندی پیشنهادها بر پایهٔ بهای تمام‌شده — با پرچم ناهنجاری قیمت.
     * @param  array<int, array{quote:Quote,costs:array}>  $entries
     */
    public function rank(array $entries): array
    {
        $rows = [];
        foreach ($entries as $entry) {
            $calc = $this->calculate($entry['quote'], $entry['costs'] ?? []);
            $rows[] = [
                'quote' => $entry['quote'],
                'supplier_code' => $entry['quote']->anonymity?->public_code,
                'landed' => $calc,
            ];
        }

        usort($rows, fn ($a, $b) => $a['landed']['unit_landed'] <=> $b['landed']['unit_landed']);

        // پرچم «قیمت غیرعادی پایین»: بیش از ۳۵٪ زیر میانهٔ بهای تمام‌شده.
        if (count($rows) >= 3) {
            $values = array_column(array_column($rows, 'landed'), 'unit_landed');
            sort($values);
            $median = $values[(int) floor(count($values) / 2)];
            foreach ($rows as &$row) {
                $row['anomaly_low'] = $median > 0 && $row['landed']['unit_landed'] < $median * 0.65;
            }
            unset($row);
        }

        return $rows;
    }
}
