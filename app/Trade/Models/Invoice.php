<?php

namespace App\Trade\Models;

class Invoice extends TradeModel
{
    protected $table = 'trade_invoices';

    protected $fillable = ['deal_id', 'party_company_id', 'number', 'type', 'currency', 'subtotal', 'tax', 'total', 'status', 'issued_at', 'due_at', 'paid_at'];

    protected $casts = ['subtotal' => 'integer', 'tax' => 'integer', 'total' => 'integer', 'issued_at' => 'datetime', 'due_at' => 'datetime', 'paid_at' => 'datetime'];
}
