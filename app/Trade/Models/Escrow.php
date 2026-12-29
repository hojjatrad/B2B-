<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Escrow extends TradeModel
{
    protected $table = 'trade_escrows';

    protected $fillable = [
        'deal_id', 'currency', 'amount', 'held_amount', 'released_amount', 'status',
    ];

    protected $casts = [
        'amount' => 'integer',
        'held_amount' => 'integer',
        'released_amount' => 'integer',
    ];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(EscrowMilestone::class, 'escrow_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(EscrowTransaction::class, 'escrow_id');
    }
}
