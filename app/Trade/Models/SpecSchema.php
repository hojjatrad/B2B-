<?php

namespace App\Trade\Models;

class SpecSchema extends TradeModel
{
    protected $table = 'trade_spec_schemas';

    protected $fillable = ['category_id', 'name', 'fields', 'is_active'];

    protected $casts = ['fields' => 'array', 'is_active' => 'boolean'];
}
