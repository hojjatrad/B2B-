<?php

namespace App\Trade\Models;

class PerformanceMetric extends TradeModel
{
    protected $table = 'trade_performance_metrics';

    protected $fillable = ['company_id', 'metric', 'value', 'period', 'computed_at'];

    protected $casts = ['value' => 'decimal:2', 'computed_at' => 'datetime'];
}
