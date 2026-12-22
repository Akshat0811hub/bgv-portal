<x-layouts.app title="Overview">
    <section class="dashboard-hero">
        <div>
            <p class="dashboard-company">{{ auth()->user()->clientOrganization?->name ?? 'Orbit Verify' }}</p>
            <h1>Verification overview</h1>
            @if($stats['insufficient'])
                <p><a class="underline underline-offset-4" href="{{ route('client.cases.index', ['status' => 'Insufficiency']) }}">
                    {{ $stats['insufficient'] }} {{ Str::plural('case', $stats['insufficient']) }} awaiting more information →
                </a></p>
            @elseif($stats['candidates'])
                <p>{{ $stats['completedCases'] }} completed · {{ $stats['pendingCases'] }} pending across {{ $stats['candidates'] }} {{ Str::plural('candidate', $stats['candidates']) }} ({{ $stats['completedChecks'] }}/{{ $stats['completedChecks'] + $stats['remainingChecks'] }} checks done)</p>
            @else
                <p>Start by adding a candidate and choosing their checks.</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if(auth()->user()->client_organization_id)
                <a href="{{ route('client.billing.index') }}" class="btn-outline">Monthly Billing</a>
            @endif
            @if(auth()->user()->managesCompany())
                <a href="{{ route('client.hrms.settings') }}" class="btn-outline">Import candidates</a>
            @endif
            <a href="{{ route('client.cases.create') }}" class="btn-primary">
                <svg class="w-4 h-4" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>
                Start new check
            </a>
        </div>
    </section>

    <div class="dashboard-metrics">
        @foreach([
            ['Total Candidates', $stats['candidates'], 'slate', 'M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a6 5 0 0 1 6-5h2a6 5 0 0 1 6 5v2Z'],
            ['Cases Completed', $stats['completedCases'], 'blue', 'M3 6a2 2 0 0 1 2-2h5l2 3h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM9 13l2 2 4-4'],
            ['Checks Completed', $stats['completedChecks'], 'teal', 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM8 12l3 3 5-6'],
            ['Checks Pending', $stats['remainingChecks'], 'amber', 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l3 2'],
        ] as [$label, $value, $tone, $icon])
            <div class="card dashboard-metric" data-tone="{{ $tone }}">
                <span class="flex items-center gap-2 justify-between">{{ $label }}
                    <svg class="metric-icon" viewBox="0 0 24 24" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.8" fill="none" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                </span>
                <strong>{{ number_format($value) }}</strong>
            </div>
        @endforeach
    </div>

    @if(isset($billing))
        @php $rupees = fn ($paise) => '₹'.number_format(((int) $paise) / 100, 2); @endphp
        <section class="card mb-6">
            <div class="card-header">
                <div>
                    <h2 class="font-semibold text-[#0f2044]">Billing &amp; Payment Summary</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Total billed, amount paid, and remaining balance due</p>
                </div>
                <a href="{{ route('client.billing.index') }}" class="btn-outline btn-sm">View Monthly Billing →</a>
            </div>
            <div class="p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <div class="text-xs font-medium text-slate-500 uppercase tracking-wide">Total Billed (Payable)</div>
                    <div class="text-xl font-bold text-[#0f2044] mt-1">{{ $rupees($billing['billed']) }}</div>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
                    <div class="text-xs font-medium text-emerald-700 uppercase tracking-wide">Amount Paid</div>
                    <div class="text-xl font-bold text-emerald-800 mt-1">{{ $rupees($billing['paid']) }}</div>
                </div>
                <div class="rounded-xl border {{ $billing['pending'] > 0 ? 'border-amber-200 bg-amber-50/70' : 'border-slate-200 bg-slate-50/70' }} p-4">
                    <div class="text-xs font-medium {{ $billing['pending'] > 0 ? 'text-amber-800' : 'text-slate-500' }} uppercase tracking-wide">Balance Pending</div>
                    <div class="text-xl font-bold {{ $billing['pending'] > 0 ? 'text-amber-900' : 'text-[#0f2044]' }} mt-1">{{ $rupees($billing['pending']) }}</div>
                </div>
            </div>
        </section>
    @endif

    <section class="card">
        <div class="card-header">
            <h2 class="font-semibold text-[#0f2044]">Recent candidates</h2>
            <a href="{{ route('client.cases.index') }}" class="btn-outline btn-sm">All candidates</a>
        </div>
        <div class="table-wrap border-0 rounded-t-none recent-candidate-table">
            <table class="data-table">
                <thead><tr><th>Candidate</th><th>Verification progress</th><th>Status</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse($cases as $case)
                        <tr>
                            <td>
                                <div class="font-semibold text-[#0f2044]">{{ $case->candidate_name }}</div>
                                <div class="text-xs text-slate-500">{{ $case->case_number }} @if($case->candidate_designation) · {{ $case->candidate_designation }} @endif</div>
                            </td>
                            <td><x-dashboard-check-progress :total="$case->checks_count" :completed="$case->completed_checks_count" /></td>
                            <td><x-status-badge :status="$case->status" /></td>
                            <td class="text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <a href="{{ route('client.cases.report', $case) }}" class="btn-teal btn-sm whitespace-nowrap" title="Download Complete PDF Report">PDF</a>
                                    <a href="{{ route('client.cases.show', $case) }}" class="btn-outline btn-sm whitespace-nowrap">View details <span class="sr-only">for {{ $case->candidate_name }}</span></a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-10 text-center text-slate-500">No candidates yet. Start a check to add your first candidate.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>
