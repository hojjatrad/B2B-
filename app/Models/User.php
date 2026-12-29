<?php

namespace App\Models;

use App\Trade\Models\Company;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * کاربر پایهٔ برنامه (در panalevps همین مدل با نقش‌ها/مجوزهای موجود توسعه یافته است).
 * این نسخهٔ حداقلی برای اجرای مستقل اسکلت تجارت است.
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    /** شرکت‌های کاربر در دامنهٔ تجارت (خریدار/تأمین‌کننده). */
    public function tradeCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'trade_company_members', 'user_id', 'company_id')
            ->withPivot('role', 'is_active')
            ->withTimestamps();
    }
}
