<?php

namespace App\Providers;

use App\Trade\Models\Contract;
use App\Trade\Models\Deal;
use App\Trade\Models\Quote;
use App\Trade\Models\Rfq;
use App\Trade\Policies\ContractPolicy;
use App\Trade\Policies\DealPolicy;
use App\Trade\Policies\QuotePolicy;
use App\Trade\Policies\RfqPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * ثبت نگاشت پالیسی‌های دامنهٔ تجارت.
 * در برنامهٔ میزبان این provider از قبل هست؛ کافی است بخش registerPolicies به boot آن اضافه شود.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Rfq::class, RfqPolicy::class);
        Gate::policy(Quote::class, QuotePolicy::class);
        Gate::policy(Deal::class, DealPolicy::class);
        Gate::policy(Contract::class, ContractPolicy::class);
    }
}
