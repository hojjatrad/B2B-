<?php

namespace App\Trade\Models;

class CompanyDocument extends TradeModel
{
    protected $table = 'trade_company_documents';

    protected $fillable = [
        'company_id', 'type', 'file_path', 'file_hash', 'issued_at', 'expires_at',
        'status', 'reviewer_id', 'reviewed_at', 'rejection_reason',
    ];

    protected $casts = [
        'issued_at' => 'date',
        'expires_at' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
