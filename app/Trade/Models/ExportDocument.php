<?php

namespace App\Trade\Models;

class ExportDocument extends TradeModel
{
    protected $table = 'trade_export_documents';

    protected $fillable = ['deal_id', 'type', 'number', 'reference', 'file_path', 'issued_at', 'expires_at', 'status'];

    protected $casts = ['issued_at' => 'date', 'expires_at' => 'date'];
}
