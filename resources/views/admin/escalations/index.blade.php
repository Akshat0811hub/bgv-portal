<x-layouts.app title="Client Escalations">

<div class="page-header">
    <div>
        <h1 class="page-title">Client Escalation Requests</h1>
        <p class="page-subtitle">All escalations raised by clients across Level 1 (SPOC), Level 2 (VP Ops), and Level 3 (MD)</p>
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
    <div class="card p-4 border-l-4 border-red-500">
        <div class="text-xs font-semibold text-slate-500 uppercase">Open Escalations</div>
        <div class="text-2xl font-bold text-red-600 mt-1">{{ $openCount }}</div>
    </div>
    <div class="card p-4 border-l-4 border-blue-500">
        <div class="text-xs font-semibold text-slate-500 uppercase">In Progress</div>
        <div class="text-2xl font-bold text-blue-700 mt-1">{{ $inProgressCount }}</div>
    </div>
    <div class="card p-4 border-l-4 border-emerald-500">
        <div class="text-xs font-semibold text-slate-500 uppercase">Resolved</div>
        <div class="text-2xl font-bold text-emerald-700 mt-1">{{ $resolvedCount }}</div>
    </div>
</div>

<div class="card mb-5">
    <div class="card-body py-3.5">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <select name="status" class="form-select sm:w-44">
                <option value="">All Statuses</option>
                @foreach(['Open', 'In Progress', 'Resolved'] as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                @endforeach
            </select>
            <select name="level" class="form-select sm:w-52">
                <option value="">All Escalation Levels</option>
                <option value="1" @selected(request('level') === '1')>Level 1 — SPOC (Diksha Suri)</option>
                <option value="2" @selected(request('level') === '2')>Level 2 — VP Ops (Vishal Mittal)</option>
                <option value="3" @selected(request('level') === '3')>Level 3 — MD (Jinendra Jain)</option>
            </select>
            <button type="submit" class="btn-primary btn-sm">Filter</button>
            @if(request()->hasAny(['status', 'level']))
                <a href="{{ route('admin.escalations.index') }}" class="btn-outline btn-sm">Clear</a>
            @endif
        </form>
    </div>
</div>

<div class="card">
    <div class="table-wrap border-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Raised On</th>
                    <th>Client &amp; User</th>
                    <th>Escalated To</th>
                    <th>Candidate / Case</th>
                    <th>Subject &amp; Details</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($escalations as $esc)
                    @php
                        $lvlBadge = match($esc->level) {
                            3 => 'bg-red-100 text-red-800 border-red-200',
                            2 => 'bg-amber-100 text-amber-800 border-amber-200',
                            default => 'bg-teal-50 text-teal-800 border-teal-200',
                        };
                    @endphp
                    <tr>
                        <td class="text-xs text-slate-600 whitespace-nowrap">{{ $esc->created_at->format('d M Y, h:i A') }}</td>
                        <td>
                            <div class="font-semibold text-[#0f2044] text-sm">{{ $esc->clientOrganization->name ?? '—' }}</div>
                            <div class="text-xs text-slate-500">{{ $esc->user->name ?? 'Client' }} · {{ $esc->user->email ?? '' }}</div>
                        </td>
                        <td>
                            <span class="inline-block px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $lvlBadge }}">LEVEL {{ $esc->level }}</span>
                            <div class="font-semibold text-xs text-slate-800 mt-0.5">{{ $esc->contact_name }}</div>
                        </td>
                        <td class="text-xs">
                            @if($esc->bgvCase)
                                <a href="{{ route('admin.cases.show', $esc->bgvCase) }}" class="font-mono font-bold text-[#0d9488] hover:underline">{{ $esc->bgvCase->case_number }}</a>
                                <div class="text-slate-700 font-medium">{{ $esc->bgvCase->candidate_name }}</div>
                            @else
                                <span class="text-slate-400">General Query</span>
                            @endif
                        </td>
                        <td class="text-xs max-w-xs">
                            <div class="font-semibold text-slate-900">{{ $esc->subject }}</div>
                            @if($esc->message)
                                <div class="text-slate-600 mt-0.5 whitespace-pre-wrap">{{ $esc->message }}</div>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.escalations.status', $esc) }}">
                                @csrf @method('PATCH')
                                <select name="status" onchange="this.form.submit()" class="form-select !py-1 !text-xs w-32">
                                    @foreach(['Open', 'In Progress', 'Resolved'] as $st)
                                        <option value="{{ $st }}" @selected($esc->status === $st)>{{ $st }}</option>
                                    @endforeach
                                </select>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-12 text-slate-500">No escalation requests found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($escalations->hasPages())
        <div class="px-6 py-4 border-t border-slate-200">{{ $escalations->links() }}</div>
    @endif
</div>

</x-layouts.app>
