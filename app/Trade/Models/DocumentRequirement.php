<?php

namespace App\Trade\Models;

class DocumentRequirement extends TradeModel
{
    protected $table = 'trade_document_requirements';

    protected $fillable = ['country', 'hs_code_id', 'category_id', 'document_type', 'required', 'source', 'updated_at'];

    protected $casts = ['required' => 'boolean', 'updated_at' => 'datetime'];
}
