<?php

namespace App\Trade\Models;

class Settlement extends TradeModel
{
    protected $table = 'trade_settlements';

    protected $fillable = ['company_id', 'deal_id', 'amount', 'currency', 'status', 'requested_at', 'paid_at', 'reference'];

    protected $casts = ['amount' => 'integer', 'requested_at' => 'datetime', 'paid_at' => 'datetime'];
}
