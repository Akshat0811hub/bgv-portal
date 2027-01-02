<?php

namespace Tests\Feature;

use App\Models\Cases;
use App\Models\ClientOrganization;
use App\Models\Document;
use App\Models\EmailDraft;
use App\Models\MailAccount;
use App\Models\User;
use App\Services\EmailCaseParser;
use App\Services\SimpleImapClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MailInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_connect_multiple_gmail_accounts_parse_multipart_pdf_and_convert_draft_to_case(): void
    {
        Storage::fake('local');

        $admin = User::create([
            'name'        => 'Admin',
            'email'       => 'admin-mail@orbitverify.test',
            'password'    => 'password123',
            'role'        => 'admin',
            'is_verified' => true,
        ]);

        $org = ClientOrganization::create([
            'name'          => 'Oxycure India',
            'contact_email' => 'hr@oxycure.in',
            'is_active'     => true,
        ]);

        // 1. Connect 2 Gmail accounts
        $this->actingAs($admin)->post(route('admin.mail-inbox.accounts.store'), [
            'label'     => 'Gmail 1 - Operations',
            'email'     => 'ops1@gmail.com',
            'password'  => 'abcd efgh ijkl mnop',
            'imap_host' => 'imap.gmail.com',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($admin)->post(route('admin.mail-inbox.accounts.store'), [
            'label'     => 'Gmail 2 - Client Desk',
            'email'     => 'ops2@gmail.com',
            'password'  => 'qrst uvwx yzab cdef',
            'imap_host' => 'imap.gmail.com',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseCount('mail_accounts', 2);
        $acc1 = MailAccount::where('email', 'ops1@gmail.com')->firstOrFail();
        $this->assertSame('abcdefghijklmnop', $acc1->getPlainPassword());

        // 2. Parse a genuine RFC822 multipart email with PDF attachment
        $pdfBytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF";
        $rawEmail = implode("\r\n", [
            'From: HR Team <hr@oxycure.in>',
            'Subject: BGV Request - Amit Sharma',
            'Message-ID: <test-msg-001@oxycure.in>',
            'Date: Thu, 02 Jan 2027 10:15:00 +0530',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="BOUND123"',
            '',
            '--BOUND123',
            'Content-Type: text/plain; charset="UTF-8"',
            '',
            "Hi Orbit Verify Team,\r\nPlease initiate BGV for:\r\nCandidate Name: Amit Sharma\r\nEmail: amit.sharma@example.com\r\nPhone: 9876543210\r\nFather Name: Rajesh Sharma\r\nDOB: 15-08-1994\r\nPAN: ABCDE1234F\r\nAadhaar: 1234 5678 9012\r\nAddress: Sector 18, Gurugram, Haryana 122015\r\nChecks needed: Physical Address Verification, CRC, Police Verification, Aadhaar, PAN, Bank Verification.",
            '--BOUND123',
            'Content-Type: application/pdf; name="Amit_ID_Pack.pdf"',
            'Content-Transfer-Encoding: base64',
            'Content-Disposition: attachment; filename="Amit_ID_Pack.pdf"',
            '',
            base64_encode($pdfBytes),
            '--BOUND123--',
        ]);

        $imap = new SimpleImapClient;
        $msg = $imap->parseRawRfc822($rawEmail, '42');
        $this->assertNotNull($msg);
        $this->assertSame('hr@oxycure.in', $msg['from_email']);
        $this->assertCount(1, $msg['attachments']);
        $this->assertSame('Amit_ID_Pack.pdf', $msg['attachments'][0]['name']);

        // 3. Smart Email Parser auto-extracts candidate + checks + organization
        $parsed = app(EmailCaseParser::class)->parse(
            $msg['from_name'],
            $msg['from_email'],
            $msg['subject'],
            $msg['body_text'],
            $msg['attachments'],
        );

        $this->assertSame('Amit Sharma', $parsed['candidate_name']);
        $this->assertSame('amit.sharma@example.com', $parsed['candidate_email']);
        $this->assertSame('9876543210', $parsed['candidate_phone']);
        $this->assertSame('ABCDE1234F', $parsed['pan']);
        $this->assertSame('123456789012', $parsed['aadhaar']);
        $this->assertSame($org->id, $parsed['client_organization_id']);
        $this->assertContains('address_verification', $parsed['checks']);
        $this->assertContains('court_record_check', $parsed['checks']);
        $this->assertContains('police_verification', $parsed['checks']);
        $this->assertContains('aadhaar_card', $parsed['checks']);
        $this->assertContains('pan_card', $parsed['checks']);
        $this->assertContains('bank_verification', $parsed['checks']);

        // Save draft + attachment
        $relPath = 'email_drafts/1/1_Amit_ID_Pack.pdf';
        Storage::disk('local')->put($relPath, $pdfBytes);

        $draft = EmailDraft::create([
            'mail_account_id' => $acc1->id,
            'message_id'      => $msg['message_id'],
            'from_name'       => $msg['from_name'],
            'from_email'      => $msg['from_email'],
            'subject'         => $msg['subject'],
            'body_text'       => $msg['body_text'],
            'received_at'     => now(),
            'status'          => 'pending',
            'parsed_data'     => $parsed,
            'attachments'     => [[
                'name'        => 'Amit_ID_Pack.pdf',
                'mime'        => 'application/pdf',
                'size'        => strlen($pdfBytes),
                'stored_path' => $relPath,
            ]],
        ]);

        // 4. Admin Dashboard shows popup & Mail Inbox lists the draft
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('New Email Request(s) Ready to Initiate')
            ->assertSee('BGV Request - Amit Sharma');

        $this->actingAs($admin)->get(route('admin.mail-inbox.show', $draft))
            ->assertOk()
            ->assertSee('Amit Sharma')
            ->assertSee('Amit_ID_Pack.pdf');

        // 5. 1-Click Convert Draft -> Case (copies PDF into Case Documents!)
        $this->actingAs($admin)->post(route('admin.mail-inbox.convert', $draft), [
            'client_organization_id' => $org->id,
            'candidate_name'         => 'Amit Sharma',
            'candidate_email'        => 'amit.sharma@example.com',
            'candidate_phone'        => '9876543210',
            'candidate_father_name'  => 'Rajesh Sharma',
            'dob'                    => '1994-08-15',
            'address'                => 'Sector 18, Gurugram, Haryana 122015',
            'checks'                 => ['aadhaar_card', 'pan_card', 'address_verification'],
            'attach_files'           => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $case = Cases::where('candidate_name', 'Amit Sharma')->with('checks', 'documents')->firstOrFail();
        $this->assertSame($org->id, $case->client_organization_id);
        $this->assertCount(3, $case->checks);
        $this->assertCount(1, $case->documents);
        $this->assertSame('Amit_ID_Pack.pdf', $case->documents->first()->original_name);
        $this->assertSame('123456789012', $case->checks->firstWhere('check_type', 'aadhaar_card')->form_data['_self']['aadhaar_number'] ?? null);

        $draft->refresh();
        $this->assertSame('converted', $draft->status);
        $this->assertSame($case->id, $draft->converted_case_id);
    }
}
