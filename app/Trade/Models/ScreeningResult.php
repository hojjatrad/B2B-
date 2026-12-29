<?php

namespace App\Trade\Models;

class ScreeningResult extends TradeModel
{
    protected $table = 'trade_screening_results';

    protected $fillable = ['company_id', 'list_name', 'status', 'matched_party', 'detail', 'screened_at'];

    protected $casts = ['detail' => 'array', 'screened_at' => 'datetime'];
}
