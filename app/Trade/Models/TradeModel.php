<?php

namespace App\Trade\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * پایهٔ همهٔ مدل‌های دامنهٔ تجارت.
 * مبلغ‌ها عدد صحیح در واحد پول پایه هستند؛ دست‌کاری فقط از طریق سرویس مالی.
 */
abstract class TradeModel extends Model
{
    protected $guarded = ['id'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
    }
}
