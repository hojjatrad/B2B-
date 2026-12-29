<?php

namespace App\Trade\Policies;

use App\Models\User;

/** قاعده: هر نقش فقط استعلام‌های لازم برای کارش را می‌بیند (بخش ۷ سند). */
class RfqPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // محدوده در کنترلر بر اساس نقش فیلتر می‌شود
    }

    public function view(User $user, object $rfq): bool
    {
        if ($this->isBroker($user)) {
            return true;
        }

        return $user->tradeCompanies->contains('id', $rfq->buyer_company_id);
    }

    public function create(User $user): bool
    {
        return $user->tradeCompanies->isNotEmpty() || $this->isBroker($user);
    }

    public function update(User $user, object $rfq): bool
    {
        return $rfq->status === 'draft'
            && ($this->isBroker($user) || $user->tradeCompanies->contains('id', $rfq->buyer_company_id));
    }

    public function publish(User $user): bool
    {
        return $this->isBroker($user) || $user->can('trade.rfq.publish');
    }

    private function isBroker(User $user): bool
    {
        return method_exists($user, 'hasRole') ? $user->hasRole(['broker', 'admin']) : false;
    }
}
