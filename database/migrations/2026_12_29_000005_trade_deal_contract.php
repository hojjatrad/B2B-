<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * معامله و قرارداد پشت‌به‌پشت.
 * قاعده: نسخهٔ امضاشده هرگز بازنویسی نمی‌شود؛ تغییر = نسخه/الحاقیهٔ جدید.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->nullable()->constrained('trade_rfqs')->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained('trade_quotes')->nullOnDelete();
            $table->foreignId('broker_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->enum('status', ['negotiating', 'contracting', 'signed', 'in_execution', 'delivered', 'closed', 'cancelled', 'disputed'])
                ->default('negotiating');
            $table->string('currency', 3)->default('USD');
            $table->decimal('buy_price', 14, 2)->default(0);
            $table->decimal('sell_price', 14, 2)->default(0);
            $table->decimal('margin', 14, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trade_deal_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->enum('role', ['buyer', 'supplier', 'broker']);
            // contract_id بعد از ساخت trade_contracts اضافه می‌شود (ترتیب FK).
            $table->unsignedBigInteger('contract_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('trade_allocation_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->foreignId('broker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chosen_quote_id')->nullable()->constrained('trade_quotes')->nullOnDelete();
            $table->longText('reason');
            $table->json('alternatives')->nullable();
            $table->timestamp('decided_at');
        });

        Schema::create('trade_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->enum('party_role', ['supply', 'sale']);
            $table->string('contract_number')->unique();
            $table->string('title');
            $table->string('language', 5)->default('fa');
            $table->enum('status', ['draft', 'pending_signature', 'signed', 'cancelled'])->default('draft');
            $table->timestamp('signed_at')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('file_path')->nullable();
            $table->string('hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('trade_contract_clauses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('trade_contracts')->cascadeOnDelete();
            $table->string('clause_key');
            $table->string('title');
            $table->longText('body_fa')->nullable();
            $table->longText('body_en')->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('trade_contract_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('trade_contracts')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('payload');
            $table->string('hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['contract_id', 'version']);
        });

        Schema::create('trade_contract_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('trade_contracts')->cascadeOnDelete();
            $table->foreignId('signer_company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('signer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('method', ['otp', 'certificate', 'manual'])->default('otp');
            $table->string('hash', 64)->nullable();
            $table->timestamp('signed_at');
            $table->string('ip', 45)->nullable();
        });

        Schema::create('trade_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('trade_contracts')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->json('payload');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['contract_id', 'number']);
        });

        Schema::table('trade_deal_parties', function (Blueprint $table) {
            $table->foreign('contract_id')->references('id')->on('trade_contracts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_amendments');
        Schema::dropIfExists('trade_contract_signatures');
        Schema::dropIfExists('trade_contract_versions');
        Schema::dropIfExists('trade_contract_clauses');
        Schema::dropIfExists('trade_contracts');
        Schema::dropIfExists('trade_allocation_decisions');
        Schema::dropIfExists('trade_deal_parties');
        Schema::dropIfExists('trade_deals');
    }
};
