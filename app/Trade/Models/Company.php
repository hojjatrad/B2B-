<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends TradeModel
{
    use SoftDeletes;

    protected $table = 'trade_companies';

    protected $fillable = [
        'user_id', 'name', 'legal_name', 'country', 'national_id', 'economic_code',
        'registration_number', 'established_year', 'trade_license_no', 'trade_license_expiry',
        'tax_id', 'risk_level', 'verification_status', 'visibility', 'trust_score', 'notes',
    ];

    protected $casts = [
        'trade_license_expiry' => 'date',
        'established_year' => 'integer',
        'trust_score' => 'integer',
    ];

    public function documents()
    {
        return $this->hasMany(CompanyDocument::class, 'company_id');
    }

    public function members()
    {
        return $this->hasMany(CompanyMember::class, 'company_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'company_id');
    }
}
