@extends('layouts.app')

@section('title', 'Review profile import')

@php
    $show = function ($field, $value) use ($languages, $tones) {
        if ($field === 'language') return $languages[$value] ?? $value;
        if ($field === 'tone') return $tones[$value] ?? $value;
        return $value;
    };
    $typeMeta = [
        'skill' => ['Skills', 'fa-screwdriver-wrench'],
        'service' => ['Services', 'fa-briefcase'],
        'offer' => ['Offers', 'fa-tag'],
    ];
    $badges = [
        'create' => ['New', 'bg-green-50 text-green-700 border-green-200'],
        'update' => ['Updated', 'bg-blue-50 text-blue-700 border-blue-200'],
        'same' => ['No change', 'bg-slate-50 text-slate-500 border-slate-200'],
        'delete' => ['Will be removed', 'bg-red-50 text-red-700 border-red-200'],
        'keep' => ['Kept (not in file)', 'bg-slate-50 text-slate-500 border-slate-200'],
        'skip' => ['Not added (limit)', 'bg-amber-50 text-amber-700 border-amber-200'],
    ];
    $fieldNames = ['description' => 'description', 'price_hint' => 'price', 'ideal_for' => 'ideal for', 'is_active' => 'active'];
    $isAi = $pending['mode'] === \App\Services\SalesProfile\ProfileImport::MODE_AI;
    $hasMissing = collect($plan['items'])->flatten(1)->contains(fn ($r) => in_array($r['action'], ['delete', 'keep'], true));
@endphp

@section('content')
<style>
    .imp-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; }
    .imp-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 38px; padding: 0 18px; border-radius: 9px; background: #f97316; color: #fff; font-size: 13px; font-weight: 600; }
    .imp-btn:hover { background: #ea580c; }
    .imp-btn:disabled { opacity: .45; cursor: not-allowed; }
    .imp-sec { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 38px; padding: 0 14px; border-radius: 9px; border: 1px solid #e2e8f0; background: #fff; color: #334155; font-size: 13px; font-weight: 500; }
    .imp-sec:hover { background: #f8fafc; }
    .imp-badge { display: inline-flex; align-items: center; padding: 1px 8px; border-radius: 7px; border: 1px solid; font-size: 11px; font-weight: 600; white-space: nowrap; }
    .imp-val { white-space: pre-line; word-break: break-word; }
</style>

<div class="p-4 lg:px-6 lg:py-5">
<div class="max-w-[1040px] mx-auto space-y-3.5">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2">
        <div>
            <a href="{{ route('user.ai-profile.index') }}" class="text-xs text-slate-500 hover:text-orange-600"><i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>AI Sales Profile</a>
            <h1 class="text-[19px] font-bold text-gray-900 tracking-tight mt-1">Review the import</h1>
            <p class="text-[12.5px] text-slate-500 mt-0.5">
                From <strong class="text-gray-900">{{ $pending['file'] }}</strong>.
                Nothing is saved until you click <strong>Save to my profile</strong>.
            </p>
        </div>
        @if($isAi)
            <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-violet-50 text-violet-700 border border-violet-200 self-start sm:self-auto">
                <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Read by AI: please check every value
            </span>
        @else
            <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-lg bg-green-50 text-green-700 border border-green-200 self-start sm:self-auto">
                <i class="fas fa-file-circle-check" aria-hidden="true"></i> Read from your profile file
            </span>
        @endif
    </div>

    @if($plan['errors'])
        <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-sm text-red-800">
            <p class="font-semibold mb-1">This file cannot be saved yet:</p>
            <ul class="list-disc pl-5 space-y-0.5">@foreach($plan['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @if($warnings)
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-[13px] text-amber-900">
            <p class="font-semibold mb-1"><i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i> Please note</p>
            <ul class="list-disc pl-5 space-y-0.5">@foreach($warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- Profile fields --}}
    <div class="imp-card">
        <div class="px-4 sm:px-5 pt-3.5 pb-2 flex items-center gap-2">
            <i class="fas fa-building text-orange-500 text-sm" aria-hidden="true"></i>
            <h2 class="text-sm font-semibold text-gray-900">Business details, audience and outreach</h2>
            <span class="text-xs text-slate-500">({{ count($plan['profile']) }} {{ \Illuminate\Support\Str::plural('change', count($plan['profile'])) }})</span>
        </div>
        @if($plan['profile'])
            <div class="overflow-x-auto">
                <table class="w-full text-[12.5px]">
                    <thead><tr class="text-left text-slate-500 border-y border-slate-100 bg-slate-50">
                        <th class="px-4 sm:px-5 py-2 font-medium w-40">Field</th>
                        <th class="px-3 py-2 font-medium">Now</th>
                        <th class="px-3 py-2 font-medium">From the file</th>
                    </tr></thead>
                    <tbody>
                    @foreach($plan['profile'] as $field => [$old, $new])
                        <tr class="border-b border-slate-100 align-top">
                            <td class="px-4 sm:px-5 py-2 font-medium text-gray-900">{{ $labels[$field] ?? $field }}</td>
                            @foreach([$old, $new] as $i => $val)
                                <td class="px-3 py-2 {{ $i ? 'text-gray-900' : 'text-slate-500' }}">
                                    @if(is_array($val))
                                        @if($val)<ul class="list-disc pl-4">@foreach($val as $v)<li class="imp-val">{{ $v }}</li>@endforeach</ul>@else<span class="italic text-slate-400">empty</span>@endif
                                    @elseif(blank($val))
                                        <span class="italic text-slate-400">empty</span>
                                    @else
                                        <div class="imp-val max-h-48 overflow-y-auto">{{ $show($field, $val) }}</div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="px-4 sm:px-5 pb-3.5 text-[12.5px] text-slate-500">No changes to these fields.</p>
        @endif
    </div>

    {{-- Skills / services / offers --}}
    @foreach($plan['items'] as $type => $rows)
        <div class="imp-card">
            <div class="px-4 sm:px-5 pt-3.5 pb-2 flex items-center gap-2">
                <i class="fas {{ $typeMeta[$type][1] }} text-orange-500 text-sm" aria-hidden="true"></i>
                <h2 class="text-sm font-semibold text-gray-900">{{ $typeMeta[$type][0] }}</h2>
                <span class="text-xs text-slate-500">({{ count($rows) }})</span>
            </div>
            @if($rows)
                <ul class="border-t border-slate-100">
                    @foreach($rows as $r)
                        <li class="px-4 sm:px-5 py-2 border-b border-slate-100 last:border-0 flex items-start gap-3 text-[12.5px] {{ in_array($r['action'], ['delete', 'skip']) ? 'opacity-75' : '' }}">
                            <span class="imp-badge {{ $badges[$r['action']][1] }} mt-0.5">{{ $badges[$r['action']][0] }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-gray-900 {{ $r['action'] === 'delete' ? 'line-through' : '' }}">
                                    {{ $r['item']['title'] }}
                                    @if($type !== 'skill' && filled($r['item']['price_hint'] ?? null))<span class="font-normal text-slate-500">· {{ $r['item']['price_hint'] }}</span>@endif
                                    @if($type !== 'skill' && !($r['item']['is_active'] ?? true))<span class="font-normal text-slate-500">· disabled</span>@endif
                                </p>
                                @if($r['diff'])<p class="text-xs text-blue-700">Changes: {{ implode(', ', array_map(fn ($f) => $fieldNames[$f] ?? $f, $r['diff'])) }}</p>@endif
                                @if($type !== 'skill' && filled($r['item']['description'] ?? null) && in_array($r['action'], ['create', 'update']))
                                    <p class="text-slate-500 imp-val line-clamp-2">{{ $r['item']['description'] }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="px-4 sm:px-5 pb-3.5 text-[12.5px] text-slate-500">None in the file or in your profile.</p>
            @endif
        </div>
    @endforeach

    {{-- Confirm --}}
    <div class="imp-card px-4 sm:px-5 py-3.5 flex flex-col md:flex-row md:items-center md:justify-between gap-3 sticky bottom-3 shadow-sm">
        <div class="text-[12.5px] text-slate-600">
            @if($hasMissing || $remove)
                <form method="GET" action="{{ route('user.ai-profile.import.preview') }}" id="remove-form">
                    <input type="hidden" name="remove" value="0">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="remove" value="1" class="w-4 h-4 accent-orange-500" {{ $remove ? 'checked' : '' }} onchange="this.form.submit()">
                        <span>Remove skills, services and offers that are <strong>not in the file</strong></span>
                    </label>
                </form>
            @else
                <span>{{ $plan['changes'] }} {{ \Illuminate\Support\Str::plural('change', $plan['changes']) }} will be saved.</span>
            @endif
        </div>
        <div class="flex items-center gap-2">
            <form method="POST" action="{{ route('user.ai-profile.import.cancel') }}">
                @csrf @method('DELETE')
                <button type="submit" class="imp-sec">Cancel</button>
            </form>
            <form method="POST" action="{{ route('user.ai-profile.import.apply') }}">
                @csrf
                <input type="hidden" name="remove" value="{{ $remove ? 1 : 0 }}">
                <button type="submit" class="imp-btn" @disabled($plan['errors'])><i class="fas fa-check" aria-hidden="true"></i> Save to my profile</button>
            </form>
        </div>
    </div>

</div>
</div>
@endsection
