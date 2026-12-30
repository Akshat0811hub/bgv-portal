<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('checks')) {
            return;
        }

        if (! DB::table('checks')->where('slug', 'bank_verification')->exists()) {
            $payload = [
                'name'       => 'Bank Verification',
                'slug'       => 'bank_verification',
                'schema'     => json_encode(config('checks.Bank Verification', [])),
                'active'     => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('checks', 'standard_price_paise')) {
                $payload['standard_price_paise'] = 15000;
            }
            DB::table('checks')->insert($payload);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('checks')) {
            DB::table('checks')->where('slug', 'bank_verification')->delete();
        }
    }
};
