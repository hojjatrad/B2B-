<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends TradeModel
{
    use SoftDeletes;

    protected $table = 'trade_products';

    protected $fillable = [
        'company_id', 'category_id', 'hs_code_id', 'title', 'description', 'price_min',
        'price_max', 'currency', 'moq', 'lead_time_days', 'visibility', 'status',
    ];

    protected $casts = [
        'price_min' => 'decimal:2',
        'price_max' => 'decimal:2',
        'moq' => 'decimal:2',
        'lead_time_days' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(ProductCertificate::class, 'product_id');
    }
}
