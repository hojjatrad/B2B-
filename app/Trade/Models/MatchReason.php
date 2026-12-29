<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchReason extends TradeModel
{
    protected $table = 'trade_match_reasons';

    protected $fillable = ['match_id', 'factor', 'weight', 'points', 'note'];

    protected $casts = ['weight' => 'integer', 'points' => 'decimal:2'];

    public function match(): BelongsTo
    {
        return $this->belongsTo(Match::class, 'match_id');
    }
}
