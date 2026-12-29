<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentEvent extends TradeModel
{
    protected $table = 'trade_shipment_events';

    public $timestamps = false;

    protected $fillable = [
        'shipment_id', 'event', 'location', 'occurred_at', 'document_path', 'note', 'created_by', 'created_at',
    ];

    protected $casts = ['occurred_at' => 'datetime', 'created_at' => 'datetime'];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
