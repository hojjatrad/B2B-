<?php

namespace App\Trade\Models;

class MessageAttachment extends TradeModel
{
    protected $table = 'trade_message_attachments';

    protected $fillable = ['message_id', 'file_path', 'file_name', 'file_hash', 'sanitized'];

    protected $casts = ['sanitized' => 'boolean'];
}
