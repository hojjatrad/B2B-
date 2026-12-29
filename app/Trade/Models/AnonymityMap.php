<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * جدول حساس نقشهٔ هویت. هر دسترسی باید با AnonymityService و با لاگ انجام شود.
 */
class AnonymityMap extends TradeModel
{
    protected $table = 'trade_anonymity_map';

    public $timestamps = false;

    protected $fillable = ['quote_id', 'company_id', 'public_code', 'display_order', 'created_at'];

    protected $casts = ['display_order' => 'integer', 'created_at' => 'datetime'];

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(AnonymityAccessLog::class, 'map_id');
    }
}
