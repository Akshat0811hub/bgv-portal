<?php

namespace App\Concerns;

use App\Models\Cases;
use App\Services\CaseReportBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

trait HandlesBulkCasesAndZip
{
    protected function parseBulkCaseCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['bulk_csv' => 'Unable to read the uploaded CSV file.']);
        }

        try {
            $header = fgetcsv($handle, escape: '');
            if (! $header) {
                throw ValidationException::withMessages(['bulk_csv' => 'CSV file is empty. Please use the sample template.']);
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $cols = array_map(fn ($c) => strtolower(trim((string) $c)), $header);

            $nameIdx = array_search('candidate_name', $cols, true);
            if ($nameIdx === false) {
                $nameIdx = array_search('name', $cols, true);
            }
            if ($nameIdx === false) {
                throw ValidationException::withMessages(['bulk_csv' => 'CSV must include a "candidate_name" (or "name") column.']);
            }

            $emailIdx   = array_search('candidate_email', $cols, true) !== false ? array_search('candidate_email', $cols, true) : array_search('email', $cols, true);
            $phoneIdx   = array_search('candidate_phone', $cols, true) !== false ? array_search('candidate_phone', $cols, true) : array_search('phone', $cols, true);
            $fatherIdx  = array_search('candidate_father_name', $cols, true) !== false ? array_search('candidate_father_name', $cols, true) : array_search('father_name', $cols, true);
            $joiningIdx = array_search('joining_date', $cols, true);
            $prioIdx    = array_search('priority', $cols, true);

            $rows = [];
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $name = trim((string) ($row[$nameIdx] ?? ''));
                if ($name === '') {
                    continue;
                }
                if (count($rows) >= 50) {
                    throw ValidationException::withMessages(['bulk_csv' => 'Please upload at most 50 candidates per CSV file.']);
                }

                $email = $emailIdx !== false ? trim((string) ($row[$emailIdx] ?? '')) : '';
                $phone = $phoneIdx !== false ? trim((string) ($row[$phoneIdx] ?? '')) : '';
                $father = $fatherIdx !== false ? trim((string) ($row[$fatherIdx] ?? '')) : '';
                $joiningRaw = $joiningIdx !== false ? trim((string) ($row[$joiningIdx] ?? '')) : '';
                $joiningDate = null;
                if ($joiningRaw !== '') {
                    try {
                        $joiningDate = \Illuminate\Support\Carbon::parse($joiningRaw)->toDateString();
                    } catch (\Throwable) {
                        $joiningDate = null;
                    }
                }
                $prioRaw = $prioIdx !== false ? strtolower(trim((string) ($row[$prioIdx] ?? ''))) : 'normal';
                $priority = $prioRaw === 'urgent' ? 'Urgent' : 'Normal';

                $rows[] = [
                    'candidate_name'        => Str::limit($name, 150, ''),
                    'candidate_email'       => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                    'candidate_phone'       => $phone !== '' ? Str::limit($phone, 20, '') : null,
                    'candidate_father_name' => $father !== '' ? Str::limit($father, 150, '') : null,
                    'joining_date'          => $joiningDate,
                    'priority'              => $priority,
                ];
            }

            if (empty($rows)) {
                throw ValidationException::withMessages(['bulk_csv' => 'No valid candidate rows found in the CSV file.']);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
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
