<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\HandlesBulkCasesAndZip;
use App\Concerns\StoresCaseDocuments;
use App\Http\Controllers\Controller;
use App\Mail\CandidateInviteMail;
use App\Mail\InsufficiencyMail;
use App\Models\CaseCheck;
use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\ExcelImportBatch;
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
        Cases::ensureSchemaColumns();
        $query = Cases::with('clientOrganization')->withCheckProgress()
            ->orderByRaw("CASE WHEN priority = 'Urgent' THEN 0 ELSE 1 END")
            ->latest()->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('org')) {
            $query->where('client_organization_id', $request->org);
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
                ->orWhere('candidate_phone', 'like', "%$s%")
                ->orWhereHas('clientOrganization', fn ($o) => $o->where('name', 'like', "%$s%"))
            );
        }

        $cases = $query->paginate(15)->withQueryString();
        $organizations = ClientOrganization::orderBy('name')->get();
        $importBatches = ExcelImportBatch::with(['clientOrganization', 'importedBy'])
            ->withCount('cases')
            ->latest()
            ->limit(15)
            ->get();

        return view('admin.cases.index', compact('cases', 'organizations', 'importBatches'));
    }

    public function create()
    {
        Cases::ensureSchemaColumns();
        $checks = Check::where('active', true)->get();
        $organizations = ClientOrganization::orderBy('name')->get();
        $schemas = $checks->mapWithKeys(fn ($c) => [$c->slug => $c->schema ?? []]);
        $importBatches = ExcelImportBatch::with(['clientOrganization', 'importedBy'])
            ->withCount('cases')
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.cases.create', compact('checks', 'organizations', 'schemas', 'importBatches'));
    }

    public function store(Request $request)
    {
        Cases::ensureSchemaColumns();
        $activeChecks = Check::where('active', true)->get()->keyBy('slug');
        $validCheckSlugs = $activeChecks->keys()->toArray();

        $data = $request->validate([
            'client_organization_id' => 'nullable|exists:client_organizations,id',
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

        $organization = ! empty($data['client_organization_id'])
            ? ClientOrganization::find($data['client_organization_id'])
            : null;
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

        $case = DB::transaction(function () use ($data, $checkRows, $packagePricePaise, $additionalPricePaise, $gstPaise, $totalPricePaise) {
            $case = Cases::create([
                'case_number' => Cases::generateCaseNumber(),
                'client_organization_id' => $data['client_organization_id'] ?? null,
                'created_by' => auth()->id(),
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

        // Persist any details / documents the admin entered (optional in either mode).
        $this->captureCheckSubmission($request, $case, 'admin');
        foreach ((array) $request->file('case_documents', []) as $file) {
            if ($file && $file->isValid()) {
                $this->storeDocument($file, $case, null, '_case_pdf', 'admin');
            }
        }
        $case->syncStatusAndCloseDate();
        \App\Models\MonthlyInvoice::recordCaseBill($case, autoApprove: true);

        // Always generate a token so the case has an active upload link ready to copy/share anytime.
        $token = Str::random(48);
        $case->uploadToken()->create(['token' => $token, 'expires_at' => now()->addDays(7)]);
        $case->load('uploadToken');

        \App\Models\ActivityLog::record(
            'case_created',
            "Created case {$case->case_number} for {$case->candidate_name}",
            $case->clientOrganization ? "Organization: {$case->clientOrganization->name}" : null,
        );

        return redirect()->route('admin.cases.show', $case)
            ->with('success', 'Case created successfully! Upload link is ready below. Click "Send Upload Link" to email it to the candidate.');
    }

    public function analyzeBulkFile(Request $request)
    {
        Cases::ensureSchemaColumns();
        $request->validate([
            'bulk_csv' => 'required|file|max:5120',
        ]);

        $activeChecks = Check::where('active', true)->get()->keyBy('slug');
        $validSlugs = $activeChecks->keys()->toArray();

        try {
            $parsed = app(\App\Services\SmartExcelImporter::class)->parse(
                $request->file('bulk_csv'),
                $validSlugs,
                'from_sheet'
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'ok'    => false,
                'error' => collect($e->errors())->flatten()->first() ?: 'Could not analyze sheet.',
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'    => false,
                'error' => $e->getMessage(),
            ], 422);
        }

        $countsBySlug = [];
        $rowCheckSlugs = [];
        foreach ($parsed['rows'] as $row) {
            $slugs = array_keys($row['checks'] ?? []);
            $rowCheckSlugs[] = $slugs;
            foreach ($slugs as $slug) {
                $countsBySlug[$slug] = ($countsBySlug[$slug] ?? 0) + 1;
            }
        }

        $detectedList = [];
        foreach ($parsed['detected_checks'] as $slug) {
            $chk = $activeChecks[$slug] ?? null;
            $detectedList[] = [
                'slug'          => $slug,
                'name'          => $chk?->name ?? ucwords(str_replace('_', ' ', $slug)),
                'count'         => (int) ($countsBySlug[$slug] ?? 0),
                'default_price' => (int) (($chk?->standard_price_paise ?? 20000) / 100),
            ];
        }

        return response()->json([
            'ok'               => true,
            'sheet_name'       => $parsed['sheet_name'],
            'candidates_count' => count($parsed['rows']),
            'checks'           => $detectedList,
            'row_check_slugs'  => $rowCheckSlugs,
        ]);
    }

    public function bulkStore(Request $request)
    {
        $validSlugs = Check::where('active', true)->pluck('slug')->toArray();

        $data = $request->validate([
            'client_organization_id' => 'nullable|exists:client_organizations,id',
            'new_organization_name'  => 'nullable|string|max:150',
            'bulk_csv'               => 'required|file|max:5120',
            'checks'                 => 'nullable|array|max:25',
            'checks.*'               => ['string', 'in:'.implode(',', $validSlugs)],
            'tat_days'               => 'nullable|integer|min:1|max:60',
            'status_mode'            => 'nullable|in:from_sheet,pending',
            'bulk_pricing_mode'      => 'nullable|in:per_check,package',
            'per_check_price_rupees' => 'nullable|numeric|min:0|max:100000',
            'check_prices'           => 'nullable|array',
            'check_prices.*'         => 'nullable|numeric|min:0|max:100000',
            'package_price_rupees'      => 'nullable|numeric|min:0|max:1000000',
            'package_checks'            => 'nullable|array|max:25',
            'package_checks.*'          => ['string', 'in:'.implode(',', $validSlugs)],
            'extra_check_price'         => 'nullable|numeric|min:0|max:100000',
            'extra_check_prices'        => 'nullable|array',
            'extra_check_prices.*'      => 'nullable|numeric|min:0|max:100000',
            'extra_random_charge'       => 'nullable|numeric|min:0|max:1000000',
            'save_org_package'          => 'nullable|boolean',
            'apply_gst'                 => 'nullable|boolean',
        ]);

        try {
            $organization = null;
            $newOrgName = trim((string) ($data['new_organization_name'] ?? ''));
            if ($newOrgName !== '') {
                $organization = ClientOrganization::whereRaw('LOWER(name) = ?', [strtolower($newOrgName)])->first()
                    ?? ClientOrganization::create([
                        'name'      => $newOrgName,
                        'is_active' => true,
                    ]);
            } elseif (! empty($data['client_organization_id'])) {
                $organization = ClientOrganization::find($data['client_organization_id']);
            }

            $bulkPricingMode = (string) ($data['bulk_pricing_mode'] ?? 'per_check');
            $customPackagePricePaise = null;
            $customPackageSlugs = [];
            $perCheckPaise = null;
            $perCheckPricesBySlug = [];
            $extraRandomPerCasePaise = 0;

            if ($bulkPricingMode === 'package' && isset($data['package_price_rupees']) && $data['package_price_rupees'] !== '' && ! empty($data['package_checks'])) {
                $customPackagePricePaise = (int) round(((float) $data['package_price_rupees']) * 100);
                $customPackageSlugs = array_values(array_unique((array) $data['package_checks']));
                if (isset($data['extra_check_price']) && $data['extra_check_price'] !== '') {
                    $perCheckPaise = (int) round(((float) $data['extra_check_price']) * 100);
                }
                foreach ((array) ($data['extra_check_prices'] ?? []) as $slug => $rupees) {
                    if ($rupees !== null && $rupees !== '' && in_array($slug, $validSlugs, true)) {
                        $perCheckPricesBySlug[$slug] = (int) round(((float) $rupees) * 100);
                    }
                }
                if (isset($data['extra_random_charge']) && $data['extra_random_charge'] !== '') {
                    $extraRandomPerCasePaise = (int) round(((float) $data['extra_random_charge']) * 100);
                }
                if ($organization && $request->boolean('save_org_package')) {
                    $organization->update([
                        'package_name'        => count($customPackageSlugs) . '-Check Package',
                        'package_price_paise' => $customPackagePricePaise,
                        'package_checks'      => $customPackageSlugs,
                    ]);
                }
            } else {
                $perCheckPaise = array_key_exists('per_check_price_rupees', $data) && $data['per_check_price_rupees'] !== null && $data['per_check_price_rupees'] !== ''
                    ? (int) round(((float) $data['per_check_price_rupees']) * 100)
                    : null;
                foreach ((array) ($data['check_prices'] ?? []) as $slug => $rupees) {
                    if ($rupees !== null && $rupees !== '' && in_array($slug, $validSlugs, true)) {
                        $perCheckPricesBySlug[$slug] = (int) round(((float) $rupees) * 100);
                    }
                }
            }
            $applyGst = $request->has('apply_gst') ? (bool) $request->boolean('apply_gst') : true;

            $result = $this->importBulkCasesFromFile(
                file: $request->file('bulk_csv'),
                organization: $organization,
                createdByUserId: (int) auth()->id(),
                manualCheckSlugs: (array) ($data['checks'] ?? []),
                tatDays: (int) ($data['tat_days'] ?? 7),
                statusMode: (string) ($data['status_mode'] ?? 'from_sheet'),
                autoApproveBill: true,
                perCheckPricePaise: $perCheckPaise,
                applyGst: $applyGst,
                perCheckPricesBySlug: $perCheckPricesBySlug,
                customPackagePricePaise: $customPackagePricePaise,
                customPackageSlugs: $customPackageSlugs,
                extraRandomPerCasePaise: $extraRandomPerCasePaise,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Admin bulk Excel import failed: ' . $e->getMessage(), ['exception' => $e]);

            return back()->withInput()->withErrors([
                'bulk_csv' => 'Import failed: ' . $e->getMessage(),
            ]);
        }

        $orgNote = $organization ? " for {$organization->name}" : '';
        $billNote = ($result['total_price_paise'] ?? 0) > 0
            ? ' Total Bill: ₹' . number_format($result['total_price_paise'] / 100, 2) . ($applyGst ? ' (incl. 18% GST).' : '.')
            : '';
        $detectedNote = ! empty($result['detected_checks'])
            ? ' Auto-detected checks from sheet: ' . implode(', ', array_map(fn ($s) => ucwords(str_replace('_', ' ', $s)), $result['detected_checks'])) . '.'
            : '';

        return redirect()->route('admin.cases.index')
            ->with('success', "Smart Excel/CSV import complete: {$result['created']} " . Str::plural('case', $result['created']) . " created{$orgNote}." . $billNote . $detectedNote);
    }

    public function bulkDownload(Request $request)
    {
        $data = $request->validate([
            'case_ids'   => 'required|array|min:1|max:15',
            'case_ids.*' => 'integer|exists:cases,id',
        ]);

        $cases = Cases::whereIn('id', $data['case_ids'])->orderBy('id')->get();
        if ($cases->isEmpty()) {
            return back()->with('error', 'Select at least one case to download reports.');
        }

        return $this->streamBulkReportZip($cases);
    }

    public function bulkDestroy(Request $request)
    {
        $data = $request->validate([
            'case_ids'   => 'required|array|min:1|max:200',
            'case_ids.*' => 'integer|exists:cases,id',
        ]);

        $cases = Cases::whereIn('id', $data['case_ids'])->get();
        $count = $cases->count();
        $affectedOrgIds = $cases->pluck('client_organization_id')->filter()->unique()->values();

        DB::transaction(function () use ($cases) {
            foreach ($cases as $case) {
                $case->documents()->delete();
                $case->checks()->delete();
                $case->uploadToken()->delete();
                $case->delete();
            }
        });

        foreach ($affectedOrgIds as $orgId) {
            \App\Models\MonthlyInvoice::syncOrgInvoiceFromCases((int) $orgId);
        }

        \App\Models\ActivityLog::record(
            'bulk_deleted',
            "Bulk deleted {$count} selected " . Str::plural('case', $count),
            'Case numbers: ' . $cases->pluck('case_number')->take(10)->implode(', ') . ($count > 10 ? '…' : ''),
        );

        return back()->with('success', "Deleted {$count} selected " . Str::plural('case', $count) . ' permanently.');
    }

    public function destroyImportBatch(ExcelImportBatch $batch)
    {
        $fileName = $batch->file_name;
        $orgName = $batch->clientOrganization?->name;
        $deletedCount = 0;

        $affectedOrgIds = collect([$batch->client_organization_id]);

        DB::transaction(function () use ($batch, &$deletedCount, &$affectedOrgIds) {
            $cases = $batch->cases()->get();
            $deletedCount = $cases->count();
            $affectedOrgIds = $affectedOrgIds->merge($cases->pluck('client_organization_id'))->filter()->unique()->values();
            foreach ($cases as $case) {
                $case->documents()->delete();
                $case->checks()->delete();
                $case->uploadToken()->delete();
                $case->delete();
            }
            $batch->delete();
        });

        foreach ($affectedOrgIds as $orgId) {
            \App\Models\MonthlyInvoice::syncOrgInvoiceFromCases((int) $orgId);
        }

        \App\Models\ActivityLog::record(
            'batch_deleted',
            "Deleted Excel import '{$fileName}' ({$deletedCount} " . Str::plural('case', $deletedCount) . ')',
            $orgName ? "Organization: {$orgName}" : null,
        );

        return back()->with('success', "Deleted Excel import '{$fileName}' along with {$deletedCount} " . Str::plural('case', $deletedCount) . '.');
    }

    public function updatePricing(Request $request, Cases $case)
    {
        Cases::ensureSchemaColumns();
        $data = $request->validate([
            'pricing_mode'            => 'nullable|in:per_check,total',
            'per_check_price_rupees'  => 'nullable|numeric|min:0|max:100000',
            'check_prices'            => 'nullable|array',
            'check_prices.*'          => 'nullable|numeric|min:0|max:100000',
            'package_price_rupees'    => 'nullable|numeric|min:0|max:1000000',
            'additional_price_rupees' => 'nullable|numeric|min:0|max:1000000',
            'total_amount_rupees'     => 'nullable|numeric|min:0|max:10000000',
            'apply_gst'               => 'nullable|boolean',
        ]);

        $mode = (string) ($data['pricing_mode'] ?? 'total');
        $oldTotal = (int) ($case->total_price_paise ?? 0);
        $applyGst = (bool) $request->boolean('apply_gst');

        if ($mode === 'per_check') {
            $case->load('checks');
            $checkPricesInput = (array) ($data['check_prices'] ?? []);
            $flatPerCheckPaise = isset($data['per_check_price_rupees']) && $data['per_check_price_rupees'] !== ''
                ? (int) round(((float) $data['per_check_price_rupees']) * 100)
                : null;

            $additionalPaise = 0;
            foreach ($case->checks as $chk) {
                $keyById = (string) $chk->id;
                $keyBySlug = (string) $chk->check_type;
                if (array_key_exists($keyById, $checkPricesInput) && $checkPricesInput[$keyById] !== null && $checkPricesInput[$keyById] !== '') {
                    $paise = (int) round(((float) $checkPricesInput[$keyById]) * 100);
                } elseif (array_key_exists($keyBySlug, $checkPricesInput) && $checkPricesInput[$keyBySlug] !== null && $checkPricesInput[$keyBySlug] !== '') {
                    $paise = (int) round(((float) $checkPricesInput[$keyBySlug]) * 100);
                } elseif ($flatPerCheckPaise !== null) {
                    $paise = $flatPerCheckPaise;
                } else {
                    $paise = (int) ($chk->price_paise ?? 0);
                }
                $chk->update(['is_additional' => true, 'price_paise' => max(0, $paise)]);
                $additionalPaise += max(0, $paise);
            }
            $packagePaise = 0;
            $subtotal = $additionalPaise;
            $gstPaise = $applyGst ? (int) round($subtotal * 0.18) : 0;
            $newTotal = $subtotal + $gstPaise;
        } elseif (isset($data['total_amount_rupees']) && $data['total_amount_rupees'] !== null && $data['total_amount_rupees'] !== '') {
            $enteredPaise = (int) round(((float) $data['total_amount_rupees']) * 100);
            $packagePaise = 0;
            $additionalPaise = $enteredPaise;
            $gstPaise = $applyGst ? (int) round($enteredPaise * 0.18) : 0;
            $newTotal = $enteredPaise + $gstPaise;
        } else {
            $packagePaise = (int) round(((float) ($data['package_price_rupees'] ?? 0)) * 100);
            $additionalPaise = (int) round(((float) ($data['additional_price_rupees'] ?? 0)) * 100);
            $subtotal = $packagePaise + $additionalPaise;
            $gstPaise = $applyGst ? (int) round($subtotal * 0.18) : 0;
            $newTotal = $subtotal + $gstPaise;
        }

        $case->update([
            'package_price_paise'    => $packagePaise,
            'additional_price_paise' => $additionalPaise,
            'gst_paise'              => $gstPaise,
            'total_price_paise'      => $newTotal,
        ]);

        \App\Models\MonthlyInvoice::adjustOrgInvoice($case->client_organization_id, $newTotal - $oldTotal);
        \App\Models\ActivityLog::record(
            'pricing_updated',
            "Updated billing for {$case->case_number} ({$case->candidate_name}) to ₹" . number_format($newTotal / 100, 2),
            'Mode: ' . ($mode === 'per_check' ? 'Per-Check' : 'Full Amount') . ' · Previous: ₹' . number_format($oldTotal / 100, 2) . ($applyGst ? ' · incl. 18% GST' : ' · No GST'),
        );

        return back()->with('success', 'Case pricing updated to ₹' . number_format($newTotal / 100, 2) . ' (Monthly Billing synced).');
    }

    public function updateBatchPricing(Request $request, ExcelImportBatch $batch)
    {
        Cases::ensureSchemaColumns();
        $data = $request->validate([
            'pricing_mode'           => 'nullable|in:per_check_custom,per_check,batch_total',
            'per_check_price_rupees' => 'nullable|numeric|min:0|max:10000000',
            'check_prices'           => 'nullable|array',
            'check_prices.*'         => 'nullable|numeric|min:0|max:100000',
            'apply_gst'              => 'nullable|boolean',
        ]);

        $mode = (string) ($data['pricing_mode'] ?? 'per_check');
        $enteredPaise = isset($data['per_check_price_rupees']) && $data['per_check_price_rupees'] !== ''
            ? (int) round(((float) $data['per_check_price_rupees']) * 100)
            : 0;
        $customCheckPricesPaise = [];
        foreach ((array) ($data['check_prices'] ?? []) as $slug => $rupees) {
            if ($rupees !== null && $rupees !== '') {
                $customCheckPricesPaise[(string) $slug] = (int) round(((float) $rupees) * 100);
            }
        }

        if ($mode === 'per_check_custom' && empty($customCheckPricesPaise)) {
            return back()->withErrors(['bulk_csv' => 'Please enter at least one check price to update the batch.']);
        }

        $applyGst = (bool) $request->boolean('apply_gst');
        $deltaByOrg = [];
        $newGrandTotal = 0;
        $updatedCases = 0;

        DB::transaction(function () use ($batch, $mode, $enteredPaise, $customCheckPricesPaise, $applyGst, &$deltaByOrg, &$newGrandTotal, &$updatedCases) {
            $cases = $batch->cases()->with('checks')->get();
            $caseCount = $cases->count();
            if ($caseCount === 0) {
                return;
            }

            if ($mode === 'batch_total') {
                $basePerCase = intdiv($enteredPaise, $caseCount);
                $remainder = $enteredPaise - ($basePerCase * $caseCount);
                foreach ($cases as $idx => $case) {
                    $oldTotal = (int) ($case->total_price_paise ?? 0);
                    $subtotal = $basePerCase + ($idx === 0 ? $remainder : 0);
                    $gstPaise = $applyGst ? (int) round($subtotal * 0.18) : 0;
                    $newTotal = $subtotal + $gstPaise;

                    $case->update([
                        'package_price_paise'    => 0,
                        'additional_price_paise' => $subtotal,
                        'gst_paise'              => $gstPaise,
                        'total_price_paise'      => $newTotal,
                    ]);

                    if ($case->client_organization_id) {
                        $deltaByOrg[$case->client_organization_id] = ($deltaByOrg[$case->client_organization_id] ?? 0) + ($newTotal - $oldTotal);
                    }
                    $newGrandTotal += $newTotal;
                    $updatedCases++;
                }
            } elseif ($mode === 'per_check_custom') {
                foreach ($cases as $case) {
                    $oldTotal = (int) ($case->total_price_paise ?? 0);
                    $subtotal = 0;
                    foreach ($case->checks as $chk) {
                        $paise = array_key_exists($chk->check_type, $customCheckPricesPaise)
                            ? max(0, $customCheckPricesPaise[$chk->check_type])
                            : (int) ($chk->price_paise ?? 0);
                        $chk->update([
                            'is_additional' => true,
                            'price_paise'   => $paise,
                        ]);
                        $subtotal += $paise;
                    }
                    $gstPaise = $applyGst ? (int) round($subtotal * 0.18) : 0;
                    $newTotal = $subtotal + $gstPaise;

                    $case->update([
                        'package_price_paise'    => 0,
                        'additional_price_paise' => $subtotal,
                        'gst_paise'              => $gstPaise,
                        'total_price_paise'      => $newTotal,
                    ]);

                    if ($case->client_organization_id) {
                        $deltaByOrg[$case->client_organization_id] = ($deltaByOrg[$case->client_organization_id] ?? 0) + ($newTotal - $oldTotal);
                    }
                    $newGrandTotal += $newTotal;
                    $updatedCases++;
                }
            } else {
                foreach ($cases as $case) {
                    $oldTotal = (int) ($case->total_price_paise ?? 0);
                    $checkCount = $case->checks->count();
                    foreach ($case->checks as $chk) {
                        $chk->update([
                            'is_additional' => true,
                            'price_paise'   => $enteredPaise,
                        ]);
                    }
                    $subtotal = $checkCount * $enteredPaise;
                    $gstPaise = $applyGst ? (int) round($subtotal * 0.18) : 0;
                    $newTotal = $subtotal + $gstPaise;

                    $case->update([
                        'package_price_paise'    => 0,
                        'additional_price_paise' => $subtotal,
                        'gst_paise'              => $gstPaise,
                        'total_price_paise'      => $newTotal,
                    ]);

                    if ($case->client_organization_id) {
                        $deltaByOrg[$case->client_organization_id] = ($deltaByOrg[$case->client_organization_id] ?? 0) + ($newTotal - $oldTotal);
                    }
                    $newGrandTotal += $newTotal;
                    $updatedCases++;
                }
            }
        });

        $affectedOrgIds = collect([$batch->client_organization_id])->merge(array_keys($deltaByOrg))->filter()->unique();
        foreach ($affectedOrgIds as $orgId) {
            \App\Models\MonthlyInvoice::syncOrgInvoiceFromCases((int) $orgId);
        }

        $modeDesc = match ($mode) {
            'batch_total'      => 'Full Batch Subtotal ₹' . number_format($enteredPaise / 100, 2),
            'per_check_custom' => 'Custom Per-Check Rates (' . collect($customCheckPricesPaise)->map(fn ($p, $s) => ucwords(str_replace('_', ' ', $s)) . ' ₹' . number_format($p / 100, 0))->implode(', ') . ')',
            default            => '₹' . number_format($enteredPaise / 100, 2) . '/check',
        };

        \App\Models\ActivityLog::record(
            'pricing_updated',
            "Updated pricing for Excel batch '{$batch->file_name}' ({$updatedCases} cases)",
            "{$modeDesc} · New Batch Total: ₹" . number_format($newGrandTotal / 100, 2) . ($applyGst ? ' (incl. 18% GST)' : ' (No GST)'),
        );

        return back()->with('success', "Updated {$updatedCases} cases in '{$batch->file_name}'. New Batch Total: ₹" . number_format($newGrandTotal / 100, 2) . '.');
    }

    public function emailReport(Cases $case)
    {
        $recipients = $case->clientNotificationEmails();
        if ($recipients->isEmpty()) {
            return back()->with('error', 'No active client email found for this case.');
        }

        $smtpActive = \App\Models\Setting::applyMailConfig();
        try {
            foreach ($recipients as $email) {
                Mail::to($email)->send(new \App\Mail\CaseCompletedMail($case));
            }
        } catch (\Throwable $e) {
            Log::warning('Manual client report email failed: ' . $e->getMessage());

            return back()->with('error', 'Failed to send report email: ' . $e->getMessage());
        }

        $list = $recipients->implode(', ');

        return back()->with(
            'success',
            $smtpActive
                ? "Report notification emailed to client ({$list})."
                : "Report email queued/logged for {$list}. Configure SMTP in Admin → Email Settings for live delivery."
        );
    }

    public function resendLink(Cases $case)
    {
        $case->load('checks', 'clientOrganization', 'uploadToken');

        if (empty($case->candidate_email)) {
            return back()->with('error', 'Cannot send email: Candidate has no email address. Please update candidate email first or copy/share the link manually.');
        }

        // Reuse a still-valid token, otherwise issue a fresh one.
        $token = optional($case->uploadToken)->isValid() ? $case->uploadToken->token : Str::random(48);

        if (! optional($case->uploadToken)->isValid()) {
            $case->uploadToken()->updateOrCreate(
                ['case_id' => $case->id],
                ['token' => $token, 'used' => false, 'expires_at' => now()->addDays(7)],
            );
            $case->load('uploadToken');
        }

        $mailResult = $this->sendInvite($case, $token, reminder: true);

        if ($mailResult['error']) {
            return back()->with('warning', "Upload link refreshed, but email failed ({$mailResult['error']}). Check Admin → Email Settings.");
        }

        if (! $mailResult['smtp']) {
            return back()->with('success', "Upload link ready for {$case->candidate_email}. (Configure SMTP in Admin → Email Settings to send real emails.)");
        }

        return back()->with('success', "Upload link re-sent to {$case->candidate_email}.");
    }

    public function triggerInsufficiency(Request $request, Cases $case, CaseCheck $check)
    {
        abort_if($check->case_id !== $case->id, 404);
        $data = $request->validate(['reason' => 'nullable|string|max:1000']);

        $check->update([
            'status' => 'Insufficiency',
            'comments' => $data['reason'] ? ('Insufficiency Raised: ' . $data['reason']) : $check->comments,
            'completed_at' => null,
        ]);
        $case->syncStatusAndCloseDate();
        $case->load('uploadToken');

        // Issue / refresh a token so the candidate can re-upload, preserving existing valid token so earlier emails stay valid.
        $token = optional($case->uploadToken)->isValid() ? $case->uploadToken->token : Str::random(48);
        $case->uploadToken()->updateOrCreate(
            ['case_id' => $case->id],
            ['token' => $token, 'used' => false, 'expires_at' => now()->addDays(7)],
        );
        $case->load('uploadToken');

        if (! empty($case->candidate_email)) {
            try {
                \App\Models\Setting::applyMailConfig();
                Mail::to($case->candidate_email)->send(new InsufficiencyMail(
                    case: $case,
                    token: $token,
                    checkName: $check->display_name,
                    reason: $data['reason'] ?? null,
                    expiresAt: $case->uploadToken->expires_at,
                ));
            } catch (\Throwable $e) {
                Log::warning('Failed to send insufficiency email: '.$e->getMessage());
            }
        }

        return back()->with('success', ! empty($case->candidate_email)
            ? 'Insufficiency raised and the candidate has been notified.'
            : 'Insufficiency raised. (No candidate email on file — share the upload link manually.)');
    }

    private function sendInvite(Cases $case, string $token, bool $reminder = false, bool $requestDocuments = true): array
    {
        $smtpConfigured = \App\Models\Setting::applyMailConfig();

        try {
            Mail::to($case->candidate_email)->send(new CandidateInviteMail($case, $token, $reminder, $requestDocuments));

            return ['sent' => true, 'smtp' => $smtpConfigured, 'error' => null];
        } catch (\Throwable $e) {
            Log::warning('Failed to send candidate invite email: '.$e->getMessage());

            return ['sent' => false, 'smtp' => $smtpConfigured, 'error' => $e->getMessage()];
        }
    }

    public function show(Cases $case)
    {
        $case->load('checks.documents', 'documents', 'clientOrganization', 'createdBy', 'uploadToken');

        $allChecks = Check::where('active', true)->get();
        $schemas = $allChecks->mapWithKeys(fn ($c) => [$c->slug => $c->schema ?? []]);

        return view('admin.cases.show', compact('case', 'schemas', 'allChecks'));
    }

    public function updateCandidate(Request $request, Cases $case)
    {
        $data = $request->validate([
            'candidate_name' => 'required|string|max:150',
            'candidate_email' => 'nullable|email|max:255',
            'candidate_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\+\-\s\(\)]+$/'],
            'candidate_father_name' => 'nullable|string|max:150',
            'candidate_designation' => 'nullable|string|max:100',
        ]);

        $case->update($data);

        return back()->with('success', 'Candidate profile updated.');
    }

    public function destroy(Cases $case)
    {
        $caseNumber = $case->case_number;
        $candidateName = $case->candidate_name;

        $case->load('documents');
        foreach ($case->documents as $doc) {
            if ($doc->stored_path) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($doc->stored_path);
            }
        }

        $orgId = $case->client_organization_id;

        DB::transaction(function () use ($case) {
            $case->uploadToken()->delete();
            $case->documents()->delete();
            $case->checks()->delete();
            $case->delete();
        });

        \App\Models\MonthlyInvoice::syncOrgInvoiceFromCases($orgId);

        \App\Models\ActivityLog::record(
            'case_deleted',
            "Deleted case {$caseNumber} ({$candidateName})",
        );

        return redirect()->route('admin.cases.index')
            ->with('success', "Case {$caseNumber} ({$candidateName}) has been deleted.");
    }

    public function addCheck(Request $request, Cases $case)
    {
        $validSlugs = Check::where('active', true)->pluck('slug')->toArray();
        $data = $request->validate([
            'check_type' => ['required', 'string', 'in:' . implode(',', $validSlugs)],
        ]);

        if ($case->checks()->where('check_type', $data['check_type'])->exists()) {
            return back()->with('warning', 'That check is already assigned to this case.');
        }

        $case->checks()->create([
            'check_type' => $data['check_type'],
            'status' => 'Pending',
        ]);

        $case->syncStatusAndCloseDate();

        return back()->with('success', 'Check added to the case.');
    }

    public function destroyCheck(Cases $case, CaseCheck $check)
    {
        abort_if($check->case_id !== $case->id, 404);

        if ($case->checks()->count() <= 1) {
            return back()->with('error', 'A case must have at least one verification check.');
        }

        foreach ($check->documents as $doc) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($doc->stored_path);
            $doc->delete();
        }

        $check->delete();
        $case->syncStatusAndCloseDate();

        return back()->with('success', 'Check removed from the case.');
    }

    public function updateCheck(Request $request, Cases $case, CaseCheck $check)
    {
        abort_if($check->case_id !== $case->id, 404);
        $data = $request->validate([
            'status' => 'required|in:Pending,In Progress,Insufficiency,Amber,Discrepancy Found,Clear,Failed,Completed',
            'comments' => 'nullable|string|max:5000',
            'verified_data' => 'nullable|array',
            'verified_files' => 'nullable|array|max:10',
            'verified_files.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,odt,rtf,txt,csv,xls,xlsx,ods,ppt,pptx,odp,odg,odf,fodt,fods,fodp',
        ]);

        $update = [
            'status' => $data['status'],
            'comments' => $data['comments'] ?? null,
        ];

        if ($request->has('verified_data')) {
            $update['verified_data'] = $this->pruneEmpty($request->input('verified_data', []));
        }

        if (in_array($data['status'], ['Clear', 'Completed', 'Discrepancy Found', 'Failed', 'Amber'])) {
            $update['completed_at'] = $check->completed_at ?? now();
        } else {
            $update['completed_at'] = null;
        }

        $check->update($update);

        // Admin-uploaded verified documents.
        foreach ((array) $request->file('verified_files', []) as $file) {
            $this->storeDocument($file, $case, $check, 'verified', 'admin');
        }

        $case->syncStatusAndCloseDate();

        return back()->with('success', 'Check updated successfully.');
    }

    public function quickStatus(Request $request, Cases $case, CaseCheck $check)
    {
        abort_if($check->case_id !== $case->id, 404);

        $data = $request->validate([
            'status' => 'required|in:Pending,In Progress,Insufficiency,Amber,Discrepancy Found,Clear,Failed,Completed',
        ]);

        $update = ['status' => $data['status']];
        if (in_array($data['status'], ['Clear', 'Completed', 'Discrepancy Found', 'Failed', 'Amber'])) {
            $update['completed_at'] = $check->completed_at ?? now();
        } else {
            $update['completed_at'] = null;
        }

        $check->update($update);
        $case->syncStatusAndCloseDate();
        $case->refresh()->load('checks');

        if ($request->expectsJson()) {
            $total = $case->checks->count();
            $done  = $case->checks->whereIn('status', ['Clear', 'Completed', 'Failed', 'Discrepancy Found', 'Amber'])->count();

            return response()->json([
                'ok'           => true,
                'check_status' => $check->status,
                'case_status'  => $case->status,
                'done_checks'  => $done,
                'total_checks' => $total,
                'pct_done'     => $total > 0 ? (int) round($done / $total * 100) : 0,
            ]);
        }

        return back()->with('success', ucwords(str_replace('_', ' ', $check->check_type)) . " status updated to {$data['status']}.");
    }

    public function updateCheckSchema(Request $request, Cases $case, CaseCheck $check)
    {
        abort_if($check->case_id !== $case->id, 404);
        app(\App\Services\CheckSchemaEditor::class)->update($check, $request);

        return back()->with('success', $request->boolean('reset_default')
            ? 'Check fields reset to the default template. Saved values and documents were retained.'
            : 'Check layout saved. Labels, sections and fields are ready for this case.');
    }
    public function report(Cases $case)
    {
        return $this->caseReportPdf($case);
    }

    public function updateStatus(Request $request, Cases $case)
    {
        $data = $request->validate([
            'status' => 'required|in:Pending,In Progress,Insufficiency,Amber,Discrepancy Found,On Hold,Completed - Green (Clear),Completed - Discrepancy Found',
            'admin_notes' => 'nullable|string|max:5000',
        ]);

        $case->update([
            'admin_notes' => $data['admin_notes'] ?? $case->admin_notes,
        ]);
        $case->syncStatusAndCloseDate($data['status']);

        return back()->with('success', 'Case status and notes updated.');
    }
}
