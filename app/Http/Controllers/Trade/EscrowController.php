<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Trade\Models\EscrowMilestone;
use App\Trade\Services\EscrowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** آزادسازی مرحله‌ای امانی (بخش ۵.۱۰ سند) — تأیید دوم الزامی است. */
class EscrowController extends Controller
{
    public function __construct(private readonly EscrowService $escrow)
    {
    }

    public function release(Request $request, EscrowMilestone $milestone): RedirectResponse
    {
        $data = $request->validate([
            'second_approver_id' => ['required', 'exists:users,id'],
            'trigger_event' => ['required', 'string'],
        ]);

        /** @var User $secondApprover */
        $secondApprover = User::query()->findOrFail($data['second_approver_id']);

        $this->escrow->releaseMilestone(
            $milestone,
            $request->user(),
            $secondApprover,
            $data['trigger_event']
        );

        return back()->with('success', 'مرحله آزاد شد و در دفتر امانی ثبت شد.');
    }
}
