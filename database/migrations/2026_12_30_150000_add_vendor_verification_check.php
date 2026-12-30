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

        $exists = DB::table('checks')->where('slug', 'vendor_verification')->exists();
        if (! $exists) {
            $schema = config('checks.Vendor Verification', []);
            $payload = [
                'name'       => 'Vendor Verification',
                'slug'       => 'vendor_verification',
                'schema'     => json_encode($schema),
                'active'     => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('checks', 'standard_price_paise')) {
                $payload['standard_price_paise'] = 50000;
            }
            DB::table('checks')->insert($payload);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('checks')) {
            DB::table('checks')->where('slug', 'vendor_verification')->delete();
        }
    }
};
