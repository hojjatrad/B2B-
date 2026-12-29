<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;

class ComplianceCheck extends TradeModel
{
    protected $table = 'trade_compliance_checks';

    protected $fillable = [
        'subject_type', 'subject_id', 'type', 'status', 'detail', 'checked_at', 'checked_by',
    ];

    protected $casts = ['detail' => 'array', 'checked_at' => 'datetime'];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
