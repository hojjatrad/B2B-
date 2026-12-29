<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EscrowMilestone extends TradeModel
{
    protected $table = 'trade_escrow_milestones';

    protected $fillable = [
        'escrow_id', 'name', 'amount', 'trigger_event', 'status',
        'released_by', 'released_at', 'due_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'released_at' => 'datetime',
        'due_at' => 'datetime',
    ];

    public function escrow(): BelongsTo
    {
        return $this->belongsTo(Escrow::class, 'escrow_id');
    }
}
