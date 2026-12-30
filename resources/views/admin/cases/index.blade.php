<x-layouts.app title="All Cases">

<div class="page-header">
    <div>
        <h1 class="page-title">All Cases</h1>
        <p class="page-subtitle">Manage and process background verification cases</p>
    </div>
    <a href="{{ route('admin.cases.create') }}" class="btn-primary">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        New Case
    </a>
</div>

{{-- Filters --}}
<div class="card mb-5">
    <div class="card-body py-4">
        <form method="GET" class="flex flex-col sm:flex-row flex-wrap gap-3">
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Search by candidate name, case number, email, phone…"
                   class="form-input flex-1 min-w-48">
            @if(isset($organizations))
            <select name="org" class="form-select sm:w-44">
                <option value="">All Organizations</option>
                @foreach($organizations as $org)
                <option value="{{ $org->id }}" @selected(request('org') == $org->id)>{{ $org->name }}</option>
                @endforeach
            </select>
            @endif
            <select name="status" class="form-select sm:w-44">
                <option value="">All Statuses</option>
                @foreach(['Pending', 'In Progress', 'Insufficiency', 'Amber', 'On Hold', 'Completed - Green (Clear)', 'Completed - Discrepancy Found'] as $s)
                <option value="{{ $s }}" @selected(request('status') === $s)>{{ $s }}</option>
                @endforeach
            </select>
            <select name="priority" class="form-select sm:w-36">
                <option value="">All Priority</option>
                <option value="Urgent" @selected(request('priority') === 'Urgent')>Urgent Only</option>
                <option value="Normal" @selected(request('priority') === 'Normal')>Normal</option>
            </select>
            <select name="tat" class="form-select sm:w-36">
                <option value="">All TAT</option>
                <option value="overdue" @selected(request('tat') === 'overdue')>Overdue Only</option>
            </select>
            <button type="submit" class="btn-primary">Filter</button>
            @if(request()->hasAny(['search', 'status', 'org', 'priority', 'tat']))
            <a href="{{ route('admin.cases.index') }}" class="btn-outline">Clear</a>
            @endif
        </form>
    </div>
</div>

@if(isset($importBatches) && $importBatches->isNotEmpty())
<details class="card mb-5">
    <summary class="card-header cursor-pointer flex flex-wrap items-center justify-between gap-2">
        <div>
            <span class="font-semibold text-[#0f2044]">Excel Import History ({{ $importBatches->count() }})</span>
            <span class="text-xs text-[#64748b] block mt-0.5">View uploaded Excel / CSV sheets and delete an entire batch of cases in 1 click</span>
        </div>
        <span class="btn-outline btn-sm">View History ▼</span>
    </summary>
    <div class="table-wrap border-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th>File Name</th>
                    <th>Organization</th>
                    <th>Cases</th>
                    <th>Checks</th>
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
                    <td class="text-xs text-[#64748b]">
                        {{ collect($batch->detected_checks ?? [])->map(fn ($s) => ucwords(str_replace('_', ' ', $s)))->implode(', ') ?: '—' }}
                    </td>
                    <td class="text-xs text-[#64748b] whitespace-nowrap">{{ $batch->created_at->format('d M Y, h:i A') }}</td>
                    <td class="text-right">
                        <form method="POST" action="{{ route('admin.cases.batches.destroy', $batch) }}"
                              onsubmit="return confirm('Delete Excel import {{ addslashes($batch->file_name) }} and all {{ $batch->cases_count }} associated cases permanently?');">
                            @csrf @method('DELETE')
                            <button type="submit"
                                    style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;">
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

<form id="admin-bulk-zip-form" method="POST" action="{{ route('admin.cases.bulk-report') }}" class="mb-3 flex flex-wrap items-center justify-between gap-3">
    @csrf
    <span class="text-xs text-slate-500">Select cases below to download multiple PDF reports as a ZIP or bulk-delete selected cases.</span>
    <div class="flex items-center gap-2">
        <button type="submit" id="admin-bulk-zip-btn" class="btn-teal btn-sm" disabled>
            Download Selected PDFs (ZIP)
        </button>
        <button type="submit" id="admin-bulk-del-btn"
                formaction="{{ route('admin.cases.bulk-delete') }}"
                onclick="return confirm('Permanently delete all selected cases, their checks, and uploaded documents?');"
                style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;padding:7px 14px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;"
                disabled>
            Delete Selected Cases
        </button>
    </div>
</form>

<div class="card">
    <div class="table-wrap border-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:36px;"><input type="checkbox" id="admin-select-all-cases" class="rounded text-[#0d9488]" title="Select all"></th>
                    <th>Case No.</th>
                    <th>Candidate</th>
                    <th>Organization</th>
                    <th>Progress &amp; TAT</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cases as $case)
                <tr>
                    <td><input type="checkbox" name="case_ids[]" value="{{ $case->id }}" form="admin-bulk-zip-form" class="js-bulk-case rounded text-[#0d9488]"></td>
                    <td><a href="{{ route('admin.cases.show', $case) }}" class="font-mono text-xs font-bold text-[#0f2044] hover:text-[#0d9488] transition-colors">{{ $case->case_number }}</a></td>
                    <td>
                        <div class="font-semibold text-[#1e293b]">{{ $case->candidate_name }}</div>
                        <div class="text-xs text-[#64748b]">{{ $case->candidate_email }}</div>
                    </td>
                    <td class="text-sm text-[#475569] font-medium">
                        <div>{{ $case->clientOrganization->name ?? '—' }}</div>
                        @if(config('features.enterprise_enabled') && ($case->total_price_paise ?? 0) > 0)
                            <div class="text-[11px] mt-0.5 flex flex-wrap gap-1">
                                @if(($case->package_price_paise ?? 0) > 0)
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">Pack ₹{{ number_format($case->package_price_paise / 100, 0) }}</span>
                                @endif
                                @if(($case->additional_price_paise ?? 0) > 0)
                                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-semibold">+ Add-on ₹{{ number_format($case->additional_price_paise / 100, 0) }}</span>
                                @endif
                                <span class="text-slate-500">(Total ₹{{ number_format($case->total_price_paise / 100, 0) }} incl. 18% GST)</span>
                            </div>
                        @endif
                    </td>
                    <td>
                        <x-dashboard-check-progress :total="$case->checks_count" :completed="$case->completed_checks_count" />
                        <div class="mt-1"><x-case-tat-badge :case="$case" /></div>
                    </td>
                    <td><x-status-badge :status="$case->status" /></td>
                    <td class="text-sm text-[#64748b] whitespace-nowrap">{{ $case->created_at->format('d M Y') }}</td>
                    <td class="text-right">
                        <div class="flex items-center justify-end gap-1.5">
                            <a href="{{ route('admin.cases.report', $case) }}" class="btn-outline btn-sm" title="Download PDF Report">PDF</a>
                            <a href="{{ route('admin.cases.show', $case) }}" class="btn-primary btn-sm">Review</a>
                            <form method="POST" action="{{ route('admin.cases.destroy', $case) }}"
                                  onsubmit="return confirm('Are you sure you want to permanently delete case {{ $case->case_number }} ({{ addslashes($case->candidate_name) }})? All checks and uploaded documents will be removed.');">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 border border-red-200 transition-colors" title="Delete Candidate Case">
                                    Delete
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-16 text-[#64748b]">
                        <svg class="w-12 h-12 mx-auto text-[#cbd5e1] mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        No cases found
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($cases->hasPages())
    <div class="px-6 py-4 border-t border-[#e2e8f0]">{{ $cases->links() }}</div>
    @endif
</div>

<script>
(function () {
    var all = document.getElementById('admin-select-all-cases');
    var btn = document.getElementById('admin-bulk-zip-btn');
    var delBtn = document.getElementById('admin-bulk-del-btn');
    function sync() {
        var boxes = document.querySelectorAll('.js-bulk-case');
        var n = Array.from(boxes).filter(function (b) { return b.checked; }).length;
        if (btn) {
            btn.disabled = n === 0;
            btn.textContent = n > 0 ? 'Download ' + n + ' Selected PDF' + (n > 1 ? 's' : '') + ' (ZIP)' : 'Download Selected PDFs (ZIP)';
        }
        if (delBtn) {
            delBtn.disabled = n === 0;
            delBtn.style.opacity = n === 0 ? '0.5' : '1';
            delBtn.textContent = n > 0 ? 'Delete ' + n + ' Selected Case' + (n > 1 ? 's' : '') : 'Delete Selected Cases';
        }
    }
    sync();
    if (all) all.addEventListener('change', function () {
        document.querySelectorAll('.js-bulk-case').forEach(function (b) { b.checked = all.checked; });
        sync();
    });
    document.querySelectorAll('.js-bulk-case').forEach(function (b) { b.addEventListener('change', sync); });
})();
</script>

</x-layouts.app>
