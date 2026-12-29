<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentDocument extends TradeModel
{
    protected $table = 'trade_shipment_documents';

    protected $fillable = [
        'shipment_id', 'type', 'file_path', 'number', 'issued_at', 'status',
    ];

    protected $casts = ['issued_at' => 'date'];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }
}
