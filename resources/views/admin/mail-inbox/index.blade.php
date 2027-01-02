<x-layouts.app title="Mail Inbox">

<div class="page-header">
    <div>
        <h1 class="page-title">Mail Inbox (Email-to-Case)</h1>
        <p class="page-subtitle">Automatically fetch BGV request emails &amp; PDFs from your connected Gmail accounts — review and initiate cases in 1 click</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('admin.mail-inbox.sync') }}">
            @csrf
            <button type="submit" class="btn-teal">
                ↻ Sync Mails Now
            </button>
        </form>
    </div>
</div>

{{-- Connected Gmail / IMAP Accounts --}}
<details class="card mb-5" @if($accounts->isEmpty()) open @endif>
    <summary class="card-header cursor-pointer flex flex-wrap items-center justify-between gap-2">
        <div>
            <span class="font-semibold text-[#0f2044]">Connected Gmail / IMAP Accounts ({{ $accounts->count() }})</span>
            <span class="text-xs text-[#64748b] block mt-0.5">Connect 2 or more Gmail accounts using a 16-character Google App Password (100% free &amp; private built-in parser)</span>
        </div>
        <span class="btn-outline btn-sm">Manage Accounts ▼</span>
    </summary>
    <div class="card-body space-y-5">
        @if($accounts->isNotEmpty())
        <div class="table-wrap border border-slate-200 rounded-xl overflow-hidden">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Label</th>
                        <th>Email</th>
                        <th>IMAP Server</th>
                        <th>Last Synced</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($accounts as $acc)
                    <tr>
                        <td class="font-semibold text-sm text-[#0f2044]">{{ $acc->label }}</td>
                        <td class="text-sm text-[#475569]">{{ $acc->email }}</td>
                        <td class="text-xs font-mono text-[#64748b]">{{ $acc->imap_host }}:{{ $acc->imap_port }}</td>
                        <td class="text-xs text-[#64748b]">{{ $acc->last_synced_at ? $acc->last_synced_at->diffForHumans() : 'Never' }}</td>
                        <td class="text-xs">
                            @if($acc->last_error)
                                <span style="color:#b91c1c;font-weight:600;" title="{{ $acc->last_error }}">Error: {{ \Illuminate\Support\Str::limit($acc->last_error, 45) }}</span>
                            @else
                                <span style="color:#047857;font-weight:700;">Connected ✓</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-2">
                                <form method="POST" action="{{ route('admin.mail-inbox.sync') }}">
                                    @csrf
                                    <input type="hidden" name="account_id" value="{{ $acc->id }}">
                                    <button type="submit" class="btn-outline btn-sm">Sync</button>
                                </form>
                                <form method="POST" action="{{ route('admin.mail-inbox.accounts.destroy', $acc) }}"
                                      onsubmit="return confirm('Disconnect {{ addslashes($acc->email) }}?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" style="background:#fef2f2;color:#dc2626;border:1px solid #fecaca;padding:5px 10px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px;">
            <div class="text-xs font-bold text-[#0f2044] mb-1">Connect a Gmail Account (Takes 30 Seconds):</div>
            <p class="text-[11px] text-[#64748b] mb-3">
                1. Go to <strong>myaccount.google.com/security</strong> → turn ON <strong>2-Step Verification</strong>.<br>
                2. Search <strong>"App Passwords"</strong> → create one named <code>Orbit Verify</code> → copy the 16-letter password and paste it below.
            </p>
            <form method="POST" action="{{ route('admin.mail-inbox.accounts.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                @csrf
                <div>
                    <label class="form-label !text-xs">Account Label <span class="text-red-500">*</span></label>
                    <input type="text" name="label" required placeholder="e.g. Gmail 1 (BGV Desk)" class="form-input !text-xs">
                </div>
                <div>
                    <label class="form-label !text-xs">Gmail Address <span class="text-red-500">*</span></label>
                    <input type="email" name="email" required placeholder="yourname@gmail.com" class="form-input !text-xs">
                </div>
                <div>
                    <label class="form-label !text-xs">Google App Password <span class="text-red-500">*</span></label>
                    <input type="password" name="password" required placeholder="16-char App Password" class="form-input !text-xs">
                </div>
                <div>
                    <label class="form-label !text-xs">IMAP Host</label>
                    <input type="text" name="imap_host" value="imap.gmail.com" class="form-input !text-xs">
                </div>
                <div>
                    <button type="submit" class="btn-primary btn-sm w-full justify-center">+ Connect Mailbox</button>
                </div>
            </form>
        </div>
    </div>
</details>

{{-- Draft Tabs --}}
<div class="flex flex-wrap items-center gap-2 mb-4">
    <a href="{{ route('admin.mail-inbox.index', ['tab' => 'pending']) }}"
       class="{{ $tab === 'pending' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">
        Pending Drafts ({{ $counts['pending'] }})
    </a>
    <a href="{{ route('admin.mail-inbox.index', ['tab' => 'converted']) }}"
       class="{{ $tab === 'converted' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">
        Initiated Cases ({{ $counts['converted'] }})
    </a>
    <a href="{{ route('admin.mail-inbox.index', ['tab' => 'ignored']) }}"
       class="{{ $tab === 'ignored' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">
        Ignored / Spam ({{ $counts['ignored'] }})
    </a>
</div>

{{-- Drafts Table --}}
<div class="card">
    <div class="table-wrap border-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th>From / Mailbox</th>
                    <th>Subject &amp; Detected Candidate</th>
                    <th>Detected Checks</th>
                    <th>Files</th>
                    <th>Received</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($drafts as $draft)
                @php
                    $p = $draft->parsed_data ?? [];
                    $atts = (array) ($draft->attachments ?? []);
                    $detectedChecks = (array) ($p['checks'] ?? []);
                @endphp
                <tr>
                    <td>
                        <div class="font-semibold text-sm text-[#0f2044]">{{ $draft->from_name ?: $draft->from_email }}</div>
                        <div class="text-xs text-[#64748b]">{{ $draft->from_email }}</div>
                        @if($draft->mailAccount)
                            <div class="text-[10px] text-[#0d9488] font-semibold mt-0.5">via {{ $draft->mailAccount->label }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="font-semibold text-sm text-[#0f2044]">{{ \Illuminate\Support\Str::limit($draft->subject, 75) }}</div>
                        <div class="text-xs text-[#475569] mt-0.5 flex flex-wrap gap-2">
                            @if(!empty($p['candidate_name']))
                                <span>Candidate: <strong>{{ $p['candidate_name'] }}</strong></span>
                            @endif
                            @if(!empty($p['suggested_org_name']))
                                <span>Org: <strong>{{ $p['suggested_org_name'] }}</strong></span>
                            @endif
                            @if(!empty($p['has_excel_attachment']))
                                <span style="background:#fef3c7;color:#92400e;padding:1px 6px;border-radius:9999px;font-size:10px;font-weight:700;">Excel Attached</span>
                            @endif
                            @if(!empty($p['duplicate_case_number']))
                                <span style="background:#fee2e2;color:#b91c1c;padding:1px 6px;border-radius:9999px;font-size:10px;font-weight:700;">Possible Duplicate ({{ $p['duplicate_case_number'] }})</span>
                            @endif
                        </div>
                    </td>
                    <td class="text-xs text-[#475569]">
                        @if(!empty($detectedChecks))
                            {{ collect($detectedChecks)->map(fn ($s) => ucwords(str_replace('_', ' ', $s)))->implode(', ') }}
                        @else
                            <span class="text-slate-400">Select on review</span>
                        @endif
                    </td>
                    <td class="text-xs font-semibold text-[#0f2044]">
                        {{ count($atts) > 0 ? count($atts) . ' file(s)' : '—' }}
                    </td>
                    <td class="text-xs text-[#64748b] whitespace-nowrap">
                        {{ $draft->received_at ? $draft->received_at->format('d M Y, h:i A') : $draft->created_at->format('d M Y') }}
                    </td>
                    <td class="text-right">
                        <div class="flex items-center justify-end gap-1.5">
                            @if($draft->status === 'converted' && $draft->convertedCase)
                                <a href="{{ route('admin.cases.show', $draft->convertedCase) }}" class="btn-teal btn-sm">
                                    View {{ $draft->convertedCase->case_number }} →
                                </a>
                            @else
                                <a href="{{ route('admin.mail-inbox.show', $draft) }}" class="btn-primary btn-sm">
                                    Review &amp; Initiate →
                                </a>
                                @if($draft->status === 'pending')
                                <form method="POST" action="{{ route('admin.mail-inbox.ignore', $draft) }}">
                                    @csrf
                                    <button type="submit" class="btn-outline btn-sm">Ignore</button>
                                </form>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-14 text-sm text-[#64748b]">
                        No emails in this tab yet. Connect your Gmail accounts above and click <strong>"Sync Mails Now"</strong>!
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($drafts->hasPages())
    <div class="px-6 py-4 border-t border-[#e2e8f0]">{{ $drafts->links() }}</div>
    @endif
</div>

</x-layouts.app>
