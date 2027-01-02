<x-layouts.app title="Review Email Draft">

<div class="page-header">
    <div class="flex items-center gap-3">
        <a href="{{ route('admin.mail-inbox.index') }}" class="p-2 rounded-lg border border-[#e2e8f0] bg-white text-[#64748b] hover:text-[#0f2044]">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        </a>
        <div>
            <h1 class="page-title">Review Email &amp; Initiate Case</h1>
            <p class="page-subtitle">From: {{ $draft->from_name ?: $draft->from_email }} ({{ $draft->from_email }}) · {{ optional($draft->received_at)->format('d M Y, h:i A') }}</p>
        </div>
    </div>
    <div class="flex items-center gap-2">
        @if($draft->status === 'pending')
            <form method="POST" action="{{ route('admin.mail-inbox.ignore', $draft) }}">
                @csrf
                <button type="submit" class="btn-outline btn-sm">Ignore / Mark Spam</button>
            </form>
        @elseif($draft->status === 'ignored')
            <form method="POST" action="{{ route('admin.mail-inbox.reopen', $draft) }}">
                @csrf
                <button type="submit" class="btn-outline btn-sm">Move Back to Pending</button>
            </form>
        @endif
    </div>
</div>

@if($errors->any())
<div class="alert-error mb-5">{{ $errors->first() }}</div>
@endif

@if(!empty($parsed['duplicate_case_number']))
<div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px 16px;border-radius:12px;font-size:13px;font-weight:600;margin-bottom:16px;">
    Warning: A candidate with matching details already exists in case <strong>{{ $parsed['duplicate_case_number'] }}</strong>. Please verify before creating a duplicate.
</div>
@endif

@if(!empty($parsed['has_excel_attachment']))
<div style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;padding:12px 16px;border-radius:12px;font-size:13px;font-weight:600;margin-bottom:16px;">
    Excel / CSV Sheet Detected in Attachments! You can download it on the left and upload it directly in <a href="{{ route('admin.cases.create') }}" style="text-decoration:underline;color:#0f2044;">New Case → Smart Bulk Excel Upload</a> to create all candidates at once.
</div>
@endif

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6 items-start">

    {{-- Left Column: Original Email & Attachments --}}
    <div class="space-y-5">
        <div class="card">
            <div class="card-header">
                <h2 class="font-semibold text-[#0f2044]">{{ $draft->subject ?: '(No Subject)' }}</h2>
                <p class="text-xs text-[#64748b] mt-0.5">
                    From: {{ $draft->from_name }} &lt;{{ $draft->from_email }}&gt;
                    @if($draft->mailAccount) · Received in: <strong>{{ $draft->mailAccount->label }}</strong> @endif
                </p>
            </div>
            <div class="card-body">
                <div style="white-space:pre-wrap;font-size:13px;line-height:1.6;color:#1e293b;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px;max-height:420px;overflow-y:auto;">{{ $draft->body_text ?: '(Empty email body)' }}</div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="font-semibold text-[#0f2044]">Email Attachments ({{ count($draft->attachments ?? []) }})</h3>
            </div>
            <div class="card-body space-y-2">
                @forelse((array) ($draft->attachments ?? []) as $idx => $att)
                    <div class="flex items-center justify-between gap-3 p-2.5 rounded-lg border border-slate-200 bg-slate-50">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-[#0f2044] truncate">{{ $att['name'] ?? 'Attachment' }}</div>
                            <div class="text-[11px] text-[#64748b]">{{ number_format(((int) ($att['size'] ?? 0)) / 1024, 1) }} KB · {{ $att['mime'] ?? '' }}</div>
                        </div>
                        <a href="{{ route('admin.mail-inbox.attachment', [$draft, $idx]) }}" class="btn-outline btn-sm shrink-0">Download</a>
                    </div>
                @empty
                    <p class="text-xs text-[#64748b]">No files were attached to this email.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Right Column: Pre-Filled Case Initiation Form --}}
    <div class="card">
        <div class="card-header">
            <h2 class="font-semibold text-[#0f2044]">Auto-Analyzed Case Draft</h2>
            <p class="text-xs text-[#64748b] mt-0.5">Verify or edit the details below and click "Approve &amp; Initiate Case"</p>
        </div>
        <form method="POST" action="{{ route('admin.mail-inbox.convert', $draft) }}" class="card-body space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Existing Organization</label>
                    <select name="client_organization_id" class="form-select">
                        <option value="">Select organization…</option>
                        @foreach($organizations as $org)
                            <option value="{{ $org->id }}" @selected(old('client_organization_id', $parsed['client_organization_id'] ?? '') == $org->id)>{{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Or Create New Organization</label>
                    <input type="text" name="new_organization_name"
                           value="{{ old('new_organization_name', empty($parsed['client_organization_id']) ? ($parsed['suggested_org_name'] ?? '') : '') }}"
                           placeholder="Type new company name…" class="form-input">
                </div>
                <div>
                    <label class="form-label">Candidate Full Name <span class="text-red-500">*</span></label>
                    <input type="text" name="candidate_name" required
                           value="{{ old('candidate_name', $parsed['candidate_name'] ?? '') }}"
                           placeholder="Candidate's full name" class="form-input">
                </div>
                <div>
                    <label class="form-label">Candidate Email</label>
                    <input type="email" name="candidate_email"
                           value="{{ old('candidate_email', $parsed['candidate_email'] ?? '') }}"
                           placeholder="candidate@email.com" class="form-input">
                </div>
                <div>
                    <label class="form-label">Phone Number</label>
                    <input type="tel" name="candidate_phone"
                           value="{{ old('candidate_phone', $parsed['candidate_phone'] ?? '') }}"
                           placeholder="+91 XXXXX XXXXX" class="form-input">
                </div>
                <div>
                    <label class="form-label">Father's Name</label>
                    <input type="text" name="candidate_father_name"
                           value="{{ old('candidate_father_name', $parsed['candidate_father_name'] ?? '') }}"
                           class="form-input">
                </div>
                <div>
                    <label class="form-label">Date of Birth</label>
                    <input type="date" name="dob" value="{{ old('dob', $parsed['dob'] ?? '') }}" class="form-input">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select">
                            <option value="Normal">Normal</option>
                            <option value="Urgent">Urgent</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">TAT (Days)</label>
                        <input type="number" name="tat_days" value="7" min="1" max="60" class="form-input">
                    </div>
                </div>
            </div>

            <div>
                <label class="form-label">Address</label>
                <input type="text" name="address" value="{{ old('address', $parsed['address'] ?? '') }}" placeholder="Extracted address (if any)" class="form-input">
            </div>

            <div>
                <label class="form-label">Verification Checks <span class="text-red-500">*</span> <span class="text-xs text-[#0d9488] font-normal">(Auto-ticked from email)</span></label>
                @php $selectedChecks = old('checks', (array) ($parsed['checks'] ?? [])); @endphp
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-52 overflow-y-auto p-3 rounded-xl border border-slate-200 bg-slate-50">
                    @foreach($checks as $chk)
                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="checks[]" value="{{ $chk->slug }}" @checked(in_array($chk->slug, $selectedChecks, true)) class="rounded text-[#0d9488]">
                            <span class="truncate">{{ $chk->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            @if(!empty($draft->attachments))
            <label class="flex items-center gap-2 text-xs font-semibold text-[#0f2044] cursor-pointer">
                <input type="hidden" name="attach_files" value="0">
                <input type="checkbox" name="attach_files" value="1" checked class="rounded text-[#0d9488]">
                <span>Automatically attach all {{ count($draft->attachments) }} email file(s) (PDFs / Images) to the new Case</span>
            </label>
            @endif

            <div class="pt-2 flex items-center justify-end gap-2">
                <button type="submit" class="btn-teal w-full justify-center">
                    Approve &amp; Initiate BGV Case →
                </button>
            </div>
        </form>
    </div>
</div>

</x-layouts.app>
