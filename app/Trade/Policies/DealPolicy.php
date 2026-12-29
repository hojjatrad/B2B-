<?php

namespace App\Trade\Policies;

use App\Models\User;

class DealPolicy
{
    public function view(User $user, object $deal): bool
    {
        if ($this->isBroker($user)) {
            return true;
        }

        return $user->tradeCompanies->pluck('id')->intersect($deal->parties->pluck('company_id'))->isNotEmpty();
    }

    public function allocate(User $user): bool
    {
        return $this->isBroker($user);
    }

    private function isBroker(User $user): bool
    {
        return method_exists($user, 'hasRole') ? $user->hasRole(['broker', 'admin']) : false;
    }
}
