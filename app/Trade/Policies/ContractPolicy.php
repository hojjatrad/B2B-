<?php

namespace App\Trade\Policies;

use App\Models\User;

class ContractPolicy
{
    public function view(User $user, object $contract): bool
    {
        if ($this->isBroker($user)) {
            return true;
        }

        return $user->tradeCompanies->contains('id', $contract->deal->parties->firstWhere('contract_id', $contract->id)?->company_id);
    }

    public function sign(User $user, object $contract): bool
    {
        return $contract->status !== 'signed';
    }

    private function isBroker(User $user): bool
    {
        return method_exists($user, 'hasRole') ? $user->hasRole(['broker', 'admin']) : false;
    }
}
