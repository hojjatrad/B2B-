<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * هویت: شرکت، مدارک، احراز، اعضا، حساب بانکی، غربالگری.
 * قاعده: هر شرکت می‌تواند چند کاربر با نقش‌های جدا داشته باشد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('country', 2)->default('IR');
            $table->string('national_id')->nullable()->index();
            $table->string('economic_code')->nullable();
            $table->string('registration_number')->nullable();
            $table->year('established_year')->nullable();
            $table->string('trade_license_no')->nullable();
            $table->date('trade_license_expiry')->nullable();
            $table->string('tax_id')->nullable();
            $table->enum('risk_level', ['L0', 'L1', 'L2', 'L3'])->default('L0');
            $table->enum('verification_status', ['pending', 'reviewing', 'verified', 'rejected'])->default('pending');
            $table->enum('visibility', ['hidden', 'inquiry', 'public'])->default('hidden');
            $table->unsignedTinyInteger('trust_score')->default(0);
            $table->longText('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trade_company_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->enum('type', [
                'trade_license', 'statute', 'official_gazette', 'vat_certificate',
                'id_document', 'ubo', 'apostille', 'bank_letter', 'other',
            ]);
            $table->string('file_path');
            $table->string('file_hash', 64)->nullable();
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->enum('status', ['pending', 'verified', 'rejected', 'expired'])->default('pending');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_company_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->unsignedTinyInteger('level')->default(0);
            $table->enum('status', ['submitted', 'reviewing', 'verified', 'rejected'])->default('submitted');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->longText('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_company_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['owner', 'manager', 'trader', 'finance', 'viewer'])->default('viewer');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
        });

        Schema::create('trade_company_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('bank_name');
            $table->string('iban')->nullable()->index();
            $table->string('account_name');
            $table->string('currency', 3)->default('IRT');
            $table->timestamp('verified_at')->nullable();
            $table->enum('status', ['pending', 'verified', 'rejected'])->default('pending');
            $table->timestamps();
        });

        Schema::create('trade_screening_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->string('list_name');
            $table->enum('status', ['clear', 'hit', 'review'])->default('review');
            $table->string('matched_party')->nullable();
            $table->json('detail')->nullable();
            $table->timestamp('screened_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_screening_results');
        Schema::dropIfExists('trade_company_bank_accounts');
        Schema::dropIfExists('trade_company_members');
        Schema::dropIfExists('trade_company_verifications');
        Schema::dropIfExists('trade_company_documents');
        Schema::dropIfExists('trade_companies');
    }
};
