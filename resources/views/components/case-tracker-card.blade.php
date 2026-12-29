@props(['case'])
@if($case->tracking_token)
@php $trackUrl = route('cases.track', $case->tracking_token); @endphp
<div class="card" x-data="{ copiedTracker: false }">
    <div class="card-header">
        <div>
            <h3 class="font-semibold text-[#0f2044] text-sm">Live Progress Tracker Link</h3>
            <p class="text-[11px] text-slate-500 mt-0.5">Share read-only live status with Hiring Manager or Candidate (no login, no PII shown)</p>
        </div>
    </div>
    <div class="card-body space-y-2.5">
        <input type="text" readonly value="{{ $trackUrl }}" class="form-input !py-1.5 !text-xs font-mono bg-slate-50">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="navigator.clipboard.writeText('{{ $trackUrl }}'); copiedTracker = true; setTimeout(() => copiedTracker = false, 2000)"
                    class="btn-teal btn-sm">
                <span x-text="copiedTracker ? 'Tracker Link Copied ✓' : 'Copy Tracker Link'"></span>
            </button>
            <a href="{{ $trackUrl }}" target="_blank" rel="noopener" class="btn-outline btn-sm">Open Tracker ↗</a>
        </div>
    </div>
</div>
@endif
