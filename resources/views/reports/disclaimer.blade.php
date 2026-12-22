@php
    use App\Support\ReportSeverity;

    $clientName = $case->clientOrganization->name ?? 'Client Organization';
    $totalChecks = $case->checks->count();
    $logoUri = ReportSeverity::logoDataUri();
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
                        <span>Disclaimer, Limitations of Research &amp; Quality Sign-Off</span>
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
        <td>DISCLAIMER &amp; LIMITATIONS OF RESEARCH</td>
        <td class="sb-right">DPDP Act 2023</td>
    </tr>
</table>

<div class="disclaimer-box">
    <p><strong>1. Purpose &amp; Confidentiality:</strong> This Background Verification Report has been prepared by Orbit Verify (a division of Orbitouch Outsourcing Private Limited) based on candidate-provided records independently verified through primary sources. Intended solely for the authorized internal use of the requesting client organization.</p>
    <p><strong>2. Accuracy &amp; Third-Party Registries:</strong> While multi-level quality assurance is exercised, Orbit Verify relies on records maintained by external employers, educational boards/universities, government portals, credit bureaus, NABL labs, police stations, and judicial databases, and cannot warrant against third-party registry delays.</p>
    <p><strong>3. Hiring Decision Responsibility:</strong> This report is an objective factual summary for risk evaluation only; final hiring or onboarding decisions rest solely with the client organization.</p>
    <p><strong>4. Data Privacy (DPDP Act 2023) &amp; Dispute Redressal:</strong> All verification activities are conducted with explicit candidate consent under ISO 27001 / ISO 27701 / SOC 2 protocols with masked PII. Re-verification queries may be sent to compliance@orbitverify.com within 30 days.</p>
</div>

<table class="section-bar">
    <tr>
        <td>QUALITY ASSURANCE SIGN-OFF &amp; 3-TIER ESCALATION MATRIX</td>
        <td class="sb-right">Sign-Off</td>
    </tr>
</table>

<table class="signoff-table">
    <thead>
        <tr>
            <th style="width:50%;">LEVEL 1 — VERIFIED &amp; QA APPROVED BY (SPOC)</th>
            <th style="width:50%;">LEVEL 2 — COUNTERSIGNED &amp; RELEASED BY</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>
                <strong>Diksha Suri</strong><br>
                <strong>Mrs. Diksha Suri</strong><br>
                Team Lead – Verification Operations<br>
                +91-92117-11377 • diksha@orbitverify.com
            </td>
            <td>
                <strong>Vishal Mittal</strong><br>
                <strong>Mr. Vishal Mittal</strong><br>
                Vice President – Verification Operations<br>
                +91-77019-69169 • vishal@orbitverify.com
            </td>
        </tr>
    </tbody>
</table>

<table class="support-table">
    <thead>
        <tr>
            <th style="width:17%;">Escalation Level</th>
            <th style="width:20%;">Contact Person</th>
            <th style="width:25%;">Designation</th>
            <th style="width:17%;">Direct Contact</th>
            <th style="width:21%;">Email Address</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="st-label">Level 1 (SPOC)</td>
            <td><strong>Mrs. Diksha Suri</strong></td>
            <td>Team Lead – Verification Ops</td>
            <td>+91-92117-11377</td>
            <td style="color:#1d4ed8;">diksha@orbitverify.com</td>
        </tr>
        <tr>
            <td class="st-label">Level 2 (Ops Head)</td>
            <td><strong>Mr. Vishal Mittal</strong></td>
            <td>Vice President – Verification Ops</td>
            <td>+91-77019-69169</td>
            <td style="color:#1d4ed8;">vishal@orbitverify.com</td>
        </tr>
        <tr>
            <td class="st-label">Level 3 (Executive)</td>
            <td><strong>Mr. Jinendra Jain</strong></td>
            <td>Managing Director</td>
            <td>+91-80102-64508</td>
            <td style="color:#1d4ed8;">jinendra@orbitverify.com</td>
        </tr>
    </tbody>
</table>

<div class="company-footer">
    — END OF {{ $totalChecks }}-CHECK BACKGROUND VERIFICATION REPORT —<br>
    <strong>Orbit Verify — Orbitouch Outsourcing Private Limited</strong><br>
    Corp. Office: 28/6A, Double Story, 1st Floor, Ashok Nagar, Tilak Nagar, New Delhi - 110018<br>
    CIN: U72900DL2019PTC350022 • GSTIN: 07AACCO9381R1ZJ • UDYAM-DL-06-0040169 • www.orbitverify.com • +91-92117-11371
</div>

</body>
</html>
