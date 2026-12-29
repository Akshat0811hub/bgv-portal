<x-layouts.app title="HR Apps & HRMS Integration">
@php
    $hrApps = [
        ['name' => 'Darwinbox',          'desc' => 'Auto-trigger BGV when offer is accepted in Darwinbox'],
        ['name' => 'Keka HR',            'desc' => 'Push shortlisted candidates & onboarding packs from Keka'],
        ['name' => 'Zoho People',        'desc' => 'Connect Zoho People / Zoho Recruit via Webhook or CSV'],
        ['name' => 'greytHR',            'desc' => 'Sync new joinees from greytHR directly into Orbit Verify'],
        ['name' => 'Workday',            'desc' => 'Enterprise REST API integration for global hiring teams'],
        ['name' => 'SAP SuccessFactors', 'desc' => 'Automated candidate screening from SAP Recruiting'],
    ];
@endphp

<div class="space-y-6" x-data="{ selectedApp: null, copied: false }">

    {{-- Top Hero Banner --}}
    <section style="background: linear-gradient(135deg, #0b1f44 0%, #0f6b63 100%); color: #ffffff; border-radius: 16px; padding: 22px 24px;" class="flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div>
            <span style="display:inline-block; background:rgba(45,212,191,0.2); color:#99f6e4; border:1px solid rgba(45,212,191,0.4); border-radius:9999px; padding:3px 12px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:0.05em;">HR Apps &amp; ATS Connectors</span>
            <h1 style="color:#ffffff; font-size:22px; font-weight:800; margin-top:8px;">Connect Your HR App &amp; Import Candidates</h1>
            <p style="color:#e2e8f0; font-size:13px; margin-top:4px;">Connect Darwinbox, Keka, Zoho People, greytHR, Workday or SAP — or import candidates via CSV directly into <strong>{{ $company->name }}</strong>.</p>
        </div>
        <span style="background:#ffffff; color:#0f2044; border-radius:9999px; padding:6px 14px; font-size:12px; font-weight:700;">
            {{ $company->hrms_token_hash ? '● Live API Key Active' : 'CSV Ready · API Key Optional' }}  
        </span>
    </section>
<!--   -->
    @if($errors->any())
        <div class="alert-error" role="alert">{{ $errors->first() }}</div>
    @endif

    {{-- 1-Click HR Apps + Data Safety Row --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <section class="card p-5 space-y-4">
            <div>
                <h2 class="text-base font-bold text-[#0f2044]">1-Click HRMS / ATS Connectors</h2>
                <p class="text-xs text-slate-500 mt-0.5">Select your HR app below to connect via API Webhook or import candidates directly.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($hrApps as $app)
                <div class="p-3.5 rounded-xl border border-slate-200 bg-white hover:border-[#0d9488] transition flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold text-sm text-[#0f2044]">{{ $app['name'] }}</div>
                        <div class="text-[11px] text-slate-500 truncate">{{ $app['desc'] }}</div>
                    </div>
                    <button type="button"
                            @click="selectedApp = '{{ $app['name'] }}'; $nextTick(() => document.getElementById('connector-setup-panel')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }))"
                            style="background:#f0fdfa; color:#115e59; border:1px solid #99f6e4; border-radius:8px; padding:5px 11px; font-size:11px; font-weight:700; cursor:pointer; white-space:nowrap;">
                        Connect
                    </button>
                </div>
                @endforeach
            </div>

            {{-- Dynamic Connector Setup Box (opens when clicking Connect on any HR App) --}}
            <div id="connector-setup-panel" x-show="selectedApp" style="display:none; background:#f0fdfa; border:1.5px solid #0d9488; border-radius:12px; padding:14px 16px;" class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div style="font-weight:800; font-size:13px; color:#0f2044;">
                        Connect <span x-text="selectedApp" style="color:#0d9488;"></span> with Orbit Verify
                    </div>
                    <button type="button" @click="selectedApp = null" style="background:transparent; border:none; color:#64748b; font-weight:700; cursor:pointer;">✕</button>
                </div>
                <ol class="text-xs text-slate-700 space-y-1.5 list-decimal pl-4">
                    <li>In <strong x-text="selectedApp"></strong> → Integrations / Webhooks, paste the <strong>Import Webhook URL</strong> below:</li>
                    <li>Add Header: <code class="bg-white px-1.5 py-0.5 rounded border border-slate-200">Authorization: Bearer &lt;YOUR_API_KEY&gt;</code> (generate your key in the <strong>Connection Key</strong> section below).</li>
                    <li>Or export your selected candidates as CSV from <strong x-text="selectedApp"></strong> and upload them in the <strong>Import from CSV</strong> box right below!</li>
                </ol>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <input type="text" readonly value="{{ route('hrms.import') }}" class="form-input !py-1.5 !text-xs font-mono flex-1 bg-white">
                    <button type="button"
                            @click="navigator.clipboard.writeText('{{ route('hrms.import') }}'); copied = true; setTimeout(() => copied = false, 2000)"
                            class="btn-teal btn-sm">
                        <span x-text="copied ? 'Copied ✓' : 'Copy URL'"></span>
                    </button>
                </div>
            </div>
        </section>

        {{-- Data Safety & Legal Compliance --}}
        <section class="card p-5 space-y-3">
            <h2 class="text-base font-bold text-[#0f2044]">Data Safety &amp; Legal Compliance</h2>
            <div style="background:#ecfdf5; border:1px solid #a7f3d0; border-radius:12px; padding:12px 14px;">
                <div style="font-weight:700; font-size:13px; color:#065f46;">ISO 27001, ISO 27701 &amp; AICPA SOC 2</div>
                <div style="font-size:12px; color:#047857; margin-top:3px;">Bank-grade AES-256 encryption for every candidate document imported from your HR app.</div>
            </div>
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                <div class="font-bold text-sm text-[#0f2044]">100% DPDP Act 2023 Compliant</div>
                <div class="text-xs text-slate-600 mt-0.5">Explicit candidate consent before verification + duplicate-safe external ID tracking.</div>
            </div>
            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                <div class="font-bold text-sm text-[#0f2044]">Zero Duplicate Imports</div>
                <div class="text-xs text-slate-600 mt-0.5">Re-importing the same candidate <code>external_id</code> from CSV or HR App API automatically skips duplicates.</div>
            </div>
        </section>
    </div>

    {{-- Bulk CSV Candidate Import --}}
    <section class="card p-5 space-y-3">
        <div>
            <h2 class="text-base font-bold text-[#0f2044]">Import Candidates from CSV (From Any HR App)</h2>
            <p class="text-xs text-slate-600 mt-1">Export selected candidates from Darwinbox, Keka, Zoho People, greytHR, or Excel (up to 100 rows in CSV UTF-8). Select up to 25 candidates and pick their verification checks on the next screen.</p>
            <p class="text-xs text-slate-500 mt-1">Required columns: <code>external_id</code> and <code>name</code>. Optional: <code>email</code>, <code>phone</code>, <code>designation</code>.</p>
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route('client.hrms.preview') }}" class="flex items-center flex-wrap gap-3 pt-1">
            @csrf
            <input type="file" name="csv" accept=".csv,text/csv" aria-label="Candidate CSV" required class="form-input max-w-sm">
            <button class="btn-primary">Preview &amp; Import Candidates →</button>
            <a href="{{ asset('hrms-candidates.csv') }}" download class="btn-outline">Download CSV Template</a>
        </form>
    </section>

    {{-- API Key & Live JSON Payload --}}
    <div class="grid gap-5 xl:grid-cols-2">
        <section class="card p-5 space-y-4 min-w-0">
            <h2 class="text-base font-bold text-[#0f2044]">API Connection Key</h2>
            <p class="text-xs text-slate-600">Save this Bearer key in your HR app or Zapier/Make workflow as a secret. Rotating it immediately replaces the old key.</p>
            @if(session('hrms_token'))
                <div>
                    <label for="hrms-token" class="form-label text-emerald-700">Copy your new API key now (shown once):</label>
                    <input id="hrms-token" readonly value="{{ session('hrms_token') }}" class="form-input font-mono bg-emerald-50 border-emerald-300">
                </div>
            @endif
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('client.hrms.rotate') }}"
                      @if($company->hrms_token_hash) onsubmit="return confirm('Replace the current key? Imports using the old key will stop immediately.')" @endif>
                    @csrf
                    <button class="btn-primary">{{ $company->hrms_token_hash ? 'Rotate API Key' : 'Generate API Key' }}</button>
                </form>
                @if($company->hrms_token_hash)
                    <form method="POST" action="{{ route('client.hrms.revoke') }}"
                          onsubmit="return confirm('Revoke this key and stop API imports for your company?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn-outline">Revoke Key</button>
                    </form>
                @endif
            </div>
            <div>
                <label for="hrms-endpoint" class="form-label">Import Endpoint URL (POST)</label>
                <input id="hrms-endpoint" readonly class="form-input font-mono text-xs" value="{{ route('hrms.import') }}">
            </div>
        </section>

        <section class="card p-5 space-y-3 min-w-0">
            <h2 class="text-base font-bold text-[#0f2044]">Direct API Payload Format</h2>
            <p class="text-xs text-slate-600">Configure your HRMS to POST up to 25 selected candidates as JSON over HTTPS:</p>
            <pre class="overflow-x-auto rounded-xl bg-slate-100 p-3.5 text-xs">Authorization: Bearer &lt;key&gt;
Content-Type: application/json</pre>
            <pre class="overflow-x-auto rounded-xl bg-slate-100 p-3.5 text-xs">{{ json_encode([
                'candidates' => [[
                    'external_id' => 'application-1234',
                    'name' => 'Example Candidate',
                    'checks' => [$checks->first()?->slug ?? 'aadhaar_card'],
                ]],
            ], JSON_PRETTY_PRINT) }}</pre>
            <details>
                <summary class="cursor-pointer font-semibold text-xs text-teal-700">Available check codes ({{ $checks->count() }})</summary>
                <ul class="mt-2 space-y-1 text-xs text-slate-600 max-h-40 overflow-y-auto">
                    @foreach($checks as $check)
                        <li><code>{{ $check->slug }}</code> · {{ $check->name }}</li>
                    @endforeach
                </ul>
            </details>
        </section>
    </div>

</div>
</x-layouts.app>
