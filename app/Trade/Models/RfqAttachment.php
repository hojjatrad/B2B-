<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqAttachment extends TradeModel
{
    protected $table = 'trade_rfq_attachments';

    protected $fillable = [
        'rfq_id', 'file_path', 'file_name', 'file_hash', 'size', 'mime', 'uploaded_by',
    ];

    protected $casts = ['size' => 'integer'];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }
}
