<?php

namespace App\Trade\Models;

class Capacity extends TradeModel
{
    protected $table = 'trade_capacities';

    protected $fillable = ['company_id', 'category_id', 'capacity_monthly', 'used_monthly', 'unit', 'period'];

    protected $casts = ['capacity_monthly' => 'decimal:2', 'used_monthly' => 'decimal:2'];
}
