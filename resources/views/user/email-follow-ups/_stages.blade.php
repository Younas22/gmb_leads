{{-- Follow-up 1-4 boxes. Expects $stages (FollowUpStages::counts), $stageUrl (fn stage, state => url), $activeStage, $activeState. --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-2" data-testid="follow-up-stages">
    @foreach($stages as $n => $counts)
        <div class="bg-white rounded-xl border p-3 min-w-0 {{ $activeStage === $n ? 'border-orange-400' : 'border-slate-200' }}" data-testid="follow-up-stage-{{ $n }}">
            <div class="text-[12.5px] font-semibold text-gray-900 mb-1.5"><i class="fas fa-reply text-orange-500 mr-1" aria-hidden="true"></i>Follow-up {{ $n }}{{ $n === \App\Services\EmailTracking\FollowUpStages::MAX ? '+' : '' }}</div>
            <div class="grid grid-cols-3 gap-1 text-center">
                @foreach(\App\Services\EmailTracking\FollowUpStages::STATES as $state => $label)
                    @php $on = $activeStage === $n && $activeState === $state; @endphp
                    <a href="{{ $stageUrl($n, $state) }}" @if($on) aria-current="true" @endif aria-label="Follow-up {{ $n }} {{ $label }}: {{ $counts[$state] }}"
                       class="block rounded-lg py-1 min-w-0 {{ $on ? 'bg-orange-50 ring-1 ring-orange-300' : 'hover:bg-slate-50' }}">
                        <span class="block text-[17px] font-bold leading-tight {{ ['ready' => 'text-orange-600', 'upcoming' => 'text-slate-600', 'done' => 'text-green-600'][$state] }}">{{ $counts[$state] }}</span>
                        <span class="block text-[11px] text-slate-500 truncate">{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
