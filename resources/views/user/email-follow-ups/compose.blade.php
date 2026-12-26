@extends('layouts.app')

@section('title', 'Send follow-up')

@section('content')
@include('user._ui-kit')
@php
    $lead = $followUp->lead;
    $isOpen = $followUp->status === \App\Models\EmailFollowUp::OPEN;
    $sent = $outbound->contains(fn ($o) => in_array($o->status, \App\Models\OutboundEmail::ACTIVE_STATUSES, true));
@endphp
<div class="cnm-ui ui-page ui-stack !max-w-[1040px]">
    <a href="{{ route('user.email-follow-ups.index') }}" class="text-[12.5px] text-gray-600 hover:text-orange-600"><i class="fas fa-arrow-left mr-1"></i> Follow-ups</a>

    <div class="ui-head">
        <div class="ui-head-main">
            <span class="ui-head-icon"><i class="fas fa-reply"></i></span>
            <div class="min-w-0">
                <h1 class="ui-title">Follow up with {{ $lead?->name ?? 'this lead' }}</h1>
                <p class="ui-sub">
                    Reminder for {{ $followUp->due_date->format('D, M j, Y') }}{{ $lead?->email ? ' · ' . $lead->email : '' }}.
                    Write the email, approve it, then send it. Nothing is sent until you confirm.
                </p>
            </div>
        </div>
    </div>

    @if(session('success'))<div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-[13px] text-green-800" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[13px] text-red-800" role="alert">{{ session('error') }}</div>@endif
    @if($isOpen && $lead?->isFinished())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-900" role="status">This lead is converted, closed or not interested, so it does not need a follow-up.</div>
    @endif
    @if($isOpen && ($blockedAddress = \App\Models\EmailFollowUp::blockedAddresses($followUp->owner_user_id, [(string) $lead?->email])))
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-900" role="status">{{ reset($blockedAddress) }} It does not need a follow-up.</div>
    @endif
    @if(!$isOpen)
        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-[13px] text-slate-700">This reminder is {{ $followUp->status === 'completed' ? 'done' : 'cancelled' }}.</div>
    @endif

    <div class="grid lg:grid-cols-5 gap-4">
        {{-- Left: the earlier email --}}
        <section class="ui-card lg:col-span-2 self-start">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-envelope"></i> Your earlier email</h2></div>
            <div class="p-4 text-[12.5px]">
                @if($previous)
                    <p class="text-slate-500">Sent {{ $previous->sent_at?->format('M j, Y') ?? '' }} to {{ $previous->to_email }}</p>
                    <p class="font-semibold text-gray-900 mt-1 break-words">{{ $previous->subject }}</p>
                    @if($previousBody !== '')
                        <pre class="mt-2 whitespace-pre-wrap break-words font-sans text-slate-700 bg-slate-50 border border-slate-200 rounded-lg p-3 max-h-80 overflow-y-auto">{{ $previousBody }}</pre>
                    @endif
                @else
                    <p class="text-slate-500">No earlier email was sent from the app to this lead. The follow-up will be a general check-in.</p>
                @endif
                @if($followUp->notes)<p class="mt-3 text-slate-600"><span class="font-medium text-gray-900">Note:</span> {{ $followUp->notes }}</p>@endif
            </div>
        </section>

        {{-- Right: write / edit / send --}}
        <div class="lg:col-span-3 space-y-4">
            @if($isOpen && !$sent)
                <section class="ui-card" data-testid="follow-up-options">
                    <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-pen-to-square"></i> {{ $draft ? 'Write it again' : 'How do you want to write it?' }}</h2></div>
                    <div class="p-4 grid sm:grid-cols-2 gap-3">
                        <form method="POST" action="{{ route('user.email-follow-ups.compose.write', $followUp->id) }}" class="rounded-xl border border-orange-200 bg-orange-50/50 p-3 flex flex-col">
                            @csrf <input type="hidden" name="mode" value="ai">
                            <p class="text-[13px] font-semibold text-gray-900"><i class="fas fa-wand-magic-sparkles text-orange-500 mr-1"></i> A · Write with AI</p>
                            <p class="text-[11.5px] text-slate-600 mt-1 flex-1">AI reads your earlier email and writes a short, polite follow-up in your language and tone. Uses 1 AI email draft from your monthly limit.</p>
                            @if($aiReason)
                                <p class="text-[11.5px] text-amber-800 mt-2">{{ $aiReason }}</p>
                            @else
                                <button type="submit" class="ui-btn ui-sm mt-2 justify-center" data-testid="follow-up-ai" onclick="this.disabled=true;this.form.submit();this.innerHTML='<i class=\'fas fa-spinner fa-spin\'></i> Writing…'"><i class="fas fa-wand-magic-sparkles"></i> {{ $draft ? 'Rewrite with AI' : 'Write with AI' }}</button>
                            @endif
                        </form>
                        <form method="POST" action="{{ route('user.email-follow-ups.compose.write', $followUp->id) }}" class="rounded-xl border border-slate-200 p-3 flex flex-col">
                            @csrf <input type="hidden" name="mode" value="template">
                            <p class="text-[13px] font-semibold text-gray-900"><i class="fas fa-file-lines text-slate-500 mr-1"></i> B · Use a template</p>
                            <p class="text-[11.5px] text-slate-600 mt-1 flex-1">A ready, polite follow-up that mentions your earlier email, with your signature. Free, no AI used.</p>
                            <button type="submit" class="ui-btn-light ui-sm mt-2 justify-center" data-testid="follow-up-template"><i class="fas fa-file-lines"></i> {{ $draft ? 'Replace with template' : 'Use template' }}</button>
                        </form>
                    </div>
                    @if($draft)<p class="px-4 pb-3 -mt-1 text-[11px] text-slate-500">Writing it again replaces the text below.</p>@endif
                </section>
            @endif

            @if($draft)
                <section class="ui-card" data-testid="follow-up-draft">
                    <div class="ui-card-h flex items-center justify-between gap-2">
                        <h2 class="ui-card-t"><i class="fas fa-envelope-open-text"></i> Follow-up email</h2>
                        <span class="text-[11px] px-2 py-0.5 rounded-full border {{ $draft->review_status === 'approved' ? 'bg-green-50 text-green-700 border-green-200' : 'bg-orange-50 text-orange-700 border-orange-200' }}">
                            {{ $draft->review_status === 'approved' ? 'Approved' : 'Draft' }} · {{ $draft->prompt_version === \App\Services\EmailTracking\FollowUpDraftService::VERSION_AI ? 'AI' : 'Template' }}
                        </span>
                    </div>
                    <form method="POST" action="{{ route('user.email-follow-ups.compose.save', $followUp->id) }}" class="p-4 space-y-3">
                        @csrf @method('PUT')
                        @if($errors->hasAny(['subject', 'body']))<div class="bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-[12.5px] text-red-700" role="alert">{{ $errors->first('subject') ?: $errors->first('body') }}</div>@endif
                        <fieldset @disabled($sent) class="space-y-3">
                            <div>
                                <label for="fu-subject" class="block text-[12px] font-medium text-gray-800 mb-1">Subject</label>
                                <input id="fu-subject" name="subject" type="text" maxlength="200" required value="{{ old('subject', $draft->subject) }}" class="ui-field">
                            </div>
                            <div>
                                <label for="fu-body" class="block text-[12px] font-medium text-gray-800 mb-1">Message</label>
                                <textarea id="fu-body" name="body" rows="12" maxlength="10000" required class="ui-field !h-auto leading-relaxed">{{ old('body', $draft->body) }}</textarea>
                            </div>
                        </fieldset>
                        @unless($sent)
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="submit" class="ui-btn" data-testid="follow-up-approve"><i class="fas fa-check"></i> {{ $draft->review_status === 'approved' ? 'Save changes' : 'Save & approve' }}</button>
                                <span class="text-[11.5px] text-slate-500">Approving does not send anything. You review it once more before sending.</span>
                            </div>
                        @endunless
                    </form>

                    @if($draft->review_status === 'approved')
                        @if(!$canSend)
                            <p class="mx-4 mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[12.5px] text-amber-800">To send from the app, add the Email sending add-on on the Subscription page. Or copy the text above and send it from your own email, then mark the reminder done.</p>
                        @else
                            @include('user.ai-outreach._send-panels')
                        @endif
                        <p class="mx-4 mb-4 text-[11.5px] text-slate-500"><i class="fas fa-circle-info mr-1"></i>When this email is sent, the reminder is marked done automatically.</p>
                    @endif
                </section>
            @endif
        </div>
    </div>
</div>

@if($draft)
    @include('user.ai-outreach._send-modals')
@endif
@endsection
