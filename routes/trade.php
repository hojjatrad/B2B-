<?php

use App\Http\Controllers\Trade\BrokerDashboardController;
use App\Http\Controllers\Trade\ContractController;
use App\Http\Controllers\Trade\EscrowController;
use App\Http\Controllers\Trade\MatchingController;
use App\Http\Controllers\Trade\QuoteController;
use App\Http\Controllers\Trade\RfqController;
use Illuminate\Support\Facades\Route;

/**
 * مسیرهای دامنهٔ تجارت.
 * این فایل باید از routes/web.php برنامهٔ پایه فراخوانی شود:
 *     require __DIR__.'/trade.php';
 * همهٔ مسیرها پشت احراز هویت‌اند؛ نقش‌ها در Policyها و کنترلرها کنترل می‌شوند.
 */

Route::middleware('auth')->prefix('trade')->name('trade.')->group(function () {
    // میز کار کارگزار (قیف + کارتابل)
    Route::get('broker', [BrokerDashboardController::class, 'index'])->name('broker.dashboard');

    // استعلام‌ها
    Route::get('rfqs', [RfqController::class, 'index'])->name('rfqs.index');
    Route::get('rfqs/create', [RfqController::class, 'create'])->name('rfqs.create');
    Route::post('rfqs', [RfqController::class, 'store'])->name('rfqs.store');
    Route::get('rfqs/{rfq}', [RfqController::class, 'show'])->name('rfqs.show');
    Route::post('rfqs/{rfq}/publish', [RfqController::class, 'publish'])->name('rfqs.publish');

    // تطبیق و دعوت (کارگزار)
    Route::post('rfqs/{rfq}/matching/run', [MatchingController::class, 'run'])->name('matching.run');
    Route::post('matches/{match}/invite', [MatchingController::class, 'invite'])->name('matches.invite');
    Route::post('matches/{match}/ignore', [MatchingController::class, 'ignore'])->name('matches.ignore');

    // پیشنهادها و مقایسهٔ بهای تمام‌شده
    Route::post('quotes', [QuoteController::class, 'store'])->name('quotes.store');
    Route::post('quotes/{quote}/approve', [QuoteController::class, 'approve'])->name('quotes.approve');
    Route::get('rfqs/{rfq}/compare', [QuoteController::class, 'compare'])->name('quotes.compare');

    // قرارداد پشت‌به‌پشت و امضا
    Route::post('deals/{deal}/contracts/build', [ContractController::class, 'build'])->name('contracts.build');
    Route::get('contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
    Route::post('contracts/{contract}/sign', [ContractController::class, 'sign'])->name('contracts.sign');

    // امانی: آزادسازی مرحله (با تأیید دوم)
    Route::post('escrow/milestones/{milestone}/release', [EscrowController::class, 'release'])->name('escrow.release');
});
