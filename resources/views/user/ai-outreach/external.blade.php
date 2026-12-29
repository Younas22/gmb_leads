@extends('layouts.app')

@section('title', 'Use your own AI agent')

@section('content')
@include('user._ui-kit')
@php
    $folderName = old('folder_name', $folder?->name);
    $pasted = old('answer') !== null && old('answer') !== '';
@endphp
<div class="cnm-ui ui-page ui-stack !max-w-[1040px]">
    <a href="{{ route('user.ai-outreach.index') }}" class="ui-link text-[12.5px]"><i class="fas fa-arrow-left"></i> AI Outreach</a>
    <div class="ui-head">
        <div class="ui-head-main">
            <span class="ui-head-icon"><i class="fas fa-robot"></i></span>
            <div class="min-w-0">
                <h1 class="ui-title">Use your own AI agent</h1>
                <p class="ui-sub">Muse, ChatGPT, Claude or any other agent can analyse your leads and write the emails. Saved leads are marked "AI analysed" and get their own email draft, ready for a campaign. This uses none of your AI quota, and nothing is sent.</p>
            </div>
        </div>
    </div>

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-[13px] text-red-700" role="alert"><ul class="space-y-0.5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <form method="GET" action="{{ route('user.ai-outreach.external') }}" class="ui-card p-4 flex flex-wrap items-end gap-3 text-[12.5px]">
        <p class="flex-1 min-w-[220px] text-slate-700" data-testid="external-count">
            @if($chosen)
                <strong>{{ $leads->count() }}</strong> selected lead(s). <a class="ui-link" href="{{ route('user.ai-outreach.external') }}">Show leads not analysed yet ({{ $left }})</a>
            @else
                Showing <strong>{{ $leads->count() }}</strong> of <strong>{{ $left }}</strong> lead(s) not analysed yet. After you save these, open this page again for the next ones.
            @endif
        </p>
        <div class="w-full sm:w-56">
            <label for="folder" class="ui-label">Leads from folder</label>
            <select id="folder" name="folder" class="ui-field" onchange="this.form.submit()">
                <option value="">All leads</option>
                @foreach($folders as $f)<option value="{{ $f->id }}" @selected($folder?->id === $f->id)>{{ $f->name }}</option>@endforeach
            </select>
        </div>
        <noscript><button class="ui-btn-light">Show</button></noscript>
    </form>

    @if($leads->isEmpty())
        <div class="ui-card px-4 py-10 text-center text-[13px] text-slate-500">No leads to analyse here. <a class="ui-link" href="{{ route('user.leads') }}">Open My Leads</a></div>
    @else
        <datalist id="folderNames">@foreach($folders as $f)<option value="{{ $f->name }}"></option>@endforeach</datalist>

        <section class="ui-card" data-testid="external-forms">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-pen-to-square"></i> Option 1: the agent works on this page</h2></div>
            <form method="POST" action="{{ route('user.ai-outreach.external.store') }}" class="p-4 space-y-3 text-[12.5px]" data-once>
                @csrf
                <p class="text-slate-600">For agents that can use the browser: open each lead's website, fill in its fields and press Save. Leads left empty are not saved. Do not write a signature; yours is added.</p>
                @foreach($leads as $lead)
                    @php
                        $n = "items[{$lead->id}]";
                        $o = "items.{$lead->id}.";
                        $place = implode(', ', array_filter([$lead->cityRelation?->name, $lead->countryRelation?->name])) ?: $lead->address;
                        $site = \App\Support\SafeUrl::http((string) $lead->website);
                        $google = \App\Support\SafeUrl::http((string) $lead->google_profile_url);
                    @endphp
                    <details class="rounded-xl border border-slate-200" @if($loop->first || $leads->count() <= 3 || $errors->any()) open @endif data-testid="external-lead">
                        <summary class="cursor-pointer px-3.5 py-2.5 font-semibold text-gray-900 text-[13px]">{{ $lead->name }} <span class="font-normal text-slate-500">· lead {{ $lead->id }}{{ $lead->category ? ' · ' . $lead->category : '' }}{{ $place ? ' · ' . $place : '' }}</span></summary>
                        <div class="px-3.5 pb-3.5 space-y-3">
                            <p class="flex flex-wrap gap-x-4 gap-y-1 text-slate-600">
                                @if($site)<a class="ui-link break-all" href="{{ $site }}" target="_blank" rel="noopener noreferrer nofollow">{{ $site }}</a>@else<span>No website on file</span>@endif
                                @if($google)<a class="ui-link" href="{{ $google }}" target="_blank" rel="noopener noreferrer nofollow">Google profile</a>@endif
                                @if((float) $lead->rating > 0)<span>Rating {{ $lead->rating }} ({{ (int) $lead->total_reviews }} reviews)</span>@endif
                                <span>{{ $lead->email ?: 'No email address' }}</span>
                            </p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div><label class="ui-label" for="summary{{ $lead->id }}">What the business does</label>
                                    <textarea id="summary{{ $lead->id }}" name="{{ $n }}[business_summary]" rows="3" maxlength="800" class="ui-field">{{ old($o . 'business_summary') }}</textarea></div>
                                <div><label class="ui-label" for="opportunity{{ $lead->id }}">Opportunity (why our offer fits)</label>
                                    <textarea id="opportunity{{ $lead->id }}" name="{{ $n }}[opportunity]" rows="3" maxlength="600" class="ui-field">{{ old($o . 'opportunity') }}</textarea></div>
                                <div><label class="ui-label" for="needs{{ $lead->id }}">Likely needs (one per line, optional)</label>
                                    <textarea id="needs{{ $lead->id }}" name="{{ $n }}[needs]" rows="2" maxlength="1000" class="ui-field">{{ old($o . 'needs') }}</textarea></div>
                                <div class="space-y-3">
                                    <div><label class="ui-label" for="offer{{ $lead->id }}">Best offer (optional)</label>
                                        <select id="offer{{ $lead->id }}" name="{{ $n }}[offer_id]" class="ui-field">
                                            <option value="0">None</option>
                                            @foreach($offers as $offer)<option value="{{ $offer->id }}" @selected((int) old($o . 'offer_id') === $offer->id)>{{ $offer->title }}</option>@endforeach
                                        </select></div>
                                    @if(trim((string) $lead->email) === '')
                                        <div><label class="ui-label" for="email{{ $lead->id }}">Email address, if you found a public one</label>
                                            <input id="email{{ $lead->id }}" type="email" name="{{ $n }}[email]" maxlength="255" value="{{ old($o . 'email') }}" class="ui-field"></div>
                                    @endif
                                </div>
                            </div>
                            <div><label class="ui-label" for="subject{{ $lead->id }}">Email subject</label>
                                <input id="subject{{ $lead->id }}" name="{{ $n }}[subject]" maxlength="200" value="{{ old($o . 'subject') }}" class="ui-field"></div>
                            <div><label class="ui-label" for="message{{ $lead->id }}">Email message</label>
                                <textarea id="message{{ $lead->id }}" name="{{ $n }}[message]" rows="7" maxlength="8000" class="ui-field">{{ old($o . 'message') }}</textarea></div>
                        </div>
                    </details>
                @endforeach
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-full sm:w-64"><label class="ui-label" for="folderA">Put them in folder (for the campaign)</label>
                        <input id="folderA" name="folder_name" list="folderNames" maxlength="100" value="{{ $folderName }}" class="ui-field" placeholder="Existing or new folder name"></div>
                    <button type="submit" class="ui-btn"><i class="fas fa-check"></i> Save analysis and emails</button>
                </div>
            </form>
        </section>

        <section class="ui-card" data-testid="external-json">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-paste"></i> Option 2: copy, then paste the answer</h2></div>
            <div class="p-4 space-y-3 text-[12.5px]">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label class="ui-label !mb-0" for="instructions">1. Give this text to your AI chat (your profile, offers and these {{ $leads->count() }} lead(s))</label>
                        <button type="button" class="ui-btn-light ui-sm" data-copy="instructions"><i class="fas fa-copy"></i> <span>Copy</span></button>
                    </div>
                    <textarea id="instructions" readonly rows="8" class="ui-field font-mono !text-[11.5px]">{{ $instructions }}</textarea>
                </div>
                <form method="POST" action="{{ route('user.ai-outreach.external.store') }}" class="space-y-3" data-once>
                    @csrf
                    <div><label class="ui-label" for="answer">2. Paste its JSON answer here</label>
                        <textarea id="answer" name="answer" rows="8" required class="ui-field font-mono !text-[11.5px]" placeholder='[{"lead_id": {{ $leads->first()->id }}, "business_summary": "…", "opportunity": "…", "subject": "…", "message": "…"}]'>{{ old('answer') }}</textarea></div>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="w-full sm:w-64"><label class="ui-label" for="folderB">Put them in folder (for the campaign)</label>
                            <input id="folderB" name="folder_name" list="folderNames" maxlength="100" value="{{ $folderName }}" class="ui-field" placeholder="Existing or new folder name"></div>
                        <button type="submit" class="ui-btn"><i class="fas fa-check"></i> Save analysis and emails</button>
                    </div>
                </form>
            </div>
        </section>
    @endif
</div>
<script>
document.querySelectorAll('form[data-once]').forEach(f => f.addEventListener('submit', () => setTimeout(() => f.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true))));
document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
    const field = document.getElementById(b.dataset.copy), label = b.querySelector('span');
    field.select();
    try { await navigator.clipboard.writeText(field.value); } catch (e) { document.execCommand('copy'); }
    label.textContent = 'Copied';
    setTimeout(() => label.textContent = 'Copy', 2000);
}));
@if($pasted) document.getElementById('answer')?.scrollIntoView({ block: 'center' }); @endif
</script>
@endsection
