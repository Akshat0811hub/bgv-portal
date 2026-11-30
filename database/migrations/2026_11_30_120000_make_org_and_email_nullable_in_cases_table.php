<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->foreignId('client_organization_id')->nullable()->change();
            $table->string('candidate_email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->foreignId('client_organization_id')->nullable(false)->change();
            $table->string('candidate_email')->nullable(false)->change();
        });
    }
};
