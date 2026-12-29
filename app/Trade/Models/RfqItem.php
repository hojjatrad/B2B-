<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RfqItem extends TradeModel
{
    protected $table = 'trade_rfq_items';

    protected $fillable = [
        'rfq_id', 'title', 'quantity', 'unit', 'tolerance_percent', 'spec', 'sort',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'tolerance_percent' => 'decimal:2',
        'spec' => 'array',
        'sort' => 'integer',
    ];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(QuoteItem::class, 'rfq_item_id');
    }
}
