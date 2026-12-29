<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rfq extends TradeModel
{
    use SoftDeletes;

    protected $table = 'trade_rfqs';

    protected $fillable = [
        'buyer_company_id', 'title', 'category_id', 'hs_code_id', 'destination_country',
        'destination_port', 'currency', 'incoterm', 'payment_terms', 'need_by',
        'quote_deadline', 'confidentiality', 'type', 'status', 'published_at', 'created_by',
    ];

    protected $casts = [
        'need_by' => 'date',
        'quote_deadline' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'buyer_company_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RfqItem::class, 'rfq_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RfqAttachment::class, 'rfq_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(Match::class, 'rfq_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'rfq_id');
    }
}
