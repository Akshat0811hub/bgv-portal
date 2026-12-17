<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_organization_id')->constrained()->restrictOnDelete();
            $table->date('billing_month');
            $table->unsignedBigInteger('amount_paise');
            $table->timestamps();
            $table->unique(['client_organization_id', 'billing_month']);
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_id');
            $table->unique(['monthly_invoice_id', 'request_id']);
            $table->unsignedBigInteger('amount_paise');
            $table->date('received_on')->index();
            $table->timestamps();
        });

        Schema::table('client_organizations', function (Blueprint $table) {
            $table->string('hrms_token_hash', 64)->nullable()->unique();
        });

        Schema::create('hrms_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('cases')->nullOnDelete();
            $table->string('external_id', 64);
            $table->unique(['client_organization_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrms_imports');
        Schema::table('client_organizations', function (Blueprint $table) {
            $table->dropUnique(['hrms_token_hash']);
            $table->dropColumn('hrms_token_hash');
        });
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('monthly_invoices');
    }
};
