<?php

namespace App\Trade\Policies;

use App\Models\User;

/** افشای هویت و تأیید KYB مجوز جدا دارند؛ مشاهدهٔ عمومی پروفایل مجاز نیست مگر visibility=public. */
class CompanyPolicy
{
    public function view(User $user, object $company): bool
    {
        if ($this->isBroker($user) || $user->can('trade.compliance.decide')) {
            return true;
        }

        return $company->visibility === 'public' || $user->tradeCompanies->contains('id', $company->id);
    }

    public function verify(User $user): bool
    {
        return $user->can('trade.compliance.decide') || $this->isBroker($user);
    }

    public function revealIdentity(User $user): bool
    {
        return $user->can('trade.identity.reveal');
    }

    private function isBroker(User $user): bool
    {
        return method_exists($user, 'hasRole') ? $user->hasRole(['broker', 'admin']) : false;
    }
}
