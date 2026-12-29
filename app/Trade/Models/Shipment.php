<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends TradeModel
{
    protected $table = 'trade_shipments';

    protected $fillable = [
        'deal_id', 'mode', 'origin', 'destination', 'incoterm', 'status',
        'etd', 'eta', 'actual_delivery',
    ];

    protected $casts = [
        'etd' => 'datetime',
        'eta' => 'datetime',
        'actual_delivery' => 'datetime',
    ];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class, 'shipment_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ShipmentDocument::class, 'shipment_id');
    }
}
