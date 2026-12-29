<?php

namespace App\Trade\Models;

class TradeNotification extends TradeModel
{
    protected $table = 'trade_notifications';

    public $timestamps = false;
    protected $fillable = ['user_id', 'type', 'title', 'body', 'data', 'read_at', 'created_at'];

    protected $casts = ['data' => 'array', 'read_at' => 'datetime'];
}
