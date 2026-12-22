<x-layouts.app title="SPOC & Escalation Matrix">
<div class="space-y-6">

    {{-- Top Banner --}}
    <section class="rounded-2xl bg-gradient-to-r from-[#0b1f44] to-[#0f6b63] text-white p-6 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div>
            <span class="px-3 py-1 rounded-full bg-teal-400/20 text-teal-200 border border-teal-400/30 text-xs font-bold uppercase">Single Point of Contact (SPOC)</span>
            <h1 class="text-2xl font-extrabold mt-2">Dedicated Support &amp; 3-Tier Escalation Matrix</h1>
            <p class="text-sm text-slate-200 mt-1">Click any escalation level below to raise a direct request — all Orbit Verify admins are notified immediately.</p>
        </div>
        <div class="bg-white/10 border border-white/15 rounded-2xl p-4 text-xs space-y-1">
            <div class="font-bold text-teal-300 uppercase">Operations Helpdesk</div>
            <div class="text-sm font-bold">reports@orbitverify.com · hello@orbitverify.com</div>
            <div>Helpline: +91-92117-11371 · Mon–Sat (9:30 AM – 6:30 PM IST)</div>
        </div>
    </section>

    {{-- 3-Tier Escalation Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        @foreach($levels as $num => $lvl)
            @php
                $borderClass = match($num) {
                    1 => 'border-t-4 border-teal-600',
                    2 => 'border-t-4 border-amber-500',
                    default => 'border-t-4 border-[#0b1f44]',
                };
                $pillClass = match($num) {
                    1 => 'bg-teal-50 text-teal-800 border-teal-200',
                    2 => 'bg-amber-50 text-amber-800 border-amber-200',
                    default => 'bg-slate-200 text-[#0b1f44] border-slate-300',
                };
                $btnClass = match($num) {
                    1 => 'btn-teal',
                    2 => 'bg-amber-500 hover:bg-amber-600 text-white font-semibold text-xs px-4 py-2 rounded-lg transition',
                    default => 'btn-primary',
                };
            @endphp
            <div class="card p-5 {{ $borderClass }} flex flex-col justify-between space-y-4">
                <div class="space-y-3">
                    <div class="flex justify-between items-start gap-2">
                        <span class="px-2.5 py-1 rounded-full border text-[11px] font-bold {{ $pillClass }}">{{ $lvl['badge'] }}</span>
                        <span class="text-xs font-bold text-slate-600 whitespace-nowrap">{{ $lvl['sla'] }}</span>
                    </div>
                    <div>
                        <h2 class="text-lg font-extrabold text-[#0b1f44]">{{ $lvl['name'] }}</h2>
                        <div class="text-xs font-semibold text-slate-500">{{ $lvl['designation'] }}</div>
                    </div>
                    <div class="space-y-1 text-xs text-slate-700 bg-slate-50 p-3 rounded-xl border border-slate-200">
                        <div><strong>Mobile:</strong> <span class="font-mono font-bold text-slate-900">{{ $lvl['phone'] }}</span></div>
                        <div><strong>Email:</strong> <span class="text-teal-700 font-semibold">{{ $lvl['email'] }}</span></div>
                    </div>
                    <p class="text-xs text-slate-600 leading-relaxed"><strong>Handles:</strong> {{ $lvl['handles'] }}</p>
                </div>
                <button type="button"
                        onclick="selectEscalationLevel({{ $num }})"
                        class="{{ $btnClass }} w-full justify-center">
                    Raise Level {{ $num }} Escalation →
                </button>
            </div>
        @endforeach
    </div>

    {{-- Raise Escalation Request Form --}}
    <section id="escalation-form-section" class="card">
        <div class="card-header">
            <div>
                <h2 class="font-semibold text-[#0f2044]">Raise an Escalation Request</h2>
                <p class="text-xs text-slate-500 mt-0.5">Your request will be immediately visible to all Orbit Verify admins with full candidate context.</p>
            </div>
        </div>
        <div class="card-body">
            @if($errors->any())
                <div class="alert-error mb-4">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('client.support.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Escalation Level &amp; Contact <span class="text-red-500">*</span></label>
                        <select id="escalation-level-select" name="level" class="form-select" required>
                            @foreach($levels as $num => $lvl)
                                <option value="{{ $num }}" @selected((int) old('level', $preselectLevel) === $num)>
                                    Level {{ $num }} — {{ $lvl['name'] }} ({{ $lvl['designation'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Related Candidate / Case <span class="text-slate-400 font-normal">(Optional)</span></label>
                        <select name="case_id" class="form-select">
                            <option value="">General Account / Billing Query</option>
                            @foreach($cases as $c)
                                <option value="{{ $c->id }}" @selected((string) old('case_id', $preselectCaseId) === (string) $c->id)>
                                    {{ $c->case_number }} — {{ $c->candidate_name }} ({{ $c->status }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="form-label">Subject / Issue Summary <span class="text-red-500">*</span></label>
                    <input type="text" name="subject" value="{{ old('subject') }}" required maxlength="200"
                           placeholder="e.g. Urgent TAT follow-up needed for Employment Check" class="form-input">
                </div>
                <div>
                    <label class="form-label">Details / Remarks</label>
                    <textarea name="message" rows="3" maxlength="2000"
                              placeholder="Share any specific concern, joining date urgency, or query..." class="form-input">{{ old('message') }}</textarea>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Send Escalation Request →</button>
                </div>
            </form>
        </div>
    </section>

    {{-- Client's Escalation History --}}
    @if($escalations->isNotEmpty())
    <section class="card">
        <div class="card-header">
            <h2 class="font-semibold text-[#0f2044]">Your Recent Escalation Requests</h2>
        </div>
        <div class="table-wrap border-0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Level &amp; Contact</th>
                        <th>Candidate / Case</th>
                        <th>Subject</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($escalations as $esc)
                        <tr>
                            <td class="text-xs text-slate-600 whitespace-nowrap">{{ $esc->created_at->format('d M Y, h:i A') }}</td>
                            <td>
                                <div class="font-semibold text-xs text-[#0f2044]">Level {{ $esc->level }} — {{ $esc->contact_name }}</div>
                            </td>
                            <td class="text-xs">
                                @if($esc->bgvCase)
                                    <a href="{{ route('client.cases.show', $esc->bgvCase) }}" class="font-mono font-bold text-[#0d9488] hover:underline">{{ $esc->bgvCase->case_number }}</a>
                                    <div class="text-slate-600">{{ $esc->bgvCase->candidate_name }}</div>
                                @else
                                    <span class="text-slate-400">General</span>
                                @endif
                            </td>
                            <td class="text-xs">
                                <div class="font-semibold text-slate-800">{{ $esc->subject }}</div>
                                @if($esc->message)<div class="text-slate-500 mt-0.5">{{ Str::limit($esc->message, 120) }}</div>@endif
                            </td>
                            <td>
                                @if($esc->status === 'Resolved')
                                    <span class="badge bg-emerald-100 text-emerald-800">Resolved</span>
                                @elseif($esc->status === 'In Progress')
                                    <span class="badge bg-blue-100 text-blue-800">In Progress</span>
                                @else
                                    <span class="badge bg-red-100 text-red-700">Open</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif

    {{-- Backup Senior Ops Leads & Corporate Offices --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="card p-5 space-y-3">
            <h3 class="font-semibold text-[#0f2044]">Backup Senior Operations Leads</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="font-bold text-slate-900 text-sm">Mr. Vikas Arora</div>
                    <div class="text-slate-500">Sr. Team Lead</div>
                    <div class="font-mono font-bold text-slate-800 mt-1">+91-97738-95027</div>
                    <div class="text-teal-700">vikas.a@orbitverify.com</div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="font-bold text-slate-900 text-sm">Mr. Arnav Gupta</div>
                    <div class="text-slate-500">Sr. Team Lead</div>
                    <div class="font-mono font-bold text-slate-800 mt-1">+91-92661-28963</div>
                    <div class="text-teal-700">arnav.gt@orbitverify.com</div>
                </div>
            </div>
        </div>
        <div class="card p-5 space-y-3 text-xs">
            <h3 class="font-semibold text-[#0f2044] text-sm">Orbit Verify Corporate Offices</h3>
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                <div class="font-bold text-slate-900">Corporate Operations Office</div>
                <div class="text-slate-600 mt-0.5">28/6A, Double Story, 1st Floor, Ashok Nagar, Tilak Nagar, New Delhi – 110018</div>
            </div>
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                <div class="font-bold text-slate-900">Registered Office (Orbitouch Outsourcing Pvt. Ltd.)</div>
                <div class="text-slate-600 mt-0.5">RZ-37B/271, Upper Floor, Hans Park, West Sagarpur, New Delhi – 110046</div>
            </div>
        </div>
    </div>

</div>

<script>
function selectEscalationLevel(level) {
    var sel = document.getElementById('escalation-level-select');
    if (sel) sel.value = String(level);
    var sec = document.getElementById('escalation-form-section');
    if (sec) sec.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>
</x-layouts.app>
