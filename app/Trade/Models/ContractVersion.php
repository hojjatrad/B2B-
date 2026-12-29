<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractVersion extends TradeModel
{
    protected $table = 'trade_contract_versions';

    public $timestamps = false;

    protected $fillable = ['contract_id', 'version', 'payload', 'hash', 'created_by', 'created_at'];

    protected $casts = ['version' => 'integer', 'payload' => 'array', 'created_at' => 'datetime'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }
}
