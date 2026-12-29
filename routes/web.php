<?php

use Illuminate\Support\Facades\Route;

/**
 * مسیر ریشهٔ برنامهٔ میزبان.
 * در برنامهٔ پایه (panalevps) این فایل از قبل هست؛ فقط دو خط آخر را به آن اضافه کنید
 * و کل فایل را کورکورانه overwrite نکنید.
 */
Route::get('/', fn () => redirect()->route('trade.broker.dashboard'));

require __DIR__ . '/trade.php';
