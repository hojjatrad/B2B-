<?php

namespace App\Trade\Models;

class CompanyVerification extends TradeModel
{
    protected $table = 'trade_company_verifications';

    protected $fillable = ['company_id', 'level', 'status', 'reviewer_id', 'submitted_at', 'decided_at', 'notes'];

    protected $casts = ['level' => 'integer', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
}
