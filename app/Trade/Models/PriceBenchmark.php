<?php

namespace App\Trade\Models;

class PriceBenchmark extends TradeModel
{
    protected $table = 'trade_price_benchmarks';

    public $timestamps = false;
    protected $fillable = ['category_id', 'hs_code_id', 'currency', 'median', 'p25', 'p75', 'sample_size', 'period', 'created_at'];

    protected $casts = ['median' => 'decimal:2', 'p25' => 'decimal:2', 'p75' => 'decimal:2', 'sample_size' => 'integer', 'created_at' => 'datetime'];
}
