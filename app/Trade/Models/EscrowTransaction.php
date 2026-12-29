<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * تنها نقطهٔ جابه‌جایی پول. هر تراکنش یک کلید یکتا دارد.
 */
class EscrowTransaction extends TradeModel
{
    protected $table = 'trade_escrow_transactions';

    public $timestamps = false;

    protected $fillable = [
        'escrow_id', 'milestone_id', 'direction', 'amount', 'idempotency_key',
        'reference', 'actor_id', 'created_at',
    ];

    protected $casts = ['amount' => 'integer', 'created_at' => 'datetime'];

    public function escrow(): BelongsTo
    {
        return $this->belongsTo(Escrow::class, 'escrow_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(EscrowMilestone::class, 'milestone_id');
    }
}
