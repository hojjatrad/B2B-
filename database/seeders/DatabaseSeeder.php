<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * سیدر اصلی برنامهٔ میزبان — روی برنامهٔ پایه، فراخوانی سیدرهای تجارت را به seed() موجود اضافه کنید.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TradeRoleSeeder::class,
            TradeDemoSeeder::class,
        ]);
    }
}
