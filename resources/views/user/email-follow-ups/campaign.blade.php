@extends('layouts.app')

@section('title', 'Follow-up campaign')

@section('content')
@include('user._ui-kit')
@php
    $ready = array_values(array_filter($rows, fn ($r) => $r['ready']));
    $skipped = array_values(array_filter($rows, fn ($r) => !$r['ready']));
    $isCustom = $message === \App\Services\Outreach\FolderSendService::MESSAGE_CUSTOM;
    $picked = old('follow_ups');
    $startMode = old('start_mode', 'now');
    $toWrite = $isCustom ? 0 : count(array_filter($ready, fn ($r) => \App\Services\EmailTracking\FollowUpBulkWriter::needsWriting($r['draft'])));
    $canStart = $ready !== [] && $problems === [];
@endphp
<div class="cnm-ui ui-page ui-stack !max-w-[1040px]">
    <a href="{{ route('user.email-follow-ups.index') }}" class="ui-link text-[12.5px]"><i class="fas fa-arrow-left"></i> Follow-ups</a>
    <div class="ui-head">
        <div class="ui-head-main">
            <span class="ui-head-icon"><i class="fas fa-paper-plane"></i></span>
            <div class="min-w-0">
                <h1 class="ui-title">Follow-up campaign</h1>
                <p class="ui-sub">Send many follow-ups at once. Choose the leads, check the emails and confirm once; they go out one at a time with a pause in between. Leads that reply before their turn are skipped.</p>
            </div>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-800 rounded-xl px-4 py-3 text-sm" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-sm text-red-700" role="alert"><ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Changing a choice reloads the review --}}
    <form method="GET" action="{{ route('user.email-follow-ups.campaign') }}" class="ui-card p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-[12.5px]">
        <div>
            <label for="scope" class="block font-medium text-slate-600 mb-1">Follow-ups</label>
            <select id="scope" name="scope" class="ui-field w-full" onchange="this.form.submit()">
                @foreach(\App\Services\Outreach\FollowUpCampaignService::SCOPES as $k => $label)<option value="{{ $k }}" @selected($scope === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="message" class="block font-medium text-slate-600 mb-1">Message</label>
            <select id="message" name="message" class="ui-field w-full" onchange="this.form.submit()">
                @foreach(\App\Services\Outreach\FollowUpCampaignService::MESSAGES as $k => $label)<option value="{{ $k }}" @selected($message === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="provider" class="block font-medium text-slate-600 mb-1">Send through</label>
            <select id="provider" name="provider" class="ui-field w-full" onchange="this.form.submit()">
                @foreach($providers as $k => $label)<option value="{{ $k }}" @selected($provider === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        @if($provider === 'resend')
            <div>
                <label for="sender_id" class="block font-medium text-slate-600 mb-1">Resend sender</label>
                <select id="sender_id" name="sender_id" class="ui-field w-full" onchange="this.form.submit()">
                    @foreach($senders as $s)<option value="{{ $s->id }}" @selected($senderId === $s->id)>{{ $s->from_name }} &lt;{{ $s->from_email }}&gt;</option>@endforeach
                </select>
            </div>
        @endif
    </form>

    @if($provider === 'resend')
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-sm text-amber-900">Resend's policy does not allow cold outreach. Leads who are not opted-in contacts are only included when "Resend emails to leads" is switched on ({{ $leadOutreach ? 'it is on' : 'it is off' }}). Gmail is the safer choice.</div>
    @endif
    @if($problems)
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-sm text-amber-900" role="alert">
            <p class="font-medium">Fix this before sending:</p>
            <ul class="list-disc list-inside mt-1">@foreach($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
        </div>
    @endif

    @if($aiWaiting > 0)
        <div class="ui-card p-4 flex flex-wrap items-center justify-between gap-2 text-[12.5px]" data-testid="ai-progress" data-ai-status="{{ route('user.email-follow-ups.campaign.ai-status') }}">
            <span role="status"><i class="fas fa-spinner fa-spin text-orange-500"></i> AI is writing: <strong data-ai-left>{{ $aiWaiting }}</strong> left. You can leave this page; it reloads when everything is ready.</span>
            <form method="POST" action="{{ route('user.email-follow-ups.campaign.ai-stop') }}">@csrf<button class="ui-btn-light ui-sm"><i class="fas fa-stop"></i> Stop AI</button></form>
        </div>
    @endif

    <form method="POST" action="{{ route('user.email-follow-ups.campaign.store') }}" id="fuCampaign" class="ui-stack" onsubmit="setTimeout(() => this.querySelectorAll('button[type=submit]').forEach(b => b.disabled = true));">
        @csrf
        <input type="hidden" name="scope" value="{{ $scope }}">
        <input type="hidden" name="message" value="{{ $message }}">
        <input type="hidden" name="provider" value="{{ $provider }}">
        <input type="hidden" name="sender_id" value="{{ $senderId }}">
        <input type="hidden" name="timezone" value="{{ old('timezone') }}" data-tz-input>

        <section class="ui-card">
            <div class="ui-card-h">
                <h2 class="ui-card-t"><i class="fas fa-list-check"></i> {{ count($ready) }} ready · {{ count($skipped) }} skipped</h2>
                @if($ready)<label class="flex items-center gap-2 text-[12.5px]"><input type="checkbox" id="fuAll"> Select all</label>@endif
            </div>
            @if($toWrite > 0)
                <div class="px-4 py-2.5 border-b border-slate-100 flex flex-wrap items-center gap-2 text-[12.5px]" data-testid="bulk-ai">
                    @if($aiReason)
                        <span class="text-slate-500">{{ $aiReason }}</span>
                    @elseif($aiCapacity < 1)
                        <span class="text-slate-500">{{ $aiWaiting ? 'Wait for the AI to finish before adding more.' : 'Your AI emails for this month are used up. The template is used instead.' }}</span>
                    @else
                        <button type="submit" formaction="{{ route('user.email-follow-ups.campaign.ai-write') }}" formnovalidate class="ui-btn ui-sm" data-ai-write><i class="fas fa-wand-magic-sparkles"></i> Write with AI (<span data-ai-count>{{ $toWrite }}</span>)</button>
                        <span class="text-[11.5px] text-slate-500">A personal follow-up for each selected lead that still has the template. Uses 1 AI email per lead ({{ $aiCapacity }} can be added now). Nothing is sent; you review them here first.</span>
                    @endif
                </div>
            @endif
            <ul class="divide-y divide-slate-100 text-[12.5px] max-h-[32rem] overflow-y-auto">
                @forelse(array_merge($ready, $skipped) as $r)
                    @php $f = $r['follow_up']; @endphp
                    <li class="px-4 py-2.5 flex items-start gap-3 {{ $r['ready'] ? '' : 'bg-slate-50 text-slate-500' }}">
                        <input type="checkbox" class="mt-0.5" aria-label="Include {{ $f->lead?->name ?? $f->contact?->displayName() }}" @if($r['ready']) name="follow_ups[]" value="{{ $f->id }}" data-pick @if(\App\Services\EmailTracking\FollowUpBulkWriter::needsWriting($r['draft'])) data-needs-ai @endif @checked($picked === null || in_array($f->id, (array) $picked)) @else disabled @endif>
                        <div class="min-w-0 flex-1">
                            <span class="font-medium {{ $r['ready'] ? 'text-gray-900' : '' }}">{{ $f->lead?->name ?? $f->contact?->displayName() ?? 'Lead' }}</span>
                            <span class="text-slate-500 break-all">· {{ $r['recipient'] ?: 'no email' }}</span>
                            <span class="{{ $f->isOverdue() ? 'text-red-600' : 'text-slate-500' }}">· due {{ $f->due_date->format('M j') }}</span>
                            @if(!$r['ready'])
                                <div class="text-[11.5px]">{{ $r['reason'] === \App\Services\Outreach\FollowUpCampaignService::WRITING ? '' : 'Skip: ' }}{{ $r['reason'] }}</div>
                            @elseif($isCustom)
                                <div class="text-[11.5px] text-slate-500">Your message below</div>
                            @else
                                <details class="mt-0.5">
                                    <summary class="cursor-pointer text-slate-700">{{ $r['subject'] }} <span class="ui-badge">{{ match(true) { !$r['draft'] => 'Template', $r['draft']->user_edited => 'Your written email', $r['draft']->prompt_version === \App\Services\EmailTracking\FollowUpDraftService::VERSION_AI => 'Written by AI', default => 'Template' } }}</span></summary>
                                    <pre class="mt-2 whitespace-pre-wrap break-words font-sans text-xs text-gray-700 bg-slate-50 border border-slate-200 rounded-lg p-3">{{ $r['body'] }}</pre>
                                    <a href="{{ route('user.email-follow-ups.compose', $f->id) }}" class="ui-link text-[11.5px]">Edit or write with AI</a>
                                </details>
                                @if($f->ai_status === 'failed')<div class="text-[11.5px] text-red-600">AI could not write this one: {{ $f->ai_error }}</div>@endif
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-slate-500">No follow-ups here.@if($scope === 'due') <a class="ui-link" href="{{ route('user.email-follow-ups.campaign', ['scope' => 'all', 'message' => $message, 'provider' => $provider]) }}">Show all open follow-ups</a>@endif</li>
                @endforelse
            </ul>
        </section>

        @if($canStart)
            <section class="ui-card p-4 space-y-3 text-[12.5px]">
                @if($isCustom)
                    <div>
                        <label for="subject" class="block font-medium text-slate-600 mb-1">Subject (optional)</label>
                        <input id="subject" name="subject" maxlength="200" value="{{ old('subject') }}" class="ui-field w-full" placeholder="Leave empty to use &quot;Re: &quot; + the subject of your earlier email">
                    </div>
                    <div>
                        <label for="body" class="block font-medium text-slate-600 mb-1">Message (plain text)</label>
                        <textarea id="body" name="body" rows="8" maxlength="10000" required class="ui-field w-full" placeholder="Hi @{{business_name|there}} team,&#10;&#10;…">{{ old('body') }}</textarea>
                        <p class="text-[11.5px] text-slate-500 mt-1"><code>@{{business_name}}</code> becomes each lead's business name.</p>
                    </div>
                @endif
                <p class="text-[11.5px] text-slate-500">Your name, postal address and an unsubscribe link are added to every email.</p>
                <div class="flex flex-wrap items-center gap-2">
                    <label for="interval">Pause between two emails</label>
                    <select id="interval" name="interval" class="ui-field !w-auto">
                        @foreach(\App\Services\Outreach\FolderSendService::INTERVALS as $m)<option value="{{ $m }}" @selected((int) old('interval', 3) === $m)>{{ $m }} minute{{ $m === 1 ? '' : 's' }}</option>@endforeach
                    </select>
                </div>
                <fieldset class="flex flex-wrap items-center gap-3">
                    <legend class="font-medium text-slate-600 mb-1">When to start</legend>
                    <label class="flex items-center gap-1.5"><input type="radio" name="start_mode" value="now" @checked($startMode !== 'schedule')> Start now</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="start_mode" value="schedule" @checked($startMode === 'schedule')> Schedule for later</label>
                    <span id="fuStartWrap" class="{{ $startMode === 'schedule' ? '' : 'hidden' }}">
                        <input type="datetime-local" id="fuStartAt" name="start_at" value="{{ old('start_at') }}" aria-label="Start sending on" class="ui-field !w-auto">
                        <span class="text-[11.5px] text-slate-500">Your time (<span data-tz-label>local</span>)</span>
                    </span>
                </fieldset>
                <label class="flex items-start gap-2 text-gray-800">
                    <input type="checkbox" name="confirm" value="1" required class="mt-0.5">
                    <span>I reviewed these emails and want them sent to the selected leads through {{ $providers[$provider] }}.</span>
                </label>
                <button type="submit" class="ui-btn" data-start><i class="fas fa-paper-plane"></i> <span data-start-label>Approve &amp; send</span> (<span data-count>{{ count($ready) }}</span>)</button>
                <p class="text-[11.5px] text-slate-500">You can stop at any time; emails not sent yet are then cancelled.</p>
            </section>
        @endif
    </form>
</div>

@push('scripts')
<script>
(() => {
    const form = document.getElementById('fuCampaign');
    const picks = [...form.querySelectorAll('[data-pick]')], all = document.getElementById('fuAll');
    const start = form.querySelector('[data-start]'), at = document.getElementById('fuStartAt');
    const local = ms => { const d = new Date(ms); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); };
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    form.querySelector('[data-tz-input]').value = tz;
    form.querySelectorAll('[data-tz-label]').forEach(s => s.textContent = tz || 'local');

    function refresh() {
        const n = picks.filter(p => p.checked).length;
        if (all) { all.checked = n === picks.length; all.indeterminate = n > 0 && n < picks.length; }
        const ai = form.querySelector('[data-ai-write]');
        if (ai) {
            const m = picks.filter(p => p.checked && p.hasAttribute('data-needs-ai')).length;
            ai.disabled = m === 0;
            ai.querySelector('[data-ai-count]').textContent = m;
        }
        if (!start) return;
        start.disabled = n === 0;
        form.querySelector('[data-count]').textContent = n;
        const later = form.querySelector('input[name=start_mode][value=schedule]').checked;
        document.getElementById('fuStartWrap').classList.toggle('hidden', !later);
        at.required = later;
        at.min = later ? local(Date.now() + 5 * 60000) : '';
        if (later && !at.value) at.value = local(Math.ceil((Date.now() + 1800000) / 3600000) * 3600000);
        form.querySelector('[data-start-label]').textContent = later ? 'Approve & schedule' : 'Approve & send';
    }
    all?.addEventListener('change', () => { picks.forEach(p => p.checked = all.checked); refresh(); });
    form.addEventListener('change', refresh);
    refresh();

    // AI progress: update the count, reload once everything is written
    const box = document.querySelector('[data-ai-status]');
    if (box) {
        const timer = setInterval(async () => {
            try {
                const r = await fetch(box.dataset.aiStatus, { headers: { Accept: 'application/json' } });
                if (!r.ok) return;
                const { waiting } = await r.json();
                box.querySelector('[data-ai-left]').textContent = waiting;
                if (waiting === 0) { clearInterval(timer); location.replace(location.href); }
            } catch (e) { /* try again on the next tick */ }
        }, 8000);
    }
})();
</script>
@endpush
@endsection
