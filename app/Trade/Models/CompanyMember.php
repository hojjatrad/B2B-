<?php

namespace App\Trade\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyMember extends TradeModel
{
    protected $table = 'trade_company_members';

    protected $fillable = ['company_id', 'user_id', 'role', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
