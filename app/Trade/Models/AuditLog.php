<?php

namespace App\Trade\Models;

class AuditLog extends TradeModel
{
    protected $table = 'trade_audit_logs';

    public $timestamps = false;
    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'before', 'after', 'ip', 'created_at'];

    protected $casts = ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
}
