<?php

namespace App\Trade\Models;

class Blocklist extends TradeModel
{
    protected $table = 'trade_blocklist';

    public $timestamps = false;
    protected $fillable = ['company_id', 'reason', 'severity', 'starts_at', 'ends_at', 'created_by', 'created_at'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'created_at' => 'datetime'];
}
