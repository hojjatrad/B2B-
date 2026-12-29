<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Trade\Models\Contract;
use App\Trade\Models\Quote;
use App\Trade\Models\Rfq;
use Inertia\Inertia;
use Inertia\Response;

/** میز کار کارگزار (بخش ۵.۱۵ سند): قیف معاملات + کارتابل. */
class BrokerDashboardController extends Controller
{
    public function index(): Response
    {
        $funnel = Rfq::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('trade/Broker/Dashboard', [
            'funnel' => [
                'draft' => (int) ($funnel['draft'] ?? 0),
                'published' => (int) ($funnel['published'] ?? 0),
                'collecting' => (int) ($funnel['collecting'] ?? 0),
                'closed' => (int) ($funnel['closed'] ?? 0),
            ],
            'taskPerks' => [
                'quotes_pending_approval' => Quote::query()->where('status', 'pending_approval')->count(),
                'contracts_pending_signature' => Contract::query()->where('status', 'pending_signature')->count(),
                'rfqs_without_quotes' => Rfq::query()
                    ->where('status', 'collecting')
                    ->whereDoesntHave('quotes')
                    ->count(),
            ],
            'recentRfqs' => Rfq::query()
                ->with('buyer')
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }
}
