<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نقش‌ها و مجوزهای دامنهٔ تجارت (بخش ۷ سند).
 *
 * اگر برنامهٔ پایه از spatie/laravel-permission استفاده کند (جدول‌های roles/permissions)،
 * نقش‌ها و مجوزها ساخته می‌شوند؛ در غیر این صورت فقط در لاگ هشدار داده می‌شود تا
 * با سیستم مجوز موجود panalevps نگاشت شوند.
 */
class TradeRoleSeeder extends Seeder
{
    /** مجوزهای حساس دامنه — جدا از مجوزهای عادی CRUD. */
    public const PERMISSIONS = [
        'trade.rfq.publish' => 'انتشار استعلام',
        'trade.match.invite' => 'دعوت تأمین‌کننده در تطبیق',
        'trade.quote.send' => 'ارسال پیشنهاد بی‌نام به خریدار',
        'trade.identity.reveal' => 'افشای هویت تأمین‌کننده (دو‌نفره + با دلیل)',
        'trade.escrow.release' => 'آزادسازی وجه امانی (با تأیید دوم)',
        'trade.contract.sign' => 'امضای قرارداد',
        'trade.compliance.decide' => 'تصمیم انطباق و KYB',
        'trade.finance.approve' => 'تأیید مالی و تسویه',
    ];

    /** نقش → مجوزها */
    public const ROLES = [
        'buyer' => [],
        'supplier' => [],
        'broker' => ['trade.rfq.publish', 'trade.match.invite', 'trade.quote.send', 'trade.contract.sign'],
        'compliance' => ['trade.compliance.decide'],
        'finance' => ['trade.escrow.release', 'trade.finance.approve'],
        'logistics' => [],
        'arbitrator' => [],
        'admin' => ['*'],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            $this->command?->warn(
                'جدول roles/permissions یافت نشد؛ نقش‌های تجارت را با سیستم مجوز panalevps نگاشت کنید: '
                . implode('، ', array_keys(self::ROLES))
            );

            return;
        }

        $guard = 'web';
        $now = now();

        foreach (self::PERMISSIONS as $name => $label) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name, 'guard_name' => $guard],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }

        foreach (self::ROLES as $role => $permissions) {
            DB::table('roles')->updateOrInsert(
                ['name' => $role, 'guard_name' => $guard],
                ['created_at' => $now, 'updated_at' => $now]
            );

            $roleId = DB::table('roles')->where('name', $role)->where('guard_name', $guard)->value('id');
            $names = $permissions === ['*'] ? array_keys(self::PERMISSIONS) : $permissions;

            if ($names && Schema::hasTable('role_has_permissions')) {
                $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
                foreach ($ids as $permissionId) {
                    DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }
    }
}
