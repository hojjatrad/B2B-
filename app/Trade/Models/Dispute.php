<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispute extends TradeModel
{
    protected $table = 'trade_disputes';

    protected $fillable = [
        'deal_id', 'opened_by', 'reason', 'amount', 'status', 'resolution', 'opened_at', 'resolved_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'opened_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DisputeMessage::class, 'dispute_id');
    }
}
