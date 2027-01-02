<x-layouts.app title="Dashboard">

{{-- Pending Client Bill Approval Pop-Up Modal --}}
@if(isset($pendingApprovalInvoices) && $pendingApprovalInvoices->isNotEmpty())
<div id="pending-bill-modal"
     style="position:fixed; inset:0; z-index:9999; background:rgba(15,23,42,0.55); display:flex; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#ffffff; border-radius:16px; max-width:560px; width:100%; overflow:hidden; box-shadow:0 25px 50px -12px rgba(0,0,0,0.35); border:1px solid #cbd5e1;">
        <div style="background:linear-gradient(135deg, #0b1f44 0%, #0f6b63 100%); color:#ffffff; padding:18px 22px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
            <div>
                <div style="font-size:11px; font-weight:700; color:#fcd34d; text-transform:uppercase; letter-spacing:0.05em;">Action Required · Bill Approval Pending</div>
                <h2 style="font-size:17px; font-weight:800; margin:4px 0 0; color:#ffffff;">New Client Case Bill Ready for Review</h2>
            </div>
            <button type="button" onclick="document.getElementById('pending-bill-modal').style.display='none'"
                    style="background:rgba(255,255,255,0.15); color:#ffffff; border:none; border-radius:8px; width:30px; height:30px; font-weight:700; cursor:pointer;">✕</button>
        </div>
        <div style="padding:18px 22px; max-height:360px; overflow-y:auto;">
            <p style="font-size:13px; color:#475569; margin:0 0 14px;">
                A client has created a new case and their monthly bill has been automatically updated. Please review and approve the bill below:
            </p>
            <div style="display:flex; flex-direction:column; gap:10px;">
                @foreach($pendingApprovalInvoices as $inv)
                <div style="border:1px solid #fcd34d; background:#fffbeb; border-radius:12px; padding:12px 14px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
                    <div>
                        <div style="font-weight:700; font-size:14px; color:#0f2044;">{{ $inv->clientOrganization->name ?? 'Client Company' }}</div>
                        <div style="font-size:12px; color:#64748b; margin-top:2px;">
                            Month: <strong>{{ $inv->billing_month->format('F Y') }}</strong> ·
                            Updated Bill: <strong style="color:#0f2044;">₹{{ number_format(((int) $inv->amount_paise) / 100, 2) }}</strong>
                        </div>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <form method="POST" action="{{ route('admin.billing.approve', $inv) }}">
                            @csrf
                            <button type="submit" style="background:#0d9488; color:#ffffff; border:none; border-radius:8px; padding:7px 12px; font-size:12px; font-weight:700; cursor:pointer;">
                                Approve Bill ✓
                            </button>
                        </form>
                        <a href="{{ route('admin.billing.index', ['month' => $inv->billing_month->format('Y-m')]) }}"
                           style="background:#ffffff; color:#0f2044; border:1px solid #cbd5e1; border-radius:8px; padding:7px 10px; font-size:12px; font-weight:600; text-decoration:none;">
                            Review →
                        </a>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 22px; display:flex; align-items:center; justify-content:space-between;">
            <a href="{{ route('admin.billing.index') }}" style="font-size:12px; font-weight:700; color:#0d9488; text-decoration:none;">Open Monthly Billing →</a>
            <button type="button" onclick="document.getElementById('pending-bill-modal').style.display='none'"
                    style="background:#e2e8f0; color:#334155; border:none; border-radius:8px; padding:7px 14px; font-size:12px; font-weight:600; cursor:pointer;">
                Dismiss for Now
            </button>
        </div>
    </div>
</div>
@endif

{{-- Pending Email Drafts Pop-Up Modal (when no bill approval popup is blocking) --}}
@if((!isset($pendingApprovalInvoices) || $pendingApprovalInvoices->isEmpty()) && isset($pendingEmailDrafts) && $pendingEmailDrafts->isNotEmpty())
<div id="pending-mail-modal"
     style="position:fixed; inset:0; z-index:9998; background:rgba(15,23,42,0.55); display:flex; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#ffffff; border-radius:16px; max-width:560px; width:100%; overflow:hidden; box-shadow:0 25px 50px -12px rgba(0,0,0,0.35); border:1px solid #cbd5e1;">
        <div style="background:linear-gradient(135deg, #0b1f44 0%, #0d9488 100%); color:#ffffff; padding:18px 22px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
            <div>
                <div style="font-size:11px; font-weight:700; color:#5eead4; text-transform:uppercase; letter-spacing:0.05em;">New Incoming Emails · Mail Inbox</div>
                <h2 style="font-size:17px; font-weight:800; margin:4px 0 0; color:#ffffff;">{{ $pendingEmailDrafts->count() }} New Email Request(s) Ready to Initiate</h2>
            </div>
            <button type="button" onclick="document.getElementById('pending-mail-modal').style.display='none'"
                    style="background:rgba(255,255,255,0.15); color:#ffffff; border:none; border-radius:8px; width:30px; height:30px; font-weight:700; cursor:pointer;">✕</button>
        </div>
        <div style="padding:18px 22px; max-height:340px; overflow-y:auto;">
            <div style="display:flex; flex-direction:column; gap:10px;">
                @foreach($pendingEmailDrafts as $em)
                @php $ep = $em->parsed_data ?? []; @endphp
                <div style="border:1px solid #99f6e4; background:#f0fdfa; border-radius:12px; padding:12px 14px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
                    <div style="min-width:0; flex:1;">
                        <div style="font-weight:700; font-size:13px; color:#0f2044;">{{ \Illuminate\Support\Str::limit($em->subject ?: '(No Subject)', 60) }}</div>
                        <div style="font-size:11px; color:#475569; margin-top:2px;">
                            From: <strong>{{ $em->from_name ?: $em->from_email }}</strong>
                            @if(!empty($ep['candidate_name'])) · Candidate: <strong>{{ $ep['candidate_name'] }}</strong> @endif
                            @if(!empty($em->attachments)) · <strong>{{ count($em->attachments) }} PDF/file(s)</strong> @endif
                        </div>
                    </div>
                    <a href="{{ route('admin.mail-inbox.show', $em) }}"
                       style="background:#0d9488; color:#ffffff; border-radius:8px; padding:7px 12px; font-size:12px; font-weight:700; text-decoration:none; white-space:nowrap;">
                        Review →
                    </a>
                </div>
                @endforeach
            </div>
        </div>
        <div style="background:#f8fafc; border-top:1px solid #e2e8f0; padding:12px 22px; display:flex; align-items:center; justify-content:space-between;">
            <a href="{{ route('admin.mail-inbox.index') }}" style="font-size:12px; font-weight:700; color:#0d9488; text-decoration:none;">Open Full Mail Inbox →</a>
            <button type="button" onclick="document.getElementById('pending-mail-modal').style.display='none'"
                    style="background:#e2e8f0; color:#334155; border:none; border-radius:8px; padding:7px 14px; font-size:12px; font-weight:600; cursor:pointer;">
                Dismiss
            </button>
        </div>
    </div>
</div>
@endif

{{-- Stats row — clickable status filters --}}
@php
$statCards = [
    ['label' => 'Pending',       'key' => 'Pending',                         'value' => $stats['pending'],       'dot' => 'bg-amber-500',   'bg' => 'bg-amber-50 text-amber-700'],
    ['label' => 'In Progress',   'key' => 'In Progress',                     'value' => $stats['in_progress'] ?? 0, 'dot' => 'bg-blue-500 animate-pulse', 'bg' => 'bg-blue-50 text-blue-700'],
    ['label' => 'Insufficiency', 'key' => 'Insufficiency',                   'value' => $stats['insufficiency'], 'dot' => 'bg-purple-500',  'bg' => 'bg-purple-50 text-purple-700'],
    ['label' => 'Amber',         'key' => 'Amber',                           'value' => $stats['amber'],         'dot' => 'bg-orange-500',  'bg' => 'bg-orange-50 text-orange-700'],
    ['label' => 'Discrepancy',   'key' => 'Completed - Discrepancy Found',   'value' => $stats['discrepancy'],   'dot' => 'bg-red-500',     'bg' => 'bg-red-50 text-red-700'],
    ['label' => 'Green (Clear)', 'key' => 'Completed - Green (Clear)',       'value' => $stats['green'],         'dot' => 'bg-emerald-500', 'bg' => 'bg-emerald-50 text-emerald-700'],
    ['label' => 'On Hold',       'key' => 'On Hold',                         'value' => $stats['on_hold'],       'dot' => 'bg-slate-400',   'bg' => 'bg-slate-100 text-slate-700'],
];
@endphp

<section class="dashboard-hero">
    <div>
        <h1>Verification overview</h1>
        <p>{{ number_format($totalAll) }} {{ Str::plural('case', $totalAll) }} · {{ number_format($companyProgress->total()) }} {{ Str::plural('company', $companyProgress->total()) }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2.5">
        <a href="{{ route('admin.reports.mis') }}" class="btn-outline">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            MIS Report
        </a>
        <a href="{{ route('admin.cases.create') }}" class="btn-primary">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Create Case
        </a>
    </div>
</section>

<div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-3 mb-6">
    @foreach($statCards as $card)
    @php $isActive = request('status') === $card['key']; @endphp
    <a href="{{ route('admin.dashboard', array_merge(request()->except('status', 'page'), $isActive ? [] : ['status' => $card['key']])) }}#case-list"
       class="card p-3.5 transition-all duration-200 hover:-translate-y-0.5 group {{ $isActive ? 'ring-2 ring-[#0d9488] bg-teal-50/40' : '' }}">
        <div class="flex items-center gap-2 mb-2">
            <span class="w-2 h-2 shrink-0 rounded-full {{ $card['dot'] }}"></span>
            <span class="text-xs text-slate-600 font-semibold group-hover:text-[#0f2044] transition-colors">{{ $card['label'] }}</span>
        </div>
        <div class="text-2xl font-bold text-[#0f2044] tracking-tight">{{ $card['value'] }}</div>
    </a>
    @endforeach
</div>

<section class="card mb-6">
    <div class="card-header">
        <h2 class="font-semibold text-[#0f2044]">Company progress</h2>
        <a href="{{ route('admin.billing.index') }}" class="btn-outline btn-sm">Monthly billing</a>
    </div>
    <div class="table-wrap border-0 rounded-t-none company-progress-table">
        <table class="data-table">
            <thead><tr><th>Company</th><th>Total cases</th><th>Cases completed</th><th>Checks</th><th><span class="sr-only">Action</span></th></tr></thead>
            <tbody>
                @forelse($companyProgress as $company)
                    <tr>
                        <td class="font-semibold text-[#0f2044]">{{ $company->name }}</td>
                        <td><span class="sm:hidden">Total cases </span>{{ $company->cases_count }}</td>
                        <td><span class="sm:hidden">Completed cases </span>{{ $company->completed_cases_count }}</td>
                        <td><x-dashboard-check-progress :total="$company->case_checks_count" :completed="$company->completed_checks_count" /></td>
                        <td class="text-right"><a href="{{ route('admin.cases.index', ['org' => $company->id]) }}" class="btn-outline btn-sm whitespace-nowrap">View cases <span class="sr-only">for {{ $company->name }}</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-slate-500">No companies yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($companyProgress->hasPages())
        <div class="p-4">{{ $companyProgress->links() }}</div>
    @endif
</section>

{{-- Cases with search + filters --}}
<div class="card scroll-mt-16" id="case-list">
    <div class="card-header flex-col sm:flex-row items-stretch sm:items-center gap-3">
        <h2 class="font-semibold text-[#0f2044] shrink-0">Cases</h2>

        <form method="GET" action="{{ route('admin.dashboard') }}#case-list" class="flex flex-col sm:flex-row gap-2 flex-1 sm:justify-end">
            <div class="relative flex-1 sm:max-w-xs">
                <svg class="w-4 h-4 text-[#94a3b8] absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search candidate / client / email / phone"
                       class="form-input pl-9">
            </div>
            <select name="org" class="form-select sm:w-48" onchange="this.form.submit()">
                <option value="">All Organizations</option>
                @foreach($organizations as $org)
                <option value="{{ $org->id }}" @selected(request('org') == $org->id)>{{ $org->name }}</option>
                @endforeach
            </select>
            @if(request('status'))
            <input type="hidden" name="status" value="{{ request('status') }}">
            @endif
            <button type="submit" class="btn-primary">Search</button>
            @if(request()->hasAny(['search', 'org', 'status']))
            <a href="{{ route('admin.dashboard') }}" class="btn-outline">Clear</a>
            @endif
        </form>
    </div>

    @if(request('status'))
    <div class="px-6 pt-3">
        <span class="badge bg-[#0d9488]/10 text-[#0d9488]">Filtered by status: {{ request('status') }}</span>
    </div>
    @endif

    <div class="table-wrap rounded-t-none border-t-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Case No.</th>
                    <th>Candidate</th>
                    <th>Organization</th>
                    <th>Status</th>
                    <th>Checks</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($cases as $case)
                <tr>
                    <td><span class="font-mono text-xs font-semibold text-[#0f2044]">{{ $case->case_number }}</span></td>
                    <td>
                        <div class="font-medium text-[#1e293b]">{{ $case->candidate_name }}</div>
                        <div class="text-xs text-[#64748b]">{{ $case->candidate_email }}</div>
                    </td>
                    <td class="text-[#64748b] text-sm">{{ $case->clientOrganization->name ?? '—' }}</td>
                    <td><x-status-badge :status="$case->status" /></td>
                    <td><x-dashboard-check-progress :total="$case->checks_count" :completed="$case->completed_checks_count" /></td>
                    <td class="text-[#64748b] text-sm whitespace-nowrap">{{ $case->created_at->format('d M Y') }}</td>
                    <td class="text-right">
                        <div class="flex items-center justify-end gap-2">
                            @if($case->status === 'Pending')
                            <form method="POST" action="{{ route('admin.cases.resend-link', $case) }}">
                                @csrf
                                <button type="submit" class="btn-outline btn-sm">Resend Link</button>
                            </form>
                            @endif
                            <a href="{{ route('admin.cases.show', $case) }}" class="btn-primary btn-sm">View / Manage</a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center py-12 text-[#64748b]">
                        <svg class="w-12 h-12 mx-auto text-[#cbd5e1] mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        {{ request()->hasAny(['search', 'org', 'status']) ? 'No cases match your filters' : 'No cases yet' }}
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

</x-layouts.app>
