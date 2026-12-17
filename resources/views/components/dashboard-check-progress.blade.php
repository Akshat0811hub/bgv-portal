@props(['total', 'completed'])
@php($percent = $total ? (int) round(100 * $completed / $total) : 0)
<div class="dashboard-check-progress">
    <progress max="100" value="{{ $percent }}" aria-label="{{ $completed }} of {{ $total }} checks completed">{{ $percent }}%</progress>
    <div><strong>{{ $completed }}/{{ $total }} complete</strong><span>{{ $total - $completed }} remaining</span></div>
</div>
