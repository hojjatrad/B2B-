<?php

namespace Database\Seeders;

use App\Trade\Models\Category;
use App\Trade\Models\HsCode;
use Illuminate\Database\Seeder;

/**
 * دادهٔ پایهٔ شروع (بخش ۱۷ سند — پیشنهاد ۳ دستهٔ اول):
 * مصالح/فولاد، مواد غذایی بسته‌بندی‌شده، محصولات پتروشیمی.
 * کد HS نهایی هرگز خودکار نیست؛ این‌ها ردیف‌های مرجع قابل ویرایش توسط کارشناس‌اند.
 */
class TradeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $hsCodes = [
            ['code' => '720810', 'code_ir' => '72081000', 'description_fa' => 'ورق فولاد نورد گرم', 'description_en' => 'Hot-rolled flat steel', 'duty_rate' => 4.00],
            ['code' => '151211', 'code_ir' => '15121100', 'description_fa' => 'روغن آفتابگردان', 'description_en' => 'Sunflower-seed oil', 'duty_rate' => 5.00],
            ['code' => '390110', 'code_ir' => '39011000', 'description_fa' => 'پلی‌اتیلن', 'description_en' => 'Polyethylene', 'duty_rate' => 6.00],
        ];

        $created = [];
        foreach ($hsCodes as $row) {
            $created[$row['code']] = HsCode::query()->firstOrCreate(['code' => $row['code']], $row);
        }

        $categories = [
            ['name_fa' => 'مصالح ساختمانی و فولاد', 'name_en' => 'Construction & Steel', 'slug' => 'steel', 'code' => '720810'],
            ['name_fa' => 'مواد غذایی بسته‌بندی‌شده', 'name_en' => 'Packaged Food', 'slug' => 'packaged-food', 'code' => '151211'],
            ['name_fa' => 'پتروشیمی و پلیمر', 'name_en' => 'Petrochemicals & Polymers', 'slug' => 'petrochemical', 'code' => '390110'],
        ];

        foreach ($categories as $index => $row) {
            Category::query()->firstOrCreate(
                ['slug' => $row['slug']],
                [
                    'name_fa' => $row['name_fa'],
                    'name_en' => $row['name_en'],
                    'hs_code_id' => $created[$row['code']]->id,
                    'sort' => $index + 1,
                    'is_active' => true,
                ]
            );
        }
    }
}
