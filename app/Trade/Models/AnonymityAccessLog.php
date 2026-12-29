<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * لاگ غیرقابل‌حذف دسترسی به هویت واقعی تأمین‌کننده.
 */
class AnonymityAccessLog extends TradeModel
{
    protected $table = 'trade_anonymity_access_logs';

    public $timestamps = false;

    protected $fillable = ['map_id', 'user_id', 'action', 'reason', 'ip', 'user_agent', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function map(): BelongsTo
    {
        return $this->belongsTo(AnonymityMap::class, 'map_id');
    }
}
