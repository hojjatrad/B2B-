<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تطبیق و پیشنهاد بی‌نام.
 * قاعده: شمارهٔ پیشنهاد تصادفی و مستقل از ترتیب ثبت است.
 * قاعده: هر دسترسی به trade_anonymity_map در trade_anonymity_access_logs ثبت و غیرقابل‌حذف است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->boolean('hard_pass')->default(false);
            $table->decimal('score', 5, 2)->default(0);
            $table->unsignedInteger('rank')->nullable();
            $table->enum('status', ['candidate', 'invited', 'ignored', 'rejected'])->default('candidate');
            $table->string('ignored_reason')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invited_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_match_reasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('trade_matches')->cascadeOnDelete();
            $table->string('factor');
            $table->unsignedTinyInteger('weight')->default(0);
            $table->decimal('points', 5, 2)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('message')->nullable();
            $table->enum('status', ['pending', 'viewed', 'quoted', 'declined', 'expired'])->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_match_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('match_id')->constrained('trade_matches')->cascadeOnDelete();
            $table->foreignId('broker_id')->constrained('users')->cascadeOnDelete();
            $table->enum('decision', ['accepted', 'ignored', 'won', 'lost']);
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('trade_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('quote_number', 32)->unique();
            $table->string('currency', 3)->default('USD');
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('total_price', 14, 2)->default(0);
            $table->string('incoterm')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->string('payment_terms')->nullable();
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'sent', 'rejected', 'withdrawn', 'won', 'lost'])
                ->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('trade_quotes')->cascadeOnDelete();
            $table->foreignId('rfq_item_id')->nullable()->constrained('trade_rfq_items')->nullOnDelete();
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('quantity', 14, 3)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_quote_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('trade_quotes')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('payload');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['quote_id', 'version']);
        });

        Schema::create('trade_quote_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('trade_quotes')->cascadeOnDelete();
            $table->string('type');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('created_at');
        });

        // جدول حساس: نقشهٔ هویت واقعی → کد عمومی. دسترسی فقط با مجوز و با لاگ.
        Schema::create('trade_anonymity_map', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('trade_quotes')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('public_code', 32);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamp('created_at');
            $table->unique(['quote_id', 'company_id']);
        });

        Schema::create('trade_anonymity_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('map_id')->constrained('trade_anonymity_map')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('reason')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_anonymity_access_logs');
        Schema::dropIfExists('trade_anonymity_map');
        Schema::dropIfExists('trade_quote_events');
        Schema::dropIfExists('trade_quote_revisions');
        Schema::dropIfExists('trade_quote_items');
        Schema::dropIfExists('trade_quotes');
        Schema::dropIfExists('trade_match_feedback');
        Schema::dropIfExists('trade_invitations');
        Schema::dropIfExists('trade_match_reasons');
        Schema::dropIfExists('trade_matches');
    }
};
