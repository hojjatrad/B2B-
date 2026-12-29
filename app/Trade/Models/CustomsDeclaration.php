<?php

namespace App\Trade\Models;

class CustomsDeclaration extends TradeModel
{
    protected $table = 'trade_customs_declarations';

    protected $fillable = ['shipment_id', 'declaration_number', 'status', 'declared_value', 'duty_paid', 'submitted_at', 'cleared_at'];

    protected $casts = ['declared_value' => 'decimal:2', 'duty_paid' => 'decimal:2', 'submitted_at' => 'datetime', 'cleared_at' => 'datetime'];
}
