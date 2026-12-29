{{-- Folder dropdown count: "AI analysed / not analysed yet", or only the total when $ai is null --}}
@if($ai === null)
<span class="cnm-fdd-n" title="{{ number_format($count) }} leads">{{ number_format($count) }}</span>
@else
@php $left = max(0, $count - $ai); @endphp
<span class="cnm-fdd-n" title="{{ number_format($ai) }} AI analysed, {{ number_format($left) }} not analysed yet, {{ number_format($count) }} in total"><span class="cnm-fdd-ai">{{ number_format($ai) }}</span>/{{ number_format($left) }}</span>
@endif
