<?php

use App\Models\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('client_organizations', 'package_name')) {
            Schema::table('client_organizations', function (Blueprint $table) {
                $table->string('package_name', 120)->nullable()->after('name');
                $table->unsignedBigInteger('package_price_paise')->default(0)->after('package_name');
                $table->json('package_checks')->nullable()->after('package_price_paise');
            });
        }

        if (! Schema::hasColumn('checks', 'standard_price_paise')) {
            Schema::table('checks', function (Blueprint $table) {
                $table->unsignedBigInteger('standard_price_paise')->default(20000)->after('active');
            });
        }

        if (! Schema::hasColumn('cases', 'package_price_paise')) {
            Schema::table('cases', function (Blueprint $table) {
                $table->unsignedBigInteger('package_price_paise')->default(0)->after('status');
                $table->unsignedBigInteger('additional_price_paise')->default(0)->after('package_price_paise');
                $table->unsignedBigInteger('gst_paise')->default(0)->after('additional_price_paise');
                $table->unsignedBigInteger('total_price_paise')->default(0)->after('gst_paise');
            });
        }

        if (! Schema::hasColumn('case_checks', 'is_additional')) {
            Schema::table('case_checks', function (Blueprint $table) {
                $table->boolean('is_additional')->default(false)->after('status');
                $table->unsignedBigInteger('price_paise')->default(0)->after('is_additional');
            });
        }

        if (! Schema::hasTable('escalations')) {
            Schema::create('escalations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('client_organization_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('case_id')->nullable()->constrained('cases')->nullOnDelete();
                $table->unsignedTinyInteger('level')->default(1); // 1=SPOC, 2=VP Ops, 3=MD
                $table->string('contact_name', 120);
                $table->string('subject', 200);
                $table->text('message')->nullable();
                $table->string('status', 30)->default('Open')->index();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        // Seed default standard prices (in paise) for existing checks
        $defaultPrices = [
            'aadhaar_card'               => 20000,
            'pan_card'                   => 20000,
            'address_verification'       => 30000,
            'employment_verification_1'  => 25000,
            'employment_verification_2'  => 25000,
            'employment_verification_3'  => 25000,
            'employment_verification_4'  => 25000,
            'education_verification_1'   => 35000,
            'education_verification_2'   => 35000,
            'education_verification_3'   => 35000,
            'education_verification_4'   => 35000,
            'court_record_check'         => 20000,
            'police_verification'        => 40000,
            'reference_1'                => 15000,
            'reference_2'                => 15000,
            'global_database'            => 30000,
            'gap_analysis'               => 10000,
            'credit_history_check'       => 25000,
            'uan'                        => 15000,
            'social_media_screening'     => 25000,
            'directorship_check'         => 20000,
            'drug_panel_tests'           => 89900,
            'other_documents'            => 15000,
        ];

        foreach ($defaultPrices as $slug => $paise) {
            Check::where('slug', $slug)->update(['standard_price_paise' => $paise]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('escalations');
        if (Schema::hasColumn('case_checks', 'is_additional')) {
            Schema::table('case_checks', function (Blueprint $table) {
                $table->dropColumn(['is_additional', 'price_paise']);
            });
        }
        if (Schema::hasColumn('cases', 'package_price_paise')) {
            Schema::table('cases', function (Blueprint $table) {
                $table->dropColumn(['package_price_paise', 'additional_price_paise', 'gst_paise', 'total_price_paise']);
            });
        }
        if (Schema::hasColumn('checks', 'standard_price_paise')) {
            Schema::table('checks', function (Blueprint $table) {
                $table->dropColumn('standard_price_paise');
            });
        }
        if (Schema::hasColumn('client_organizations', 'package_name')) {
            Schema::table('client_organizations', function (Blueprint $table) {
                $table->dropColumn(['package_name', 'package_price_paise', 'package_checks']);
            });
        }
    }
};
