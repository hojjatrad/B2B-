<?php

namespace App\Trade\Models;

class RfqStatusHistory extends TradeModel
{
    protected $table = 'trade_rfq_status_history';

    public $timestamps = false;
    protected $fillable = ['rfq_id', 'from_status', 'to_status', 'actor_id', 'reason', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
