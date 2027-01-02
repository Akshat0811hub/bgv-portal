<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\Document;
use App\Models\EmailDraft;
use App\Models\MailAccount;
use App\Models\MonthlyInvoice;
use App\Services\MailInboxSyncService;
use App\Services\SmartExcelImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MailInboxController extends Controller
{
    public function index(Request $request)
    {
        Cases::ensureSchemaColumns();

        $tab = (string) $request->input('tab', 'pending');
        if (! in_array($tab, ['pending', 'converted', 'ignored'], true)) {
            $tab = 'pending';
        }

        $accounts = MailAccount::withCount('drafts')->orderBy('id')->get();
        $counts = [
            'pending'   => EmailDraft::where('status', 'pending')->count(),
            'converted' => EmailDraft::where('status', 'converted')->count(),
            'ignored'   => EmailDraft::where('status', 'ignored')->count(),
        ];

        $drafts = EmailDraft::with(['mailAccount', 'convertedCase'])
            ->where('status', $tab)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.mail-inbox.index', compact('accounts', 'counts', 'drafts', 'tab'));
    }

    public function storeAccount(Request $request)
    {
        Cases::ensureSchemaColumns();

        $data = $request->validate([
            'label'     => 'required|string|max:120',
            'email'     => 'required|email|max:255',
            'imap_host' => 'nullable|string|max:255',
            'imap_port' => 'nullable|integer|min:1|max:65535',
            'password'  => 'required|string|max:255',
        ]);

        $account = new MailAccount([
            'label'     => trim($data['label']),
            'email'     => strtolower(trim($data['email'])),
            'imap_host' => trim((string) ($data['imap_host'] ?? '')) ?: 'imap.gmail.com',
            'imap_port' => (int) ($data['imap_port'] ?? 993),
            'username'  => strtolower(trim($data['email'])),
            'is_active' => true,
        ]);
        $account->setPlainPassword(preg_replace('/\s+/', '', $data['password']));
        $account->save();

        return back()->with('success', "Connected mailbox '{$account->label}' ({$account->email}). Click \"Sync Mails Now\" to fetch emails.");
    }

    public function destroyAccount(MailAccount $account)
    {
        $label = $account->label;
        $account->delete();

        return back()->with('success', "Disconnected mailbox '{$label}'.");
    }

    public function sync(Request $request, MailInboxSyncService $syncService)
    {
        Cases::ensureSchemaColumns();

        $accountId = $request->input('account_id');
        $onlyAccount = $accountId ? MailAccount::find($accountId) : null;

        if (! $onlyAccount && MailAccount::where('is_active', true)->count() === 0) {
            return back()->with('error', 'Please connect at least one Gmail / IMAP account first.');
        }

        $res = $syncService->syncAll($onlyAccount, 15);

        if (! empty($res['errors'])) {
            return back()->with('error', 'Sync finished with errors: ' . implode(' | ', $res['errors']));
        }

        if (($res['initialized_accounts'] ?? 0) > 0 && $res['new_drafts'] === 0) {
            return back()->with('success', "Tracker initialized for {$res['initialized_accounts']} " . Str::plural('mailbox', $res['initialized_accounts']) . '! Old emails were skipped — from now on, only brand-new incoming emails will be fetched.');
        }

        return back()->with('success', "Synced {$res['synced_accounts']} " . Str::plural('mailbox', $res['synced_accounts']) . " — {$res['new_drafts']} new " . Str::plural('email', $res['new_drafts']) . ' fetched into Mail Inbox.');
    }

    public function show(EmailDraft $draft)
    {
        Cases::ensureSchemaColumns();
        $draft->load(['mailAccount', 'convertedCase']);

        $checks = Check::where('active', true)->get();
        $organizations = ClientOrganization::orderBy('name')->get();
        $parsed = $draft->parsed_data ?? [];

        return view('admin.mail-inbox.show', compact('draft', 'checks', 'organizations', 'parsed'));
    }

    public function downloadAttachment(EmailDraft $draft, int $index)
    {
        $attachments = (array) ($draft->attachments ?? []);
        $att = $attachments[$index] ?? null;
        if (! $att || empty($att['stored_path']) || ! Storage::disk('local')->exists($att['stored_path'])) {
            abort(404, 'Attachment not found.');
        }

        return Storage::disk('local')->download(
            $att['stored_path'],
            (string) ($att['name'] ?? 'attachment'),
            ['Content-Type' => (string) ($att['mime'] ?? 'application/octet-stream')]
        );
    }

    public function convert(Request $request, EmailDraft $draft)
    {
        Cases::ensureSchemaColumns();

        $activeChecks = Check::where('active', true)->get()->keyBy('slug');
        $validSlugs = $activeChecks->keys()->toArray();

        $data = $request->validate([
            'client_organization_id' => 'nullable|exists:client_organizations,id',
            'new_organization_name'  => 'nullable|string|max:150',
            'candidate_name'         => 'required|string|max:150',
            'candidate_email'        => 'nullable|email|max:255',
            'candidate_phone'        => ['nullable', 'string', 'max:20', 'regex:/^[0-9\+\-\s\(\)]+$/'],
            'candidate_father_name'  => 'nullable|string|max:150',
            'dob'                    => 'nullable|date',
            'address'                => 'nullable|string|max:500',
            'priority'               => 'nullable|in:Normal,Urgent',
            'tat_days'               => 'nullable|integer|min:1|max:60',
            'checks'                 => 'required|array|min:1|max:25',
            'checks.*'               => ['required', 'string', 'in:'.implode(',', $validSlugs)],
            'attach_files'           => 'nullable|boolean',
        ]);

        $organization = null;
        $newOrgName = trim((string) ($data['new_organization_name'] ?? ''));
        if ($newOrgName !== '') {
            $organization = ClientOrganization::whereRaw('LOWER(name) = ?', [strtolower($newOrgName)])->first()
                ?? ClientOrganization::create(['name' => $newOrgName, 'is_active' => true]);
        } elseif (! empty($data['client_organization_id'])) {
            $organization = ClientOrganization::find($data['client_organization_id']);
        }

        $packageSlugs = is_array($organization?->package_checks) ? $organization->package_checks : [];
        $hasPackage = count($packageSlugs) > 0 && (int) ($organization?->package_price_paise ?? 0) > 0;
        $selectedSlugs = array_values(array_unique($data['checks']));
        $usedPackage = $hasPackage && count(array_intersect($selectedSlugs, $packageSlugs)) > 0;
        $packagePricePaise = $usedPackage ? (int) $organization->package_price_paise : 0;
        $additionalPricePaise = 0;

        $parsed = $draft->parsed_data ?? [];
        $importer = app(SmartExcelImporter::class);
        $ctx = [
            'name'    => $data['candidate_name'],
            'father'  => $data['candidate_father_name'] ?? '',
            'phone'   => $data['candidate_phone'] ?? '',
            'dob'     => $data['dob'] ?? null,
            'address' => $data['address'] ?? '',
            'aadhaar' => $parsed['aadhaar'] ?? '',
            'pan'     => $parsed['pan'] ?? '',
        ];

        $checkRows = [];
        foreach ($selectedSlugs as $slug) {
            $isInPack = $hasPackage && in_array($slug, $packageSlugs, true);
            $isAdditional = ! $isInPack;
            $pricePaise = $isAdditional ? (int) ($activeChecks[$slug]->standard_price_paise ?? 20000) : 0;
            if ($isAdditional) {
                $additionalPricePaise += $pricePaise;
            }
            $formData = $importer->buildCheckFormData($slug, null, '', $ctx);
            $checkRows[] = [
                'check_type'    => $slug,
                'status'        => 'Pending',
                'is_additional' => $isAdditional,
                'price_paise'   => $pricePaise,
                'form_data'     => ! empty($formData) ? $formData : null,
            ];
        }

        $subtotalPaise = $packagePricePaise + $additionalPricePaise;
        $gstPaise = (int) round($subtotalPaise * 0.18);
        $totalPricePaise = $subtotalPaise + $gstPaise;

        $case = DB::transaction(function () use ($data, $organization, $checkRows, $packagePricePaise, $additionalPricePaise, $gstPaise, $totalPricePaise, $draft) {
            $case = Cases::create([
                'case_number'            => Cases::generateCaseNumber(),
                'client_organization_id' => $organization?->id,
                'created_by'             => auth()->id(),
                'status'                 => 'Pending',
                'package_price_paise'    => $packagePricePaise,
                'additional_price_paise' => $additionalPricePaise,
                'gst_paise'              => $gstPaise,
                'total_price_paise'      => $totalPricePaise,
                'candidate_name'         => $data['candidate_name'],
                'candidate_email'        => $data['candidate_email'] ?? null,
                'candidate_phone'        => $data['candidate_phone'] ?? null,
                'candidate_father_name'  => $data['candidate_father_name'] ?? null,
                'case_start_date'        => today(),
                'priority'               => $data['priority'] ?? 'Normal',
                'tat_days'               => (int) ($data['tat_days'] ?? 7),
                'admin_notes'            => 'Initiated from Email: ' . Str::limit((string) $draft->subject, 180, ''),
            ]);

            foreach ($checkRows as $row) {
                $case->checks()->create($row);
            }

            $case->uploadToken()->create(['token' => Str::random(48), 'expires_at' => now()->addDays(7)]);

            return $case;
        }, attempts: 5);

        // Copy attached PDFs / Images / DOCX from email draft into Case Documents
        $attachedCount = 0;
        if ($request->boolean('attach_files', true)) {
            $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'txt', 'csv', 'xls', 'xlsx'];
            foreach ((array) ($draft->attachments ?? []) as $att) {
                $srcPath = $att['stored_path'] ?? '';
                if (! $srcPath || ! Storage::disk('local')->exists($srcPath)) {
                    continue;
                }
                $origName = (string) ($att['name'] ?? 'document.pdf');
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if (! in_array($ext, $allowedExts, true)) {
                    continue;
                }
                $bytes = Storage::disk('local')->get($srcPath);
                $destPath = "cases/{$case->id}/email_" . Str::random(10) . '.' . $ext;
                Storage::disk('local')->put($destPath, $bytes);

                Document::create([
                    'case_id'            => $case->id,
                    'case_check_id'      => null,
                    'field_key'          => '_case_pdf',
                    'original_name'      => Str::limit($origName, 240, ''),
                    'stored_path'        => $destPath,
                    'mime_type'          => (string) ($att['mime'] ?? 'application/octet-stream'),
                    'file_size'          => strlen($bytes),
                    'uploaded_by_role'   => 'admin',
                    'raw_content_base64' => strlen($bytes) <= 25 * 1024 * 1024 ? base64_encode($bytes) : null,
                ]);
                $attachedCount++;
            }
        }

        MonthlyInvoice::recordCaseBill($case, autoApprove: true);

        $draft->update([
            'status'            => 'converted',
            'converted_case_id' => $case->id,
        ]);

        ActivityLog::record(
            'case_created',
            "Initiated case {$case->case_number} for {$case->candidate_name} from Email Inbox",
            "Email: {$draft->subject}" . ($attachedCount > 0 ? " · {$attachedCount} file(s) attached" : ''),
        );

        return redirect()->route('admin.cases.show', $case)
            ->with('success', "Case {$case->case_number} initiated from email!" . ($attachedCount > 0 ? " {$attachedCount} email attachment(s) added automatically." : ''));
    }

    public function ignore(EmailDraft $draft)
    {
        $draft->update(['status' => 'ignored']);

        return redirect()->route('admin.mail-inbox.index')
            ->with('success', 'Email marked as ignored.');
    }

    public function reopen(EmailDraft $draft)
    {
        $draft->update(['status' => 'pending']);

        return redirect()->route('admin.mail-inbox.show', $draft)
            ->with('success', 'Email moved back to Pending Drafts.');
    }
}
