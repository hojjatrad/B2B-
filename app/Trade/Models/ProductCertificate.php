<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductCertificate extends TradeModel
{
    protected $table = 'trade_product_certificates';

    protected $fillable = [
        'product_id', 'certificate', 'issuer', 'number', 'expires_at', 'file_path',
    ];

    protected $casts = ['expires_at' => 'date'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
