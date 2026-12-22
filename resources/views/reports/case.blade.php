@php
    use App\Support\ReportSeverity;

    $caseMeta = ReportSeverity::forCase($case->status);
    $summary  = ReportSeverity::summarizeChecks($case->checks);
    $logoUri  = ReportSeverity::logoDataUri();
    $clientName = $case->clientOrganization->name ?? 'Client Organization';
    $startDate = optional($case->case_start_date)->format('d-M-Y') ?: optional($case->created_at)->format('d-M-Y');
    $finalDate = optional($case->report_closed_date)->format('d-M-Y') ?: now()->format('d-M-Y');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('reports.styles')
</head>
<body>

{{-- ==================== PAGE 1: COVER & REPORT DETAILS ==================== --}}
<table style="width:100%; border-collapse:collapse; margin-bottom:10px;">
    <tr>
        @if($logoUri)
            <td style="width:42px; vertical-align:middle; padding:0;">
                <img src="{{ $logoUri }}" alt="Orbit Verify" style="width:36px; height:36px; display:block;">
            </td>
        @endif
        <td style="vertical-align:middle; padding:0;">
            <div class="cover-brand-title">ORBIT <span>VERIFY</span></div>
            <div class="cover-brand-sub">Background Verification &amp; Identity Check</div>
        </td>
    </tr>
</table>

<table class="hero-table">
    <tr>
        <td class="hero-left">
            <div class="hero-main">ORBIT VERIFY — BACKGROUND VERIFICATION REPORT</div>
            <div class="hero-sub">{{ $caseMeta['report_status'] }} Background Verification Report ({{ $summary['total'] }}-Check Report)</div>
        </td>
        <td class="hero-right">
            ISO 27001 • ISO 27701 • SOC 2 • DPDP 2023<br>
            www.orbitverify.com | +91-92117-11371
        </td>
    </tr>
</table>

<table class="section-bar">
    <tr>
        <td>REPORT DETAILS &amp; CASE IDENTIFICATION</td>
        <td class="sb-right">{{ $summary['total'] }} Comprehensive {{ $summary['total'] === 1 ? 'Check' : 'Checks' }}</td>
    </tr>
</table>

<table class="details-table">
    <tr>
        <td class="dt-label">Client Organization</td>
        <td class="dt-val"><strong>{{ $clientName }}</strong></td>
        <td class="dt-label">Candidate Name</td>
        <td class="dt-val"><strong>{{ $case->candidate_name }}</strong></td>
    </tr>
    <tr>
        <td class="dt-label">Case Reference No.</td>
        <td class="dt-val">{{ $case->case_number }}</td>
        <td class="dt-label">Father's Name</td>
        <td class="dt-val">{{ $case->candidate_father_name ?: 'Not provided' }}</td>
    </tr>
    <tr>
        <td class="dt-label">Candidate Email</td>
        <td class="dt-val">{{ $case->candidate_email ?: 'Not provided' }}</td>
        <td class="dt-label">Candidate Phone</td>
        <td class="dt-val">{{ $case->candidate_phone ?: 'Not provided' }}</td>
    </tr>
    <tr>
        <td class="dt-label">Case Start Date</td>
        <td class="dt-val">{{ $startDate }}</td>
        <td class="dt-label">Report Severity</td>
        <td class="dt-val" style="background:{{ $caseMeta['bg'] }}; color:{{ $caseMeta['text'] }}; font-weight:bold;">
            {{ $caseMeta['severity_full'] }}
        </td>
    </tr>
    <tr>
        <td class="dt-label">Final Report Date</td>
        <td class="dt-val">{{ $finalDate }}</td>
        <td class="dt-label">Report Status</td>
        <td class="dt-val"><strong>{{ $caseMeta['report_status'] }}</strong></td>
    </tr>
    <tr>
        <td class="dt-label">Total Checks Conducted</td>
        <td class="dt-val"><strong>{{ $summary['total'] }} Checks</strong> ({{ $summary['completed'] }} Completed · {{ $summary['not_completed'] }} Open)</td>
        <td class="dt-label">Consent &amp; Privacy</td>
        <td class="dt-val">OTP Digital Auth (DPDP Act 2023)</td>
    </tr>
</table>

{{-- Overall Case Outcome --}}
<div class="outcome-box" style="background:{{ $caseMeta['bg'] }}; border-color:{{ $caseMeta['border'] }};">
    <div class="outcome-title" style="color:{{ $caseMeta['text'] }};">{{ $caseMeta['outcome_title'] }}</div>
    <p>
        Out of <strong>{{ $summary['total'] }}</strong> verification {{ $summary['total'] === 1 ? 'check' : 'checks' }} initiated for <strong>{{ $case->candidate_name }}</strong>:
        <strong>{{ $summary['approved'] }}</strong> Completed / Approved (Clear),
        <strong>{{ $summary['rejected'] }}</strong> Rejected / Discrepant,
        <strong>{{ $summary['amber'] }}</strong> Amber (Attention Required),
        <strong>{{ $summary['insufficient'] }}</strong> Insufficient,
        <strong>{{ $summary['on_hold'] }}</strong> On Hold,
        <strong>{{ $summary['processing'] }}</strong> Processing (In Progress), and
        <strong>{{ $summary['pending'] }}</strong> Pending (Not Started).
        This report includes <strong>{{ $documents->count() }}</strong> supporting {{ $documents->count() === 1 ? 'document' : 'documents' }}, with each check immediately followed by its full-page Verification Photo / Documentary Snapshot frame.
    </p>
    @if($case->admin_notes)
        <p style="margin-top:6px;"><strong>Verifier Notes:</strong> {{ $case->admin_notes }}</p>
    @endif
</div>

{{-- 6-Column Standardized Verification Legend --}}
<table class="section-bar">
    <tr>
        <td>SEVERITY GRID — STANDARDIZED VERIFICATION LEGEND</td>
        <td class="sb-right">Status Guide</td>
    </tr>
</table>

<table class="legend-grid">
    <thead>
        <tr>
            <th style="width:16.66%">Discrepant / Rejected</th>
            <th style="width:16.66%">On Hold</th>
            <th style="width:16.66%">Attention Required</th>
            <th style="width:16.66%">Insufficient</th>
            <th style="width:16.66%">Processing / Pending</th>
            <th style="width:16.70%">Clear / Approved</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="lg-color" style="background:#dc2626;">RED</td>
            <td class="lg-color" style="background:#ea580c;">ORANGE</td>
            <td class="lg-color" style="background:#d97706;">AMBER</td>
            <td class="lg-color" style="background:#eab308; color:#1e293b;">YELLOW</td>
            <td class="lg-color" style="background:#94a3b8;">GREY / BLUE</td>
            <td class="lg-color" style="background:#16a34a;">GREEN</td>
        </tr>
        <tr>
            <td class="lg-desc">Source is fake/suspect OR material mismatch / Rejected with stated antecedents.</td>
            <td class="lg-desc">Check is temporarily paused / on hold pending client or verifier confirmation.</td>
            <td class="lg-desc">Minor variance or source unable to share complete response — review needed.</td>
            <td class="lg-desc">Missing mandatory data, illegible proof, or pending candidate clarification.</td>
            <td class="lg-desc">Verification is currently in progress (processing) or awaiting source response.</td>
            <td class="lg-desc"><strong>No disparity between stated &amp; verified facts — Cleared / Approved.</strong></td>
        </tr>
    </tbody>
</table>

{{-- ==================== PAGE 2: EXECUTIVE SUMMARY ==================== --}}
<div class="page-break"></div>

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
                        <span>Executive Summary — All Checks Overview</span>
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
        <td>EXECUTIVE SUMMARY — VERIFICATION CHECKS STATUS</td>
        <td class="sb-right">{{ $summary['total'] }} Checks</td>
    </tr>
</table>

<table class="summary-table">
    <thead>
        <tr>
            <th style="width:7%; text-align:center;">Sr.</th>
            <th style="width:35%;">Check Name</th>
            <th style="width:23%;">Verification Status</th>
            <th style="width:15%;">Verified Date</th>
            <th style="width:20%; text-align:center;">Severity</th>
        </tr>
    </thead>
    <tbody>
        @foreach($case->checks as $index => $check)
            @php $cMeta = ReportSeverity::forCheck($check->status); @endphp
            <tr>
                <td class="sr-col">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</td>
                <td>
                    <strong>{{ $check->display_name }}</strong>
                    @if($check->documents->count() > 0)
                        <span class="muted"> ({{ $check->documents->count() }} {{ $check->documents->count() === 1 ? 'file' : 'files' }})</span>
                    @endif
                </td>
                <td style="color:{{ $cMeta['text'] }}; font-weight:bold;">{{ $cMeta['status_label'] }}</td>
                <td>{{ optional($check->completed_at)->format('d-M-Y') ?: ($check->status === 'In Progress' ? 'Processing' : 'Not Completed') }}</td>
                <td class="sev-col" style="background:{{ $cMeta['bg'] }}; color:{{ $cMeta['text'] }};">
                    {{ $cMeta['severity_label'] }}
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="outcome-box" style="background:{{ $caseMeta['bg'] }}; border-color:{{ $caseMeta['border'] }};">
    <div class="outcome-title" style="color:{{ $caseMeta['text'] }};">CONSOLIDATED OUTCOME OF ALL {{ $summary['total'] }} CHECKS</div>
    <p>
        <strong>Completed:</strong> {{ $summary['completed'] }} / {{ $summary['total'] }}
        &nbsp;|&nbsp; <strong>Approved (Clear):</strong> {{ $summary['approved'] }}
        &nbsp;|&nbsp; <strong>Rejected / Discrepant:</strong> {{ $summary['rejected'] }}
        &nbsp;|&nbsp; <strong>Amber:</strong> {{ $summary['amber'] }}
        &nbsp;|&nbsp; <strong>Insufficient:</strong> {{ $summary['insufficient'] }}
        &nbsp;|&nbsp; <strong>On Hold:</strong> {{ $summary['on_hold'] }}
        &nbsp;|&nbsp; <strong>Processing:</strong> {{ $summary['processing'] }}
        &nbsp;|&nbsp; <strong>Pending:</strong> {{ $summary['pending'] }}
    </p>
</div>

<table class="support-table">
    <thead>
        <tr>
            <th>Dedicated Account Support &amp; Escalation</th>
            <th>Direct Contact Details</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="st-label">Dedicated SPOC (Level 1)</td>
            <td><strong>Mrs. Diksha Suri</strong> (Team Lead – Verification Ops) • +91-92117-11377 • diksha@orbitverify.com</td>
        </tr>
        <tr>
            <td class="st-label">Escalation Desk (Level 2)</td>
            <td><strong>Mr. Vishal Mittal</strong> (VP – Verification Ops) • +91-77019-69169 • vishal@orbitverify.com</td>
        </tr>
    </tbody>
</table>

</body>
</html>
