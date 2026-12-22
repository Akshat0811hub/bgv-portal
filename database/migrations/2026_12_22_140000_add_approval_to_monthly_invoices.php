<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('monthly_invoices') && ! Schema::hasColumn('monthly_invoices', 'approval_status')) {
            Schema::table('monthly_invoices', function (Blueprint $table) {
                $table->string('approval_status', 30)->default('Approved')->after('amount_paise')->index();
                $table->timestamp('approved_at')->nullable()->after('approval_status');
                $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('monthly_invoices') && Schema::hasColumn('monthly_invoices', 'approval_status')) {
            Schema::table('monthly_invoices', function (Blueprint $table) {
                $table->dropConstrainedForeignId('approved_by');
                $table->dropColumn(['approval_status', 'approved_at']);
            });
        }
    }
};
