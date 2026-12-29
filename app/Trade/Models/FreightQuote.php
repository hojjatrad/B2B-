<?php

namespace App\Trade\Models;

class FreightQuote extends TradeModel
{
    protected $table = 'trade_freight_quotes';

    protected $fillable = ['rfq_id', 'company_id', 'mode', 'price', 'currency', 'transit_days', 'valid_until', 'status'];

    protected $casts = ['price' => 'decimal:2', 'transit_days' => 'integer', 'valid_until' => 'datetime'];
}
