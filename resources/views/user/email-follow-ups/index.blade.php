@extends('layouts.app')

@section('title', 'Follow-ups')

@section('content')
@include('user._ui-kit')
<div class="cnm-ui ui-page ui-stack !max-w-[1040px]">
    <div class="ui-head">
        <div class="ui-head-main">
            <span class="ui-head-icon"><i class="fas fa-bell"></i></span>
            <div class="min-w-0">
                <h1 class="ui-title">Follow-ups</h1>
                <p class="ui-sub">A timely follow-up is often what wins the deal. Click "Send follow-up" to write the email with AI or a template, then review and send it, or use a follow-up campaign to send many at once. Nothing is sent until you confirm it. Reminders are added 3 days after each email you send, or by hand from Email Analytics.</p>
            </div>
        </div>
        @if($canCampaign)
            <a href="{{ route('user.email-follow-ups.campaign', array_sum(array_column($stages, 'ready')) === 0 ? ['scope' => 'all'] : []) }}" class="ui-btn" data-testid="follow-up-campaign"><i class="fas fa-paper-plane"></i> Follow-up campaign</a>
        @endif
    </div>

    @include('user.email-follow-ups._stages', ['activeStage' => $stage, 'activeState' => $show,
        'stageUrl' => fn ($n, $state) => route('user.email-follow-ups.index', ['stage' => $n, 'show' => $state])])
    @if($show)
        <p class="text-[12.5px] text-slate-600">Showing: Follow-up {{ $stage }} · {{ \App\Services\EmailTracking\FollowUpStages::STATES[$show] }}. <a href="{{ route('user.email-follow-ups.index') }}" class="ui-link">Show all</a></p>
    @endif
    @if($hidden > 0)
        <p class="text-[12px] text-slate-500" data-testid="follow-ups-hidden">{{ $hidden }} reminder(s) hidden because the lead is converted, closed or not interested, or its email address unsubscribed, bounced or is on your do-not-email list.</p>
    @endif

    @if($campaigns->isNotEmpty())
        <section class="ui-card" data-testid="follow-up-campaigns">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-paper-plane"></i> Follow-up campaigns</h2></div>
            <ul class="divide-y divide-slate-100 text-[12.5px]">
                @foreach($campaigns as $c)
                    <li class="px-4 py-2.5 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-gray-900 font-medium">{{ $c->total }} follow-up(s) <span class="text-[11.5px] font-normal text-slate-500">· {{ \App\Models\LeadFolderSend::PROVIDERS[$c->provider] ?? $c->provider }} · {{ $c->created_at->format('M j, H:i') }}</span></span>
                        <span class="flex items-center gap-2"><span class="ui-badge">{{ $c->scheduledStart() ? 'Scheduled' : ucfirst($c->status) }}</span>
                        <a href="{{ route('user.folder-sends.show', $c->id) }}" class="ui-btn-light ui-sm">Open</a></span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @foreach(array_filter([['Ready', $ready, 'No follow-ups are due now.', 'fa-bell'], ['Upcoming', $upcoming, 'Nothing scheduled.', 'fa-calendar-day']], fn ($s) => $s[1] !== null) as [$title, $items, $empty, $icon])
        <section class="ui-card" data-testid="follow-ups-{{ strtolower($title) }}">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas {{ $icon }}"></i>{{ $title }} ({{ $items->total() }})</h2></div>
            <ul class="divide-y divide-slate-100">
                @forelse($items as $f)
                    <li class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[12.5px]">
                        <div class="min-w-0">
                            @if($f->saved_lead_id)
                                <a href="{{ route('user.email-analytics.lead', $f->saved_lead_id) }}" class="font-medium text-gray-900 hover:text-orange-600">{{ $f->lead?->name ?? 'Lead' }}</a>
                            @else
                                <span class="font-medium text-gray-900">{{ $f->contact?->displayName() ?? 'Contact' }}</span> <span class="text-[11.5px] text-slate-500">(contact)</span>
                            @endif
                            <span class="{{ $f->isOverdue() ? 'text-red-600' : 'text-slate-500' }} ml-1">· {{ $f->isOverdue() ? 'overdue, ' : '' }}{{ $f->due_date->isToday() ? 'today' : $f->due_date->format('D, M j, Y') }}</span>
                            <span class="ui-badge ml-1">Follow-up {{ $numbers[$f->id] ?? 1 }}</span>
                            @isset($inCampaign[$f->id])<span class="ui-badge ml-1">In a campaign</span>@endisset
                            @if($f->email)<div class="text-[11.5px] text-slate-500 break-words">Re: {{ $f->email->subject }}</div>@endif
                            @if($f->notes)<div class="text-[11.5px] text-slate-600 mt-0.5 break-words">{{ $f->notes }}</div>@endif
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 flex-shrink-0">
                            @if($f->saved_lead_id)
                                <a href="{{ route('user.email-follow-ups.compose', $f->id) }}" class="ui-btn ui-sm !bg-orange-500 hover:!bg-orange-600 !text-white !border-orange-500" data-testid="send-follow-up"><i class="fas fa-reply"></i> Send follow-up</a>
                            @endif
                            <form method="POST" action="{{ route('user.email-follow-ups.complete', $f->id) }}" class="flex items-center gap-1.5">@csrf
                                <input type="text" name="notes" maxlength="1000" placeholder="Outcome (optional)" aria-label="Outcome" class="ui-field ui-sm !w-40">
                                <button class="ui-btn ui-sm"><i class="fas fa-check"></i> Mark done</button>
                            </form>
                            <form method="POST" action="{{ route('user.email-follow-ups.cancel', $f->id) }}">@csrf
                                <button class="ui-btn-light ui-sm">Cancel</button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-5 text-center text-[12.5px] text-slate-500">{{ $empty }}</li>
                @endforelse
            </ul>
            @if($items->hasPages())<div class="ui-card-f">{{ $items->links() }}</div>@endif
        </section>
    @endforeach

    @if($done !== null)
        <section class="ui-card" data-testid="follow-ups-done">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-circle-check"></i> Done ({{ $done->total() }})</h2></div>
            <ul class="divide-y divide-slate-100">
                @forelse($done as $f)
                    <li class="px-4 py-2 text-[12.5px] flex flex-wrap justify-between gap-2">
                        <span class="min-w-0">
                            @if($f->saved_lead_id)
                                <a href="{{ route('user.email-analytics.lead', $f->saved_lead_id) }}" class="font-medium text-gray-900 hover:text-orange-600">{{ $f->lead?->name ?? 'Lead' }}</a>
                            @else
                                <span class="font-medium text-gray-900">{{ $f->contact?->displayName() ?? 'Contact' }}</span>
                            @endif
                            <span class="ui-badge ml-1">Follow-up {{ $numbers[$f->id] ?? 1 }}</span>
                        </span>
                        <span class="text-[11.5px] text-slate-500">Done{{ $f->completedBy ? ' by ' . $f->completedBy->name : '' }} · {{ ($f->completed_at ?? $f->updated_at)->format('M j, Y') }}</span>
                    </li>
                @empty
                    <li class="px-4 py-4 text-center text-[12.5px] text-slate-500">No follow-ups done yet.</li>
                @endforelse
            </ul>
            @if($done->hasPages())<div class="ui-card-f">{{ $done->links() }}</div>@endif
        </section>
    @endif

    @if($cancelled->isNotEmpty())
        <section class="ui-card" data-testid="follow-ups-cancelled">
            <div class="ui-card-h"><h2 class="ui-card-t"><i class="fas fa-ban"></i> Recently cancelled</h2></div>
            <ul class="divide-y divide-slate-100">
                @foreach($cancelled as $f)
                    <li class="px-4 py-2 text-[12.5px] flex flex-wrap justify-between gap-2">
                        <span><span class="font-medium text-gray-900">{{ $f->lead?->name ?? $f->contact?->displayName() ?? 'Lead' }}</span> <span class="text-slate-500">· due {{ $f->due_date->format('M j') }}</span></span>
                        <span class="text-[11.5px] text-slate-500">Cancelled{{ $f->cancel_reason && $f->cancel_reason !== 'user' ? ' (' . str_replace('_', ' ', $f->cancel_reason) . ')' : '' }} · {{ $f->updated_at->format('M j') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
