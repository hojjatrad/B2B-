<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Match extends TradeModel
{
    protected $table = 'trade_matches';

    protected $fillable = [
        'rfq_id', 'company_id', 'hard_pass', 'score', 'rank', 'status',
        'ignored_reason', 'invited_by', 'invited_at',
    ];

    protected $casts = [
        'hard_pass' => 'boolean',
        'score' => 'decimal:2',
        'rank' => 'integer',
        'invited_at' => 'datetime',
    ];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function reasons(): HasMany
    {
        return $this->hasMany(MatchReason::class, 'match_id');
    }
}
