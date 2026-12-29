<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends TradeModel
{
    protected $table = 'trade_categories';

    protected $fillable = [
        'parent_id', 'name_fa', 'name_en', 'slug', 'hs_code_id', 'sort', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean', 'sort' => 'integer'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function hsCode(): BelongsTo
    {
        return $this->belongsTo(HsCode::class, 'hs_code_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
