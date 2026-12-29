<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * کاتالوگ: دسته‌بندی، کد HS، طرح مشخصات فنی، محصول، گواهینامه، ظرفیت.
 * قاعده: کد HS هرگز خودکار نهایی نمی‌شود (تأیید انسانی).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_hs_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 6)->unique();
            $table->string('code_ir', 8)->nullable()->unique();
            $table->string('description_fa')->nullable();
            $table->string('description_en')->nullable();
            $table->decimal('duty_rate', 6, 2)->nullable();
            $table->longText('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('trade_categories')->nullOnDelete();
            $table->string('name_fa');
            $table->string('name_en')->nullable();
            $table->string('slug')->unique();
            $table->foreignId('hs_code_id')->nullable()->constrained('trade_hs_codes')->nullOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('trade_spec_schemas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('trade_categories')->cascadeOnDelete();
            $table->string('name');
            $table->json('fields');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('trade_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('trade_categories')->cascadeOnDelete();
            $table->foreignId('hs_code_id')->nullable()->constrained('trade_hs_codes')->nullOnDelete();
            $table->string('title');
            $table->longText('description')->nullable();
            $table->decimal('price_min', 14, 2)->nullable();
            $table->decimal('price_max', 14, 2)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->decimal('moq', 12, 2)->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->enum('visibility', ['hidden', 'inquiry', 'public'])->default('hidden');
            $table->enum('status', ['draft', 'active', 'archived'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trade_product_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('trade_products')->cascadeOnDelete();
            $table->string('certificate');
            $table->string('issuer')->nullable();
            $table->string('number')->nullable();
            $table->date('expires_at')->nullable();
            $table->string('file_path')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_capacities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('trade_categories')->cascadeOnDelete();
            $table->decimal('capacity_monthly', 14, 2);
            $table->decimal('used_monthly', 14, 2)->default(0);
            $table->string('unit')->default('ton');
            $table->string('period')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_capacities');
        Schema::dropIfExists('trade_product_certificates');
        Schema::dropIfExists('trade_products');
        Schema::dropIfExists('trade_spec_schemas');
        Schema::dropIfExists('trade_categories');
        Schema::dropIfExists('trade_hs_codes');
    }
};
