<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisputeMessage extends TradeModel
{
    protected $table = 'trade_dispute_messages';

    public $timestamps = false;

    protected $fillable = ['dispute_id', 'author_id', 'body', 'attachment_path', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class, 'dispute_id');
    }
}
