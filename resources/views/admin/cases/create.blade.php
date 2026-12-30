<x-layouts.app title="New Case">

<div class="max-w-4xl">
    <div class="page-header">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.cases.index') }}" class="text-[#64748b] hover:text-[#0f2044] transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div>
                <h1 class="page-title">Create New Case</h1>
                <p class="page-subtitle">Enter candidate details, choose checks, then send a link or enter the details yourself</p>
            </div>
        </div>
    </div>

    @if($errors->any())
    <div class="alert-error mb-5">{{ $errors->first() }}</div>
    @endif

    {{-- Smart Bulk Excel / CSV Case Creation --}}
    <details class="card mb-5" @if($errors->has('bulk_csv') || $errors->has('checks')) open @endif>
        <summary class="card-header cursor-pointer flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="font-semibold text-[#0f2044]">Smart Bulk Upload (Excel .xlsx / CSV)</span>
                <span class="text-xs text-[#64748b] block mt-0.5">Upload up to 200 candidates at once — checks in Row 1 (Address, CRC, Aadhaar, PAN, Employment, etc.) are auto-detected!</span>
            </div>
            <span class="btn-outline btn-sm">Open Excel Upload ▼</span>
        </summary>
        <form method="POST" action="{{ route('admin.cases.bulk') }}" enctype="multipart/form-data" class="card-body space-y-4" id="admin-bulk-excel-form">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="form-label">Existing Organization <span class="text-xs text-slate-400 font-normal">(Optional)</span></label>
                    <select name="client_organization_id" class="form-select">
                        <option value="">Select existing organization…</option>
                        @foreach($organizations as $org)
                            <option value="{{ $org->id }}" @selected(old('client_organization_id') == $org->id)>{{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Or Create New Organization <span class="text-xs text-slate-400 font-normal">(Type any name)</span></label>
                    <input type="text" name="new_organization_name" value="{{ old('new_organization_name') }}" placeholder="e.g. BetaCura Pvt Ltd" class="form-input">
                </div>
                <div>
                    <label class="form-label">Excel (.xlsx) or CSV File <span class="text-red-500">*</span></label>
                    <input type="file" name="bulk_csv" id="admin-bulk-file-input" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="form-input !py-1.5">
                </div>
                <div>
                    <label class="form-label">Status Import Mode</label>
                    <select name="status_mode" class="form-select">
                        <option value="from_sheet" selected>Keep Sheet Status (Done / Report Shared)</option>
                        <option value="pending">Start Fresh (All Pending)</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Target TAT (Days)</label>
                    <input type="number" name="tat_days" value="7" min="1" max="60" class="form-input">
                </div>
                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                        <input type="hidden" name="apply_gst" value="0">
                        <input type="checkbox" name="apply_gst" id="admin-bulk-gst-toggle" value="1" checked class="rounded text-[#0d9488]">
                        <span>Add 18% GST on Total Bill</span>
                    </label>
                </div>
            </div>

            {{-- Auto-Analyzed Excel Checks & Live Price Calculator --}}
            <div id="bulk-analyze-status" style="display:none;padding:10px 14px;border-radius:10px;font-size:12px;font-weight:600;"></div>

            <div id="bulk-detected-pricing-box" style="display:none;background:#f0fdfa;border:1px solid #99f6e4;border-radius:12px;padding:14px;">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div>
                        <div id="bulk-detected-heading" class="text-xs font-bold text-[#0f2044]">Detected Checks in Your Sheet</div>
                        <div class="text-[11px] text-[#475569]">Choose Per-Check pricing or create a Package Deal (e.g. 3 checks for ₹4,000 / 6 checks for ₹5,000)</div>
                    </div>
                    <div id="bulk-live-total-badge" style="background:#0f2044;color:#ffffff;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:700;">
                        Estimated Total: ₹0.00
                    </div>
                </div>

                {{-- Pricing Mode Switch: Per-Check vs Package Deal --}}
                <div class="flex flex-wrap items-center gap-3 mb-3 pb-2.5 border-b border-teal-200">
                    <label class="flex items-center gap-1.5 text-xs font-bold text-[#0f2044] cursor-pointer">
                        <input type="radio" name="bulk_pricing_mode" value="per_check" checked class="js-bulk-pmode text-[#0d9488]">
                        <span>Per-Check Prices (₹ each)</span>
                    </label>
                    <label class="flex items-center gap-1.5 text-xs font-bold text-[#0f2044] cursor-pointer">
                        <input type="radio" name="bulk_pricing_mode" value="package" class="js-bulk-pmode text-[#0d9488]">
                        <span>Package Deal (Select Checks + Package ₹)</span>
                    </label>
                </div>

                {{-- Mode A: Per-Check Prices Grid --}}
                <div id="bulk-detected-checks-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5"></div>

                {{-- Mode B: Package Deal + Random / Extra Checks Builder --}}
                <div id="bulk-package-builder" style="display:none;" class="space-y-3">
                    <div>
                        <div class="text-[11px] font-bold text-[#0f2044] mb-1.5">1. Select Checks Included in Package (unticked checks become Extra / Random Checks below):</div>
                        <div id="bulk-package-checks-list" class="flex flex-wrap gap-2"></div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                        <div>
                            <label class="form-label !text-xs">2. Package Price per Candidate (₹) <span class="text-red-500">*</span></label>
                            <input type="number" step="0.01" min="0" name="package_price_rupees" id="bulk-package-price-input" placeholder="e.g. 4000 or 5000" class="form-input !py-1.5 !text-xs">
                        </div>
                        <div>
                            <label class="form-label !text-xs">Extra / Random Add-on per Case (₹) <span class="text-slate-400 font-normal">(Optional)</span></label>
                            <input type="number" step="0.01" min="0" name="extra_random_charge" id="bulk-extra-random-input" value="0" placeholder="e.g. 300" class="form-input !py-1.5 !text-xs">
                        </div>
                        <div class="pb-1.5">
                            <label class="flex items-center gap-1.5 text-xs font-semibold text-[#0f2044] cursor-pointer">
                                <input type="checkbox" name="save_org_package" value="1" checked class="rounded text-[#0d9488]">
                                <span>Save as Organization's Package</span>
                            </label>
                        </div>
                    </div>
                    <div id="bulk-extra-checks-wrap" style="display:none;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:10px;">
                        <div class="text-[11px] font-bold text-[#92400e] mb-2">3. Extra / Random Checks Outside Package — Set Individual ₹ Price for Each:</div>
                        <div id="bulk-extra-checks-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2"></div>
                    </div>
                </div>
            </div>

            <script>
            (function () {
                var fileInput = document.getElementById('admin-bulk-file-input');
                var statusBox = document.getElementById('bulk-analyze-status');
                var pricingBox = document.getElementById('bulk-detected-pricing-box');
                var heading = document.getElementById('bulk-detected-heading');
                var grid = document.getElementById('bulk-detected-checks-grid');
                var pkgBuilder = document.getElementById('bulk-package-builder');
                var pkgChecksList = document.getElementById('bulk-package-checks-list');
                var pkgPriceInput = document.getElementById('bulk-package-price-input');
                var extraRandomInput = document.getElementById('bulk-extra-random-input');
                var extraChecksWrap = document.getElementById('bulk-extra-checks-wrap');
                var extraChecksGrid = document.getElementById('bulk-extra-checks-grid');
                var totalBadge = document.getElementById('bulk-live-total-badge');
                var gstToggle = document.getElementById('admin-bulk-gst-toggle');
                var analyzeUrl = @json(route('admin.cases.bulk.analyze'));
                var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                var analyzedRowSlugs = [];
                var analyzedChecksMeta = [];
                var savedExtraPrices = {};

                function getPricingMode() {
                    var checked = document.querySelector('input[name="bulk_pricing_mode"]:checked');
                    return checked ? checked.value : 'per_check';
                }

                function renderExtraChecksInputs() {
                    var selectedPkgSlugs = Array.from(pkgChecksList.querySelectorAll('input[type="checkbox"]:checked')).map(function (c) { return c.value; });
                    var outsideChecks = analyzedChecksMeta.filter(function (chk) { return selectedPkgSlugs.indexOf(chk.slug) === -1; });

                    // Preserve any already-typed extra prices before re-rendering
                    extraChecksGrid.querySelectorAll('input[data-extra-slug]').forEach(function (inp) {
                        savedExtraPrices[inp.getAttribute('data-extra-slug')] = inp.value;
                    });

                    extraChecksGrid.innerHTML = '';
                    if (outsideChecks.length === 0) {
                        extraChecksWrap.style.display = 'none';
                        return;
                    }

                    extraChecksWrap.style.display = 'block';
                    outsideChecks.forEach(function (chk) {
                        var val = savedExtraPrices[chk.slug] !== undefined ? savedExtraPrices[chk.slug] : chk.default_price;
                        var box = document.createElement('div');
                        box.style.cssText = 'background:#ffffff;border:1px solid #fcd34d;border-radius:8px;padding:8px;';
                        box.innerHTML =
                            '<div style="display:flex;justify-content:space-between;align-items:center;gap:4px;margin-bottom:4px;">' +
                                '<span style="font-size:11px;font-weight:700;color:#78350f;">+ ' + chk.name + '</span>' +
                                '<span style="font-size:10px;font-weight:700;color:#92400e;">(' + chk.count + ')</span>' +
                            '</div>' +
                            '<input type="number" step="0.01" min="0" name="extra_check_prices[' + chk.slug + ']" data-extra-slug="' + chk.slug + '" value="' + val + '" placeholder="₹ extra" class="form-input !py-1 !text-xs">';
                        extraChecksGrid.appendChild(box);
                    });

                    extraChecksGrid.querySelectorAll('input[data-extra-slug]').forEach(function (inp) {
                        inp.addEventListener('input', function () {
                            savedExtraPrices[inp.getAttribute('data-extra-slug')] = inp.value;
                            recalcTotal();
                        });
                    });
                }

                function syncModeUI() {
                    var mode = getPricingMode();
                    if (mode === 'package') {
                        grid.style.display = 'none';
                        pkgBuilder.style.display = 'block';
                        renderExtraChecksInputs();
                    } else {
                        grid.style.display = '';
                        pkgBuilder.style.display = 'none';
                    }
                    recalcTotal();
                }

                function recalcTotal() {
                    var mode = getPricingMode();
                    var subtotal = 0;

                    if (mode === 'package') {
                        var selectedPkgSlugs = Array.from(pkgChecksList.querySelectorAll('input[type="checkbox"]:checked')).map(function (c) { return c.value; });
                        var pkgPrice = parseFloat(pkgPriceInput.value);
                        if (isNaN(pkgPrice) || pkgPrice < 0) pkgPrice = 0;
                        var randomExtra = parseFloat(extraRandomInput.value);
                        if (isNaN(randomExtra) || randomExtra < 0) randomExtra = 0;

                        var extraRateMap = {};
                        extraChecksGrid.querySelectorAll('input[data-extra-slug]').forEach(function (inp) {
                            var r = parseFloat(inp.value);
                            extraRateMap[inp.getAttribute('data-extra-slug')] = (!isNaN(r) && r >= 0) ? r : 0;
                        });

                        analyzedRowSlugs.forEach(function (rowSlugs) {
                            var hasAnyPkg = rowSlugs.some(function (s) { return selectedPkgSlugs.indexOf(s) !== -1; });
                            if (hasAnyPkg && selectedPkgSlugs.length > 0) {
                                subtotal += pkgPrice;
                            }
                            rowSlugs.forEach(function (s) {
                                if (selectedPkgSlugs.indexOf(s) === -1) {
                                    subtotal += (extraRateMap[s] || 0);
                                }
                            });
                            subtotal += randomExtra;
                        });
                    } else {
                        var inputs = grid.querySelectorAll('input[data-check-count]');
                        inputs.forEach(function (inp) {
                            var count = parseInt(inp.getAttribute('data-check-count') || '0', 10);
                            var rate = parseFloat(inp.value);
                            if (!isNaN(rate) && rate >= 0) {
                                subtotal += count * rate;
                            }
                        });
                    }

                    var gst = (gstToggle && gstToggle.checked) ? (subtotal * 0.18) : 0;
                    var grand = subtotal + gst;
                    totalBadge.textContent = 'Subtotal: ₹' + subtotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                        + (gst > 0 ? ' + GST ₹' + gst.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '')
                        + ' = Total: ₹' + grand.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }

                document.querySelectorAll('.js-bulk-pmode').forEach(function (r) { r.addEventListener('change', syncModeUI); });
                if (gstToggle) gstToggle.addEventListener('change', recalcTotal);
                if (pkgPriceInput) pkgPriceInput.addEventListener('input', recalcTotal);
                if (extraRandomInput) extraRandomInput.addEventListener('input', recalcTotal);

                if (fileInput) {
                    fileInput.addEventListener('change', function () {
                        var file = fileInput.files && fileInput.files[0];
                        if (!file) return;

                        pricingBox.style.display = 'none';
                        grid.innerHTML = '';
                        pkgChecksList.innerHTML = '';
                        extraChecksGrid.innerHTML = '';
                        analyzedRowSlugs = [];
                        analyzedChecksMeta = [];
                        savedExtraPrices = {};
                        statusBox.style.display = 'block';
                        statusBox.style.background = '#eff6ff';
                        statusBox.style.color = '#1d4ed8';
                        statusBox.style.border = '1px solid #bfdbfe';
                        statusBox.textContent = 'Analyzing "' + file.name + '" to detect checks…';

                        var fd = new FormData();
                        fd.append('bulk_csv', file);

                        fetch(analyzeUrl, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                            body: fd
                        })
                        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                        .then(function (res) {
                            if (!res.ok || !res.data.ok) {
                                statusBox.style.background = '#fef2f2';
                                statusBox.style.color = '#b91c1c';
                                statusBox.style.border = '1px solid #fecaca';
                                statusBox.textContent = res.data.error || 'Could not analyze sheet.';
                                return;
                            }

                            var checks = res.data.checks || [];
                            analyzedChecksMeta = checks;
                            analyzedRowSlugs = res.data.row_check_slugs || [];
                            if (checks.length === 0) {
                                statusBox.style.background = '#fffbeb';
                                statusBox.style.color = '#92400e';
                                statusBox.style.border = '1px solid #fde68a';
                                statusBox.textContent = 'Found ' + res.data.candidates_count + ' candidates, but no check columns in Row 1. Please tick checks manually below.';
                                return;
                            }

                            statusBox.style.display = 'none';
                            heading.textContent = 'Sheet Analyzed: ' + res.data.candidates_count + ' candidates · ' + checks.length + ' checks detected';
                            grid.innerHTML = '';
                            pkgChecksList.innerHTML = '';
                            checks.forEach(function (chk) {
                                var card = document.createElement('div');
                                card.style.cssText = 'background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;padding:10px;';
                                card.innerHTML =
                                    '<div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:6px;">' +
                                        '<span style="font-size:12px;font-weight:700;color:#0f2044;">' + chk.name + '</span>' +
                                        '<span style="font-size:10px;font-weight:700;background:#e0f2fe;color:#0369a1;padding:2px 7px;border-radius:9999px;">' + chk.count + ' checks</span>' +
                                    '</div>' +
                                    '<input type="number" step="0.01" min="0" name="check_prices[' + chk.slug + ']" data-check-count="' + chk.count + '" value="' + chk.default_price + '" placeholder="₹ per check" class="form-input !py-1.5 !text-xs">';
                                grid.appendChild(card);

                                var pill = document.createElement('label');
                                pill.style.cssText = 'display:inline-flex;align-items:center;gap:6px;background:#ffffff;border:1px solid #99f6e4;border-radius:8px;padding:5px 10px;font-size:12px;font-weight:600;color:#0f2044;cursor:pointer;';
                                pill.innerHTML = '<input type="checkbox" name="package_checks[]" value="' + chk.slug + '" checked class="rounded text-[#0d9488]"><span>' + chk.name + ' (' + chk.count + ')</span>';
                                pkgChecksList.appendChild(pill);
                            });

                            grid.querySelectorAll('input[data-check-count]').forEach(function (inp) {
                                inp.addEventListener('input', recalcTotal);
                            });
                            pkgChecksList.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                                cb.addEventListener('change', function () {
                                    renderExtraChecksInputs();
                                    recalcTotal();
                                });
                            });

                            pricingBox.style.display = 'block';
                            syncModeUI();
                        })
                        .catch(function () {
                            statusBox.style.background = '#fef2f2';
                            statusBox.style.color = '#b91c1c';
                            statusBox.style.border = '1px solid #fecaca';
                            statusBox.textContent = 'Could not analyze sheet automatically. You can still submit directly.';
                        });
                    });
                }
            })();
            </script>
            <div>
                <label class="form-label">
                    Additional / Fallback Checks
                    <span class="text-xs text-[#64748b] font-normal">(Optional if your Excel Row 1 already has check columns like Physical Address Verification, CRC, Aadhaar, PAN, etc.)</span>
                </label>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-40 overflow-y-auto p-3 rounded-xl border border-slate-200 bg-slate-50">
                    @foreach($checks as $chk)
                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="checks[]" value="{{ $chk->slug }}" class="rounded text-[#0d9488]">
                            <span class="truncate">{{ $chk->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <a href="{{ asset('bulk-cases-template.csv') }}" download class="btn-outline btn-sm">Download Sample CSV Template</a>
                <button type="submit" class="btn-teal btn-sm">Import Excel / CSV Cases →</button>
            </div>
        </form>
    </details>

    @if(isset($importBatches) && $importBatches->isNotEmpty())
    <details class="card mb-5">
        <summary class="card-header cursor-pointer flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="font-semibold text-[#0f2044]">Recent Excel Import History ({{ $importBatches->count() }})</span>
                <span class="text-xs text-[#64748b] block mt-0.5">Delete any previously uploaded Excel sheet and all its cases in 1 click</span>
            </div>
            <span class="btn-outline btn-sm">View History ▼</span>
        </summary>
        <div class="table-wrap border-0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Organization</th>
                        <th>Cases</th>
                        <th>Uploaded</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($importBatches as $batch)
                    <tr>
                        <td class="font-semibold text-sm text-[#0f2044]">{{ $batch->file_name }}</td>
                        <td class="text-sm text-[#475569]">{{ $batch->clientOrganization->name ?? '—' }}</td>
                        <td class="text-sm font-semibold text-[#0f2044]">{{ $batch->cases_count }}</td>
                        <td class="text-xs text-[#64748b] whitespace-nowrap">{{ $batch->created_at->format('d M Y, h:i A') }}</td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('admin.cases.batches.destroy', $batch) }}"
                                  onsubmit="return confirm('Delete Excel import {{ addslashes($batch->file_name) }} and all {{ $batch->cases_count }} associated cases permanently?');">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;padding:5px 10px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;">
                                    Delete Batch ({{ $batch->cases_count }})
                                </button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    @endif

    <form method="POST" action="{{ route('admin.cases.store') }}" enctype="multipart/form-data" class="space-y-5" id="create-case-form">
        @csrf

        {{-- Candidate info --}}
        <div class="card">
            <div class="card-header"><h2 class="font-semibold text-[#0f2044]">Candidate Information</h2></div>
            <div class="card-body">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="form-label">Client Organization <span class="text-xs text-[#94a3b8] font-normal">(Optional)</span></label>
                        <select name="client_organization_id" class="form-select">
                            <option value="">Select organization (optional)…</option>
                            @foreach($organizations as $org)
                            <option value="{{ $org->id }}" @selected(old('client_organization_id') == $org->id)>{{ $org->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Full Name <span class="text-red-500">*</span></label>
                        <input name="candidate_name" type="text" required class="form-input" value="{{ old('candidate_name') }}" placeholder="Candidate's full name">
                    </div>
                    <div>
                        <label class="form-label">Email Address <span class="text-xs text-[#94a3b8] font-normal">(Optional)</span></label>
                        <input name="candidate_email" type="email" class="form-input" value="{{ old('candidate_email') }}" placeholder="candidate@email.com">
                    </div>
                    <div>
                        <label class="form-label">Father's Name</label>
                        <input name="candidate_father_name" type="text" class="form-input" value="{{ old('candidate_father_name') }}" placeholder="Father's full name">
                    </div>
                    <div>
                        <label class="form-label">Phone Number</label>
                        <input name="candidate_phone" type="tel" class="form-input" value="{{ old('candidate_phone') }}" placeholder="+91 XXXXX XXXXX">
                    </div>
                    <div>
                        <label class="form-label">Joining Date <span class="text-xs text-[#94a3b8] font-normal">(Optional)</span></label>
                        <input name="joining_date" type="date" class="form-input" value="{{ old('joining_date') }}">
                    </div>
                    <div>
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select">
                            <option value="Normal" @selected(old('priority', 'Normal') === 'Normal')>Normal</option>
                            <option value="Urgent" @selected(old('priority') === 'Urgent')>Urgent (High Priority)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Target TAT (Days)</label>
                        <input name="tat_days" type="number" min="1" max="60" class="form-input" value="{{ old('tat_days', 7) }}">
                    </div>
                </div>
            </div>
        </div>

        {{-- Mode --}}
        <div class="card">
            <div class="card-header"><h2 class="font-semibold text-[#0f2044]">How will documents be collected?</h2></div>
            <div class="card-body grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label class="js-mode-label flex items-start gap-3 p-4 rounded-xl border-2 cursor-pointer transition-all border-[#e2e8f0]" data-mode="send_link">
                    <input type="radio" name="mode" value="send_link" class="js-mode mt-0.5 text-[#0d9488] focus:ring-[#0d9488]" @checked(old('mode', 'send_link') === 'send_link')>
                    <div>
                        <div class="font-medium text-sm text-[#1e293b]">Send a link to the candidate</div>
                        <div class="text-xs text-[#64748b] mt-0.5">Candidate fills the details and uploads documents themselves.</div>
                    </div>
                </label>
                <label class="js-mode-label flex items-start gap-3 p-4 rounded-xl border-2 cursor-pointer transition-all border-[#e2e8f0]" data-mode="self_upload">
                    <input type="radio" name="mode" value="self_upload" class="js-mode mt-0.5 text-[#0d9488] focus:ring-[#0d9488]" @checked(in_array(old('mode'), ['self_upload', 'admin_upload']))>
                    <div>
                        <div class="font-medium text-sm text-[#1e293b]">I'll enter the details now</div>
                        <div class="text-xs text-[#64748b] mt-0.5">Enter known details and upload documents on the candidate's behalf.</div>
                    </div>
                </label>
            </div>
        </div>

        {{-- Check selection --}}
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="font-semibold text-[#0f2044]">Select Verification Checks</h2>
                    <p class="text-xs text-[#64748b] mt-0.5">Choose which checks to run</p>
                </div>
                <div class="flex items-center gap-3">
                    <button type="button" id="toggle-all-checks" class="text-xs font-medium text-[#64748b] hover:text-[#0d9488] transition-colors">Select All</button>
                    <span class="badge bg-[#0d9488]/10 text-[#0d9488]" id="checks-count">0 selected</span>
                </div>
            </div>
            <div class="card-body">
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                    @foreach($checks as $check)
                    <label class="js-check-label relative flex items-start gap-3 p-4 rounded-xl border-2 cursor-pointer transition-all duration-150 border-[#e2e8f0] hover:border-[#0d9488]/40 hover:bg-[#f8fafc]" data-slug="{{ $check->slug }}">
                        <input type="checkbox" name="checks[]" value="{{ $check->slug }}"
                               class="js-check mt-0.5 w-4 h-4 text-[#0d9488] border-[#d1d5db] rounded focus:ring-[#0d9488]"
                               data-slug="{{ $check->slug }}"
                               @checked(in_array($check->slug, old('checks', [])))>
                        <div class="flex-1 min-w-0">
                            <div class="font-medium text-sm text-[#1e293b]">{{ $check->name }}</div>
                        </div>
                    </label>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Schema fields — shown for each selected check --}}
        <div id="check-details-section" class="space-y-4" style="display:none">
            <div class="flex items-center gap-2 px-1">
                <h2 class="font-semibold text-[#0f2044]">Check Details</h2>
                <span class="text-xs text-[#64748b] js-sendlink-only">— optional, the candidate can complete the rest</span>
            </div>
            @foreach($checks as $check)
            <div class="js-panel card" data-slug="{{ $check->slug }}" style="display:none">
                <div class="card-header"><h3 class="font-semibold text-[#0f2044]">{{ $check->name }}</h3></div>
                <div class="card-body">
                    <x-check-fields :slug="$check->slug" :schema="$schemas[$check->slug] ?? []" />
                </div>
            </div>
            @endforeach
        </div>

        <div class="alert-info js-sendlink-only">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>The case will be created and an upload link will be generated. You can click "Send Upload Link" from the case page whenever you are ready.</span>
        </div>

        <div class="flex items-center gap-2.5 pt-1">
            <button type="submit" id="submit-btn" class="btn-primary !px-5 !py-2" disabled>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>Create Case</span>
            </button>
            <a href="{{ route('admin.cases.index') }}" class="btn-outline !px-4 !py-2">Cancel</a>
        </div>
    </form>
</div>

<script>
(function () {
    var SELECTED = ['border-[#0d9488]', 'bg-teal-50'];
    var UNSELECTED = ['border-[#e2e8f0]', 'hover:border-[#0d9488]/40', 'hover:bg-[#f8fafc]'];

    function setSelected(el, on, unselectedClasses) {
        if (on) {
            unselectedClasses.forEach(function (c) { el.classList.remove(c); });
            SELECTED.forEach(function (c) { el.classList.add(c); });
        } else {
            SELECTED.forEach(function (c) { el.classList.remove(c); });
            unselectedClasses.forEach(function (c) { el.classList.add(c); });
        }
    }

    function refreshChecks() {
        var boxes = document.querySelectorAll('.js-check');
        var count = 0;
        boxes.forEach(function (box) {
            var slug = box.getAttribute('data-slug');
            var panel = document.querySelector('.js-panel[data-slug="' + slug + '"]');
            var label = box.closest('.js-check-label');
            if (panel) panel.style.display = box.checked ? '' : 'none';
            if (label) setSelected(label, box.checked, UNSELECTED);
            if (box.checked) count++;
        });

        var countEl = document.getElementById('checks-count');
        if (countEl) countEl.textContent = count + ' selected';

        var toggleBtn = document.getElementById('toggle-all-checks');
        if (toggleBtn) toggleBtn.textContent = (count === boxes.length && boxes.length > 0) ? 'Clear All' : 'Select All';

        var section = document.getElementById('check-details-section');
        if (section) section.style.display = count > 0 ? '' : 'none';

        var submit = document.getElementById('submit-btn');
        if (submit) submit.disabled = count === 0;
    }

    function refreshMode() {
        var mode = (document.querySelector('.js-mode:checked') || {}).value || 'send_link';

        document.querySelectorAll('.js-mode-label').forEach(function (label) {
            setSelected(label, label.getAttribute('data-mode') === mode, ['border-[#e2e8f0]']);
        });

        var isSend = mode === 'send_link';
        document.querySelectorAll('.js-sendlink-only').forEach(function (el) {
            el.style.display = isSend ? '' : 'none';
        });
        var lblSend = document.querySelector('.js-label-send');
        var lblUpload = document.querySelector('.js-label-upload');
        if (lblSend) lblSend.style.display = isSend ? '' : 'none';
        if (lblUpload) lblUpload.style.display = isSend ? 'none' : '';
    }

    function init() {
        document.querySelectorAll('.js-check').forEach(function (box) {
            box.addEventListener('change', refreshChecks);
        });
        document.querySelectorAll('.js-mode').forEach(function (radio) {
            radio.addEventListener('change', refreshMode);
        });
        var toggleBtn = document.getElementById('toggle-all-checks');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                var boxes = document.querySelectorAll('.js-check');
                var allChecked = Array.from(boxes).every(function (b) { return b.checked; });
                boxes.forEach(function (b) { b.checked = !allChecked; });
                refreshChecks();
            });
        }
        refreshChecks();
        refreshMode();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>

</x-layouts.app>
