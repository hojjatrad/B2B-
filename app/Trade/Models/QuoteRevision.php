<?php

namespace App\Trade\Models;

class QuoteRevision extends TradeModel
{
    protected $table = 'trade_quote_revisions';

    public $timestamps = false;
    protected $fillable = ['quote_id', 'version', 'payload', 'created_by', 'created_at'];

    protected $casts = ['version' => 'integer', 'payload' => 'array', 'created_at' => 'datetime'];
}
