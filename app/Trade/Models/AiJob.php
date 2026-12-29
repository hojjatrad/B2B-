<?php

namespace App\Trade\Models;

class AiJob extends TradeModel
{
    protected $table = 'trade_ai_jobs';

    public $timestamps = false;
    protected $fillable = ['type', 'subject_type', 'subject_id', 'status', 'payload', 'result', 'error', 'created_by', 'created_at', 'completed_at'];

    protected $casts = ['payload' => 'array', 'result' => 'array', 'created_at' => 'datetime', 'completed_at' => 'datetime'];
}
