<x-layouts.app title="New Case">
@php
    $enterpriseOn = (bool) config('features.enterprise_enabled');
    $hasPackage = $enterpriseOn && !empty($packageSlugs) && ($packagePricePaise ?? 0) > 0;
    $packageChecksList = $hasPackage ? $checks->filter(fn ($c) => in_array($c->slug, $packageSlugs, true)) : collect();
    $additionalChecksList = $hasPackage ? $checks->reject(fn ($c) => in_array($c->slug, $packageSlugs, true)) : $checks;
    $defaultSelected = old('checks', $hasPackage ? $packageSlugs : []);
@endphp

<div class="{{ $enterpriseOn ? 'max-w-6xl' : 'max-w-4xl' }}">
    <div class="page-header">
        <div class="flex items-center gap-3">
            <a href="{{ route('client.cases.index') }}" class="text-[#64748b] hover:text-[#0f2044] transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div>
                <h1 class="page-title">Start New Verification Check</h1>
                <p class="page-subtitle">Enter candidate details, choose your checks, optionally upload a PDF (up to 25 MB), and submit</p>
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
                <span class="text-xs text-[#64748b] block mt-0.5">Upload up to 200 candidates in 1 click — checks in Row 1 (Address, CRC, Aadhaar, PAN, Employment, etc.) are auto-detected!</span>
            </div>
            <span class="btn-outline btn-sm">Open Excel Upload ▼</span>
        </summary>
        <form method="POST" action="{{ route('client.cases.bulk') }}" enctype="multipart/form-data" class="card-body space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="form-label">Excel (.xlsx) or CSV File <span class="text-red-500">*</span></label>
                    <input type="file" name="bulk_csv" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="form-input !py-1.5">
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
            </div>
            <div>
                <label class="form-label">
                    Additional / Fallback Checks
                    <span class="text-xs text-[#64748b] font-normal">(Optional if your Excel Row 1 already has check columns; leave unchecked to use only sheet headers)</span>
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

    <form method="POST" action="{{ route('client.cases.store') }}" enctype="multipart/form-data" id="create-case-form">
        @csrf

        <div class="{{ $enterpriseOn ? 'grid grid-cols-1 lg:grid-cols-3 gap-6 items-start' : 'space-y-5' }}">
            <div class="{{ $enterpriseOn ? 'lg:col-span-2 space-y-5' : 'space-y-5' }}">

                {{-- Candidate info --}}
                <div class="card">
                    <div class="card-header"><h2 class="font-semibold text-[#0f2044]">1. Candidate Information</h2></div>
                    <div class="card-body">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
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
                        </div>
                    </div>
                </div>

                {{-- Direct PDF / Document Upload --}}
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="font-semibold text-[#0f2044]">Upload Candidate PDF / Documents <span class="text-xs text-slate-400 font-normal">(Optional)</span></h2>
                            <p class="text-xs text-slate-500 mt-0.5">Upload resume, ID pack, or combined PDF directly (up to 25 MB per file, PDF/JPG/PNG/DOCX)</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <input type="file" name="case_documents[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" class="form-input !py-2">
                        <p class="text-[11px] text-slate-500 mt-1.5">Supports multi-page PDFs &amp; scanned documents up to <strong>25 MB</strong> each.</p>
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

                {{-- Section 2A: Contracted Package Checks (if company has a package) --}}
                @if($hasPackage)
                <div class="card border-2 border-teal-500/40">
                    <div class="card-header bg-emerald-50/50">
                        <div>
                            <span class="inline-block px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold uppercase">Contracted Package</span>
                            <h2 class="font-semibold text-[#0f2044] mt-1">
                                2A. {{ $organization->package_name ?: 'Your Active Package' }} — ₹{{ number_format($packagePricePaise / 100, 2) }} + 18% GST
                            </h2>
                        </div>
                        <span class="badge bg-[#0d9488]/10 text-[#0d9488]" id="checks-count">0 selected</span>
                    </div>
                    <div class="card-body">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($packageChecksList as $check)
                            <label class="js-check-label relative flex items-start gap-3 p-3.5 rounded-xl border-2 cursor-pointer transition-all duration-150 border-[#e2e8f0] hover:border-[#0d9488]/40 hover:bg-[#f8fafc]" data-slug="{{ $check->slug }}">
                                <input type="checkbox" name="checks[]" value="{{ $check->slug }}"
                                       class="js-check mt-0.5 w-4 h-4 text-[#0d9488] border-[#d1d5db] rounded focus:ring-[#0d9488]"
                                       data-slug="{{ $check->slug }}"
                                       data-in-pack="1"
                                       data-price="0"
                                       @checked(in_array($check->slug, $defaultSelected))>
                                <div class="flex-1 min-w-0">
                                    <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 mb-1">Included in Pack</span>
                                    <div class="font-medium text-sm text-[#1e293b]">{{ $check->name }}</div>
                                </div>
                            </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Section 2B: Collapsible Additional / Optional Checks --}}
                <div class="card" x-data="{ openAddons: {{ count(array_diff($defaultSelected, $packageSlugs)) > 0 ? 'true' : 'false' }} }">
                    <div class="card-header">
                        <div>
                            <h2 class="font-semibold text-[#0f2044]">2B. Optional / Additional Checks</h2>
                            <p class="text-xs text-[#64748b] mt-0.5">Billed only if selected — at Standard Rate + 18% GST</p>
                        </div>
                        <button type="button" @click="openAddons = !openAddons" class="btn-outline btn-sm">
                            <span x-text="openAddons ? 'Hide Additional Checks ▲' : '+ Add Optional / Additional Checks ▼'"></span>
                        </button>
                    </div>
                    <div class="card-body" x-show="openAddons" style="display:none">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($additionalChecksList as $check)
                            @php $stdPaise = $checkPrices[$check->slug] ?? 20000; @endphp
                            <label class="js-check-label relative flex items-start gap-3 p-3.5 rounded-xl border-2 cursor-pointer transition-all duration-150 border-[#e2e8f0] hover:border-[#0d9488]/40 hover:bg-[#f8fafc]" data-slug="{{ $check->slug }}">
                                <input type="checkbox" name="checks[]" value="{{ $check->slug }}"
                                       class="js-check mt-0.5 w-4 h-4 text-[#0d9488] border-[#d1d5db] rounded focus:ring-[#0d9488]"
                                       data-slug="{{ $check->slug }}"
                                       data-in-pack="0"
                                       data-price="{{ $stdPaise }}"
                                       @checked(in_array($check->slug, $defaultSelected))>
                                <div class="flex-1 min-w-0">
                                    <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded bg-amber-100 text-amber-800 mb-1">Additional · ₹{{ number_format($stdPaise / 100, 0) }}</span>
                                    <div class="font-medium text-sm text-[#1e293b]">{{ $check->name }}</div>
                                </div>
                            </label>
                            @endforeach
                        </div>
                    </div>
                </div>
                @else
                {{-- Standard Check Selection (when no contracted package is set yet) --}}
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="font-semibold text-[#0f2044]">2. Select Verification Checks</h2>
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
                            @php $stdPaise = $checkPrices[$check->slug] ?? 20000; @endphp
                            <label class="js-check-label relative flex items-start gap-3 p-3.5 rounded-xl border-2 cursor-pointer transition-all duration-150 border-[#e2e8f0] hover:border-[#0d9488]/40 hover:bg-[#f8fafc]" data-slug="{{ $check->slug }}">
                                <input type="checkbox" name="checks[]" value="{{ $check->slug }}"
                                       class="js-check mt-0.5 w-4 h-4 text-[#0d9488] border-[#d1d5db] rounded focus:ring-[#0d9488]"
                                       data-slug="{{ $check->slug }}"
                                       data-in-pack="0"
                                       data-price="{{ $stdPaise }}"
                                       @checked(in_array($check->slug, $defaultSelected))>
                                <div class="flex-1 min-w-0">
                                    <div class="font-medium text-sm text-[#1e293b]">{{ $check->name }}</div>
                                    @if($enterpriseOn)
                                        <div class="text-[11px] text-teal-700 font-semibold mt-0.5">₹{{ number_format($stdPaise / 100, 0) }} + GST</div>
                                    @endif
                                </div>
                            </label>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endif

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
                @unless($enterpriseOn)
                <div class="flex items-center gap-2.5 pt-1">
                    <button type="submit" id="submit-btn" class="btn-primary !px-5 !py-2" disabled>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>Create Case</span>
                    </button>
                    <a href="{{ route('client.cases.index') }}" class="btn-outline !px-4 !py-2">Cancel</a>
                </div>
                @endunless
            </div>

            @if($enterpriseOn)
            {{-- Right Sticky Live Billing Summary --}}
            <div class="card p-5 space-y-4 lg:sticky lg:top-20">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="font-bold text-[#0f2044]">Case Billing Estimate</h3>
                    <span class="badge bg-teal-50 text-teal-800" id="summary-check-badge">0 Checks</span>
                </div>
                <div class="space-y-2 text-sm">
                    @if($hasPackage)
                    <div class="flex justify-between text-slate-600">
                        <span>Contracted Package</span>
                        <strong class="text-slate-900" id="summary-pack">₹0.00</strong>
                    </div>
                    @endif
                    <div class="flex justify-between text-slate-600">
                        <span>Additional / Standard Checks</span>
                        <strong class="text-slate-900" id="summary-addon">₹0.00</strong>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <span>GST (18% Extra)</span>
                        <strong class="text-slate-900" id="summary-gst">₹0.00</strong>
                    </div>
                    <div class="flex justify-between pt-3 border-t border-slate-200 text-base font-bold text-[#0f2044]">
                        <span>Estimated Total</span>
                        <span class="text-[#0d9488]" id="summary-total">₹0.00</span>
                    </div>
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-[11px] text-slate-600 space-y-1">
                    <div>✓ <strong>Monthly Billing:</strong> Consolidated monthly GST invoice (Net 15 Days).</div>
                    <div>✓ <strong>Additional Checks:</strong> Clearly tagged for admin &amp; billing transparency.</div>
                </div>
                <div class="space-y-2 pt-1">
                    <button type="submit" id="submit-btn" class="btn-primary w-full justify-center !py-2.5" disabled>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span>Create Case</span>
                    </button>
                    <a href="{{ route('client.cases.index') }}" class="btn-outline w-full justify-center !py-2">Cancel</a>
                </div>
            </div>
            @endif
        </div>
    </form>
</div>

<script>
(function () {
    var SELECTED = ['border-[#0d9488]', 'bg-teal-50'];
    var UNSELECTED = ['border-[#e2e8f0]', 'hover:border-[#0d9488]/40', 'hover:bg-[#f8fafc]'];
    var PACK_PRICE_PAISE = {{ (int) ($packagePricePaise ?? 0) }};

    function formatInr(paise) {
        return '₹' + (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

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
        var usedPack = false;
        var addonPaise = 0;

        boxes.forEach(function (box) {
            var slug = box.getAttribute('data-slug');
            var panel = document.querySelector('.js-panel[data-slug="' + slug + '"]');
            var label = box.closest('.js-check-label');
            if (panel) panel.style.display = box.checked ? '' : 'none';
            if (label) setSelected(label, box.checked, UNSELECTED);
            if (box.checked) {
                count++;
                if (box.getAttribute('data-in-pack') === '1') {
                    usedPack = true;
                } else {
                    addonPaise += parseInt(box.getAttribute('data-price') || '0', 10);
                }
            }
        });

        var packPaise = usedPack ? PACK_PRICE_PAISE : 0;
        var subtotal = packPaise + addonPaise;
        var gst = Math.round(subtotal * 0.18);
        var total = subtotal + gst;

        var countEl = document.getElementById('checks-count');
        if (countEl) countEl.textContent = count + ' selected';

        var badgeEl = document.getElementById('summary-check-badge');
        if (badgeEl) badgeEl.textContent = count + (count === 1 ? ' Check' : ' Checks');

        var packEl = document.getElementById('summary-pack');
        if (packEl) packEl.textContent = formatInr(packPaise);

        var addonEl = document.getElementById('summary-addon');
        if (addonEl) addonEl.textContent = formatInr(addonPaise);

        var gstEl = document.getElementById('summary-gst');
        if (gstEl) gstEl.textContent = formatInr(gst);

        var totalEl = document.getElementById('summary-total');
        if (totalEl) totalEl.textContent = formatInr(total);

        var toggleBtn = document.getElementById('toggle-all-checks');
        if (toggleBtn) toggleBtn.textContent = (count === boxes.length && boxes.length > 0) ? 'Clear All' : 'Select All';

        var section = document.getElementById('check-details-section');
        if (section) section.style.display = count > 0 ? '' : 'none';

        var submitBtn = document.getElementById('submit-btn');
        if (submitBtn) submitBtn.disabled = count === 0;
    }

    function refreshMode() {
        var checked = document.querySelector('.js-mode:checked');
        var mode = checked ? checked.value : 'send_link';
        document.querySelectorAll('.js-mode-label').forEach(function (label) {
            setSelected(label, label.getAttribute('data-mode') === mode, ['border-[#e2e8f0]']);
        });
        document.querySelectorAll('.js-sendlink-only').forEach(function (el) {
            el.style.display = mode === 'send_link' ? '' : 'none';
        });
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
