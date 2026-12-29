<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends TradeModel
{
    use SoftDeletes;

    protected $table = 'trade_deals';

    protected $fillable = [
        'rfq_id', 'quote_id', 'broker_id', 'title', 'status', 'currency',
        'buy_price', 'sell_price', 'margin',
    ];

    protected $casts = [
        'buy_price' => 'decimal:2',
        'sell_price' => 'decimal:2',
        'margin' => 'decimal:2',
    ];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(DealParty::class, 'deal_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'deal_id');
    }

    public function escrow()
    {
        return $this->hasOne(Escrow::class, 'deal_id');
    }
}
