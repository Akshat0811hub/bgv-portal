<x-layouts.app title="HRMS Integration">
    <section class="dashboard-hero">
        <div>
            <h1>HRMS integration</h1>
            <p>Import candidates selected for background verification at {{ $company->name }}.</p>
        </div>
        <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#0f2044]">{{ $company->hrms_token_hash ? 'API key active' : 'CSV ready · API key optional' }}</span>
    </section>
    @if($errors->any())
        <div class="alert-error mb-4" role="alert">{{ $errors->first() }}</div>
    @endif
    <section class="card p-5 space-y-3 mb-5">
        <h2 class="text-lg font-semibold text-[#0f2044]">Import from a CSV file</h2>
        <p class="text-sm text-slate-600">Upload up to 100 rows in CSV UTF-8 format. Select up to 25 candidates and choose their checks on the next screen.</p>
        <p class="text-sm text-slate-600">Include <code>external_id</code> and <code>name</code>. Use the same application ID for repeat imports. Add email, phone and designation if available.</p>
        <form method="POST" enctype="multipart/form-data" action="{{ route('client.hrms.preview') }}" class="flex items-center flex-wrap gap-3">
            @csrf
            <input type="file" name="csv" accept=".csv,text/csv" aria-label="Candidate CSV" required class="form-input max-w-sm">
            <button class="btn-primary">Preview candidates</button>
            <a href="{{ asset('hrms-candidates.csv') }}" download class="btn-outline">Download template</a>
        </form>
    </section>
    <div class="grid gap-5 xl:grid-cols-2">
        <section class="card p-5 space-y-4 min-w-0">
            <h2 class="text-lg font-semibold text-[#0f2044]">Connection key</h2>
            <p class="text-sm text-slate-600">Save this key in your HRMS or integration tool as a secret. Rotating it immediately replaces the current key.</p>
            @if(session('hrms_token'))
                <label for="hrms-token" class="form-label">Copy your key now. It is shown once.</label>
                <input id="hrms-token" readonly value="{{ session('hrms_token') }}" class="form-input font-mono">
            @endif
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('client.hrms.rotate') }}"
                      @if($company->hrms_token_hash) onsubmit="return confirm('Replace the current key? Imports using the old key will stop immediately.')" @endif>
                    @csrf
                    <button class="btn-primary">{{ $company->hrms_token_hash ? 'Rotate key' : 'Generate key' }}</button>
                </form>
                @if($company->hrms_token_hash)
                    <form method="POST" action="{{ route('client.hrms.revoke') }}"
                          onsubmit="return confirm('Revoke this key and stop API imports for your company?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn-outline">Revoke key</button>
                    </form>
                @endif
            </div>
            <div>
                <label for="hrms-endpoint" class="form-label">Import URL</label>
                <input id="hrms-endpoint" readonly class="form-input font-mono" value="{{ route('hrms.import') }}">
            </div>
        </section>
        <section class="card p-5 space-y-4 min-w-0">
            <h2 class="text-lg font-semibold text-[#0f2044]">Send selected candidates</h2>
            <p class="text-sm text-slate-600">Set your HRMS to POST up to 25 selected candidates as JSON over HTTPS. Use one external ID per application across CSV and API imports.</p>
            <pre class="overflow-x-auto rounded-xl bg-slate-100 p-4 text-sm">Authorization: Bearer &lt;key&gt;
Content-Type: application/json</pre>
            <pre class="overflow-x-auto rounded-xl bg-slate-100 p-4 text-sm">{{ json_encode([
                'candidates' => [[
                    'external_id' => 'application-1234',
                    'name' => 'Example Candidate',
                    'checks' => [$checks->first()?->slug ?? ''],
                ]],
            ], JSON_PRETTY_PRINT) }}</pre>
            <p class="text-sm text-slate-600">Optional fields are <code>email</code>, <code>phone</code> and <code>designation</code>. Review imported cases before sending upload invitations.</p>
            <details>
                <summary class="cursor-pointer font-semibold text-teal-700">Available check codes</summary>
                <ul class="mt-2 space-y-1 text-sm text-slate-600">
                    @foreach($checks as $check)
                        <li><code>{{ $check->slug }}</code> · {{ $check->name }}</li>
                    @endforeach
                </ul>
            </details>
        </section>
    </div>
</x-layouts.app>
