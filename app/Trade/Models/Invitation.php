<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invitation extends TradeModel
{
    protected $table = 'trade_invitations';

    protected $fillable = [
        'rfq_id', 'company_id', 'invited_by', 'message', 'status', 'expires_at',
    ];

    protected $casts = ['expires_at' => 'datetime'];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
