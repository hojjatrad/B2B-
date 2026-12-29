<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Trade\Models\Rfq;
use App\Trade\Services\AnonymityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** استعلام (RFQ) — سمت تقاضا (بخش ۵.۴ سند). */
class RfqController extends Controller
{
    public function __construct(private readonly AnonymityService $anonymity)
    {
    }

    public function index(Request $request): Response
    {
        $companyIds = $request->user()->tradeCompanies->pluck('id');

        $rfqs = Rfq::query()
            ->with(['buyer', 'items'])
            ->when($companyIds->isNotEmpty(), fn ($q) => $q->whereIn('buyer_company_id', $companyIds))
            ->latest()
            ->paginate(15);

        return Inertia::render('trade/Rfqs/Index', ['rfqs' => $rfqs]);
    }

    public function create(): Response
    {
        return Inertia::render('trade/Rfqs/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'buyer_company_id' => ['required', 'exists:trade_companies,id'],
            'title' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:trade_categories,id'],
            'destination_country' => ['nullable', 'string', 'size:2'],
            'destination_port' => ['nullable', 'string', 'max:120'],
            'currency' => ['required', 'string', 'size:3'],
            'incoterm' => ['nullable', 'string', 'max:20'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'need_by' => ['nullable', 'date'],
            'quote_deadline' => ['nullable', 'date'],
            'confidentiality' => ['nullable', 'in:normal,confidential,nda'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.spec' => ['nullable', 'array'],
        ]);

        $rfq = Rfq::query()->create([
            ...$data,
            'items' => null,
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        foreach ($data['items'] as $index => $item) {
            $rfq->items()->create([
                'title' => $item['title'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'] ?? 'ton',
                'spec' => $item['spec'] ?? null,
                'sort' => $index,
            ]);
        }

        return redirect()->route('trade.rfqs.show', $rfq)
            ->with('success', 'استعلام پیش‌نویس ساخته شد.');
    }

    public function show(Request $request, Rfq $rfq): Response
    {
        $this->authorize('view', $rfq);

        $rfq->load(['buyer', 'items', 'attachments']);
        $isBroker = method_exists($request->user(), 'hasRole')
            ? $request->user()->hasRole(['broker', 'admin'])
            : false;

        return Inertia::render('trade/Rfqs/Show', [
            'rfq' => $rfq,
            // خریدار فقط نمای بی‌نام می‌بیند (با قاعدهٔ حداقل سه پیشنهاد)؛ کارگزار همه‌چیز.
            'buyerListing' => $isBroker ? null : $this->anonymity->buyerListing($rfq),
            'isBroker' => $isBroker,
        ]);
    }

    public function publish(Rfq $rfq): RedirectResponse
    {
        $this->authorize('publish', $rfq);

        $rfq->update(['status' => 'published', 'published_at' => now()]);

        return back()->with('success', 'استعلام منتشر شد و آمادهٔ تطبیق است.');
    }
}
