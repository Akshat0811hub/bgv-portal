@props(['case'])
@php
    $tat = $case->tatInfo();
    [$bg, $text, $border] = match($tat['tone']) {
        'red'   => ['#fee2e2', '#991b1b', '#fca5a5'],
        'amber' => ['#fef3c7', '#92400e', '#fcd34d'],
        'green' => ['#dcfce7', '#166534', '#86efac'],
        default => ['#f1f5f9', '#334155', '#cbd5e1'],
    };
@endphp
<div class="inline-flex flex-wrap items-center gap-1">
    @if(($case->priority ?? 'Normal') === 'Urgent')
        <span style="display:inline-block; padding:2px 7px; border-radius:9999px; background:#dc2626; color:#ffffff; font-size:10px; font-weight:700; letter-spacing:0.03em;">URGENT</span>
    @endif
    <span style="display:inline-block; padding:2px 8px; border-radius:9999px; background:{{ $bg }}; color:{{ $text }}; border:1px solid {{ $border }}; font-size:10.5px; font-weight:700;">
        {{ $tat['label'] }}
    </span>
    @if($case->joining_date)
        <span class="text-[10.5px] text-slate-500 font-medium">DOJ: {{ $case->joining_date->format('d M') }}</span>
    @endif
</div>
