@php
    use App\Support\ReportSeverity;

    $checkNum = str_pad((string) $number, 2, '0', STR_PAD_LEFT);
    $cMeta = ReportSeverity::forCheck($check->status);
    $logoUri = ReportSeverity::logoDataUri();
    $clientName = $case->clientOrganization->name ?? 'Client Organization';

    $sections = $schema;
    // Keep historical/custom values visible even after a template changes.
    foreach (is_array($check->custom_schema) ? [] : array_unique(array_merge(array_keys($check->form_data ?? []), array_keys($check->verified_data ?? []))) as $section) {
        $fields = $sections[$section] ?? [];
        $known = array_column($fields, 'name');
        foreach (array_unique(array_merge(array_keys($check->form_data[$section] ?? []), array_keys($check->verified_data[$section] ?? []))) as $key) {
            if (!in_array($key, $known, true) && !str_starts_with($key, '_file')) {
                $fields[] = ['name' => $key, 'label' => ucwords(str_replace('_', ' ', $key)), 'type' => 'text'];
            }
        }
        $sections[$section] = $fields;
    }

    $formatValue = static fn ($value) => is_array($value) ? implode(', ', array_map(static fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $value)) : (string) $value;
    $hasValue = static fn ($value) => $value !== null && $value !== '' && $value !== [];

    $rows = [];
    foreach ($sections as $section => $fields) {
        $stated = $check->form_data[$section] ?? [];
        $verified = $check->verified_data[$section] ?? [];
        $sectionLabel = $fields[0]['section_label'] ?? ($section === '_self' ? null : $section);
        foreach ($fields as $field) {
            $type = $field['type'] ?? (str_starts_with($field['name'], '_file') ? 'file' : 'text');
            if ($type === 'file') {
                continue;
            }
            $s = $stated[$field['name']] ?? null;
            $v = $verified[$field['name']] ?? null;
            if (! $hasValue($s) && ! $hasValue($v)) {
                continue;
            }
            $label = $field['label'] ?? $field['name'];
            if ($sectionLabel) {
                $label = $sectionLabel . ' — ' . $label;
            }
            $sText = $hasValue($s) ? ($type === 'checkbox' ? ($s ? 'Yes' : 'No') : $formatValue($s)) : 'Not provided';
            $vText = $hasValue($v) ? ($type === 'checkbox' ? ($v ? 'Yes' : 'No') : $formatValue($v)) : 'Not recorded';
            $mismatch = in_array($check->status, ['Discrepancy Found', 'Failed'], true)
                && $hasValue($s) && $hasValue($v)
                && mb_strtolower(trim($formatValue($s))) !== mb_strtolower(trim($formatValue($v)));
            $rows[] = ['label' => $label, 'stated' => $sText, 'verified' => $vText, 'mismatch' => $mismatch, 'hasVerified' => $hasValue($v)];
        }
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('reports.styles')
</head>
<body>

<table class="running-header">
    <tr>
        <td class="rh-left">
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    @if($logoUri)
                        <td style="width:28px; border:0; padding:0; vertical-align:middle;">
                            <img src="{{ $logoUri }}" alt="Orbit Verify" style="width:22px; height:22px; display:block;">
                        </td>
                    @endif
                    <td style="border:0; padding:0; vertical-align:middle;">
                        <strong>ORBIT VERIFY — BACKGROUND VERIFICATION REPORT</strong>
                        <span>Check {{ $checkNum }} — {{ $check->display_name }}</span>
                    </td>
                </tr>
            </table>
        </td>
        <td class="rh-right">
            Candidate: <strong>{{ $case->candidate_name }}</strong><br>
            Case Ref: {{ $case->case_number }} | Client: {{ $clientName }}
        </td>
    </tr>
</table>

<table class="section-bar">
    <tr>
        <td>CHECK {{ $checkNum }} — {{ strtoupper($check->display_name) }}</td>
        <td class="sb-right">{{ $check->documents->count() > 0 ? 'Snapshot Next Page' : 'In Report' }}</td>
    </tr>
</table>

<table class="comparison-table">
    <thead>
        <tr>
            <th style="width:28%;">Details / Parameter</th>
            <th style="width:36%;">Stated</th>
            <th style="width:36%;">Verified</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td class="param-col">{{ $row['label'] }}</td>
                <td>{{ $row['stated'] }}</td>
                <td style="font-weight:{{ $row['hasVerified'] ? 'bold' : 'normal' }}; color:{{ $row['mismatch'] ? '#991b1b' : ($row['hasVerified'] ? '#0f2044' : '#64748b') }}; background:{{ $row['mismatch'] ? '#fff1f2' : '#ffffff' }};">
                    {{ $row['verified'] }}
                </td>
            </tr>
        @empty
            <tr>
                <td class="param-col">Submitted Details</td>
                <td colspan="2" class="muted">No structured details have been recorded for this check yet.</td>
            </tr>
        @endforelse

        {{-- Verification Audit Details Sub-Header (matches reference PDF) --}}
        <tr class="audit-subhead">
            <td>VERIFICATION AUDIT DETAILS</td>
            <td>Authority / Status / Date</td>
            <td>Outcome / Notes</td>
        </tr>
        <tr>
            <td class="param-col">Verification Date</td>
            <td>{{ $check->completed_at ? $check->completed_at->format('d-M-Y | h:i A') : 'Verification In Progress / Pending' }}</td>
            <td>{{ $check->documents->count() }} Supporting {{ $check->documents->count() === 1 ? 'File' : 'Files' }} Attached</td>
        </tr>
        <tr>
            <td class="param-col">Final Comments</td>
            <td colspan="2" style="white-space:pre-wrap;">{{ $check->comments ?: 'No verifier remarks recorded.' }}</td>
        </tr>
        <tr>
            <td class="param-col">Check Severity</td>
            <td style="background:{{ $cMeta['bg'] }}; color:{{ $cMeta['text'] }}; font-weight:bold;">
                Verification Status: {{ $cMeta['status_label'] }}
            </td>
            <td style="background:{{ $cMeta['bg'] }}; color:{{ $cMeta['text'] }}; font-weight:bold; text-align:center;">
                {{ $cMeta['severity_full'] }}
            </td>
        </tr>
    </tbody>
</table>

@if($check->documents->isNotEmpty())
    <table class="next-bar">
        <tr>
            <td class="nb-left">
                {{ $check->documents->count() }} Dedicated Full-Page Verification {{ $check->documents->count() === 1 ? 'Snapshot Frame follows' : 'Snapshot Frames follow' }} immediately on the next {{ $check->documents->count() === 1 ? 'page' : 'pages' }}.
            </td>
            <td class="nb-right">Snapshot Below ↓</td>
        </tr>
    </table>

    <div class="doc-box">
        @include('reports.document-list', ['documents' => $check->documents])
    </div>
@else
    <p class="empty" style="margin-top:10px;">No supporting documentary snapshot or files uploaded for this check.</p>
@endif

</body>
</html>
