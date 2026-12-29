<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Trade\Models\Company;
use App\Trade\Models\Contract;
use App\Trade\Models\Deal;
use App\Trade\Services\ContractService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** قرارداد پشت‌به‌پشت و امضا (بخش ۵.۹ سند). */
class ContractController extends Controller
{
    public function __construct(private readonly ContractService $contracts)
    {
    }

    /** ساخت دو قرارداد از پیشنهاد برنده (پس از تصمیم تخصیص توسط کارگزار). */
    public function build(Deal $deal): RedirectResponse
    {
        $this->contracts->buildBackToBack($deal);

        return back()->with('success', 'دو قرارداد پشت‌به‌پشت ساخته شد.');
    }

    public function show(Contract $contract): Response
    {
        $this->authorize('view', $contract);

        $contract->load(['deal.parties.company', 'clauses', 'versions', 'signatures.signerCompany']);

        return Inertia::render('trade/Contracts/Show', [
            'contract' => $contract,
            'mismatchWarnings' => $this->contracts->detectMismatch($contract->deal),
        ]);
    }

    /**
     * امضای OTP — در MVP کد یک‌بارمصرف از سرویس پیامک پایهٔ برنامه می‌آید و اینجا
     * فقط اعتبارسنجی شکل کد انجام می‌شود؛ اتصال واقعی به سرویس OTP در panalevps است.
     */
    public function sign(Request $request, Contract $contract): RedirectResponse
    {
        $this->authorize('sign', $contract);

        $data = $request->validate([
            'company_id' => ['required', 'exists:trade_companies,id'],
            'otp_code' => ['required', 'string', 'min:4', 'max:10'],
        ]);

        $company = Company::query()->findOrFail($data['company_id']);

        $this->contracts->sign(
            $contract,
            $company,
            $request->user(),
            'otp',
            $request->ip()
        );

        return back()->with('success', 'امضا ثبت شد.');
    }
}
