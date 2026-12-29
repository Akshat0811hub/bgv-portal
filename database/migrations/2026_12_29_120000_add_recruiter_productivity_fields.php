<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cases', 'joining_date')) {
            Schema::table('cases', function (Blueprint $table) {
                $table->date('joining_date')->nullable()->after('case_start_date');
                $table->string('priority', 20)->default('Normal')->index()->after('joining_date');
                $table->unsignedSmallInteger('tat_days')->default(7)->after('priority');
                $table->string('tracking_token', 64)->nullable()->unique()->after('tat_days');
            });
        }

        // Backfill tracking tokens for existing cases
        DB::table('cases')->whereNull('tracking_token')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                DB::table('cases')->where('id', $row->id)->update([
                    'tracking_token' => Str::random(32),
                ]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('cases', 'joining_date')) {
            Schema::table('cases', function (Blueprint $table) {
                $table->dropUnique(['tracking_token']);
                $table->dropIndex(['priority']);
                $table->dropColumn(['joining_date', 'priority', 'tat_days', 'tracking_token']);
            });
        }
    }
};
