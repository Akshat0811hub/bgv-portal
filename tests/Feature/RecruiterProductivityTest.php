<?php

namespace Tests\Feature;

use App\Mail\CaseCompletedMail;
use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecruiterProductivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_csv_case_creation_sets_joining_date_priority_and_tracking_token(): void
    {
        $org = ClientOrganization::create(['name' => 'FastHire Corp']);
        $client = User::create([
            'name'                   => 'Recruiter',
            'email'                  => 'recruiter@fasthire.test',
            'password'               => 'password123',
            'role'                   => 'organization',
            'is_verified'            => true,
            'client_organization_id' => $org->id,
        ]);
        $slug = Check::where('active', true)->value('slug');

        $csvContent = "candidate_name,candidate_email,candidate_phone,candidate_father_name,joining_date,priority\n"
            . "Rohan Kapoor,rohan@example.test,+919811112222,Vikram Kapoor,2027-01-10,Urgent\n"
            . "Meera Joshi,meera@example.test,+919822223333,Anil Joshi,2027-01-25,Normal\n";
        $csv = UploadedFile::fake()->createWithContent('candidates.csv', $csvContent);

        $this->actingAs($client)->post(route('client.cases.bulk'), [
            'bulk_csv' => $csv,
            'checks'   => [$slug],
            'tat_days' => 5,
        ])->assertRedirect(route('client.cases.index'))->assertSessionHas('success');

        $this->assertDatabaseCount('cases', 2);
        $rohan = Cases::where('candidate_name', 'Rohan Kapoor')->firstOrFail();
        $this->assertSame('Urgent', $rohan->priority);
        $this->assertSame('2027-01-10', $rohan->joining_date->toDateString());
        $this->assertSame(5, $rohan->tat_days);
        $this->assertNotEmpty($rohan->tracking_token);

        // Urgent filter works
        $this->get(route('client.cases.index', ['priority' => 'Urgent']))
            ->assertOk()->assertSee('Rohan Kapoor')->assertDontSee('Meera Joshi');
    }

    public function test_live_progress_tracker_is_public_and_tat_overdue_works(): void
    {
        $org = ClientOrganization::create(['name' => 'Track Corp']);
        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-track@example.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);
        $case = Cases::create([
            'case_number'            => 'OV-2026-TRK01',
            'client_organization_id' => $org->id,
            'created_by'             => $admin->id,
            'candidate_name'         => 'Tracked Candidate',
            'status'                 => 'In Progress',
            'case_start_date'        => today()->subDays(10),
            'tat_days'               => 7,
            'priority'               => 'Urgent',
        ]);
        $case->checks()->create(['check_type' => 'aadhaar_card', 'status' => 'Clear']);
        $case->checks()->create(['check_type' => 'pan_card', 'status' => 'Pending']);

        $tat = $case->tatInfo();
        $this->assertTrue($tat['is_overdue']);
        $this->assertSame('Overdue +3d', $tat['label']);

        // Public tracker works with NO login
        $this->get(route('cases.track', $case->tracking_token))
            ->assertOk()
            ->assertSee('Tracked Candidate')
            ->assertSee('OV-2026-TRK01')
            ->assertSee('Overdue +3d')
            ->assertSee('1 of 2 Checks Completed');
    }

    public function test_admin_can_email_report_to_client_and_bulk_download_zip(): void
    {
        Mail::fake();
        $org = ClientOrganization::create(['name' => 'Zip Corp']);
        $client = User::create([
            'name'                   => 'Client HR',
            'email'                  => 'hr@zipcorp.test',
            'password'               => 'password123',
            'role'                   => 'organization',
            'is_verified'            => true,
            'client_organization_id' => $org->id,
        ]);
        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-zip@example.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);
        $case = Cases::create([
            'case_number'            => 'OV-2026-ZIP01',
            'client_organization_id' => $org->id,
            'created_by'             => $client->id,
            'candidate_name'         => 'Zip Candidate',
            'status'                 => 'Completed - Green (Clear)',
            'case_start_date'        => today(),
        ]);
        $case->checks()->create(['check_type' => 'pan_card', 'status' => 'Clear']);

        // 1-click Email Report to Client
        $this->actingAs($admin)->post(route('admin.cases.email-report', $case))
            ->assertRedirect()->assertSessionHas('success');
        Mail::assertSent(CaseCompletedMail::class, fn ($m) => $m->hasTo('hr@zipcorp.test'));

        // Bulk PDF ZIP download
        $response = $this->post(route('admin.cases.bulk-report'), [
            'case_ids' => [$case->id],
        ]);
        $response->assertOk();
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('Content-Type'));
    }

    public function test_smart_excel_xlsx_import_auto_detects_checks_and_preserves_sheet_status(): void
    {
        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-xlsx@orbitverify.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);

        $xlsxPath = $this->createMinimalXlsx([
            ['S.No.', 'Case Rec', 'Case Closed', 'Name', 'DOB', 'Contact', 'Address', 'Physical Address Verifiaction', 'CRC', 'Status', 'Remark'],
            ['1', '25-Sep-2026', '29-Sep-2026', 'N Ramesh', '01-Jan-62', '9980722297', '1st Main 21st Cross, Bangalore 560064', 'Done', 'NA', 'Report Shared', 'Payment Done'],
            ['2', '29-Oct-2026', '', 'Sunaina Roy', '', '8638036166', 'KDN Homes Bangalore 560076', 'In Progress', 'Done', 'WIP', 'Follow up'],
        ]);

        try {
            $upload = new UploadedFile($xlsxPath, 'Book1.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $response = $this->actingAs($admin)->post(route('admin.cases.bulk'), [
                'new_organization_name' => 'BetaCura Health Pvt Ltd',
                'bulk_csv'              => $upload,
                'status_mode'           => 'from_sheet',
                'tat_days'              => 7,
            ]);

            $response->assertRedirect(route('admin.cases.index'));
            $response->assertSessionHas('success');

            $createdOrg = ClientOrganization::where('name', 'BetaCura Health Pvt Ltd')->firstOrFail();

            // Row 1: N Ramesh -> Done + Report Shared, CRC = NA (skipped!)
            $ramesh = Cases::where('candidate_name', 'N Ramesh')->with('checks')->firstOrFail();
            $this->assertSame($createdOrg->id, $ramesh->client_organization_id);
            $this->assertSame('Completed - Green (Clear)', $ramesh->status);
            $this->assertSame('2026-09-25', $ramesh->case_start_date->toDateString());
            $this->assertSame('2026-09-29', $ramesh->report_closed_date->toDateString());
            $this->assertSame('9980722297', $ramesh->candidate_phone);
            $this->assertSame('Payment Done', $ramesh->admin_notes);
            $this->assertCount(1, $ramesh->checks);

            $addrCheck = $ramesh->checks->first();
            $this->assertSame('address_verification', $addrCheck->check_type);
            $this->assertSame('Clear', $addrCheck->status);
            $this->assertSame('Physical verification', $addrCheck->form_data['_self']['verificationMode'] ?? null);
            $this->assertSame('560064', $addrCheck->form_data['Current Address']['pincode'] ?? null);

            // Row 2: Sunaina Roy -> Address In Progress + CRC Done => Case In Progress
            $sunaina = Cases::where('candidate_name', 'Sunaina Roy')->with('checks')->firstOrFail();
            $this->assertSame('In Progress', $sunaina->status);
            $this->assertNull($sunaina->report_closed_date);
            $this->assertCount(2, $sunaina->checks);
            $this->assertSame('In Progress', $sunaina->checks->firstWhere('check_type', 'address_verification')->status);
            $this->assertSame('Clear', $sunaina->checks->firstWhere('check_type', 'court_record_check')->status);
        } finally {
            @unlink($xlsxPath);
        }
    }

    public function test_smart_excel_importer_skips_na_and_blank_checks_and_flags_confusing_values(): void
    {
        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-na@orbitverify.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);

        // Case 1: Unclear value ("Maybe later") under CRC should stop import with clear error and 0 cases created
        $confusingPath = $this->createMinimalXlsx([
            ['Name', 'Contact', 'Physical Address Verification', 'CRC', 'PAN'],
            ['Rajanna', '9845870829', 'Done', 'Maybe later', 'NA'],
        ]);

        try {
            $upload = new UploadedFile($confusingPath, 'confusing.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $response = $this->actingAs($admin)->post(route('admin.cases.bulk'), [
                'bulk_csv'    => $upload,
                'status_mode' => 'from_sheet',
            ]);

            $response->assertSessionHasErrors('bulk_csv');
            $this->assertStringContainsString('Row 2 (Rajanna)', session('errors')->first('bulk_csv'));
            $this->assertStringContainsString('Maybe later', session('errors')->first('bulk_csv'));
            $this->assertDatabaseCount('cases', 0);
        } finally {
            @unlink($confusingPath);
        }

        // Case 2: All-NA row should stop import with clear error and 0 cases created
        $allNaPath = $this->createMinimalXlsx([
            ['Name', 'Contact', 'Physical Address Verification', 'CRC'],
            ['Prakash', '6362168946', 'NA', 'Not Required'],
        ]);

        try {
            $upload = new UploadedFile($allNaPath, 'allna.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $response = $this->actingAs($admin)->post(route('admin.cases.bulk'), [
                'bulk_csv'    => $upload,
                'status_mode' => 'from_sheet',
            ]);

            $response->assertSessionHasErrors('bulk_csv');
            $this->assertStringContainsString('Row 2 (Prakash)', session('errors')->first('bulk_csv'));
            $this->assertDatabaseCount('cases', 0);
        } finally {
            @unlink($allNaPath);
        }

        // Case 3: Blank cell when another check IS filled => skipped cleanly + .00 stripped + Vendor Verification auto-detected
        $selectivePath = $this->createMinimalXlsx([
            ['Name', 'Contact', 'Physical Address Verification', 'CRC', 'PAN', 'Aadhaar Card', 'Police Verification', 'Vendor Verification'],
            ['Candidate A', '9999999991.00', 'Done', 'NA', '', '123456789012.00', '456789.00', 'NA'],
            ['Candidate B', '9999999992.00', '', 'Pending', 'Not Applicable', 'NA', 'NA', 'Done'],
        ]);

        try {
            $upload = new UploadedFile($selectivePath, 'selective.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $this->actingAs($admin)->post(route('admin.cases.bulk'), [
                'bulk_csv'     => $upload,
                'status_mode'  => 'from_sheet',
                'check_prices' => ['vendor_verification' => 750],
                'apply_gst'    => 0,
            ])->assertRedirect(route('admin.cases.index'))->assertSessionHas('success');

            $candA = Cases::where('candidate_name', 'Candidate A')->with('checks')->firstOrFail();
            $this->assertSame('9999999991', $candA->candidate_phone);
            $this->assertEqualsCanonicalizing(['address_verification', 'aadhaar_card', 'police_verification'], $candA->checks->pluck('check_type')->all());
            $this->assertSame('123456789012', $candA->checks->firstWhere('check_type', 'aadhaar_card')->form_data['_self']['aadhaar_number'] ?? null);

            $candB = Cases::where('candidate_name', 'Candidate B')->with('checks')->firstOrFail();
            $this->assertSame('9999999992', $candB->candidate_phone);
            $this->assertEqualsCanonicalizing(['court_record_check', 'vendor_verification'], $candB->checks->pluck('check_type')->all());
            $this->assertSame(75000, $candB->checks->firstWhere('check_type', 'vendor_verification')->price_paise);
        } finally {
            @unlink($selectivePath);
        }

        // Case 3b: Full address inside Physical Address column + Vendor company name inside Vendor Verification column
        $advitPath = $this->createMinimalXlsx([
            ['S No.', 'Client Name', 'Case Received Date', 'Case Complete Date', 'Candidate Name', 'Father Name', 'DOB', 'Contact No.', 'Physical Address', 'CRC', 'Aadhaar', 'PAN', 'Education', 'Status', 'Vendor Verification'],
            ['1', 'AdvitVentures Pvt Ltd', '12.05.2026', '19.05.2026', 'Rahul kumar', 'Rohtash', '15-06-1996', '89303 21932', 'Done', 'Done', 'Done', 'Done', 'Done', 'Completed', 'ACLIPTIQ INDAI SOLAR ENERGY PRIVATE LIMITED'],
            ['4', 'AdvitVentures Pvt Ltd', '13-Dec-2026', '23.12.2026', 'Ashish Yadav', 'Sukhpal singh', '07-07-1996', '70177 87348', 'House number 202 shankar nagar, KHEKADA PO: kHEKRA dISTRICT: BAGHPAT, UTTAR PRADESH, INDIA, 250101.', 'Done', '620496783778', 'AMYPY4452E', 'NA', 'Completed', ''],
        ]);

        try {
            $upload = new UploadedFile($advitPath, 'advit.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $this->actingAs($admin)->post(route('admin.cases.bulk'), [
                'new_organization_name' => 'AdvitVentures Pvt Ltd',
                'bulk_csv'              => $upload,
                'status_mode'           => 'from_sheet',
                'bulk_pricing_mode'     => 'package',
                'package_checks'        => ['address_verification', 'court_record_check', 'aadhaar_card'],
                'package_price_rupees'  => 4000,
                'extra_check_prices'    => [
                    'pan_card'                 => 200,
                    'education_verification_1' => 350,
                    'vendor_verification'      => 800,
                ],
                'extra_random_charge'   => 100,
                'save_org_package'      => 1,
                'apply_gst'             => 0,
            ])->assertRedirect(route('admin.cases.index'))->assertSessionHas('success');

            $rahul = Cases::where('candidate_name', 'Rahul kumar')->with('checks')->firstOrFail();
            $this->assertSame('Completed - Green (Clear)', $rahul->status);
            $this->assertSame('ACLIPTIQ INDAI SOLAR ENERGY PRIVATE LIMITED', $rahul->checks->firstWhere('check_type', 'vendor_verification')->form_data['_self']['vendorName'] ?? null);
            $this->assertSame(400000, $rahul->package_price_paise);    // 3-check package ₹4,000
            $this->assertSame(145000, $rahul->additional_price_paise); // PAN ₹200 + Edu ₹350 + Vendor ₹800 + Random ₹100 = ₹1,450
            $this->assertSame(545000, $rahul->total_price_paise);      // Total ₹5,450

            $ashish = Cases::where('candidate_name', 'Ashish Yadav')->with('checks')->firstOrFail();
            $this->assertSame('Completed - Green (Clear)', $ashish->status);
            $this->assertSame('250101', $ashish->checks->firstWhere('check_type', 'address_verification')->form_data['Current Address']['pincode'] ?? null);
            $this->assertSame(400000, $ashish->package_price_paise);   // 3-check package ₹4,000
            $this->assertSame(30000, $ashish->additional_price_paise); // PAN ₹200 + Random ₹100 = ₹300
            $this->assertSame(430000, $ashish->total_price_paise);     // Total ₹4,300
            $this->assertNull($ashish->checks->firstWhere('check_type', 'education_verification_1'));
            $this->assertNull($ashish->checks->firstWhere('check_type', 'vendor_verification'));

            $advitOrg = ClientOrganization::where('name', 'AdvitVentures Pvt Ltd')->firstOrFail();
            $this->assertSame(400000, $advitOrg->package_price_paise);

            // Clean up Advit batch so remaining count assertions stay exact
            $advitBatch = \App\Models\ExcelImportBatch::where('file_name', 'advit.xlsx')->firstOrFail();
            $this->actingAs($admin)->delete(route('admin.cases.batches.destroy', $advitBatch));
        } finally {
            @unlink($advitPath);
        }

        // Case 4: Real-world Pestshields patterns (Received, BCHC/2026/641674, 1206-2002, 09-June, unnamed Address column, Prem 4/4 with blank Status)
        $pestPath = $this->createMinimalXlsx([
            ['', 'Client Name', 'Case Received Date', 'Completion Date', 'Case Rec date', 'Case close date', 'Candidate Name', 'Father Name', 'DOB', '', 'Contact No', 'Aadhaar No', 'Physical Address verification', 'CRC', 'Police Verification', 'PAN', 'Status'],
            ['1', 'Pestshields', '23-Feb-2026', '23-Feb-2026', '', '', 'Rajiv Kumar', 'Fresh Singh', '15-Jun-1989', 'Hajipur, Milki, Nawada, Bihar - 805130', '9608830620', '', 'Done', 'Done', 'Received', 'Done', 'Report shared'],
            ['2', 'Pestshields', '19-May-2026', '12-June-2026', '', '', 'Beermani Kumar', 'Ram Fal Ram', '19-Dec-1986', 'Kalyan bigha, DIST: Nalanda, Bihar - 803110', '93083 75609', '954363923844.00', 'Done', 'Done', 'BCHC/2026/641674', 'Done', 'Report shared'],
            ['6', 'Pestshields', '09-June', '09-June', '', '', 'Abhishek Kumar', 'Suman Mahto', '1206-2002', 'Ptori, Ward No-11, Saharsa, Bihar-852124', '9155564410', '', 'NA', 'NA', 'BCHC/2026/1557373', 'NA', 'Report Shared'],
            ['13', 'Pestshields', '18-Dec-2026', '', '18-Dec-2026', '25-Dec-2026', 'Prem Pandurang Gajbhiye', 'PANDURANG SHREERAM GAJBHIYE', '12/5/2004', 'Sagar ranat apt sector 9, Airoli Navi Mumbai- 400708', '9326240321', '518947088253.00', 'Done', 'Done', 'NA', 'EBOPG3373R', ''],
        ]);

        try {
            // Test live Excel file analyzer endpoint first (read-only preview before import)
            $analyzeUpload = new UploadedFile($pestPath, 'pestshields.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->actingAs($admin)->postJson(route('admin.cases.bulk.analyze'), [
                'bulk_csv' => $analyzeUpload,
            ])->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('candidates_count', 4)
                ->assertJsonCount(5, 'checks');

            $upload = new UploadedFile($pestPath, 'pestshields.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $this->actingAs($admin)->post(route('admin.cases.bulk'), [
                'new_organization_name' => 'Pestshields',
                'bulk_csv'              => $upload,
                'status_mode'           => 'from_sheet',
                'check_prices'          => [
                    'aadhaar_card'         => 100,
                    'pan_card'             => 200,
                    'police_verification'  => 500,
                    'address_verification' => 300,
                    'court_record_check'   => 250,
                ],
                'apply_gst'             => 1,
            ])->assertRedirect(route('admin.cases.index'))->assertSessionHas('success');

            $rajiv = Cases::where('candidate_name', 'Rajiv Kumar')->with('checks')->firstOrFail();
            $this->assertSame('Completed - Green (Clear)', $rajiv->status);
            $this->assertEqualsCanonicalizing(['address_verification', 'court_record_check', 'police_verification', 'pan_card'], $rajiv->checks->pluck('check_type')->all());
            $this->assertSame('Clear', $rajiv->checks->firstWhere('check_type', 'police_verification')->status);
            $this->assertSame('805130', $rajiv->checks->firstWhere('check_type', 'address_verification')->form_data['Current Address']['pincode'] ?? null);

            $beermani = Cases::where('candidate_name', 'Beermani Kumar')->with('checks')->firstOrFail();
            $this->assertEqualsCanonicalizing(['aadhaar_card', 'address_verification', 'court_record_check', 'police_verification', 'pan_card'], $beermani->checks->pluck('check_type')->all());
            $this->assertSame('954363923844', $beermani->checks->firstWhere('check_type', 'aadhaar_card')->form_data['_self']['aadhaar_number'] ?? null);

            $abhishek = Cases::where('candidate_name', 'Abhishek Kumar')->with('checks')->firstOrFail();
            $this->assertSame(['police_verification'], $abhishek->checks->pluck('check_type')->all());
            $this->assertSame('2002-06-12', $abhishek->checks->first()->form_data['_self']['dob'] ?? null);
            $this->assertSame(50000, $abhishek->additional_price_paise); // Police ₹500
            $this->assertSame(59000, $abhishek->total_price_paise);      // + 18% GST = ₹590

            // Prem: Aadhaar (₹100) + Address (₹300) + CRC (₹250) + PAN (₹200) = ₹850 + 18% GST (₹153) = ₹1,003!
            $prem = Cases::where('candidate_name', 'Prem Pandurang Gajbhiye')->with('checks')->firstOrFail();
            $this->assertSame('Completed - Green (Clear)', $prem->status);
            $this->assertCount(4, $prem->checks);
            $this->assertEqualsCanonicalizing(['aadhaar_card', 'address_verification', 'court_record_check', 'pan_card'], $prem->checks->pluck('check_type')->all());
            $this->assertTrue($prem->checks->every(fn ($c) => $c->status === 'Clear'));
            $this->assertSame('518947088253', $prem->checks->firstWhere('check_type', 'aadhaar_card')->form_data['_self']['aadhaar_number'] ?? null);
            $this->assertSame('EBOPG3373R', $prem->checks->firstWhere('check_type', 'pan_card')->form_data['_self']['pan_number'] ?? null);
            $this->assertSame(85000, $prem->additional_price_paise);
            $this->assertSame(15300, $prem->gst_paise);
            $this->assertSame(100300, $prem->total_price_paise);

            // Edit single case price: individual per-check prices (Aadhaar 100 + Address 400 + CRC 200 + PAN 300 = ₹1,000)
            $premCheckPrices = [
                $prem->checks->firstWhere('check_type', 'aadhaar_card')->id         => 100,
                $prem->checks->firstWhere('check_type', 'address_verification')->id => 400,
                $prem->checks->firstWhere('check_type', 'court_record_check')->id   => 200,
                $prem->checks->firstWhere('check_type', 'pan_card')->id             => 300,
            ];
            $this->actingAs($admin)->patch(route('admin.cases.pricing', $prem), [
                'pricing_mode' => 'per_check',
                'check_prices' => $premCheckPrices,
                'apply_gst'    => 0,
            ])->assertRedirect()->assertSessionHas('success');
            $prem->refresh();
            $this->assertSame(100000, $prem->total_price_paise);

            // Verify Excel Import History batch custom per-check update
            $batch = \App\Models\ExcelImportBatch::where('file_name', 'pestshields.xlsx')->firstOrFail();
            $this->assertSame(4, $batch->cases_count);
            $this->assertSame($batch->id, $rajiv->import_batch_id);

            $this->actingAs($admin)->patch(route('admin.cases.batches.pricing', $batch), [
                'pricing_mode' => 'per_check_custom',
                'check_prices' => [
                    'aadhaar_card'         => 150,
                    'pan_card'             => 250,
                    'police_verification'  => 600,
                    'address_verification' => 300,
                    'court_record_check'   => 200,
                ],
                'apply_gst'    => 0,
            ])->assertRedirect()->assertSessionHas('success');
            $prem->refresh();
            $abhishek->refresh();
            $this->assertSame(90000, $prem->total_price_paise);     // 150 + 300 + 200 + 250 = ₹900
            $this->assertSame(60000, $abhishek->total_price_paise); // Police ₹600

            $this->actingAs($admin)->patch(route('admin.cases.batches.pricing', $batch), [
                'pricing_mode'           => 'batch_total',
                'per_check_price_rupees' => 10000,
                'apply_gst'              => 0,
            ])->assertRedirect()->assertSessionHas('success');
            $this->assertSame(1000000, (int) $batch->cases()->sum('total_price_paise')); // Exact ₹10,000 across batch

            // Monthly Invoice must match the exact active cases sum (₹10,000)
            $pestOrg = ClientOrganization::where('name', 'Pestshields')->firstOrFail();
            $invoice = \App\Models\MonthlyInvoice::where('client_organization_id', $pestOrg->id)->firstOrFail();
            $this->assertSame(1000000, (int) $invoice->amount_paise);

            $this->actingAs($admin)->delete(route('admin.cases.batches.destroy', $batch))
                ->assertRedirect()->assertSessionHas('success');

            // After deleting the batch, Monthly Invoice must also sync down to ₹0!
            $invoice->refresh();
            $this->assertSame(0, (int) $invoice->amount_paise);

            $this->assertDatabaseMissing('excel_import_batches', ['id' => $batch->id]);
            $this->assertDatabaseMissing('cases', ['id' => $rajiv->id]);
            $this->assertDatabaseMissing('cases', ['id' => $beermani->id]);
            $this->assertDatabaseMissing('cases', ['id' => $abhishek->id]);

            // Verify bulk-delete selected cases endpoint
            $this->actingAs($admin)->post(route('admin.cases.bulk-delete'), [
                'case_ids' => [$candA->id, $candB->id],
            ])->assertRedirect()->assertSessionHas('success');
            $this->assertDatabaseCount('cases', 0);

            // Verify Admin History page renders recorded imports & deletions
            $this->actingAs($admin)->get(route('admin.history.index'))
                ->assertOk()
                ->assertSee('Activity &amp; Import History', false)
                ->assertSee('pestshields.xlsx')
                ->assertSee('Bulk Deleted');
        } finally {
            @unlink($pestPath);
        }
    }

    /**
     * Build a genuine minimal .xlsx file using ZipArchive for testing.
     *
     * @param  array<int, array<int, string>>  $rows
     */
    private function createMinimalXlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ov_xlsx_') . '.xlsx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

        $sheetRows = '';
        foreach ($rows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $cells = '';
            foreach ($row as $cIdx => $val) {
                $col = chr(ord('A') + $cIdx);
                $escaped = htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= "<c r=\"{$col}{$rNum}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $sheetRows .= "<row r=\"{$rNum}\">{$cells}</row>";
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?><worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><sheetData>{$sheetRows}</sheetData></worksheet>");
        $zip->close();

        return $path;
    }
}
