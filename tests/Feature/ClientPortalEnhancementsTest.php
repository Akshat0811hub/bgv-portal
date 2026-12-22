<?php

namespace Tests\Feature;

use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\Escalation;
use App\Models\MonthlyInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientPortalEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_package_and_additional_checks_calculate_gst_and_upload_pdf(): void
    {
        Storage::fake('local');
        $checks = Check::where('active', true)->take(3)->get();
        $this->assertCount(3, $checks);

        $org = ClientOrganization::create([
            'name'                => 'Oxycure Pvt Ltd',
            'package_name'        => 'Oxycure Pack',
            'package_price_paise' => 130000, // ₹1,300
            'package_checks'      => [$checks[0]->slug, $checks[1]->slug],
        ]);
        $checks[2]->update(['standard_price_paise' => 30000]); // ₹300 additional

        $client = User::create([
            'name'                   => 'HR Manager',
            'email'                  => 'hr@oxycure.test',
            'password'               => 'password123',
            'role'                   => 'organization',
            'is_verified'            => true,
            'client_organization_id' => $org->id,
        ]);
        $admin = User::create([
            'name'        => 'Master Admin',
            'email'       => 'admin@orbitverify.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);

        $pdf = UploadedFile::fake()->create('candidate-pack.pdf', 100, 'application/pdf');

        $this->actingAs($client)->post(route('client.cases.store'), [
            'candidate_name' => 'Amit Verma',
            'mode'           => 'send_link',
            'checks'         => [$checks[0]->slug, $checks[1]->slug, $checks[2]->slug],
            'case_documents' => [$pdf],
        ])->assertRedirect();

        $case = Cases::sole();
        $this->assertSame(130000, $case->package_price_paise);
        $this->assertSame(30000, $case->additional_price_paise);
        $this->assertSame(28800, $case->gst_paise); // 18% of ₹1,600 = ₹288
        $this->assertSame(188800, $case->total_price_paise); // ₹1,888
        $this->assertSame(1, $case->checks()->where('is_additional', true)->count());
        $this->assertSame(1, $case->documents()->count());

        // Admin sees Pack + Add-on + 18% GST on cases list & detail page
        $this->actingAs($admin)->get(route('admin.cases.index'))
            ->assertOk()->assertSee('Pack ₹1,300')->assertSee('+ Add-on ₹300');
        $this->get(route('admin.cases.show', $case))
            ->assertOk()->assertSee('Contracted Pack: ₹1,300.00')->assertSee('Additional Checks: ₹300.00');

        // Monthly invoice was automatically created as Pending Approval and triggers Admin Dashboard pop-up
        $invoice = MonthlyInvoice::sole();
        $this->assertSame(188800, $invoice->amount_paise);
        $this->assertSame('Pending Approval', $invoice->approval_status);

        $this->get(route('admin.dashboard'))
            ->assertOk()->assertSee('New Client Case Bill Ready for Review')->assertSee('Oxycure Pvt Ltd');

        // Admin approves the bill -> pop-up disappears
        $this->post(route('admin.billing.approve', $invoice))->assertRedirect();
        $this->assertSame('Approved', $invoice->fresh()->approval_status);
        $this->get(route('admin.dashboard'))
            ->assertOk()->assertDontSee('New Client Case Bill Ready for Review');
    }

    public function test_client_escalation_is_visible_to_admin_and_can_be_resolved(): void
    {
        $org = ClientOrganization::create(['name' => 'Escalation Client']);
        $client = User::create([
            'name'                   => 'Client HR',
            'email'                  => 'client-esc@example.test',
            'password'               => 'password123',
            'role'                   => 'organization',
            'is_verified'            => true,
            'client_organization_id' => $org->id,
        ]);
        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-esc@example.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);
        $case = Cases::create([
            'case_number'            => 'OV-2026-ESC01',
            'client_organization_id' => $org->id,
            'created_by'             => $client->id,
            'candidate_name'         => 'Escalated Candidate',
            'status'                 => 'In Progress',
            'case_start_date'        => today(),
        ]);

        $this->actingAs($client)->get(route('client.support.index'))->assertOk()->assertSee('Mrs. Diksha Suri')->assertSee('Mr. Vishal Mittal')->assertSee('Mr. Jinendra Jain');

        $this->post(route('client.support.store'), [
            'level'   => 2,
            'case_id' => $case->id,
            'subject' => 'Urgent joining tomorrow',
            'message' => 'Please prioritize employment check.',
        ])->assertRedirect()->assertSessionHas('success');

        $escalation = Escalation::sole();
        $this->assertSame(2, $escalation->level);
        $this->assertSame('Mr. Vishal Mittal', $escalation->contact_name);

        // Admin sees the escalation in Admin Escalations Inbox and marks it Resolved
        $this->actingAs($admin)->get(route('admin.escalations.index'))
            ->assertOk()->assertSee('Escalation Client')->assertSee('OV-2026-ESC01')->assertSee('Urgent joining tomorrow');

        $this->patch(route('admin.escalations.status', $escalation), ['status' => 'Resolved'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame('Resolved', $escalation->fresh()->status);
    }

    public function test_admin_can_update_invoice_and_company_package(): void
    {
        $org = ClientOrganization::create(['name' => 'Billing Corp']);
        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-bill@example.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);
        $invoice = MonthlyInvoice::create([
            'client_organization_id' => $org->id,
            'billing_month'          => now()->startOfMonth()->toDateString(),
            'amount_paise'           => 100000,
        ]);

        $this->actingAs($admin)->put(route('admin.billing.invoice.update', $invoice), [
            'amount' => '1500.00',
        ])->assertRedirect();

        $this->assertSame(150000, $invoice->fresh()->amount_paise);

        $slug = Check::where('active', true)->value('slug');
        $this->put(route('admin.billing.package.update', $org), [
            'package_name'   => 'Gold Pack',
            'package_price'  => '1300',
            'package_checks' => [$slug],
        ])->assertRedirect();

        $org->refresh();
        $this->assertSame('Gold Pack', $org->package_name);
        $this->assertSame(130000, $org->package_price_paise);
        $this->assertSame([$slug], $org->package_checks);
    }
}
