<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Quote extends TradeModel
{
    protected $table = 'trade_quotes';

    protected $fillable = [
        'rfq_id', 'company_id', 'quote_number', 'currency', 'unit_price', 'total_price',
        'incoterm', 'lead_time_days', 'valid_until', 'payment_terms', 'status',
        'submitted_at', 'sent_at', 'won_at',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
        'lead_time_days' => 'integer',
        'valid_until' => 'datetime',
        'submitted_at' => 'datetime',
        'sent_at' => 'datetime',
        'won_at' => 'datetime',
    ];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class, 'quote_id');
    }

    public function anonymity(): HasOne
    {
        return $this->hasOne(AnonymityMap::class, 'quote_id');
    }
}
