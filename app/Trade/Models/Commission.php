<?php

namespace App\Trade\Models;

class Commission extends TradeModel
{
    protected $table = 'trade_commissions';

    protected $fillable = ['deal_id', 'base_amount', 'rate', 'amount', 'currency', 'status', 'invoice_id'];

    protected $casts = ['base_amount' => 'integer', 'rate' => 'decimal:2', 'amount' => 'integer'];
}
