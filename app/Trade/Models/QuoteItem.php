<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteItem extends TradeModel
{
    protected $table = 'trade_quote_items';

    protected $fillable = [
        'quote_id', 'rfq_item_id', 'unit_price', 'quantity', 'note',
    ];

    protected $casts = ['unit_price' => 'decimal:2', 'quantity' => 'decimal:3'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id');
    }

    public function rfqItem(): BelongsTo
    {
        return $this->belongsTo(RfqItem::class, 'rfq_item_id');
    }
}
