<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * اتاق معامله: دو اتاق جدا (مدیر↔خریدار و مدیر↔تأمین‌کننده).
 * خریدار و تأمین‌کننده هرگز در یک اتاق نیستند؛ همهٔ پیام‌ها پیش‌از ثبت از فیلتر تماس می‌گذرند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->nullable()->constrained('trade_deals')->cascadeOnDelete();
            $table->foreignId('rfq_id')->nullable()->constrained('trade_rfqs')->cascadeOnDelete();
            $table->enum('party_role', ['buyer', 'supplier']);
            $table->string('title')->nullable();
            $table->enum('status', ['open', 'closed'])->default('open');
            $table->timestamps();
        });

        Schema::create('trade_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('trade_threads')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->longText('body');
            $table->timestamp('created_at');
        });

        Schema::create('trade_message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('trade_messages')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('file_hash', 64)->nullable();
            $table->boolean('sanitized')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_message_attachments');
        Schema::dropIfExists('trade_messages');
        Schema::dropIfExists('trade_threads');
    }
};
