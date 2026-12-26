{{-- Body of the lead activity popup (LeadsController::activity). --}}
@php
    $tones = [
        'slate' => 'bg-slate-100 text-slate-600', 'blue' => 'bg-blue-50 text-blue-600', 'green' => 'bg-green-50 text-green-600',
        'amber' => 'bg-amber-50 text-amber-700', 'violet' => 'bg-violet-50 text-violet-600', 'orange' => 'bg-orange-50 text-orange-600', 'red' => 'bg-red-50 text-red-600',
    ];
@endphp
<div data-testid="lead-activity">
    <p class="text-[13px] font-semibold text-gray-900" data-testid="lead-activity-summary">{{ $activity['summary'] }}</p>
    <ul class="mt-2 mb-4 flex flex-wrap gap-1.5" aria-label="Progress">
        @foreach($activity['progress'] as $p)
            <li class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11.5px] {{ $p['done'] ? 'bg-green-50 text-green-700 border-green-200 font-medium' : 'bg-white text-slate-500 border-slate-200' }}">
                <i class="{{ $p['done'] ? 'fas fa-check' : 'far fa-circle' }} text-[10px]" aria-hidden="true"></i>{{ $p['label'] }}<span class="sr-only">: {{ $p['done'] ? 'done' : 'not yet' }}</span>
            </li>
        @endforeach
    </ul>

    <ol>
        @foreach($activity['steps'] as $s)
            <li class="flex gap-3">
                <div class="flex flex-col items-center flex-shrink-0">
                    <span class="w-8 h-8 rounded-full flex items-center justify-center text-[12px] {{ $tones[$s['tone']] }}" aria-hidden="true"><i class="fas {{ $s['icon'] }}"></i></span>
                    @unless($loop->last)<span class="flex-1 w-px bg-slate-200 my-1"></span>@endunless
                </div>
                <div class="min-w-0 flex-1 pb-4 text-[12.5px]">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="font-semibold text-gray-900 text-[13px]">{{ $s['title'] }}</span>
                        <span class="text-[11.5px] text-slate-500">{{ $s['at'] ? $s['at']->format($s['date_only'] ? 'M j, Y' : 'M j, Y · H:i') : '' }}{{ $s['by'] ? ($s['at'] ? ' · ' : '') . $s['by'] : '' }}</span>
                    </div>
                    @if($s['detail'])<div class="text-slate-600 break-words">{{ $s['detail'] }}</div>@endif
                    @if($s['lines'])
                        <ul class="mt-1 space-y-0.5 text-slate-700">
                            @foreach($s['lines'] as $line)<li class="break-words whitespace-pre-line">{{ $line }}</li>@endforeach
                        </ul>
                    @endif
                    @if($s['badges'])
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach($s['badges'] as [$tone, $label])<span class="px-1.5 py-0.5 rounded-md text-[11px] font-medium {{ $tones[$tone] }}">{{ $label }}</span>@endforeach
                        </div>
                    @endif
                    @if($s['body'] !== null)
                        <details class="mt-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                            <summary class="cursor-pointer break-words">
                                <span class="font-medium text-gray-900">{{ $s['subject'] ?: '(no subject)' }}</span>
                                <span class="block text-slate-500">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($s['body']), 140) }}</span>
                            </summary>
                            <div class="mt-2 pt-2 border-t border-slate-200 whitespace-pre-wrap break-words text-gray-700">{{ $s['body'] }}</div>
                        </details>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</div>
