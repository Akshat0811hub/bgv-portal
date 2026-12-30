<x-layouts.app title="History">

<div class="page-header">
    <div>
        <h1 class="page-title">Activity &amp; Import History</h1>
        <p class="page-subtitle">Track all bulk Excel/CSV imports, added cases, and deletions — delete any uploaded Excel batch in 1 click</p>
    </div>
    <a href="{{ route('admin.cases.create') }}" class="btn-primary">
        + New Case / Excel Upload
    </a>
</div>

{{-- Section 1: Uploaded Excel / CSV Batches --}}
<div class="card mb-6">
    <div class="card-header flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="font-semibold text-[#0f2044]">Uploaded Excel / CSV Batches ({{ $importBatches->count() }})</h2>
            <p class="text-xs text-[#64748b] mt-0.5">Delete any Excel batch to remove all cases imported from that sheet</p>
        </div>
    </div>
    <div class="table-wrap border-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th>File Name</th>
                    <th>Organization</th>
                    <th>Active Cases</th>
                    <th>Total Bill</th>
                    <th>Edit Price (Per-Check / Full Total)</th>
                    <th>Date &amp; Time</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($importBatches as $batch)
                <tr>
                    <td>
                        <div class="font-semibold text-sm text-[#0f2044]">{{ $batch->file_name }}</div>
                        <div class="text-[11px] text-[#64748b]">{{ collect($batch->detected_checks ?? [])->map(fn ($s) => ucwords(str_replace('_', ' ', $s)))->implode(', ') ?: '—' }}</div>
                    </td>
                    <td class="text-sm text-[#475569]">{{ $batch->clientOrganization->name ?? '—' }}</td>
                    <td class="text-sm font-bold text-[#0f2044]">{{ $batch->cases_count }}</td>
                    <td class="text-sm font-bold text-[#0d9488] whitespace-nowrap">₹{{ number_format(((int) ($batch->cases_sum_total_price_paise ?? 0)) / 100, 2) }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.cases.batches.pricing', $batch) }}" class="space-y-1.5" x-data="{ bmode: 'per_check_custom' }">
                            @csrf @method('PATCH')
                            <div class="flex flex-wrap items-center gap-1.5">
                                <select name="pricing_mode" x-model="bmode" style="padding:4px 6px;border:1px solid #cbd5e1;border-radius:6px;font-size:11px;background:#fff;">
                                    <option value="per_check_custom">Each Check (₹)</option>
                                    <option value="per_check">Same / Check (₹)</option>
                                    <option value="batch_total">Full Total (₹)</option>
                                </select>
                                <input x-show="bmode !== 'per_check_custom'" type="number" step="0.01" min="0" name="per_check_price_rupees" placeholder="Amount ₹"
                                       style="display:none;width:82px;padding:4px 6px;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;">
                                <label class="flex items-center gap-1 text-[11px] text-slate-600 whitespace-nowrap cursor-pointer">
                                    <input type="hidden" name="apply_gst" value="0">
                                    <input type="checkbox" name="apply_gst" value="1" checked class="rounded text-[#0d9488]">
                                    <span>GST</span>
                                </label>
                                <button type="submit"
                                        style="background:#f0fdfa;color:#0f766e;border:1px solid #99f6e4;padding:4px 8px;border-radius:6px;font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap;">
                                    Update ₹
                                </button>
                            </div>
                            @if(!empty($batch->detected_checks))
                            <div x-show="bmode === 'per_check_custom'" class="flex flex-wrap gap-1.5 pt-1">
                                @foreach($batch->detected_checks as $slug)
                                    <div style="display:flex;align-items:center;gap:4px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:2px 6px;">
                                        <span style="font-size:10px;font-weight:600;color:#334155;">{{ ucwords(str_replace('_', ' ', $slug)) }}</span>
                                        <input type="number" step="0.01" min="0" name="check_prices[{{ $slug }}]" placeholder="₹"
                                               style="width:58px;padding:2px 4px;border:1px solid #cbd5e1;border-radius:4px;font-size:11px;background:#fff;">
                                    </div>
                                @endforeach
                            </div>
                            @endif
                        </form>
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
                @empty
                <tr>
                    <td colspan="7" class="text-center py-10 text-sm text-[#64748b]">
                        No Excel/CSV uploads recorded yet.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Section 2: Activity Log --}}
<div class="card">
    <div class="card-header flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-semibold text-[#0f2044]">Activity Log</h2>
            <p class="text-xs text-[#64748b] mt-0.5">Chronological log of added cases, bulk imports, and deletions</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <a href="{{ route('admin.history.index') }}"
               class="{{ $filter === '' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">All</a>
            <a href="{{ route('admin.history.index', ['action' => 'imports']) }}"
               class="{{ $filter === 'imports' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">Bulk Imports</a>
            <a href="{{ route('admin.history.index', ['action' => 'created']) }}"
               class="{{ $filter === 'created' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">Added Cases</a>
            <a href="{{ route('admin.history.index', ['action' => 'deleted']) }}"
               class="{{ $filter === 'deleted' ? 'btn-primary btn-sm' : 'btn-outline btn-sm' }}">Deleted</a>
        </div>
    </div>
    <div class="table-wrap border-0">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Action</th>
                    <th>Summary</th>
                    <th>Details</th>
                    <th>By</th>
                    <th>Date &amp; Time</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                @php
                    $badge = match ($log->action) {
                        'bulk_imported' => ['label' => 'Bulk Import', 'bg' => '#ecfdf5', 'color' => '#047857', 'border' => '#a7f3d0'],
                        'case_created'  => ['label' => 'Case Added',  'bg' => '#eff6ff', 'color' => '#1d4ed8', 'border' => '#bfdbfe'],
                        'batch_deleted' => ['label' => 'Excel Deleted','bg' => '#fef2f2', 'color' => '#b91c1c', 'border' => '#fecaca'],
                        'bulk_deleted'  => ['label' => 'Bulk Deleted', 'bg' => '#fef2f2', 'color' => '#b91c1c', 'border' => '#fecaca'],
                        'case_deleted'    => ['label' => 'Case Deleted',   'bg' => '#fff7ed', 'color' => '#c2410c', 'border' => '#fed7aa'],
                        'pricing_updated' => ['label' => 'Price Updated',  'bg' => '#fefce8', 'color' => '#a16207', 'border' => '#fde047'],
                        default           => ['label' => ucwords(str_replace('_', ' ', $log->action)), 'bg' => '#f1f5f9', 'color' => '#334155', 'border' => '#cbd5e1'],
                    };
                @endphp
                <tr>
                    <td>
                        <span style="display:inline-block;padding:3px 10px;border-radius:9999px;font-size:11px;font-weight:700;background:{{ $badge['bg'] }};color:{{ $badge['color'] }};border:1px solid {{ $badge['border'] }};white-space:nowrap;">
                            {{ $badge['label'] }}
                        </span>
                    </td>
                    <td class="font-semibold text-sm text-[#0f2044]">{{ $log->title }}</td>
                    <td class="text-xs text-[#64748b]">{{ $log->details ?: '—' }}</td>
                    <td class="text-xs text-[#475569] whitespace-nowrap">{{ $log->user->name ?? 'System' }}</td>
                    <td class="text-xs text-[#64748b] whitespace-nowrap">{{ $log->created_at->format('d M Y, h:i A') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-center py-12 text-sm text-[#64748b]">
                        No activity recorded yet. New imports, case additions, and deletions will appear here automatically.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
    <div class="px-6 py-4 border-t border-[#e2e8f0]">{{ $logs->links() }}</div>
    @endif
</div>

</x-layouts.app>
