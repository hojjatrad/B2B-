<?php

namespace App\Trade\Models;

class MatchFeedback extends TradeModel
{
    protected $table = 'trade_match_feedback';

    public $timestamps = false;
    protected $fillable = ['match_id', 'broker_id', 'decision', 'reason', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
