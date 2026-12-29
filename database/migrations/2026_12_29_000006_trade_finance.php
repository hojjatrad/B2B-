<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مالی: امانی، مراحل آزادسازی، تراکنش، کمیسیون، فاکتور، تسویه، قفل نرخ ارز.
 * قاعده: هر تراکنش کلید یکتا (idempotency_key) دارد؛ هیچ کنترلری موجودی را مستقیم تغییر نمی‌دهد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_escrows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->string('currency', 3)->default('IRT');
            $table->decimal('amount', 16, 0)->default(0);
            $table->decimal('held_amount', 16, 0)->default(0);
            $table->decimal('released_amount', 16, 0)->default(0);
            $table->enum('status', ['open', 'funded', 'partially_released', 'released', 'closed'])->default('open');
            $table->timestamps();
        });

        Schema::create('trade_escrow_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_id')->constrained('trade_escrows')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('amount', 16, 0)->default(0);
            $table->string('trigger_event');
            $table->enum('status', ['pending', 'approved', 'released', 'cancelled'])->default('pending');
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_escrow_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_id')->constrained('trade_escrows')->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained('trade_escrow_milestones')->nullOnDelete();
            $table->enum('direction', ['debit', 'credit']);
            $table->decimal('amount', 16, 0);
            $table->string('idempotency_key', 128)->unique();
            $table->string('reference')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('trade_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->decimal('base_amount', 16, 0)->default(0);
            $table->decimal('rate', 5, 2)->default(0);
            $table->decimal('amount', 16, 0)->default(0);
            $table->string('currency', 3)->default('IRT');
            $table->enum('status', ['estimated', 'invoiced', 'paid'])->default('estimated');
            // invoice_id بعد از ساخت trade_invoices اضافه می‌شود (ترتیب FK).
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('trade_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->nullable()->constrained('trade_deals')->nullOnDelete();
            $table->foreignId('party_company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('number')->unique();
            $table->enum('type', ['sale', 'purchase', 'commission', 'service']);
            $table->string('currency', 3)->default('IRT');
            $table->decimal('subtotal', 16, 0)->default(0);
            $table->decimal('tax', 16, 0)->default(0);
            $table->decimal('total', 16, 0)->default(0);
            $table->enum('status', ['draft', 'issued', 'paid', 'overdue', 'cancelled'])->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('trade_deals')->nullOnDelete();
            $table->decimal('amount', 16, 0);
            $table->string('currency', 3)->default('IRT');
            $table->enum('status', ['requested', 'approved', 'paid', 'overdue'])->default('requested');
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_fx_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->string('pair', 7);
            $table->decimal('rate', 18, 6);
            $table->timestamp('locked_at');
            $table->timestamp('valid_until');
            $table->string('source')->nullable();
            $table->timestamps();
        });

        Schema::table('trade_commissions', function (Blueprint $table) {
            $table->foreign('invoice_id')->references('id')->on('trade_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_fx_locks');
        Schema::dropIfExists('trade_settlements');
        Schema::dropIfExists('trade_invoices');
        Schema::dropIfExists('trade_commissions');
        Schema::dropIfExists('trade_escrow_transactions');
        Schema::dropIfExists('trade_escrow_milestones');
        Schema::dropIfExists('trade_escrows');
    }
};
