<?php

namespace Tests\Feature;

use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\MonthlyInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_case_progress_and_direct_access_follow_company_and_individual_scope(): void
    {
        $company = ClientOrganization::create(['name' => 'First Company']);
        $otherCompany = ClientOrganization::create(['name' => 'Second Company']);
        $manager = $this->account('organization', $company);
        $individual = $this->account('individual', $company);
        $admin = $this->account('admin');

        $case = $this->candidate($company, $individual, 'Owned Candidate');
        $teamCase = $this->candidate($company, $manager, 'Team Candidate');
        $outside = $this->candidate($otherCompany, $admin, 'Outside Candidate');
        $unassigned = $this->candidate(null, $admin, 'Unassigned Candidate');
        $case->checks()->create(['check_type' => 'address', 'status' => 'Clear']);
        $case->checks()->create(['check_type' => 'education', 'status' => 'Pending']);
        $document = $outside->documents()->create([
            'original_name' => 'proof.txt',
            'stored_path' => 'proof.txt',
            'file_size' => 5,
            'mime_type' => 'text/plain',
            'file_content' => base64_encode('proof'),
        ]);

        $this->actingAs($manager)->get(route('client.dashboard'))
            ->assertOk()->assertSee('Owned Candidate')->assertSee('Team Candidate')
            ->assertSee('1/2 complete')->assertSee('1 remaining')->assertDontSee('Outside Candidate');
        $this->get(route('client.cases.show', $outside))->assertForbidden();
        $this->get(route('documents.view', $document))->assertForbidden();
        $this->get(route('client.cases.report', $outside))->assertForbidden();
        $this->delete(route('client.cases.destroy', $outside))->assertForbidden();
        $this->get(route('client.cases.show', $case))->assertOk()->assertSee('1 of 2 checks completed');
        $this->actingAs($individual)->get(route('client.dashboard'))
            ->assertOk()->assertSee('Owned Candidate')->assertDontSee('Team Candidate');
        $this->get(route('client.cases.show', $teamCase))->assertForbidden();
        $this->get(route('client.cases.index'))->assertOk()->assertSee('Owned Candidate')->assertDontSee('Team Candidate');
        $this->get(route('client.billing.index'))->assertForbidden();
        $this->get(route('client.hrms.settings'))->assertForbidden();
        $this->get(route('client.profile.edit'))->assertForbidden();
        $csv = $this->get(route('client.reports.mis', ['export' => 1]))->streamedContent();
        $this->assertStringContainsString('Owned Candidate', $csv);
        $this->assertStringNotContainsString('Team Candidate', $csv);
        $this->actingAs($this->account('individual'))->get(route('client.cases.show', $unassigned))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Company progress')->assertSee('First Company')->assertSee('Second Company')
            ->assertSee('1/2 complete');
        $this->get(route('admin.cases.index', ['org' => $company->id]))
            ->assertOk()->assertSee('1 remaining')->assertSee('Team Candidate')->assertDontSee('Outside Candidate');
        $manager->update(['is_verified' => false]);
        $this->actingAs($manager)->get(route('client.dashboard'))->assertForbidden();
        $this->get(route('client.billing.index'))->assertForbidden();
    }

    public function test_mis_exports_treat_imported_names_as_plain_text(): void
    {
        $company = ClientOrganization::create(['name' => '@Example']);
        $manager = $this->account('organization', $company);
        $this->candidate($company, $manager, '=1+1');

        $client = $this->actingAs($manager)->get(route('client.reports.mis', ['export' => 1]))->streamedContent();
        $admin = $this->actingAs($this->account('admin'))->get(route('admin.reports.mis', ['export' => 1]))->streamedContent();
        $this->assertStringContainsString("'=1+1,", $client);
        $this->assertStringContainsString("'@Example,'=1+1,", $admin);
    }

    public function test_status_email_reaches_only_the_company_admin_and_case_creator(): void
    {
        Mail::fake();
        $company = ClientOrganization::create(['name' => 'Workspace']);
        $manager = $this->account('organization', $company);
        $creator = $this->account('individual', $company);
        $this->account('individual', $company);
        $case = $this->candidate($company, $creator, 'Candidate');
        $case->syncStatusAndCloseDate('Completed - Green (Clear)');

        Mail::assertSentCount(2);
        foreach ([$manager, $creator] as $recipient) {
            Mail::assertSent(\App\Mail\CaseCompletedMail::class, fn ($mail) => $mail->hasTo($recipient->email));
        }
    }

    public function test_billing_tracks_invoice_balance_and_receipts_in_the_payment_month(): void
    {
        $company = ClientOrganization::create(['name' => 'Invoice Company']);
        $other = ClientOrganization::create(['name' => 'Private Company']);
        $admin = $this->account('admin');
        $manager = $this->account('organization', $company);
        $invoiceMonth = now()->startOfMonth()->subMonth()->format('Y-m');
        $this->actingAs($admin)->post(route('admin.billing.invoice'), [
            'company' => $company->id,
            'month' => $invoiceMonth,
            'amount' => '1000.50',
        ])->assertSessionHasNoErrors();
        $invoice = MonthlyInvoice::sole();
        $this->post(route('admin.billing.invoice'), [
            'company' => $company->id,
            'month' => $invoiceMonth,
            'amount' => '100',
        ])->assertSessionHasErrors('company');
        $payment = ['amount' => '300.25', 'received_on' => today()->toDateString(), 'request_id' => (string) Str::uuid()];
        $url = route('admin.billing.payment', $invoice);
        $this->post($url, $payment)->assertSessionHasNoErrors();
        $this->post($url, $payment)->assertSessionHasNoErrors();
        $this->post($url, array_merge($payment, ['request_id' => (string) Str::uuid(), 'amount' => '800']))
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->get(route('admin.billing.index'))->assertOk()->assertSee('₹300.25')->assertSee($other->name);
        $this->actingAs($manager)->get(route('client.billing.index', ['month' => $invoiceMonth]))
            ->assertOk()->assertSee('₹700.25')->assertDontSee($other->name);
        $this->get(route('client.billing.index'))->assertOk()->assertSee('Payment history')->assertSee('₹300.25');
        $this->actingAs($this->account('organization', $other))->get(route('client.billing.index'))
            ->assertOk()->assertDontSee('₹300.25')->assertDontSee('Invoice Company');
        $this->post(route('admin.billing.invoice'), [])->assertForbidden();
        $this->post($url, $payment)->assertForbidden();
    }

    public function test_hrms_key_controls_company_and_retry_does_not_duplicate_cases(): void
    {
        $company = ClientOrganization::create(['name' => 'HR Company']);
        $manager = $this->account('organization', $company);
        $slug = Check::where('active', true)->firstOrFail()->slug;
        $this->actingAs($manager)->post(route('client.hrms.rotate'))->assertRedirect(route('client.hrms.settings'));
        $token = session('hrms_token');
        $this->get(route('client.hrms.settings'))->assertOk()->assertSee($token);
        $this->get(route('client.hrms.settings'))->assertOk()->assertDontSee($token);
        $data = ['candidates' => [['external_id' => 'app-100', 'name' => 'Imported Candidate', 'checks' => [$slug]]]];
        $url = route('hrms.import');
        $this->postJson($url, $data)->assertUnauthorized();
        $this->withToken($token)->postJson($url, $data)->assertOk()->assertJsonPath('results.0.status', 'created');
        $this->withToken($token)->postJson($url, $data)->assertOk()->assertJsonPath('results.0.status', 'already_imported');
        $case = Cases::sole();
        $this->assertSame($company->id, $case->client_organization_id);
        $this->assertSame($slug, $case->checks()->sole()->check_type);
        $this->withToken($token)->postJson($url, ['candidates' => [
            ['external_id' => 'ok', 'name' => 'Valid', 'checks' => [$slug]],
            ['external_id' => 'invalid', 'name' => 'Invalid', 'checks' => ['invalid-check']],
        ]])->assertUnprocessable();
        $this->assertDatabaseCount('cases', 1);
        $case->delete();
        $this->withToken($token)->postJson($url, $data)->assertOk()->assertJsonPath('results.0.status', 'case_removed');
        $this->assertDatabaseCount('cases', 0);
        $this->delete(route('client.hrms.revoke'))->assertRedirect();
        $this->withToken($token)->postJson($url, $data)->assertUnauthorized();
    }

    public function test_invalid_csv_and_expired_previews_do_not_create_cases(): void
    {
        $company = ClientOrganization::create(['name' => 'Import Company']);
        $this->actingAs($this->account('organization', $company));
        $this->post(route('client.hrms.preview'), [
            'csv' => UploadedFile::fake()->createWithContent('invalid.csv', "external_id,name\n001,Jos\xE9\n"),
        ])->assertSessionHasErrors('csv');
        $preview = $this->post(route('client.hrms.preview'), [
            'csv' => UploadedFile::fake()->createWithContent('names.csv', "\xEF\xBB\xBFexternal_id,name\n001,आरव\n"),
        ])->assertOk()->assertSee('आरव')->viewData('preview');
        $payload = ['preview' => $preview, 'selected' => ['0'], 'checks' => ['pan_card']];
        $this->travel(16)->minutes();
        $this->post(route('client.hrms.selected'), $payload)
            ->assertRedirect(route('client.hrms.settings'))->assertSessionHas('warning');
        $this->assertDatabaseCount('cases', 0);
    }

    public function test_csv_import_is_bound_to_its_owner_and_imports_only_selected_rows(): void
    {
        $company = ClientOrganization::create(['name' => 'HR Team']);
        $manager = $this->account('organization', $company);
        $file = UploadedFile::fake()->createWithContent('staff.csv',
            "external_id,name,email,designation\nA12,First Person,first@example.test,Engineer\nB25,Second Person,second@example.test,\"Manager, HR\"\n"
        );
        $this->actingAs($manager);
        $preview = $this->post(route('client.hrms.preview'), ['csv' => $file])
            ->assertOk()->assertSee('First Person')->assertSee('Manager, HR')->viewData('preview');
        $payload = ['preview' => $preview, 'selected' => ['1'], 'checks' => ['pan_card', 'aadhaar_card']];
        $this->actingAs($this->account('organization', ClientOrganization::create(['name' => 'Other'])))
            ->post(route('client.hrms.selected'), $payload)->assertForbidden();
        $this->actingAs($manager)->post(route('client.hrms.selected'), $payload)
            ->assertRedirect(route('client.cases.index'))->assertSessionHasNoErrors();
        $this->post(route('client.hrms.selected'), $payload)->assertSessionHasNoErrors();
        $case = Cases::sole();
        $this->assertSame('Second Person', $case->candidate_name);
        $this->assertSame('Manager, HR', $case->candidate_designation);
        $this->assertSame($manager->id, $case->created_by);
        $this->assertSame(2, $case->checks()->count());
        $this->assertTrue($case->uploadToken()->exists());
    }

    private function account(string $role, ?ClientOrganization $company = null): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => Str::random(12).'@example.test',
            'password' => Str::random(20),
            'role' => $role,
            'is_verified' => true,
            'client_organization_id' => $company?->id,
        ]);
    }

    private function candidate(?ClientOrganization $company, User $creator, string $name): Cases
    {
        return Cases::create([
            'case_number' => Cases::generateCaseNumber(),
            'client_organization_id' => $company?->id,
            'created_by' => $creator->id,
            'candidate_name' => $name,
            'status' => 'Pending',
            'case_start_date' => today(),
        ]);
    }
}
