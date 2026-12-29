<?php

namespace App\Trade\Policies;

use App\Models\User;

/** خریدار هرگز مستقیم به Quote دسترسی ندارد؛ فقط نمای بی‌نام (AnonymityService) می‌بیند. */
class QuotePolicy
{
    public function view(User $user, object $quote): bool
    {
        if ($this->isBroker($user)) {
            return true;
        }

        // تأمین‌کننده فقط پیشنهاد خودش را می‌بیند
        return $user->tradeCompanies->contains('id', $quote->company_id);
    }

    public function create(User $user): bool
    {
        return $user->tradeCompanies->isNotEmpty();
    }

    public function sendToBuyer(User $user): bool
    {
        return $this->isBroker($user) || $user->can('trade.quote.send');
    }

    private function isBroker(User $user): bool
    {
        return method_exists($user, 'hasRole') ? $user->hasRole(['broker', 'admin']) : false;
    }
}
