<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * حمل‌ونقل: محموله، رویدادها، اسناد، استعلام کرایه، بیمه.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('trade_deals')->cascadeOnDelete();
            $table->enum('mode', ['sea', 'air', 'road', 'rail'])->default('sea');
            $table->string('origin')->nullable();
            $table->string('destination')->nullable();
            $table->string('incoterm')->nullable();
            $table->enum('status', ['planning', 'booked', 'loaded', 'departed', 'in_transit', 'customs', 'delivered'])
                ->default('planning');
            $table->timestamp('etd')->nullable();
            $table->timestamp('eta')->nullable();
            $table->timestamp('actual_delivery')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_shipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('trade_shipments')->cascadeOnDelete();
            $table->string('event');
            $table->string('location')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->string('document_path')->nullable();
            $table->longText('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('trade_shipment_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('trade_shipments')->cascadeOnDelete();
            $table->enum('type', ['bl', 'awb', 'cmr', 'packing_list', 'commercial_invoice', 'coo', 'insurance', 'customs']);
            $table->string('file_path');
            $table->string('number')->nullable();
            $table->date('issued_at')->nullable();
            $table->enum('status', ['pending', 'verified', 'rejected', 'expired'])->default('pending');
            $table->timestamps();
        });

        Schema::create('trade_freight_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('trade_rfqs')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('trade_companies')->cascadeOnDelete();
            $table->enum('mode', ['sea', 'air', 'road', 'rail'])->default('sea');
            $table->decimal('price', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->unsignedSmallInteger('transit_days')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });

        Schema::create('trade_insurance_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained('trade_shipments')->cascadeOnDelete();
            $table->string('insurer');
            $table->string('policy_number');
            $table->decimal('coverage', 14, 2)->default(0);
            $table->decimal('premium', 14, 2)->default(0);
            $table->string('currency', 3)->default('USD');
            $table->date('expires_at')->nullable();
            $table->string('file_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_insurance_policies');
        Schema::dropIfExists('trade_freight_quotes');
        Schema::dropIfExists('trade_shipment_documents');
        Schema::dropIfExists('trade_shipment_events');
        Schema::dropIfExists('trade_shipments');
    }
};
