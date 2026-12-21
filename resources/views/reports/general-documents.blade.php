@php
    $clientName = $case->clientOrganization->name ?? 'Client Organization';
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
            <strong>ORBIT VERIFY — BACKGROUND VERIFICATION REPORT</strong>
            <span>General Case Documents &amp; Additional Evidence</span>
        </td>
        <td class="rh-right">
            Candidate: <strong>{{ $case->candidate_name }}</strong><br>
            Case Ref: {{ $case->case_number }} | Client: {{ $clientName }}
        </td>
    </tr>
</table>

<table class="section-bar">
    <tr>
        <td>GENERAL CASE DOCUMENTS — ADDITIONAL EVIDENCE</td>
        <td class="sb-right">{{ $documents->count() }} {{ $documents->count() === 1 ? 'File' : 'Files' }}</td>
    </tr>
</table>

<p class="muted" style="margin-bottom:8px;">Available full-page previews follow this list. Sign in to Orbit Verify with access to this case to open original files.</p>

<div class="doc-box">
    @include('reports.document-list')
</div>

</body>
</html>
