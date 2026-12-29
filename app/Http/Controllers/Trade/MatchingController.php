<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Trade\Models\Match;
use App\Trade\Models\Rfq;
use App\Trade\Services\MatchingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** تطبیق و دعوت (بخش ۵.۵ سند) — کار فقط توسط کارگزار. */
class MatchingController extends Controller
{
    public function __construct(private readonly MatchingService $matching)
    {
    }

    public function run(Request $request, Rfq $rfq): Response|RedirectResponse
    {
        $this->ensureBroker($request->user());

        $result = $this->matching->run($rfq);

        return Inertia::render('trade/Broker/Matching', [
            'rfq' => $rfq->load('items'),
            'matches' => $result['matches']->map(fn (Match $m) => [
                'id' => $m->id,
                'supplier_name' => $m->company?->name, // فقط کارگزار می‌بیند
                'score' => (float) $m->score,
                'rank' => $m->rank,
                'status' => $m->status,
                'reasons' => $m->reasons->map(fn ($r) => [
                    'factor' => $r->factor,
                    'weight' => $r->weight,
                    'points' => (float) $r->points,
                    'note' => $r->note,
                ])->all(),
            ])->all(),
            'singleSourceRisk' => $result['single_source_risk'],
            'candidateCount' => $result['candidate_count'],
        ]);
    }

    public function invite(Request $request, Match $match): RedirectResponse
    {
        $this->ensureBroker($request->user());

        $this->matching->invite($match, $request->user(), $request->input('message'));

        return back()->with('success', 'دعوت ارسال شد.');
    }

    public function ignore(Request $request, Match $match): RedirectResponse
    {
        $this->ensureBroker($request->user());

        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $this->matching->ignore($match, $request->user(), $reason);

        return back()->with('success', 'کاندید نادیده گرفته شد و دلیل ثبت شد.');
    }

    private function ensureBroker(User $user): void
    {
        abort_unless(
            method_exists($user, 'hasRole') ? $user->hasRole(['broker', 'admin']) : false,
            403,
            'تطبیق و دعوت فقط توسط کارگزار انجام می‌شود.'
        );
    }
}
