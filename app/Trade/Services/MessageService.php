<?php

namespace App\Trade\Services;

use App\Models\User;
use App\Trade\Models\Thread;
use App\Trade\Models\TradeMessage;
use InvalidArgumentException;

/**
 * اتاق معامله (بخش ۵.۸ سند): گفتگو/ساخت‌یافته، هرگز خریدار↔تأمین‌کننده مستقیم نیست.
 * هر پیام پیش از ثبت از فیلتر تماس رد می‌شود؛ تلاش برای تبادل تماس مسدود می‌شود.
 */
class MessageService
{
    public function __construct(private readonly AnonymityService $anonymity)
    {
    }

    public function post(Thread $thread, User $author, string $body): TradeMessage
    {
        if ($thread->status !== 'open') {
            throw new InvalidArgumentException('این اتاق بسته است.');
        }

        $result = $this->anonymity->sanitizeText($body);
        if ($result['flagged']) {
            throw new InvalidArgumentException(
                'پیام حاوی اطلاعات تماس احتمالی تشخیص داده شد و ارسال نشد. تبادل مستقیم تماس خارج از پلتفرم ممنوع است.'
            );
        }

        return TradeMessage::query()->create([
            'thread_id' => $thread->id,
            'author_id' => $author->id,
            'body' => trim($body),
            'created_at' => now(),
        ]);
    }
}
