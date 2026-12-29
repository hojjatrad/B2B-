<?php

namespace App\Trade\Models;

class FxLock extends TradeModel
{
    protected $table = 'trade_fx_locks';

    public $timestamps = false;
    protected $fillable = ['deal_id', 'pair', 'rate', 'locked_at', 'valid_until', 'source'];

    protected $casts = ['rate' => 'decimal:6', 'locked_at' => 'datetime', 'valid_until' => 'datetime'];
}
