<?php

namespace App\Trade\Models;

class Amendment extends TradeModel
{
    protected $table = 'trade_amendments';

    public $timestamps = false;
    protected $fillable = ['contract_id', 'number', 'title', 'payload', 'created_by', 'created_at'];

    protected $casts = ['number' => 'integer', 'payload' => 'array', 'created_at' => 'datetime'];
}
