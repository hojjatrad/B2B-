<?php

namespace App\Trade\Models;

class Thread extends TradeModel
{
    protected $table = 'trade_threads';

    protected $fillable = ['deal_id', 'rfq_id', 'party_role', 'title', 'status'];

}
