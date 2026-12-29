<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rating extends TradeModel
{
    protected $table = 'trade_ratings';

    public $timestamps = false;

    protected $fillable = [
        'deal_id', 'rater_company_id', 'ratee_company_id', 'category', 'score', 'comment', 'created_at',
    ];

    protected $casts = ['score' => 'integer', 'created_at' => 'datetime'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function rater(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'rater_company_id');
    }

    public function ratee(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'ratee_company_id');
    }
}
