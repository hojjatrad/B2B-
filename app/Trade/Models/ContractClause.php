<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractClause extends TradeModel
{
    protected $table = 'trade_contract_clauses';

    protected $fillable = [
        'contract_id', 'clause_key', 'title', 'body_fa', 'body_en', 'is_mandatory', 'sort',
    ];

    protected $casts = ['is_mandatory' => 'boolean', 'sort' => 'integer'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }
}
