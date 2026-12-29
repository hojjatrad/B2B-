<?php

namespace App\Trade\Models;

class InsurancePolicy extends TradeModel
{
    protected $table = 'trade_insurance_policies';

    protected $fillable = ['shipment_id', 'insurer', 'policy_number', 'coverage', 'premium', 'currency', 'expires_at', 'file_path'];

    protected $casts = ['coverage' => 'decimal:2', 'premium' => 'decimal:2', 'expires_at' => 'date'];
}
