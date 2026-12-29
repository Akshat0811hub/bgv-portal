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
}
