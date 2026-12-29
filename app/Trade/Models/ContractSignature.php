<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractSignature extends TradeModel
{
    protected $table = 'trade_contract_signatures';

    public $timestamps = false;

    protected $fillable = [
        'contract_id', 'signer_company_id', 'signer_user_id', 'method', 'hash', 'signed_at', 'ip',
    ];

    protected $casts = ['signed_at' => 'datetime'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }

    public function signerCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'signer_company_id');
    }
}
