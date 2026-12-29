<?php

namespace App\Trade\Models;

class QuoteEvent extends TradeModel
{
    protected $table = 'trade_quote_events';

    public $timestamps = false;
    protected $fillable = ['quote_id', 'type', 'actor_id', 'meta', 'created_at'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];
}
