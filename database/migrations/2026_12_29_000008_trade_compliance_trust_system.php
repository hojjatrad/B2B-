<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * انطباق، اعتماد، هوش و سیستم.
 * قاعده: خروجی AI اثر حقوقی/مالی ندارد؛ همه‌چیز قابل ممیزی است.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_document_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('country', 2)->nullable();
            $table->foreignId('hs_code_id')->nullable()->constrained('trade_hs_codes')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('trade_categories')->nullOnDelete();
            $table->string('document_type');
            $table->boolean('required')->default(true);
            $table->string('source')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_compliance_checks', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('type');
            $table->enum('status', ['pending', 'pass', 'flag', 'fail'])->default('pending');
            $table->json('detail')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('trade_export_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->string('type');
            $table->string('number')->nullable();
            $table->string('reference')->nullable();
            $table->string('file_path')->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->enum('status', ['pending', 'verified', 'rejected', 'expired'])->default('pending');
            $table->timestamps();
        });

        Schema::create('trade_customs_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('trade_shipments')->cascadeOnDelete();
            $table->string('declaration_number')->nullable();
            $table->enum('status', ['draft', 'submitted', 'assessed', 'cleared', 'held'])->default('draft');
            $table->decimal('declared_value', 14, 2)->default(0);
            $table->decimal('duty_paid', 14, 2)->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->foreignId('opened_by')->constrained('users')->cascadeOnDelete();
            $table->string('reason');
            $table->decimal('amount', 16, 0)->nullable();
            $table->enum('status', ['open', 'review', 'arbitration', 'resolved', 'closed'])->default('open');
            $table->longText('resolution')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_dispute_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispute_id')->constrained('trade_disputes')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->longText('body');
            $table->string('attachment_path')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('trade_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->foreignId('rater_company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('ratee_company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('category');
            $table->unsignedTinyInteger('score');
            $table->longText('comment')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('trade_performance_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('metric');
            $table->decimal('value', 10, 2)->default(0);
            $table->string('period')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_blocklist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('reason');
            $table->enum('severity', ['watch', 'conditional', 'banned'])->default('watch');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('trade_price_benchmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('trade_categories')->nullOnDelete();
            $table->foreignId('hs_code_id')->nullable()->constrained('trade_hs_codes')->nullOnDelete();
            $table->string('currency', 3)->default('USD');
            $table->decimal('median', 14, 2)->nullable();
            $table->decimal('p25', 14, 2)->nullable();
            $table->decimal('p75', 14, 2)->nullable();
            $table->unsignedInteger('sample_size')->default(0);
            $table->string('period')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('trade_ai_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->morphs('subject');
            $table->enum('status', ['queued', 'running', 'done', 'failed'])->default('queued');
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->longText('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('completed_at')->nullable();
        });

        Schema::create('trade_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->morphs('subject');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('trade_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->longText('body')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_notifications');
        Schema::dropIfExists('trade_audit_logs');
        Schema::dropIfExists('trade_ai_jobs');
        Schema::dropIfExists('trade_price_benchmarks');
        Schema::dropIfExists('trade_blocklist');
        Schema::dropIfExists('trade_performance_metrics');
        Schema::dropIfExists('trade_ratings');
        Schema::dropIfExists('trade_dispute_messages');
        Schema::dropIfExists('trade_disputes');
        Schema::dropIfExists('trade_customs_declarations');
        Schema::dropIfExists('trade_export_documents');
        Schema::dropIfExists('trade_compliance_checks');
        Schema::dropIfExists('trade_document_requirements');
    }
};
