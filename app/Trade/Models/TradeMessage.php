<?php

namespace App\Trade\Models;

class TradeMessage extends TradeModel
{
    protected $table = 'trade_messages';

    public $timestamps = false;
    protected $fillable = ['thread_id', 'author_id', 'body', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
