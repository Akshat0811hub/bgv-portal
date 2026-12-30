<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('excel_import_batches')) {
            Schema::create('excel_import_batches', function (Blueprint $table) {
                $table->id();
                $table->string('file_name', 255);
                $table->string('sheet_name', 120)->nullable();
                $table->unsignedBigInteger('client_organization_id')->nullable()->index();
                $table->unsignedBigInteger('imported_by')->nullable()->index();
                $table->unsignedInteger('cases_count')->default(0);
                $table->json('detected_checks')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('cases') && ! Schema::hasColumn('cases', 'import_batch_id')) {
            Schema::table('cases', function (Blueprint $table) {
                $table->unsignedBigInteger('import_batch_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cases') && Schema::hasColumn('cases', 'import_batch_id')) {
            Schema::table('cases', function (Blueprint $table) {
                $table->dropColumn('import_batch_id');
            });
        }
        Schema::dropIfExists('excel_import_batches');
    }
};
