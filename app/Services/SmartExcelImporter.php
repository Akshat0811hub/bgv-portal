<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class SmartExcelImporter
{
    public const MAX_ROWS = 200;

    /**
     * Parse an uploaded .xlsx or .csv file into normalized candidate + check rows.
     *
     * @param  array<string>  $activeCheckSlugs  Active check slugs from DB
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     detected_checks: array<string>,
     *     sheet_name: string
     * }
     */
    public function parse(UploadedFile $file, array $activeCheckSlugs, string $statusMode = 'from_sheet'): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
        $path = $file->getRealPath();

        if (! $path || ! is_readable($path)) {
            throw ValidationException::withMessages(['bulk_csv' => 'Unable to read the uploaded file.']);
        }

        if ($ext === 'xlsx') {
            [$sheetName, $grid] = $this->readXlsxFirstSheet($path);
        } elseif (in_array($ext, ['csv', 'txt'], true)) {
            $sheetName = 'CSV';
            $grid = $this->readCsv($path);
        } else {
            throw ValidationException::withMessages(['bulk_csv' => 'Please upload a valid .xlsx or .csv file.']);
        }

        if (empty($grid)) {
            throw ValidationException::withMessages(['bulk_csv' => 'The uploaded sheet is empty.']);
        }

        // Find the header row within the first 5 rows (must contain a Name column)
        $headerRowIdx = null;
        $columnMap = [];
        $checkColumns = []; // colIdx => ['slug' => ..., 'mode' => ?string]

        $scanLimit = min(5, count($grid));
        for ($r = 0; $r < $scanLimit; $r++) {
            [$map, $checks] = $this->analyzeHeaders($grid[$r], $activeCheckSlugs);
            if (isset($map['candidate_name'])) {
                $headerRowIdx = $r;
                $columnMap = $map;
                $checkColumns = $checks;
                break;
            }
        }

        if ($headerRowIdx === null) {
            throw ValidationException::withMessages([
                'bulk_csv' => 'Could not find a "Name" or "Candidate Name" column in the first 5 rows of your sheet.',
            ]);
        }

        $detectedSlugs = array_values(array_unique(array_column($checkColumns, 'slug')));
        $rawHeaders = $grid[$headerRowIdx];

        // If no column was explicitly named "Address", check if an unnamed column clearly holds addresses (e.g. contains 6-digit pincodes / commas)
        if (! isset($columnMap['address'])) {
            $unnamedCols = [];
            foreach ($rawHeaders as $cIdx => $hText) {
                if ($this->cleanText($hText) === '' && ! isset($checkColumns[$cIdx])) {
                    $unnamedCols[] = $cIdx;
                }
            }
            foreach ($unnamedCols as $uIdx) {
                $addrHits = 0;
                $sampleEnd = min(count($grid), $headerRowIdx + 8);
                for ($sr = $headerRowIdx + 1; $sr < $sampleEnd; $sr++) {
                    $sampleVal = $this->cleanMultiline($grid[$sr][$uIdx] ?? '');
                    if (strlen($sampleVal) >= 18 && (preg_match('/\b\d{6}\b/', $sampleVal) || substr_count($sampleVal, ',') >= 2)) {
                        $addrHits++;
                    }
                }
                if ($addrHits >= 2) {
                    $columnMap['address'] = $uIdx;
                    break;
                }
            }
        }

        $rows = [];
        $confusionErrors = [];

        for ($r = $headerRowIdx + 1; $r < count($grid); $r++) {
            $rawRow = $grid[$r];
            $excelRowNum = $r + 1;

            // Skip completely empty rows
            $hasAnyContent = false;
            foreach ($rawRow as $cell) {
                if ($this->cleanText($cell) !== '') {
                    $hasAnyContent = true;
                    break;
                }
            }
            if (! $hasAnyContent) {
                continue;
            }

            $name = $this->cleanText($rawRow[$columnMap['candidate_name']] ?? '');
            if ($name === '') {
                // Only flag as an error if candidate-like data (phone, email, or a check value) is present
                $hasCandidateSignals = (isset($columnMap['candidate_phone']) && $this->cleanText($rawRow[$columnMap['candidate_phone']] ?? '') !== '')
                    || (isset($columnMap['candidate_email']) && $this->cleanText($rawRow[$columnMap['candidate_email']] ?? '') !== '');
                foreach ($checkColumns as $colIdx => $_meta) {
                    if ($this->cleanText($rawRow[$colIdx] ?? '') !== '') {
                        $hasCandidateSignals = true;
                        break;
                    }
                }
                if ($hasCandidateSignals) {
                    $confusionErrors[] = "Row {$excelRowNum}: Candidate Name is missing, but other data is filled. Please enter the candidate's Name or remove this row.";
                }
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw ValidationException::withMessages([
                    'bulk_csv' => 'Please upload at most ' . self::MAX_ROWS . ' candidates per sheet.',
                ]);
            }

            $email = isset($columnMap['candidate_email']) ? $this->cleanText($rawRow[$columnMap['candidate_email']] ?? '') : '';
            $phone = isset($columnMap['candidate_phone']) ? $this->cleanPhone($rawRow[$columnMap['candidate_phone']] ?? '') : '';
            $father = isset($columnMap['candidate_father_name']) ? $this->cleanText($rawRow[$columnMap['candidate_father_name']] ?? '') : '';

            $dobRaw = isset($columnMap['dob']) ? $this->cleanText($rawRow[$columnMap['dob']] ?? '') : '';
            $dob = $dobRaw !== '' ? $this->parseDate($dobRaw, isDob: true) : null;
            if ($dobRaw !== '' && $dob === null && ! $this->isSkippedCheckValue($dobRaw)) {
                $confusionErrors[] = "Row {$excelRowNum} ({$name}): DOB '{$dobRaw}' could not be understood. Please use a valid date (e.g. 01-Jan-1992 or 1992-01-01) or leave blank.";
            }

            $address = isset($columnMap['address']) ? $this->cleanMultiline($rawRow[$columnMap['address']] ?? '') : '';

            $startRaw = $this->firstNonEmptyCell($rawRow, (array) ($columnMap['case_start_date_cols'] ?? []));
            $caseStartDate = $startRaw !== '' ? $this->parseDate($startRaw) : null;
            if ($startRaw !== '' && $caseStartDate === null && ! $this->isSkippedCheckValue($startRaw)) {
                $confusionErrors[] = "Row {$excelRowNum} ({$name}): Case Rec / Start Date '{$startRaw}' is not a valid date. Please use format like 25-Sep-2026 or 2026-09-25.";
            }

            $closedRaw = $this->firstNonEmptyCell($rawRow, (array) ($columnMap['report_closed_date_cols'] ?? []));
            $reportClosedDate = $closedRaw !== '' ? $this->parseDate($closedRaw) : null;
            if ($closedRaw !== '' && $reportClosedDate === null && ! $this->isSkippedCheckValue($closedRaw)) {
                $confusionErrors[] = "Row {$excelRowNum} ({$name}): Case Closed Date '{$closedRaw}' is not a valid date. Please use format like 29-Sep-2026 or leave blank.";
            }

            $joiningDate = isset($columnMap['joining_date']) ? $this->parseDate($rawRow[$columnMap['joining_date']] ?? '') : null;
            $prioRaw = isset($columnMap['priority']) ? strtolower($this->cleanText($rawRow[$columnMap['priority']] ?? '')) : 'normal';
            $priority = str_contains($prioRaw, 'urgent') || str_contains($prioRaw, 'high') ? 'Urgent' : 'Normal';
            $overallStatusRaw = isset($columnMap['status']) ? $this->cleanText($rawRow[$columnMap['status']] ?? '') : '';
            $remark = isset($columnMap['remark']) ? $this->cleanMultiline($rawRow[$columnMap['remark']] ?? '') : '';
            $aadhaarVal = isset($columnMap['aadhaar_value']) ? $this->cleanNumericId($rawRow[$columnMap['aadhaar_value']] ?? '') : '';
            $panVal = isset($columnMap['pan_value']) ? strtoupper($this->cleanText($rawRow[$columnMap['pan_value']] ?? '')) : '';

            // Check whether ANY check column in this row has a non-blank value
            $rowHasAnyNonBlankCheckCell = false;
            foreach ($checkColumns as $colIdx => $_meta) {
                if ($this->cleanText($rawRow[$colIdx] ?? '') !== '') {
                    $rowHasAnyNonBlankCheckCell = true;
                    break;
                }
            }

            // Build per-row checks from detected check columns
            $rowChecks = [];
            foreach ($checkColumns as $colIdx => $meta) {
                $cellVal = $this->cleanText($rawRow[$colIdx] ?? '');
                $colLabel = $this->cleanText($rawHeaders[$colIdx] ?? $meta['slug']);

                // Rule 1: Explicit NA / No / Nil / - / Not Applicable => NEVER add this check for this candidate
                if ($this->isSkippedCheckValue($cellVal)) {
                    continue;
                }

                // Rule 2: Blank cell when other check columns ARE filled for this row => treat as not applicable (skip)
                if ($cellVal === '' && $rowHasAnyNonBlankCheckCell) {
                    continue;
                }

                $slug = $meta['slug'];

                // Rule 3: Detect confusing / unrecognized cell values instead of silently guessing
                if ($cellVal !== '' && ! $this->isRecognizedCheckCellValue($cellVal, $slug)) {
                    $confusionErrors[] = "Row {$excelRowNum} ({$name}) — Column '{$colLabel}' has unclear value '{$cellVal}'. Please clarify: use Done / Clear / Pending / In Progress / Insufficiency / Discrepancy / Yes, or write NA to skip this check.";
                    continue;
                }

                $checkStatus = $statusMode === 'from_sheet'
                    ? $this->mapCheckStatus($cellVal, $overallStatusRaw, $slug)
                    : 'Pending';

                $formData = $this->buildCheckFormData(
                    $slug,
                    $meta['mode'] ?? null,
                    $cellVal,
                    [
                        'name'    => $name,
                        'father'  => $father,
                        'phone'   => $phone,
                        'dob'     => $dob,
                        'address' => $address,
                        'aadhaar' => $aadhaarVal,
                        'pan'     => $panVal,
                    ]
                );

                $rowChecks[$slug] = [
                    'slug'      => $slug,
                    'status'    => $checkStatus,
                    'form_data' => $formData,
                    'raw_value' => $cellVal,
                ];
            }

            $rows[] = [
                'excel_row'             => $excelRowNum,
                'candidate_name'        => Str::limit($name, 150, ''),
                'candidate_email'       => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                'candidate_phone'       => $phone !== '' ? Str::limit($phone, 20, '') : null,
                'candidate_father_name' => $father !== '' ? Str::limit($father, 150, '') : null,
                'dob'                   => $dob,
                'address'               => $address,
                'case_start_date'       => $statusMode === 'from_sheet' ? ($caseStartDate ?: today()->toDateString()) : today()->toDateString(),
                'report_closed_date'    => $statusMode === 'from_sheet' ? $reportClosedDate : null,
                'joining_date'          => $joiningDate,
                'priority'              => $priority,
                'overall_status_raw'    => $overallStatusRaw,
                'remark'                => $remark !== '' ? $remark : null,
                'checks'                => $rowChecks,
                'aadhaar'               => $aadhaarVal,
                'pan'                   => $panVal,
            ];
        }

        if (! empty($confusionErrors)) {
            $preview = array_slice($confusionErrors, 0, 5);
            $extra = count($confusionErrors) > 5 ? ' (+' . (count($confusionErrors) - 5) . ' more issues)' : '';
            throw ValidationException::withMessages([
                'bulk_csv' => 'Sheet needs clarification before importing: ' . implode(' | ', $preview) . $extra,
            ]);
        }

        if (empty($rows)) {
            throw ValidationException::withMessages(['bulk_csv' => 'No valid candidate rows found in the uploaded file.']);
        }

        return [
            'rows'            => $rows,
            'detected_checks' => $detectedSlugs,
            'sheet_name'      => $sheetName,
            'headers'         => array_values(array_filter(array_map(fn ($h) => $this->cleanText($h), $rawHeaders))),
        ];
    }

    /**
     * Build pre-filled form_data for a check based on candidate info & cell value.
     */
    public function buildCheckFormData(string $slug, ?string $mode, string $cellVal, array $ctx): array
    {
        $data = [];

        if ($slug === 'address_verification') {
            $data['_self'] = [
                'verificationMode' => $mode ?: 'Physical verification',
            ];
            $cellIsAddress = strlen($cellVal) >= 15 && (preg_match('/\b\d{6}\b/', $cellVal) || str_contains($cellVal, ','));
            $addrText = $cellIsAddress ? $cellVal : ($ctx['address'] ?? '');
            if ($addrText !== '') {
                $data['Current Address'] = [
                    'line1' => $addrText,
                ];
                if (preg_match('/\b(\d{6})\b/', $addrText, $m)) {
                    $data['Current Address']['pincode'] = $m[1];
                }
            }
            return $data;
        }

        if ($slug === 'aadhaar_card') {
            $cleanedCell = $this->cleanNumericId($cellVal);
            $num = $ctx['aadhaar'] ?: (preg_match('/^\d{12}$/', $cleanedCell) ? $cleanedCell : '');
            if ($num !== '') {
                $data['_self'] = ['aadhaar_number' => $num];
            }
            return $data;
        }

        if ($slug === 'uan') {
            $cleanedCell = $this->cleanNumericId($cellVal);
            if (preg_match('/^\d{12}$/', $cleanedCell)) {
                $data['_self'] = ['uan' => $cleanedCell];
            }
            return $data;
        }

        if ($slug === 'pan_card') {
            $num = $ctx['pan'] ?: (preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', strtoupper(trim($cellVal))) ? strtoupper(trim($cellVal)) : '');
            if ($num !== '') {
                $data['_self'] = ['pan_number' => $num];
            }
            return $data;
        }

        if (in_array($slug, ['court_record_check', 'police_verification'], true)) {
            $self = array_filter([
                'candidateName' => $ctx['name'] ?? null,
                'fatherName'    => $ctx['father'] ?: null,
                'address'       => $ctx['address'] ?: null,
                'dob'           => $ctx['dob'] ?: null,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        if ($slug === 'credit_history_check') {
            $self = array_filter([
                'name'          => $ctx['name'] ?? null,
                'candidateName' => $ctx['name'] ?? null,
                'mobile'        => $ctx['phone'] ?: null,
                'pan'           => $ctx['pan'] ?: null,
                'dob'           => $ctx['dob'] ?: null,
                'address'       => $ctx['address'] ?: null,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        if ($slug === 'global_database') {
            $self = array_filter([
                'candidateName' => $ctx['name'] ?? null,
                'address'       => $ctx['address'] ?: null,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        if ($slug === 'directorship_check') {
            $self = array_filter([
                'candidateName' => $ctx['name'] ?? null,
                'pan'           => $ctx['pan'] ?: null,
                'aadhaar'       => $ctx['aadhaar'] ?: null,
                'dob'           => $ctx['dob'] ?: null,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        if ($slug === 'vendor_verification') {
            $trimmed = trim($cellVal);
            $gstin = preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', strtoupper($trimmed))
                ? strtoupper($trimmed)
                : null;
            $isStatusWord = $this->matchStatusKeyword($trimmed) !== null;
            $vendorName = (! $gstin && ! $isStatusWord && $trimmed !== '') ? $trimmed : ($ctx['name'] ?? null);
            $self = array_filter([
                'vendorName' => $vendorName,
                'gstin'      => $gstin,
                'pan'        => $ctx['pan'] ?: null,
                'address'    => $ctx['address'] ?: null,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        if ($slug === 'bank_verification') {
            $cleanedNum = $this->cleanNumericId($cellVal);
            $accNum = preg_match('/^\d{9,18}$/', $cleanedNum) ? $cleanedNum : null;
            $ifsc = preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', strtoupper(trim($cellVal))) ? strtoupper(trim($cellVal)) : null;
            $self = array_filter([
                'accountHolderName' => $ctx['name'] ?? null,
                'accountNumber'     => $accNum,
                'ifscCode'          => $ifsc,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        if ($slug === 'drug_panel_tests') {
            $self = array_filter([
                'candidateName' => $ctx['name'] ?? null,
                'contactNumber' => $ctx['phone'] ?: null,
            ], fn ($v) => $v !== null && $v !== '');
            if (! empty($self)) {
                $data['_self'] = $self;
            }
            return $data;
        }

        return $data;
    }

    /**
     * Map raw sheet cell status + overall row status into a valid CaseCheck status.
     * Filled ID / certificate values (Aadhaar number, PAN number, UAN number, Police ref no.)
     * are treated as completed ('Clear') unless an explicit non-clear status is given.
     */
    public function mapCheckStatus(string $cellValue, string $overallStatus = '', string $slug = ''): string
    {
        // 1. Check explicit status keywords inside the cell itself first
        $explicit = $this->matchStatusKeyword($cellValue);
        if ($explicit !== null) {
            return $explicit;
        }

        // 2. If cell contains a filled ID / reference number (Aadhaar, PAN, UAN, Police ref), treat as Completed (Clear)
        if ($cellValue !== '' && $this->isFilledIdOrReferenceValue($cellValue, $slug)) {
            return 'Clear';
        }

        // 3. Fallback to row-level overall Status column (e.g. "Report shared")
        $fromOverall = $this->matchStatusKeyword($overallStatus);
        if ($fromOverall !== null) {
            return $fromOverall;
        }

        return 'Pending';
    }

    protected function matchStatusKeyword(string $raw): ?string
    {
        $v = strtolower(trim($raw));
        if ($v === '') {
            return null;
        }
        $v = preg_replace('/\s+/', ' ', $v);

        if (preg_match('/\b(discrepancy|mismatch|red|fake|forged|adverse|negative)\b/', $v)) {
            return 'Discrepancy Found';
        }
        if (preg_match('/\b(fail|failed|rejected|reject)\b/', $v)) {
            return 'Failed';
        }
        if (preg_match('/\b(amber|minor)\b/', $v)) {
            return 'Amber';
        }
        if (preg_match('/\b(insuff|insufficiency|doc pending|document pending|hold|on hold|utv|unable to verify)\b/', $v)) {
            return 'Insufficiency';
        }
        if (preg_match('/\b(done|clear|cleared|verified|received|green|complete|completed|report shared|shared|closed|ok|pass|passed|positive)\b/', $v)) {
            return 'Clear';
        }
        if (preg_match('/\b(in progress|wip|initiated|process|processing|under process|sent|submitted|running)\b/', $v)) {
            return 'In Progress';
        }
        if (preg_match('/\b(pending|open|new)\b/', $v)) {
            return 'Pending';
        }

        return null;
    }

    protected function isFilledIdOrReferenceValue(string $cellVal, string $slug): bool
    {
        $v = strtolower(trim($cellVal));

        if ($slug === 'aadhaar_card' && preg_match('/^\d{12}$/', $this->cleanNumericId($cellVal))) {
            return true;
        }
        if ($slug === 'pan_card' && preg_match('/^[a-z]{5}\d{4}[a-z]$/', $v)) {
            return true;
        }
        if ($slug === 'uan' && preg_match('/^\d{12}$/', $this->cleanNumericId($cellVal))) {
            return true;
        }
        if ($slug === 'police_verification') {
            if (preg_match('/^\d{4,20}$/', $this->cleanNumericId($cellVal))) {
                return true;
            }
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\/\-_]{4,35}$/', trim($cellVal)) && preg_match('/\d/', $cellVal)) {
                return true;
            }
        }

        if ($slug === 'address_verification' && strlen($cellVal) >= 15 && (preg_match('/\b\d{6}\b/', $cellVal) || str_contains($cellVal, ','))) {
            return true;
        }
        if ($slug === 'vendor_verification') {
            if (preg_match('/^[0-9]{2}[a-z]{5}[0-9]{4}[a-z][1-9a-z]z[0-9a-z]$/', $v)) {
                return true;
            }
            if (preg_match('/[a-z]{2,}/', $v)) {
                return true;
            }
        }

        if ($slug === 'bank_verification') {
            if (preg_match('/^\d{9,18}$/', $this->cleanNumericId($cellVal)) || preg_match('/^[a-z]{4}0[a-z0-9]{6}$/', $v)) {
                return true;
            }
        }

        return false;
    }

    protected function isSkippedCheckValue(string $cellVal): bool
    {
        $v = strtolower(trim($cellVal));
        $v = preg_replace('/\s+/', ' ', $v);

        return in_array($v, [
            'na', 'n/a', 'n.a.', 'n.a', 'n / a',
            'no', 'nil', 'none', 'skip', 'x', 'n/r', 'n.r.',
            'not applicable', 'not required', 'not needed', 'not req', 'not reqd',
            '-', '--', '---', '—', '0', 'false',
        ], true);
    }

    /**
     * Check whether a non-empty check cell value is clearly understood (a known status,
     * an affirmative marker like Yes/1/✓, or a valid ID value for Aadhaar/PAN).
     * Anything unclear triggers a clear confusion error asking the user what to do.
     */
    protected function isRecognizedCheckCellValue(string $cellVal, string $slug): bool
    {
        $v = strtolower(trim($cellVal));
        $v = preg_replace('/\s+/', ' ', $v);

        // Known affirmative / trigger values
        if (in_array($v, ['yes', 'y', '1', 'true', 'required', 'req', 'ok', '✓', '✔'], true)) {
            return true;
        }

        // Valid Aadhaar number directly inside Aadhaar column (handles .00 / spaces / dashes)
        if ($slug === 'aadhaar_card' && preg_match('/^\d{12}$/', $this->cleanNumericId($cellVal))) {
            return true;
        }

        // Valid PAN number directly inside PAN column
        if ($slug === 'pan_card' && preg_match('/^[a-z]{5}\d{4}[a-z]$/', $v)) {
            return true;
        }

        // Valid 12-digit UAN directly inside UAN column (handles .00)
        if ($slug === 'uan' && preg_match('/^\d{12}$/', $this->cleanNumericId($cellVal))) {
            return true;
        }

        // Numeric OR alphanumeric reference/certificate number inside Police Verification column (e.g. 316922628347.00 or BCHC/2026/641674)
        if ($slug === 'police_verification') {
            if (preg_match('/^\d{4,20}$/', $this->cleanNumericId($cellVal))) {
                return true;
            }
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9\/\-_]{4,35}$/', trim($cellVal)) && preg_match('/\d/', $cellVal)) {
                return true;
            }
        }

        // Full address written directly inside Physical Address / Address Verification column
        if ($slug === 'address_verification' && strlen($cellVal) >= 15 && (preg_match('/\b\d{6}\b/', $cellVal) || str_contains($cellVal, ','))) {
            return true;
        }

        // GSTIN or Vendor / Company Name inside Vendor Verification column
        if ($slug === 'vendor_verification' && (preg_match('/^[0-9]{2}[a-z]{5}[0-9]{4}[a-z][1-9a-z]z[0-9a-z]$/', $v) || preg_match('/[a-z]{2,}/', $v))) {
            return true;
        }

        // Bank account number or IFSC inside Bank Verification column
        if ($slug === 'bank_verification' && (preg_match('/^\d{9,18}$/', $this->cleanNumericId($cellVal)) || preg_match('/^[a-z]{4}0[a-z0-9]{6}$/', $v))) {
            return true;
        }

        // Known status phrases
        return (bool) preg_match(
            '/\b(done|clear|cleared|verified|received|green|complete|completed|report shared|shared|closed|pass|passed|positive|in progress|wip|initiated|process|processing|under process|sent|submitted|running|pending|open|new|insuff|insufficiency|doc pending|document pending|hold|on hold|utv|unable to verify|amber|minor|discrepancy|mismatch|red|fake|forged|adverse|negative|fail|failed|rejected|reject)\b/',
            $v
        );
    }

    /**
     * Analyze a header row into candidate/meta columns and check columns.
     *
     * @return array{0: array<string, int>, 1: array<int, array{slug: string, mode: ?string}>}
     */
    protected function analyzeHeaders(array $headerRow, array $activeCheckSlugs): array
    {
        $map = [];
        $checks = [];
        $empCounter = 0;
        $eduCounter = 0;
        $refCounter = 0;

        foreach ($headerRow as $idx => $rawHeader) {
            $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeader)));
            $h = preg_replace('/[\r\n\t]+/', ' ', $h);
            $h = preg_replace('/\s+/', ' ', $h);
            $norm = preg_replace('/[^a-z0-9]+/', '_', $h);
            $norm = trim($norm, '_');

            if ($norm === '' || in_array($norm, ['s_no', 'sno', 'sr_no', 'srno', 'sl_no', 'slno', 'serial_no', 'no'], true)) {
                continue;
            }

            // 1. Check if this column is a Verification Check header first
            $detected = $this->matchCheckHeader($h, $norm, $activeCheckSlugs, $empCounter, $eduCounter, $refCounter);
            if ($detected !== null) {
                $checks[$idx] = $detected;
                continue;
            }

            // 2. Otherwise match candidate / case metadata columns
            if (! isset($map['candidate_name']) && in_array($norm, [
                'name', 'candidate_name', 'candidate', 'candiate', 'candiate_name',
                'employee_name', 'emp_name', 'full_name', 'applicant_name', 'person_name',
            ], true)) {
                $map['candidate_name'] = $idx;
            } elseif (! isset($map['candidate_email']) && in_array($norm, [
                'email', 'candidate_email', 'email_id', 'email_address', 'mail', 'mail_id',
            ], true)) {
                $map['candidate_email'] = $idx;
            } elseif (! isset($map['candidate_phone']) && in_array($norm, [
                'phone', 'candidate_phone', 'contact', 'contact_no', 'contact_number',
                'mobile', 'mobile_no', 'mobile_number', 'phone_no', 'phone_number', 'tel',
            ], true)) {
                $map['candidate_phone'] = $idx;
            } elseif (! isset($map['candidate_father_name']) && in_array($norm, [
                'father_name', 'candidate_father_name', 'fathers_name', 'father', 'father_s_name',
            ], true)) {
                $map['candidate_father_name'] = $idx;
            } elseif (! isset($map['dob']) && in_array($norm, [
                'dob', 'date_of_birth', 'birth_date', 'd_o_b', 'birthdate',
            ], true)) {
                $map['dob'] = $idx;
            } elseif (! isset($map['address']) && in_array($norm, [
                'address', 'adress', 'current_address', 'present_address', 'residential_address', 'permanent_address', 'full_address',
            ], true)) {
                $map['address'] = $idx;
            } elseif (in_array($norm, [
                'case_rec', 'case_received', 'case_rec_date', 'case_received_date', 'received_date',
                'start_date', 'case_start_date', 'initiation_date', 'initiated_date', 'rec_date', 'case_date',
            ], true)) {
                $map['case_start_date_cols'][] = $idx;
            } elseif (in_array($norm, [
                'case_closed', 'case_close', 'closed_date', 'case_closed_date', 'case_close_date', 'report_closed_date',
                'completion_date', 'completed_date', 'closure_date', 'report_date', 'report_shared_date',
            ], true)) {
                $map['report_closed_date_cols'][] = $idx;
            } elseif (! isset($map['joining_date']) && in_array($norm, [
                'joining_date', 'doj', 'date_of_joining', 'join_date',
            ], true)) {
                $map['joining_date'] = $idx;
            } elseif (! isset($map['priority']) && in_array($norm, ['priority', 'urgency'], true)) {
                $map['priority'] = $idx;
            } elseif (! isset($map['status']) && in_array($norm, [
                'status', 'case_status', 'overall_status', 'final_status', 'report_status', 'bgv_status',
            ], true)) {
                $map['status'] = $idx;
            } elseif (! isset($map['remark']) && in_array($norm, [
                'remark', 'remarks', 'comment', 'comments', 'notes', 'admin_notes', 'payment', 'payment_status',
            ], true)) {
                $map['remark'] = $idx;
            } elseif (! isset($map['aadhaar_value']) && in_array($norm, ['aadhaar_no', 'aadhaar_number', 'adhar_no', 'aadhar_no'], true)) {
                $map['aadhaar_value'] = $idx;
            } elseif (! isset($map['pan_value']) && in_array($norm, ['pan_no', 'pan_number'], true)) {
                $map['pan_value'] = $idx;
            }
        }

        return [$map, $checks];
    }

    /**
     * Match a column header to an active verification check slug (typo-tolerant).
     *
     * @return ?array{slug: string, mode: ?string}
     */
    protected function matchCheckHeader(
        string $h,
        string $norm,
        array $activeCheckSlugs,
        int &$empCounter,
        int &$eduCounter,
        int &$refCounter
    ): ?array {
        $has = fn (string $slug): bool => in_array($slug, $activeCheckSlugs, true);

        // Exact slug match
        if ($has($norm)) {
            return ['slug' => $norm, 'mode' => null];
        }

        // Address Verification (handles "Physical Address Verifiaction", "Digital Address Check", "Addr Verif", etc.)
        if (
            preg_match('/(physical|digital|phy|curr|current|perm|permanent)\s*(addr|adress|address)/', $h)
            || preg_match('/(addr|adress|address)\s*(verif|check|visit)/', $h)
        ) {
            if ($has('address_verification')) {
                $mode = str_contains($h, 'digital') ? 'Digital verification' : 'Physical verification';
                return ['slug' => 'address_verification', 'mode' => $mode];
            }
        }

        // Aadhaar Card (matches "Aadhaar", "Aadhaar Card", "Aadhaar No", "Aadhaar Number", "Adhar", etc.)
        if (preg_match('/\b(aadhaar|aadhar|adhar|uidai)\b/', $h)) {
            if ($has('aadhaar_card')) {
                return ['slug' => 'aadhaar_card', 'mode' => null];
            }
        }

        // PAN Card (matches "PAN", "PAN Card", "PAN No", "PAN Number", "PAN Verification")
        if ($norm === 'pan' || preg_match('/\bpan\s*(card|verif|check|no|number)\b/', $h)) {
            if ($has('pan_card')) {
                return ['slug' => 'pan_card', 'mode' => null];
            }
        }

        // Employment Verification 1..4
        if (preg_match('/\b(employment|employement|emp\s*verif|emp\s*check|past\s*emp|previous\s*emp|emp\s*[1-4])\b/', $h)) {
            $num = preg_match('/([1-4])/', $h, $m) ? (int) $m[1] : ++$empCounter;
            $num = max(1, min(4, $num));
            $slug = "employment_verification_{$num}";
            if ($has($slug)) {
                return ['slug' => $slug, 'mode' => null];
            }
            if ($has('employment_verification_1')) {
                return ['slug' => 'employment_verification_1', 'mode' => null];
            }
        }

        // Education Verification 1..4
        if (preg_match('/\b(education|edu\s*verif|edu\s*check|highest\s*edu|degree\s*verif|edu\s*[1-4])\b/', $h)) {
            $num = preg_match('/([1-4])/', $h, $m) ? (int) $m[1] : ++$eduCounter;
            $num = max(1, min(4, $num));
            $slug = "education_verification_{$num}";
            if ($has($slug)) {
                return ['slug' => $slug, 'mode' => null];
            }
            if ($has('education_verification_1')) {
                return ['slug' => 'education_verification_1', 'mode' => null];
            }
        }

        // Court Record Check (CRC)
        if (preg_match('/\b(court|crc|criminal|litigation)\b/', $h)) {
            if ($has('court_record_check')) {
                return ['slug' => 'court_record_check', 'mode' => null];
            }
        }

        // Police Verification (PCC / PVC)
        if (preg_match('/\b(police|pcc|pvc)\b/', $h)) {
            if ($has('police_verification')) {
                return ['slug' => 'police_verification', 'mode' => null];
            }
        }

        // Reference 1..2
        if (preg_match('/\b(reference|refrence|ref\s*check|ref\s*[1-2])\b/', $h)) {
            $num = preg_match('/([1-2])/', $h, $m) ? (int) $m[1] : ++$refCounter;
            $num = max(1, min(2, $num));
            $slug = "reference_{$num}";
            if ($has($slug)) {
                return ['slug' => $slug, 'mode' => null];
            }
        }

        // Global Database
        if (preg_match('/\b(global\s*data|global\s*db|gdb|sanction|watchlist)\b/', $h)) {
            if ($has('global_database')) {
                return ['slug' => 'global_database', 'mode' => null];
            }
        }

        // Gap Analysis
        if (preg_match('/\bgap\b/', $h)) {
            if ($has('gap_analysis')) {
                return ['slug' => 'gap_analysis', 'mode' => null];
            }
        }

        // Credit History Check (CIBIL)
        if (preg_match('/\b(credit|cibil)\b/', $h)) {
            if ($has('credit_history_check')) {
                return ['slug' => 'credit_history_check', 'mode' => null];
            }
        }

        // UAN / EPFO
        if (preg_match('/\b(uan|epfo|pf\s*check|pf\s*verif)\b/', $h)) {
            if ($has('uan')) {
                return ['slug' => 'uan', 'mode' => null];
            }
        }

        // Social Media Screening
        if (preg_match('/\b(social\s*media|social\s*screen)\b/', $h)) {
            if ($has('social_media_screening')) {
                return ['slug' => 'social_media_screening', 'mode' => null];
            }
        }

        // Directorship Check
        if (preg_match('/\b(directorship|din\s*check|mca\s*check)\b/', $h)) {
            if ($has('directorship_check')) {
                return ['slug' => 'directorship_check', 'mode' => null];
            }
        }

        // Vendor Verification (typo-tolerant, excludes plain "Vendor Name")
        if (preg_match('/\b(vendor|supplier)\s*(verif|verfi|check|bgv|audit|due|kyc|screen)\b/', $h)) {
            if ($has('vendor_verification')) {
                return ['slug' => 'vendor_verification', 'mode' => null];
            }
        }

        // Bank Verification (typo-tolerant: Bank Verification, Bank Check, Bank Account, Penny Drop, IFSC)
        if (preg_match('/\b(bank\s*(verif|verfi|check|account|acct|acc|detail|kyc)|penny\s*drop)\b/', $h)) {
            if ($has('bank_verification')) {
                return ['slug' => 'bank_verification', 'mode' => null];
            }
        }

        // Drug Panel Tests
        if (preg_match('/\b(drug|panel\s*test)\b/', $h)) {
            if ($has('drug_panel_tests')) {
                return ['slug' => 'drug_panel_tests', 'mode' => null];
            }
        }

        // Other Documents
        if (preg_match('/\b(other\s*doc|other\s*verif)\b/', $h)) {
            if ($has('other_documents')) {
                return ['slug' => 'other_documents', 'mode' => null];
            }
        }

        return null;
    }

    /**
     * Read CSV into a 2D array of strings.
     */
    protected function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $grid = [];
        try {
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $grid[] = array_map(fn ($v) => (string) $v, $row);
            }
        } finally {
            fclose($handle);
        }

        return $grid;
    }

    /**
     * Read the first worksheet of an .xlsx file natively via ZipArchive + SimpleXML.
     *
     * @return array{0: string, 1: array<int, array<int, string>>}
     */
    protected function readXlsxFirstSheet(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['bulk_csv' => 'XLSX import requires PHP ZipArchive extension.']);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['bulk_csv' => 'Unable to open .xlsx file. Please re-save it as Excel Workbook (.xlsx) or CSV.']);
        }

        try {
            // 1. Load shared strings
            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $ss = @simplexml_load_string($ssXml);
                if ($ss instanceof SimpleXMLElement) {
                    foreach ($ss->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } else {
                            $text = '';
                            foreach ($si->r as $r) {
                                $text .= (string) ($r->t ?? '');
                            }
                            $sharedStrings[] = $text;
                        }
                    }
                }
            }

            // 2. Load date style indexes from styles.xml so serial dates are converted cleanly
            $dateStyleIndexes = $this->parseDateStyleIndexes($zip->getFromName('xl/styles.xml'));

            // 3. Find first sheet path & name
            $sheetName = 'Sheet1';
            $sheetPath = 'xl/worksheets/sheet1.xml';

            $wbXml = $zip->getFromName('xl/workbook.xml');
            $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if ($wbXml !== false) {
                $wb = @simplexml_load_string($wbXml);
                if ($wb instanceof SimpleXMLElement) {
                    $sheets = $wb->sheets->sheet ?? [];
                    if (isset($sheets[0])) {
                        $attrs = $sheets[0]->attributes();
                        $sheetName = (string) ($attrs['name'] ?? 'Sheet1');
                        $rAttrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                        $rId = (string) ($rAttrs['id'] ?? '');
                        if ($rId !== '' && $relsXml !== false) {
                            $rels = @simplexml_load_string($relsXml);
                            if ($rels instanceof SimpleXMLElement) {
                                foreach ($rels->Relationship as $rel) {
                                    if ((string) $rel['Id'] === $rId) {
                                        $target = ltrim((string) $rel['Target'], '/');
                                        $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                                        break;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            $sheetXml = $zip->getFromName($sheetPath);
            if ($sheetXml === false) {
                throw ValidationException::withMessages(['bulk_csv' => 'Could not find worksheet data inside the .xlsx file.']);
            }

            $xml = @simplexml_load_string($sheetXml);
            if (! $xml instanceof SimpleXMLElement || ! isset($xml->sheetData)) {
                throw ValidationException::withMessages(['bulk_csv' => 'Invalid worksheet XML inside the .xlsx file.']);
            }

            $grid = [];
            foreach ($xml->sheetData->row as $rowEl) {
                $rowArr = [];
                $maxCol = -1;
                foreach ($rowEl->c as $c) {
                    $ref = (string) $c['r'];
                    $colIdx = $this->colRefToIndex($ref);
                    if ($colIdx < 0) {
                        continue;
                    }
                    $maxCol = max($maxCol, $colIdx);
                    $type = (string) $c['t'];
                    $styleIdx = isset($c['s']) ? (int) $c['s'] : -1;

                    $val = '';
                    if ($type === 's') {
                        $idx = (int) ($c->v ?? -1);
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($c->is->t)) {
                            $val = (string) $c->is->t;
                        } else {
                            foreach ($c->is->r ?? [] as $r) {
                                $val .= (string) ($r->t ?? '');
                            }
                        }
                    } elseif ($type === 'b') {
                        $val = ((string) ($c->v ?? '0')) === '1' ? 'TRUE' : 'FALSE';
                    } else {
                        $raw = (string) ($c->v ?? '');
                        if ($raw !== '' && is_numeric($raw) && in_array($styleIdx, $dateStyleIndexes, true)) {
                            $val = $this->excelSerialToDateString((float) $raw) ?: $raw;
                        } elseif ($raw !== '' && preg_match('/^\d+\.0+$/', $raw)) {
                            $val = preg_replace('/\.0+$/', '', $raw);
                        } else {
                            $val = $raw;
                        }
                    }

                    $rowArr[$colIdx] = $val;
                }

                if ($maxCol >= 0) {
                    $dense = [];
                    for ($i = 0; $i <= $maxCol; $i++) {
                        $dense[$i] = $rowArr[$i] ?? '';
                    }
                    $grid[] = $dense;
                }
            }

            return [$sheetName, $grid];
        } finally {
            $zip->close();
        }
    }

    /**
     * Identify cellXfs style indices that use Excel date number formats.
     *
     * @return array<int>
     */
    protected function parseDateStyleIndexes(string|false $stylesXml): array
    {
        if ($stylesXml === false) {
            return [];
        }

        $xml = @simplexml_load_string($stylesXml);
        if (! $xml instanceof SimpleXMLElement) {
            return [];
        }

        // Built-in Excel date format IDs
        $dateFmtIds = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

        if (isset($xml->numFmts->numFmt)) {
            foreach ($xml->numFmts->numFmt as $fmt) {
                $id = (int) ($fmt['numFmtId'] ?? 0);
                $code = strtolower((string) ($fmt['formatCode'] ?? ''));
                // Remove quoted literals and color tokens
                $clean = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code);
                if (preg_match('/[dmy]/', $clean)) {
                    $dateFmtIds[] = $id;
                }
            }
        }

        $dateStyleIndexes = [];
        if (isset($xml->cellXfs->xf)) {
            $i = 0;
            foreach ($xml->cellXfs->xf as $xf) {
                $numFmtId = (int) ($xf['numFmtId'] ?? 0);
                if (in_array($numFmtId, $dateFmtIds, true)) {
                    $dateStyleIndexes[] = $i;
                }
                $i++;
            }
        }

        return $dateStyleIndexes;
    }

    protected function colRefToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return -1;
        }
        $letters = strtoupper($m[1]);
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $idx - 1;
    }

    protected function excelSerialToDateString(float $serial): ?string
    {
        if ($serial < 1 || $serial > 2958465) {
            return null;
        }
        // Excel epoch: 1899-12-30 (accounts for 1900 leap-year bug)
        try {
            return Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')
                ->addDays((int) floor($serial))
                ->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function parseDate(mixed $raw, bool $isDob = false): ?string
    {
        $val = trim((string) $raw);
        if ($val === '' || in_array(strtolower($val), ['na', 'n/a', '-', '--'], true)) {
            return null;
        }

        if (is_numeric($val)) {
            $f = (float) $val;
            if ($f >= 1000 && $f <= 80000) {
                return $this->excelSerialToDateString($f);
            }
            return null;
        }

        // Normalize dots/slashes
        $normalized = str_replace('.', '-', $val);

        // Handle missing dash in DDMM-YYYY like "1206-2002" => "12-06-2002"
        if (preg_match('/^(\d{2})(\d{2})[-\/](\d{4})$/', $normalized, $m)) {
            $normalized = "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        // Handle day + month without year like "09-June" or "09-Jun"
        if (preg_match('/^(\d{1,2})[-\/\s]([A-Za-z]{3,9})$/', $normalized, $m)) {
            $normalized = "{$m[1]}-{$m[2]}-" . now()->format('Y');
        }

        // Handle DD-MMM-YY like "01-Jan-62" so DOB doesn't jump to 2062
        if (preg_match('/^(\d{1,2})[-\/\s]([A-Za-z]{3,9})[-\/\s](\d{2})$/', $normalized, $m)) {
            $yy = (int) $m[3];
            $currentYy = (int) now()->format('y');
            $yyyy = ($isDob && $yy > $currentYy) ? (1900 + $yy) : ($yy >= 50 ? 1900 + $yy : 2000 + $yy);
            $normalized = "{$m[1]}-{$m[2]}-{$yyyy}";
        }

        $formats = ['Y-m-d', 'd-M-Y', 'j-M-Y', 'd-F-Y', 'j-F-Y', 'd-m-Y', 'j-n-Y', 'd/m/Y', 'j/n/Y', 'm/d/Y', 'n/j/Y'];
        foreach ($formats as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $normalized);
                if ($dt !== false) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($normalized)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function firstNonEmptyCell(array $row, array $colIndexes): string
    {
        foreach ($colIndexes as $idx) {
            $val = $this->cleanText($row[$idx] ?? '');
            if ($val !== '') {
                return $val;
            }
        }

        return '';
    }

    protected function cleanText(mixed $raw): string
    {
        $s = trim((string) $raw);
        return preg_replace('/\s+/', ' ', $s);
    }

    protected function cleanMultiline(mixed $raw): string
    {
        $s = str_replace(["\r\n", "\r", "\n"], ' ', (string) $raw);
        return trim(preg_replace('/\s+/', ' ', $s));
    }

    protected function cleanPhone(mixed $raw): string
    {
        return $this->cleanNumericId($raw);
    }

    /**
     * Strip Excel trailing decimals like ".00" or ".0", scientific notation,
     * and spaces/hyphens from numeric IDs (Aadhaar, Phone, UAN, Police ref no.).
     */
    protected function cleanNumericId(mixed $raw): string
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return '';
        }

        // Remove spaces/dashes/trailing commas around digits while keeping leading + for phone numbers
        $compact = preg_replace('/[\s\-,]+/', '', $s);

        // Strip trailing ".00", ".0", etc. without float precision loss
        if (preg_match('/^\+?\d+\.0+$/', $compact)) {
            return preg_replace('/\.0+$/', '', $compact);
        }

        // Handle Excel scientific notation like "1.23456789012E+11"
        if (preg_match('/^\d+(?:\.\d+)?[eE]\+?\d+$/', $compact)) {
            return number_format((float) $compact, 0, '', '');
        }

        return $compact;
    }
}
