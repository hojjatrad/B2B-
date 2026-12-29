<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contract extends TradeModel
{
    protected $table = 'trade_contracts';

    protected $fillable = [
        'deal_id', 'party_role', 'contract_number', 'title', 'language', 'status',
        'signed_at', 'effective_date', 'expiry_date', 'file_path', 'hash',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
        'effective_date' => 'date',
        'expiry_date' => 'date',
    ];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function clauses(): HasMany
    {
        return $this->hasMany(ContractClause::class, 'contract_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ContractVersion::class, 'contract_id');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ContractSignature::class, 'contract_id');
    }
}
