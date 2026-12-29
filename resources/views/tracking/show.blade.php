@php
    use App\Support\ReportSeverity;
    $pct = $totalChecks > 0 ? (int) round(($completedChecks / $totalChecks) * 100) : 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Verification Tracker — {{ $case->case_number }} | Orbit Verify</title>
    <style>
        * { box-sizing: border-box; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif; }
        body { margin: 0; background: #f1f5f9; color: #1e293b; min-height: 100vh; }
        .topbar { background: linear-gradient(135deg, #0b1f44 0%, #0f6b63 100%); color: #fff; padding: 18px 20px; }
        .topbar-inner { max-width: 820px; margin: 0 auto; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        .wrap { max-width: 820px; margin: 24px auto; padding: 0 16px 40px; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 22px; margin-bottom: 18px; box-shadow: 0 2px 10px rgba(15,23,42,0.04); }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 700; }
        .steps { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-top: 18px; }
        @media (max-width: 640px) { .steps { grid-template-columns: repeat(2, 1fr); } }
        .step { border-radius: 12px; padding: 12px; border: 1.5px solid #e2e8f0; background: #f8fafc; text-align: center; }
        .step.done { border-color: #0d9488; background: #f0fdfa; }
        .step-num { width: 28px; height: 28px; border-radius: 9999px; margin: 0 auto 6px; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; background: #cbd5e1; color: #334155; }
        .step.done .step-num { background: #0d9488; color: #fff; }
        .step-title { font-size: 12px; font-weight: 700; color: #0f2044; }
        .step-sub { font-size: 11px; color: #64748b; margin-top: 2px; }
        .bar-bg { height: 10px; background: #e2e8f0; border-radius: 9999px; overflow: hidden; margin-top: 10px; }
        .bar-fill { height: 100%; background: linear-gradient(90deg, #0d9488, #16a34a); border-radius: 9999px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid #e2e8f0; font-size: 13px; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b; background: #f8fafc; }
        .footer { text-align: center; font-size: 12px; color: #64748b; margin-top: 24px; }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div>
                <div style="font-size:17px; font-weight:800; letter-spacing:0.02em;">ORBIT <span style="color:#5eead4;">VERIFY</span></div>
                <div style="font-size:12px; color:#cbd5e1;">Live Background Verification Status Tracker</div>
            </div>
            <div style="text-align:right; font-size:12px;">
                <div style="font-family:monospace; font-weight:700; font-size:14px;">{{ $case->case_number }}</div>
                <div style="color:#99f6e4;">Read-Only Live Status</div>
            </div>
        </div>
    </header>

    <main class="wrap">
        <div class="card">
            <div style="display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:12px;">
                <div>
                    <div style="font-size:12px; color:#64748b; font-weight:600;">CANDIDATE</div>
                    <h1 style="margin:2px 0 4px; font-size:22px; color:#0f2044;">{{ $case->candidate_name }}</h1>
                    <div style="font-size:13px; color:#475569;">
                        {{ $case->clientOrganization->name ?? 'Orbit Verify' }}
                        @if($case->joining_date)
                            · Joining Date: <strong>{{ $case->joining_date->format('d M Y') }}</strong>
                        @endif
                    </div>
                </div>
                <div style="text-align:right; display:flex; flex-direction:column; gap:6px; align-items:flex-end;">
                    <span class="badge" style="background:{{ $caseMeta['bg'] }}; color:{{ $caseMeta['text'] }}; border:1px solid {{ $caseMeta['border'] }};">
                        {{ $case->status }}
                    </span>
                    @php
                        $tatColors = match($tat['tone']) {
                            'red' => ['#fee2e2', '#991b1b', '#fca5a5'],
                            'amber' => ['#fef3c7', '#92400e', '#fcd34d'],
                            'green' => ['#dcfce7', '#166534', '#86efac'],
                            default => ['#f1f5f9', '#334155', '#cbd5e1'],
                        };
                    @endphp
                    <span class="badge" style="background:{{ $tatColors[0] }}; color:{{ $tatColors[1] }}; border:1px solid {{ $tatColors[2] }}; font-size:11px;">
                        TAT: {{ $tat['label'] }}
                    </span>
                </div>
            </div>

            <div style="margin-top:16px; display:flex; justify-content:space-between; font-size:12px; font-weight:700; color:#0f2044;">
                <span>Overall Progress: {{ $completedChecks }} of {{ $totalChecks }} Checks Completed</span>
                <span>{{ $pct }}%</span>
            </div>
            <div class="bar-bg">
                <div class="bar-fill" style="width: {{ $pct }}%;"></div>
            </div>

            <div class="steps">
                <div class="step {{ $step1Done ? 'done' : '' }}">
                    <div class="step-num">{{ $step1Done ? '✓' : '1' }}</div>
                    <div class="step-title">Case Initiated</div>
                    <div class="step-sub">{{ optional($case->case_start_date ?? $case->created_at)->format('d M Y') }}</div>
                </div>
                <div class="step {{ $step2Done ? 'done' : '' }}">
                    <div class="step-num">{{ $step2Done ? '✓' : '2' }}</div>
                    <div class="step-title">Docs Received</div>
                    <div class="step-sub">{{ $case->documents_count }} {{ $case->documents_count === 1 ? 'file' : 'files' }}</div>
                </div>
                <div class="step {{ $step3Done ? 'done' : '' }}">
                    <div class="step-num">{{ $step3Done ? '✓' : '3' }}</div>
                    <div class="step-title">Verifying</div>
                    <div class="step-sub">{{ $completedChecks }}/{{ $totalChecks }} done</div>
                </div>
                <div class="step {{ $step4Done ? 'done' : '' }}">
                    <div class="step-num">{{ $step4Done ? '✓' : '4' }}</div>
                    <div class="step-title">Report Ready</div>
                    <div class="step-sub">{{ $step4Done ? optional($case->report_closed_date)->format('d M Y') : 'In progress' }}</div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2 style="margin:0 0 6px; font-size:16px; color:#0f2044;">Verification Checks Breakdown</h2>
            <p style="margin:0 0 12px; font-size:12px; color:#64748b;">Real-time status of each check. Sensitive documents and personal data are protected and hidden on this tracker.</p>
            <table>
                <thead>
                    <tr>
                        <th style="width:8%;">#</th>
                        <th>Verification Check</th>
                        <th style="width:30%;">Status</th>
                        <th style="width:22%;">Completed On</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($case->checks as $i => $chk)
                        @php $m = ReportSeverity::forCheck($chk->status); @endphp
                        <tr>
                            <td style="font-weight:700; color:#64748b;">{{ $i + 1 }}</td>
                            <td style="font-weight:600; color:#0f2044;">{{ $chk->display_name }}</td>
                            <td>
                                <span class="badge" style="background:{{ $m['bg'] }}; color:{{ $m['text'] }}; border:1px solid {{ $m['border'] }}; font-size:11px;">
                                    {{ $m['status_label'] }}
                                </span>
                            </td>
                            <td style="color:#64748b; font-size:12px;">
                                {{ optional($chk->completed_at)->format('d M Y') ?: '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="footer">
            Protected by Orbit Verify · ISO 27001 &amp; DPDP Act 2023 Compliant · Need help? +91-92117-11371
        </div>
    </main>
</body>
</html>
