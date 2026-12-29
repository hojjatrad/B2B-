<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class HsCode extends TradeModel
{
    protected $table = 'trade_hs_codes';

    protected $fillable = [
        'code', 'code_ir', 'description_fa', 'description_en', 'duty_rate', 'notes',
    ];

    protected $casts = ['duty_rate' => 'decimal:2'];

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'hs_code_id');
    }
}
