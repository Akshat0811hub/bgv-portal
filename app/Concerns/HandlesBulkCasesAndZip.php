<?php

namespace App\Concerns;

use App\Models\Cases;
use App\Models\Check;
use App\Models\ClientOrganization;
use App\Models\ExcelImportBatch;
use App\Models\MonthlyInvoice;
use App\Services\CaseReportBuilder;
use App\Services\SmartExcelImporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

trait HandlesBulkCasesAndZip
{
    /**
     * Import cases from an .xlsx or .csv file, auto-detecting verification checks
     * from Row 1 column headers (merged with any manually ticked checks).
     *
     * @param  array<string>  $manualCheckSlugs
     * @return array{created: int, detected_checks: array<string>, sheet_name: string}
     */
    protected function importBulkCasesFromFile(
        UploadedFile $file,
        ?ClientOrganization $organization,
        int $createdByUserId,
        array $manualCheckSlugs,
        int $tatDays,
        string $statusMode,
        bool $autoApproveBill,
        ?int $perCheckPricePaise = null,
        bool $applyGst = true,
        array $perCheckPricesBySlug = [],
        ?int $customPackagePricePaise = null,
        array $customPackageSlugs = [],
        int $extraRandomPerCasePaise = 0,
    ): array {
        Cases::ensureSchemaColumns();

        $activeChecks = Check::where('active', true)->get()->keyBy('slug');
        $validSlugs = $activeChecks->keys()->toArray();
        $manualSlugs = array_values(array_intersect(array_unique($manualCheckSlugs), $validSlugs));

        $importer = app(SmartExcelImporter::class);
        $parsed = $importer->parse($file, $validSlugs, $statusMode);
        $rows = $parsed['rows'];
        $detectedSlugs = $parsed['detected_checks'];

        if (empty($detectedSlugs) && empty($manualSlugs)) {
            $headerPreview = ! empty($parsed['headers']) ? ' Found headers: [' . implode(', ', array_slice($parsed['headers'], 0, 12)) . '].' : '';
            throw ValidationException::withMessages([
                'checks' => 'No verification check columns were recognized in your sheet header.' . $headerPreview . ' Either rename a check column (e.g. Physical Address Verification, CRC, Aadhaar, PAN, Employment 1, Education 1, CIBIL, UAN) or tick at least one check manually below.',
            ]);
        }

        // Pre-validate that every candidate row has at least one applicable check (not all NA) before inserting anything
        $allNaRows = [];
        foreach ($rows as $row) {
            if (empty($row['checks']) && empty($manualSlugs)) {
                $rNum = $row['excel_row'] ?? '?';
                $allNaRows[] = "Row {$rNum} ({$row['candidate_name']})";
            }
        }
        if (! empty($allNaRows)) {
            $sample = implode(', ', array_slice($allNaRows, 0, 5));
            throw ValidationException::withMessages([
                'bulk_csv' => "Sheet needs clarification: {$sample} has 'NA' / blank for ALL verification checks, so no check can be added to their profile. Please set at least one check (or remove those rows / select a fallback check below).",
            ]);
        }

        $packageSlugs = ! empty($customPackageSlugs)
            ? array_values(array_unique($customPackageSlugs))
            : (is_array($organization?->package_checks) ? $organization->package_checks : []);
        $effectivePackagePricePaise = $customPackagePricePaise !== null
            ? max(0, $customPackagePricePaise)
            : (int) ($organization?->package_price_paise ?? 0);
        $hasPackage = count($packageSlugs) > 0 && $effectivePackagePricePaise > 0;

        $batch = ExcelImportBatch::create([
            'file_name'              => Str::limit((string) ($file->getClientOriginalName() ?: 'upload.xlsx'), 250, ''),
            'sheet_name'             => Str::limit((string) ($parsed['sheet_name'] ?? 'Sheet1'), 120, ''),
            'client_organization_id' => $organization?->id,
            'imported_by'            => $createdByUserId,
            'cases_count'            => 0,
            'detected_checks'        => array_values(array_unique(array_merge($detectedSlugs, $manualSlugs))),
        ]);

        $created = 0;
        $grandTotalPaise = 0;

        foreach ($rows as $row) {
            // Merge sheet-detected checks with manually ticked checks
            $rowChecks = $row['checks'];
            foreach ($manualSlugs as $slug) {
                if (! isset($rowChecks[$slug])) {
                    $status = $statusMode === 'from_sheet'
                        ? $importer->mapCheckStatus('', (string) ($row['overall_status_raw'] ?? ''))
                        : 'Pending';

                    $rowChecks[$slug] = [
                        'slug'      => $slug,
                        'status'    => $status,
                        'form_data' => $importer->buildCheckFormData($slug, null, '', [
                            'name'    => $row['candidate_name'],
                            'father'  => $row['candidate_father_name'] ?? '',
                            'phone'   => $row['candidate_phone'] ?? '',
                            'dob'     => $row['dob'] ?? null,
                            'address' => $row['address'] ?? '',
                            'aadhaar' => $row['aadhaar'] ?? '',
                            'pan'     => $row['pan'] ?? '',
                        ]),
                        'raw_value' => '',
                    ];
                }
            }

            if (empty($rowChecks)) {
                continue;
            }

            $slugsForCase = array_keys($rowChecks);
            $hasCustomPackage = $customPackagePricePaise !== null && count($customPackageSlugs) > 0;
            $hasPerCheckMap = ! empty($perCheckPricesBySlug);
            $useCustomPerCheck = ! $hasCustomPackage && ($perCheckPricePaise !== null || $hasPerCheckMap);
            $usedPackage = ! $useCustomPerCheck && $hasPackage && count(array_intersect($slugsForCase, $packageSlugs)) > 0;
            $packagePricePaise = $usedPackage ? $effectivePackagePricePaise : 0;
            $additionalPricePaise = 0;
            $checkPayloads = [];

            foreach ($rowChecks as $slug => $meta) {
                $inPackage = $usedPackage && in_array($slug, $packageSlugs, true);
                if ($inPackage) {
                    $isAdditional = false;
                    $pricePaise = 0;
                } elseif ($hasPerCheckMap && array_key_exists($slug, $perCheckPricesBySlug)) {
                    $isAdditional = true;
                    $pricePaise = max(0, (int) $perCheckPricesBySlug[$slug]);
                } elseif ($perCheckPricePaise !== null) {
                    $isAdditional = true;
                    $pricePaise = max(0, $perCheckPricePaise);
                } else {
                    $isAdditional = ! ($hasPackage && in_array($slug, $packageSlugs, true));
                    $pricePaise = $isAdditional ? (int) ($activeChecks[$slug]->standard_price_paise ?? 20000) : 0;
                }
                if ($isAdditional) {
                    $additionalPricePaise += $pricePaise;
                }

                $isDone = in_array($meta['status'], Cases::COMPLETED_CHECK_STATUSES, true);
                $completedAt = $isDone
                    ? (! empty($row['report_closed_date']) ? \Illuminate\Support\Carbon::parse($row['report_closed_date'])->endOfDay() : now())
                    : null;

                $checkPayloads[] = [
                    'check_type'    => $slug,
                    'status'        => $meta['status'],
                    'is_additional' => $isAdditional,
                    'price_paise'   => $pricePaise,
                    'form_data'     => ! empty($meta['form_data']) ? $meta['form_data'] : null,
                    'completed_at'  => $completedAt,
                ];
            }

            if ($extraRandomPerCasePaise > 0) {
                $additionalPricePaise += $extraRandomPerCasePaise;
            }

            $gstPaise = $applyGst ? (int) round(($packagePricePaise + $additionalPricePaise) * 0.18) : 0;
            $totalPricePaise = $packagePricePaise + $additionalPricePaise + $gstPaise;

            $case = DB::transaction(function () use (
                $row,
                $organization,
                $createdByUserId,
                $batch,
                $checkPayloads,
                $packagePricePaise,
                $additionalPricePaise,
                $gstPaise,
                $totalPricePaise,
                $tatDays
            ) {
                $case = Cases::create([
                    'case_number'            => Cases::generateCaseNumber(),
                    'client_organization_id' => $organization?->id,
                    'created_by'             => $createdByUserId,
                    'import_batch_id'        => $batch->id,
                    'status'                 => 'Pending',
                    'package_price_paise'    => $packagePricePaise,
                    'additional_price_paise' => $additionalPricePaise,
                    'gst_paise'              => $gstPaise,
                    'total_price_paise'      => $totalPricePaise,
                    'candidate_name'         => $row['candidate_name'],
                    'candidate_email'        => $row['candidate_email'],
                    'candidate_phone'        => $row['candidate_phone'],
                    'candidate_father_name'  => $row['candidate_father_name'],
                    'case_start_date'        => $row['case_start_date'],
                    'report_closed_date'     => $row['report_closed_date'],
                    'joining_date'           => $row['joining_date'],
                    'priority'               => $row['priority'],
                    'tat_days'               => $tatDays,
                    'admin_notes'            => $row['remark'],
                ]);

                foreach ($checkPayloads as $payload) {
                    $case->checks()->create($payload);
                }

                $computedStatus = $case->recalculateStatus();
                $updates = ['status' => $computedStatus];
                if ($case->isCompletedStatus($computedStatus) && ! $case->report_closed_date) {
                    $updates['report_closed_date'] = today();
                } elseif (! $case->isCompletedStatus($computedStatus)) {
                    $updates['report_closed_date'] = null;
                }
                $case->update($updates);

                $case->uploadToken()->create(['token' => Str::random(48), 'expires_at' => now()->addDays(7)]);

                return $case;
            }, attempts: 5);

            MonthlyInvoice::recordCaseBill($case, autoApprove: $autoApproveBill);
            $grandTotalPaise += $totalPricePaise;
            $created++;
        }

        if ($created === 0) {
            $batch->delete();
            throw ValidationException::withMessages([
                'bulk_csv' => 'No cases could be created — check that candidate rows have at least one active verification check.',
            ]);
        }

        $batch->update(['cases_count' => $created]);

        $orgLabel = $organization ? " for {$organization->name}" : '';
        $checksSummary = implode(', ', array_map(fn ($s) => ucwords(str_replace('_', ' ', $s)), $batch->detected_checks ?? []));
        $billNote = $grandTotalPaise > 0 ? ' · Total Bill: ₹' . number_format($grandTotalPaise / 100, 2) : '';
        \App\Models\ActivityLog::record(
            'bulk_imported',
            "Imported {$created} " . Str::plural('case', $created) . " from {$batch->file_name}{$orgLabel}",
            ($checksSummary !== '' ? "Checks: {$checksSummary}" : '') . $billNote,
            $createdByUserId,
        );

        return [
            'created'           => $created,
            'detected_checks'   => $detectedSlugs,
            'sheet_name'        => $parsed['sheet_name'],
            'batch_id'          => $batch->id,
            'total_price_paise' => $grandTotalPaise,
        ];
    }

    protected function streamBulkReportZip(Collection $cases)
    {
        if (! class_exists(ZipArchive::class)) {
            abort(500, 'ZIP extension is not enabled on this server.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'ov_reports_') . '.zip';
        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Could not create ZIP archive.');
        }

        $builder = app(CaseReportBuilder::class);
        foreach ($cases as $case) {
            $pdfBytes = $builder->build($case);
            $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $case->candidate_name ?: 'Candidate');
            $entryName = "{$case->case_number}_{$safeName}.pdf";
            $zip->addFromString($entryName, $pdfBytes);
        }
        $zip->close();

        $downloadName = 'Orbit_Verify_Reports_' . now()->format('Y-m-d') . '.zip';

        return response()->download($tmpFile, $downloadName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }
}
