<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تقاضا: استعلام (RFQ) و اقلام و پیوست‌ها و تاریخچهٔ وضعیت.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_rfqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('category_id')->nullable()->constrained('trade_categories')->nullOnDelete();
            $table->foreignId('hs_code_id')->nullable()->constrained('trade_hs_codes')->nullOnDelete();
            $table->string('destination_country', 2)->nullable();
            $table->string('destination_port')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->string('incoterm')->nullable();
            $table->string('payment_terms')->nullable();
            $table->date('need_by')->nullable();
            $table->timestamp('quote_deadline')->nullable();
            $table->enum('confidentiality', ['normal', 'confidential', 'nda'])->default('normal');
            $table->enum('type', ['goods', 'service', 'freight'])->default('goods');
            $table->enum('status', ['draft', 'published', 'collecting', 'closed', 'expired', 'cancelled'])
                ->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trade_rfq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->string('title');
            $table->decimal('quantity', 14, 3);
            $table->string('unit')->default('ton');
            $table->decimal('tolerance_percent', 5, 2)->nullable();
            $table->json('spec')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('trade_rfq_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->string('file_path');
            $table->string('file_name');
            $table->string('file_hash', 64)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('mime')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('trade_rfq_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_rfq_status_history');
        Schema::dropIfExists('trade_rfq_attachments');
        Schema::dropIfExists('trade_rfq_items');
        Schema::dropIfExists('trade_rfqs');
    }
};
