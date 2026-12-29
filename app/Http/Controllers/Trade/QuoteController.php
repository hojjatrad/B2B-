<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Trade\Models\Quote;
use App\Trade\Models\Rfq;
use App\Trade\Services\AnonymityService;
use App\Trade\Services\LandedCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** پیشنهاد بی‌نام (بخش ۵.۶ سند) و مقایسهٔ بهای تمام‌شده (۵.۷). */
class QuoteController extends Controller
{
    public function __construct(
        private readonly AnonymityService $anonymity,
        private readonly LandedCostService $landedCost,
    ) {
    }

    /** ثبت پیشنهاد توسط تأمین‌کننده (پس از دعوت). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rfq_id' => ['required', 'exists:trade_rfqs,id'],
            'company_id' => ['required', 'exists:trade_companies,id'],
            'currency' => ['required', 'string', 'size:3'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'incoterm' => ['nullable', 'string', 'max:20'],
            'lead_time_days' => ['nullable', 'integer', 'min:0'],
            'valid_until' => ['nullable', 'date'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'items' => ['nullable', 'array'],
            'items.*.rfq_item_id' => ['nullable', 'exists:trade_rfq_items,id'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0'],
        ]);

        $quantity = collect($data['items'] ?? [])->sum(fn ($i) => (float) ($i['quantity'] ?? 0));

        $quote = Quote::query()->create([
            'rfq_id' => $data['rfq_id'],
            'company_id' => $data['company_id'],
            'quote_number' => $this->anonymity->generateQuoteNumber(),
            'currency' => $data['currency'],
            'unit_price' => $data['unit_price'],
            'total_price' => round((float) $data['unit_price'] * ($quantity ?: 1), 2),
            'incoterm' => $data['incoterm'] ?? null,
            'lead_time_days' => $data['lead_time_days'] ?? null,
            'valid_until' => $data['valid_until'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'status' => 'pending_approval',
            'submitted_at' => now(),
        ]);

        foreach ($data['items'] ?? [] as $item) {
            $quote->items()->create([
                'rfq_item_id' => $item['rfq_item_id'] ?? null,
                'unit_price' => $item['unit_price'],
                'quantity' => $item['quantity'],
            ]);
        }

        // نقشهٔ بی‌نامی هم‌زمان با ثبت ساخته می‌شود؛ ترتیب نمایش تصادفی است.
        $this->anonymity->issueForQuotes([$quote]);

        return back()->with('success', 'پیشنهاد ثبت شد و در انتظار بررسی کارگزار است.');
    }

    /** تأیید و ارسال پیشنهاد به خریدار (فقط کارگزار) — با قاعدهٔ حداقل سه پیشنهاد. */
    public function approve(Request $request, Quote $quote): RedirectResponse
    {
        abort_unless(
            method_exists($request->user(), 'hasRole') ? $request->user()->hasRole(['broker', 'admin']) : false,
            403
        );

        $quote->update(['status' => 'approved']);
        $this->anonymity->issueForQuotes(
            Quote::query()->where('rfq_id', $quote->rfq_id)->whereIn('status', ['approved', 'pending_approval'])->get()
        );

        return back()->with('success', 'پیشنهاد تأیید شد.');
    }

    /** مقایسهٔ بهای تمام‌شده برای خریدار (بی‌نام) و کارگزار. */
    public function compare(Rfq $rfq): Response
    {
        $quotes = Quote::query()
            ->where('rfq_id', $rfq->id)
            ->whereIn('status', ['approved', 'sent', 'won'])
            ->with(['anonymity', 'items.rfqItem'])
            ->get();

        // نرخ عوارض از کد HS استعلام (جدول trade_hs_codes) — در فاز ۳ نرخ مقصد/کشور اضافه می‌شود.
        $dutyRate = $rfq->hs_code_id
            ? (float) (\App\Trade\Models\HsCode::query()->find($rfq->hs_code_id)?->duty_rate ?? 0)
            : 0.0;

        $entries = $quotes->map(fn (Quote $q) => [
            'quote' => $q,
            // MVP: هزینه‌های حمل/بیمه هنوز دستی‌اند؛ در فاز ۳ از جداول freight/duty می‌آیند.
            'costs' => [
                'duty_rate' => $dutyRate,
            ],
        ])->all();

        $ranked = $this->landedCost->rank($entries);

        return Inertia::render('trade/Quotes/Compare', [
            'rfq' => $rfq,
            'revealed' => $this->anonymity->canRevealToBuyer($rfq),
            'rows' => collect($ranked)->map(fn (array $row) => [
                'supplier_code' => $row['supplier_code'],
                'quote_number' => $row['quote']->quote_number,
                'incoterm' => $row['quote']->incoterm,
                'lead_time_days' => $row['quote']->lead_time_days,
                'unit_price' => (float) $row['quote']->unit_price,
                'landed' => $row['landed'],
                'anomaly_low' => $row['anomaly_low'] ?? false,
            ])->all(),
        ]);
    }
}
