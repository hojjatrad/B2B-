<?php

namespace App\Trade\Models;

class AllocationDecision extends TradeModel
{
    protected $table = 'trade_allocation_decisions';

    public $timestamps = false;
    protected $fillable = ['rfq_id', 'broker_id', 'chosen_quote_id', 'reason', 'alternatives', 'decided_at'];

    protected $casts = ['alternatives' => 'array', 'decided_at' => 'datetime'];
}
