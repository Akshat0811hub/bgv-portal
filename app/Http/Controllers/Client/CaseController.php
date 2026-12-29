<?php

namespace App\Http\Controllers\Client;

use App\Concerns\HandlesBulkCasesAndZip;
use App\Concerns\StoresCaseDocuments;
use App\Http\Controllers\Controller;
use App\Mail\CandidateInviteMail;
use App\Models\Cases;
use App\Models\Check;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class CaseController extends Controller
{
    use HandlesBulkCasesAndZip, StoresCaseDocuments;

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Cases::with('createdBy')->withCheckProgress()
            ->forClient($user)
            ->orderByRaw("CASE WHEN priority = 'Urgent' THEN 0 ELSE 1 END")
            ->latest()->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }
        if ($request->input('tat') === 'overdue') {
            $query->where('status', 'not like', 'Completed%')
                ->whereDate('case_start_date', '<', today()->subDays(7));
        }
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('candidate_name', 'like', "%$s%")
                ->orWhere('case_number', 'like', "%$s%")
                ->orWhere('candidate_email', 'like', "%$s%")
            );
        }

        $cases = $query->paginate(15)->withQueryString();

        return view('client.cases.index', compact('cases'));
    }

    public function create()
    {
        $checks = Check::where('active', true)->get();
        $schemas = $checks->mapWithKeys(fn ($c) => [$c->slug => $c->schema ?? []]);
        $organization = auth()->user()->clientOrganization;
        $packageSlugs = is_array($organization?->package_checks) ? $organization->package_checks : [];
        $packagePricePaise = (int) ($organization?->package_price_paise ?? 0);
        $checkPrices = $checks->mapWithKeys(fn ($c) => [$c->slug => (int) ($c->standard_price_paise ?? 20000)]);

        return view('client.cases.create', compact(
            'checks',
            'schemas',
            'organization',
            'packageSlugs',
            'packagePricePaise',
            'checkPrices'
        ));
    }

    public function store(Request $request)
    {
        $activeChecks = Check::where('active', true)->get()->keyBy('slug');
        $validCheckSlugs = $activeChecks->keys()->toArray();

        $data = $request->validate([
            'candidate_name' => 'required|string|max:150',
            'candidate_email' => 'nullable|email|max:255',
            'candidate_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\+\-\s\(\)]+$/'],
            'candidate_father_name' => 'nullable|string|max:150',
            'candidate_designation' => 'nullable|string|max:100',
            'joining_date' => 'nullable|date',
            'priority' => 'nullable|in:Normal,Urgent',
            'tat_days' => 'nullable|integer|min:1|max:60',
            'mode' => 'required|in:send_link,admin_upload,self_upload',
            'checks' => 'required|array|min:1|max:25',
            'checks.*' => ['required', 'string', 'in:'.implode(',', $validCheckSlugs)],
            'check_files' => 'nullable|array',
            'check_files.*.*.*' => 'file|max:25600|mimes:pdf,jpg,jpeg,png,webp,doc,docx,odt,rtf,txt,csv,xls,xlsx,ods,ppt,pptx,odp,odg,odf,fodt,fods,fodp',
            'case_documents' => 'nullable|array|max:10',
            'case_documents.*' => 'file|max:25600|mimes:pdf,jpg,jpeg,png,webp,doc,docx',
        ]);

        $user = auth()->user();
        $organization = $user->clientOrganization;
        $packageSlugs = is_array($organization?->package_checks) ? $organization->package_checks : [];
        $hasPackage = count($packageSlugs) > 0 && (int) ($organization?->package_price_paise ?? 0) > 0;

        $selectedSlugs = array_values(array_unique($data['checks']));
        $usedPackage = $hasPackage && count(array_intersect($selectedSlugs, $packageSlugs)) > 0;
        $packagePricePaise = $usedPackage ? (int) $organization->package_price_paise : 0;
        $additionalPricePaise = 0;

        $checkRows = [];
        foreach ($selectedSlugs as $slug) {
            $isInPack = $hasPackage && in_array($slug, $packageSlugs, true);
            $isAdditional = ! $isInPack;
            $pricePaise = $isAdditional ? (int) ($activeChecks[$slug]->standard_price_paise ?? 20000) : 0;
            if ($isAdditional) {
                $additionalPricePaise += $pricePaise;
            }
            $checkRows[] = [
                'check_type'    => $slug,
                'status'        => 'Pending',
                'is_additional' => $isAdditional,
                'price_paise'   => $pricePaise,
            ];
        }

        $subtotalPaise = $packagePricePaise + $additionalPricePaise;
        $gstPaise = (int) round($subtotalPaise * 0.18);
        $totalPricePaise = $subtotalPaise + $gstPaise;

        $case = DB::transaction(function () use ($data, $user, $checkRows, $packagePricePaise, $additionalPricePaise, $gstPaise, $totalPricePaise) {
            $case = Cases::create([
                'case_number' => Cases::generateCaseNumber(),
                'client_organization_id' => $user->client_organization_id,
                'created_by' => $user->id,
                'status' => 'Pending',
                'package_price_paise' => $packagePricePaise,
                'additional_price_paise' => $additionalPricePaise,
                'gst_paise' => $gstPaise,
                'total_price_paise' => $totalPricePaise,
                'candidate_name' => $data['candidate_name'],
                'candidate_email' => $data['candidate_email'] ?? null,
                'candidate_phone' => $data['candidate_phone'] ?? null,
                'candidate_father_name' => $data['candidate_father_name'] ?? null,
                'candidate_designation' => $data['candidate_designation'] ?? null,
                'case_start_date' => today(),
                'joining_date' => $data['joining_date'] ?? null,
                'priority' => $data['priority'] ?? 'Normal',
                'tat_days' => (int) ($data['tat_days'] ?? 7),
            ]);

            foreach ($checkRows as $row) {
                $case->checks()->create($row);
            }

            return $case;
        }, attempts: 5);

        $case->load('checks', 'clientOrganization');

        // Persist any details/documents the client entered (optional in either mode).
        $this->captureCheckSubmission($request, $case, 'client');
        foreach ((array) $request->file('case_documents', []) as $file) {
            if ($file && $file->isValid()) {
                $this->storeDocument($file, $case, null, '_case_pdf', 'client');
            }
        }
        $case->syncStatusAndCloseDate();
        \App\Models\MonthlyInvoice::recordCaseBill($case, autoApprove: false);

        // Always generate a token so the case has an active upload link ready to copy/share anytime.
        $token = Str::random(48);
        $case->uploadToken()->create(['token' => $token, 'expires_at' => now()->addDays(7)]);
        $case->load('uploadToken');

        return redirect()->route('client.cases.show', $case)
            ->with('success', 'Case created successfully! Upload link is ready below. Click "Send Upload Link" to email it to the candidate.');
    }

    public function bulkStore(Request $request)
    {
        $activeChecks = Check::where('active', true)->get()->keyBy('slug');
        $validSlugs = $activeChecks->keys()->toArray();

        $data = $request->validate([
            'bulk_csv' => 'required|file|max:2048|mimes:csv,txt',
            'checks'   => 'required|array|min:1|max:25',
            'checks.*' => ['required', 'string', 'in:'.implode(',', $validSlugs)],
            'tat_days' => 'nullable|integer|min:1|max:60',
        ]);

        $rows = $this->parseBulkCaseCsv($request->file('bulk_csv'));
        $user = auth()->user();
        $organization = $user->clientOrganization;
        $packageSlugs = is_array($organization?->package_checks) ? $organization->package_checks : [];
        $hasPackage = count($packageSlugs) > 0 && (int) ($organization?->package_price_paise ?? 0) > 0;
        $selectedSlugs = array_values(array_unique($data['checks']));
        $usedPackage = $hasPackage && count(array_intersect($selectedSlugs, $packageSlugs)) > 0;
        $packagePricePaise = $usedPackage ? (int) $organization->package_price_paise : 0;

        $checkTemplate = [];
        $additionalPricePaise = 0;
        foreach ($selectedSlugs as $slug) {
            $isAdditional = ! ($hasPackage && in_array($slug, $packageSlugs, true));
            $pricePaise = $isAdditional ? (int) ($activeChecks[$slug]->standard_price_paise ?? 20000) : 0;
            if ($isAdditional) {
                $additionalPricePaise += $pricePaise;
            }
            $checkTemplate[] = ['check_type' => $slug, 'status' => 'Pending', 'is_additional' => $isAdditional, 'price_paise' => $pricePaise];
        }
        $gstPaise = (int) round(($packagePricePaise + $additionalPricePaise) * 0.18);
        $totalPricePaise = $packagePricePaise + $additionalPricePaise + $gstPaise;
        $tatDays = (int) ($data['tat_days'] ?? 7);

        $created = 0;
        foreach ($rows as $row) {
            $case = DB::transaction(function () use ($row, $user, $checkTemplate, $packagePricePaise, $additionalPricePaise, $gstPaise, $totalPricePaise, $tatDays) {
                $case = Cases::create([
                    'case_number'            => Cases::generateCaseNumber(),
                    'client_organization_id' => $user->client_organization_id,
                    'created_by'             => $user->id,
                    'status'                 => 'Pending',
                    'package_price_paise'    => $packagePricePaise,
                    'additional_price_paise' => $additionalPricePaise,
                    'gst_paise'              => $gstPaise,
                    'total_price_paise'      => $totalPricePaise,
                    'candidate_name'         => $row['candidate_name'],
                    'candidate_email'        => $row['candidate_email'],
                    'candidate_phone'        => $row['candidate_phone'],
                    'candidate_father_name'  => $row['candidate_father_name'],
                    'case_start_date'        => today(),
                    'joining_date'           => $row['joining_date'],
                    'priority'               => $row['priority'],
                    'tat_days'               => $tatDays,
                ]);
                foreach ($checkTemplate as $tpl) {
                    $case->checks()->create($tpl);
                }
                $case->uploadToken()->create(['token' => Str::random(48), 'expires_at' => now()->addDays(7)]);

                return $case;
            }, attempts: 5);

            \App\Models\MonthlyInvoice::recordCaseBill($case, autoApprove: false);
            $created++;
        }

        return redirect()->route('client.cases.index')
            ->with('success', "Bulk upload complete: {$created} " . Str::plural('case', $created) . ' created successfully.');
    }

    public function bulkDownload(Request $request)
    {
        $data = $request->validate([
            'case_ids'   => 'required|array|min:1|max:15',
            'case_ids.*' => 'integer|exists:cases,id',
        ]);

        $user = auth()->user();
        $cases = Cases::whereIn('id', $data['case_ids'])
            ->forClient($user)
            ->orderBy('id')
            ->get()
            ->filter(fn ($c) => $user->canAccessCase($c))
            ->values();

        if ($cases->isEmpty()) {
            return back()->with('error', 'Select at least one accessible case to download reports.');
        }

        return $this->streamBulkReportZip($cases);
    }

    public function show(Cases $case)
    {
        if (! auth()->user()->canAccessCase($case)) {
            abort(403);
        }
        $case->load('checks.documents', 'documents', 'uploadToken', 'createdBy');

        $schemas = Check::whereIn('slug', $case->checks->pluck('check_type'))->get()
            ->mapWithKeys(fn ($c) => [$c->slug => $c->schema ?? []]);

        return view('client.cases.show', compact('case', 'schemas'));
    }

    public function report(Cases $case)
    {
        if (! auth()->user()->canAccessCase($case)) {
            abort(403);
        }

        return $this->caseReportPdf($case);
    }

    public function updateCheckSchema(Request $request, Cases $case, \App\Models\CaseCheck $check)
    {
        abort_unless(auth()->user()->canAccessCase($case), 403);
        abort_if($check->case_id !== $case->id, 404);
        app(\App\Services\CheckSchemaEditor::class)->update($check, $request);

        return back()->with('success', $request->boolean('reset_default')
            ? 'Check fields reset to the default template. Saved values and documents were retained.'
            : 'Check layout saved for this case. Your candidate form and report use these fields.');
    }

    public function updateCheckDetails(Request $request, Cases $case, \App\Models\CaseCheck $check)
    {
        abort_unless(auth()->user()->canAccessCase($case), 403);
        abort_if($check->case_id !== $case->id, 404);
        abort_if($case->isCompletedStatus(), 403, 'Stated details cannot be changed after the report is finalized.');
        $request->validate([
            'check_data' => 'nullable|array|max:20',
            'check_data.*' => 'array|max:20',
            'check_data.*.*' => 'array|max:100',
            'check_files' => 'nullable|array|max:20',
            'check_files.*' => 'array|max:100',
            'check_files.*.*' => 'array|max:20',
            'check_files.*.*.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,odt,rtf,txt,csv,xls,xlsx,ods,ppt,pptx,odp,odg,odf,fodt,fods,fodp',
        ]);

        // Only the selected check may receive data from this form. Agency findings remain untouched.
        $case->setRelation('checks', collect([$check]));
        $this->captureCheckSubmission($request, $case, 'client');
        $case->unsetRelation('checks');
        $case->syncStatusAndCloseDate();

        return back()->with('success', 'Stated details and supporting documents saved for this check.');
    }

    public function updateCandidate(Request $request, Cases $case)
    {
        if (! auth()->user()->canAccessCase($case)) {
            abort(403);
        }

        $data = $request->validate([
            'candidate_name' => 'required|string|max:150',
            'candidate_email' => 'nullable|email|max:255',
            'candidate_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\+\-\s\(\)]+$/'],
            'candidate_father_name' => 'nullable|string|max:150',
            'candidate_designation' => 'nullable|string|max:100',
        ]);

        $case->update($data);

        return back()->with('success', 'Candidate details updated.');
    }

    public function destroy(Cases $case)
    {
        if (! auth()->user()->canAccessCase($case)) {
            abort(403);
        }

        $caseNumber = $case->case_number;
        $candidateName = $case->candidate_name;

        $case->load('documents');
        foreach ($case->documents as $doc) {
            if ($doc->stored_path) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($doc->stored_path);
            }
        }

        DB::transaction(function () use ($case) {
            $case->uploadToken()->delete();
            $case->documents()->delete();
            $case->checks()->delete();
            $case->delete();
        });

        return redirect()->route('client.cases.index')
            ->with('success', "Case {$caseNumber} ({$candidateName}) has been deleted.");
    }

    public function resendLink(Cases $case)
    {
        if (! auth()->user()->canAccessCase($case)) {
            abort(403);
        }

        if (empty($case->candidate_email)) {
            return back()->with('error', 'Cannot send email: Candidate has no email address. Please update candidate email first or copy/share the link manually.');
        }

        $case->load('checks', 'clientOrganization', 'uploadToken');

        $token = optional($case->uploadToken)->isValid() ? $case->uploadToken->token : Str::random(48);

        if (! optional($case->uploadToken)->isValid()) {
            $case->uploadToken()->updateOrCreate(
                ['case_id' => $case->id],
                ['token' => $token, 'used' => false, 'expires_at' => now()->addDays(7)],
            );
            $case->load('uploadToken');
        }

        $smtpActive = \App\Models\Setting::applyMailConfig();
        $mailError = null;
        try {
            Mail::to($case->candidate_email)->send(new CandidateInviteMail($case, $token, reminder: true));
        } catch (\Throwable $e) {
            $mailError = $e->getMessage();
            Log::warning('Failed to send candidate invite email: ' . $mailError);
        }

        if ($mailError) {
            return back()->with('warning', "Upload link ready, but email failed ({$mailError}).");
        }

        if (! $smtpActive) {
            return back()->with('warning', "Upload link ready, but SMTP is not configured in Admin → Email Settings yet.");
        }

        return back()->with('success', "Upload link re-sent to {$case->candidate_email}.");
    }

    public function uploadCheckDocuments(Request $request, Cases $case, \App\Models\CaseCheck $check)
    {
        if (! auth()->user()->canAccessCase($case)) {
            abort(403);
        }
        abort_if($check->case_id !== $case->id, 404);

        $request->validate([
            'files' => 'required|array|min:1|max:5',
            'files.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,odt,rtf,txt,csv,xls,xlsx,ods,ppt,pptx,odp,odg,odf,fodt,fods,fodp',
        ]);

        foreach ((array) $request->file('files', []) as $file) {
            $this->storeDocument($file, $case, $check, '_file', 'client');
        }

        if (in_array($check->status, ['Pending', 'Insufficiency'])) {
            $check->update(['status' => 'In Progress']);
            $case->syncStatusAndCloseDate();
        }

        return back()->with('success', 'Supporting documents uploaded successfully.');
    }
}
