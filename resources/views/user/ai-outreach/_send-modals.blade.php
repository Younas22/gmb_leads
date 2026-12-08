{{-- Gmail / Resend review-and-send modals for one approved draft. Expects $draft, $sendPreview, $resendPreview, $resendSenders. --}}
@if($draft && $resendPreview && $resendPreview['problems'] === [])
    {{-- Phase 5: Resend review / confirmation --}}
    <div id="resend-modal" class="{{ $errors->hasAny(['confirm_consent', 'sender_id']) ? '' : 'hidden' }} fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="resend-modal-title">
        <form method="POST" action="{{ route('user.email-sending.resend.send', $draft->id) }}" onsubmit="this.querySelector('button[type=submit]').disabled = true;" class="bg-white rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-xl">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="recipient" value="{{ $resendPreview['recipient'] }}">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3 shrink-0">
                <h2 id="resend-modal-title" class="text-lg font-semibold text-gray-900">Review before sending via Resend</h2>
                <button type="button" onclick="document.getElementById('resend-modal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 space-y-4 text-sm overflow-y-auto flex-1 min-h-0">
                <div>
                    <label for="sender_id" class="text-xs font-medium text-gray-500 uppercase">From (verified sender)</label>
                    <select id="sender_id" name="sender_id" class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                        @foreach($resendSenders as $s)<option value="{{ $s->id }}" @selected($s->id === $resendPreview['sender']?->id)>{{ $s->from_name }} &lt;{{ $s->from_email }}&gt;</option>@endforeach
                    </select>
                </div>
                <div>
                    <div class="text-xs font-medium text-gray-500 uppercase">{{ $resendPreview['mode'] === 'lead' ? 'To (saved lead, not an opted-in contact)' : 'To (opted-in contact)' }}</div>
                    <div class="text-gray-900">{{ $resendPreview['recipient'] }}</div>
                    @if($resendPreview['contact'])<div class="text-xs text-gray-500">Consent: {{ config('resend_user.consent_sources.' . $resendPreview['contact']->consent_source, $resendPreview['contact']->consent_source) }} · {{ $resendPreview['contact']->consent_at?->format('M j, Y') }}</div>@endif
                    @if($resendPreview['mode'] === 'lead')<div class="mt-1 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2 py-1.5">No consent record. Sent because you allowed one-to-one Resend emails to leads. Resend's policy does not allow cold outreach, so complaints can get your Resend account limited.</div>@endif
                </div>
                <div>
                    <div class="text-xs font-medium text-gray-500 uppercase">Subject</div>
                    <div class="text-gray-900 break-words">{{ $resendPreview['subject'] }}</div>
                </div>
                <div>
                    <div class="text-xs font-medium text-gray-500 uppercase mb-1">Message (exactly as it will be sent)</div>
                    <pre class="whitespace-pre-wrap break-words font-sans text-gray-800 bg-gray-50 border border-gray-200 rounded-lg p-3 max-h-56 overflow-y-auto">{{ $resendPreview['body'] }}</pre>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600" data-testid="resend-tracking">
                    Tracking for this sender's domain (set in Resend): opens <strong>{{ $resendPreview['tracking']['open'] ? 'on' : 'off' }}</strong>, clicks <strong>{{ $resendPreview['tracking']['click'] ? 'on' : 'off' }}</strong>.
                    CustomerNearMe link tracking is never added to Resend emails. Delivery, bounce and complaint updates come from Resend.
                </div>
                @if($resendPreview['mode'] === 'lead')
                    <label class="flex items-start gap-2 text-gray-800"><input type="checkbox" name="confirm_lead_outreach" value="1" required class="mt-0.5"><span>This person has not opted in. I am sending one relevant business email; it includes my postal address and an unsubscribe link, and I will respect any opt-out.</span></label>
                @else
                    <label class="flex items-start gap-2 text-gray-800"><input type="checkbox" name="confirm_consent" value="1" required class="mt-0.5"><span>This person opted in to receive emails from me, and the consent record above is accurate.</span></label>
                @endif
                <label class="flex items-start gap-2 text-gray-800"><input type="checkbox" name="confirm" value="1" required class="mt-0.5"><span>I have reviewed this email and want to send it through my Resend account.</span></label>
            </div>
            <div class="px-5 py-4 border-t border-gray-100 bg-white flex flex-col-reverse sm:flex-row sm:justify-end gap-2 shrink-0">
                <button type="button" onclick="document.getElementById('resend-modal').classList.add('hidden')" class="w-full sm:w-auto px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50">Cancel</button>
                <button type="submit" class="w-full sm:w-auto px-4 py-2 rounded-lg bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold"><i class="fas fa-paper-plane mr-1"></i> Send via Resend</button>
            </div>
        </form>
    </div>
@endif

@if($draft && $sendPreview)
    {{-- Final review / confirmation. Nothing is sent until the user ticks the box and confirms. --}}
    <div id="send-modal" class="{{ $errors->has('send') || $errors->has('recipient') || $errors->has('confirm') ? '' : 'hidden' }} fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="send-modal-title">
        <form method="POST" action="{{ route('user.email-sending.send', $draft->id) }}" onsubmit="this.querySelector('button[type=submit]').disabled = true;" class="bg-white rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-xl">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
            <input type="hidden" name="tracking_shown" value="{{ ($sendPreview['tracking']['enabled'] ?? false) ? '1' : '0' }}">
            <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3 shrink-0">
                <h2 id="send-modal-title" class="text-lg font-semibold text-gray-900">Review before sending</h2>
                <button type="button" onclick="document.getElementById('send-modal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <div class="p-5 space-y-4 text-sm overflow-y-auto flex-1 min-h-0">
                @foreach(['send', 'recipient', 'confirm'] as $k)
                    @error($k)<div class="bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-red-700" role="alert">{{ $message }}</div>@enderror
                @endforeach
                @if($sendPreview['problems'] !== [])
                    <ul class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 text-amber-800 list-disc list-inside">
                        @foreach($sendPreview['problems'] as $p)<li>{{ $p }}</li>@endforeach
                    </ul>
                @endif
                <div>
                    @php $gmailChoices = $sendPreview['accounts'] ?? collect(); @endphp
                    @if($gmailChoices->count() > 1)
                        <label for="connected_account_id" class="text-xs font-medium text-gray-500 uppercase">From (your Gmail)</label>
                        <select id="connected_account_id" name="connected_account_id" data-testid="send-from-select" class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg bg-white">
                            @foreach($gmailChoices as $acc)
                                <option value="{{ $acc->id }}" @selected((int) old('connected_account_id', $sendPreview['account']?->id) === $acc->id)>{{ $acc->email }}{{ $acc->is_default ? ' (default)' : '' }}{{ $acc->status !== 'active' ? ' (needs reconnect)' : '' }}</option>
                            @endforeach
                        </select>
                    @else
                        <div class="text-xs font-medium text-gray-500 uppercase">From</div>
                        <div class="text-gray-900" data-testid="send-from">{{ $sendPreview['account']?->email ?? 'No Gmail connected' }}</div>
                        @if($sendPreview['account'])<input type="hidden" name="connected_account_id" value="{{ $sendPreview['account']->id }}">@endif
                    @endif
                </div>
                <div>
                    <label for="recipient" class="text-xs font-medium text-gray-500 uppercase">To</label>
                    <input id="recipient" name="recipient" type="email" required maxlength="254" value="{{ old('recipient', $sendPreview['recipient']) }}"
                           class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-200 focus:border-orange-500">
                </div>
                <div>
                    <div class="text-xs font-medium text-gray-500 uppercase">Subject</div>
                    <div class="text-gray-900 break-words">{{ $sendPreview['subject'] }}</div>
                </div>
                <div>
                    <div class="text-xs font-medium text-gray-500 uppercase mb-1">Message (exactly as it will be sent)</div>
                    <pre class="whitespace-pre-wrap break-words font-sans text-gray-800 bg-gray-50 border border-gray-200 rounded-lg p-3 max-h-56 overflow-y-auto">{{ $sendPreview['body'] }}</pre>
                </div>
                {{-- Phase 4: exactly what link tracking will do to this email --}}
                <div class="rounded-lg border px-3 py-2 text-xs {{ ($sendPreview['tracking']['enabled'] ?? false) ? 'border-orange-200 bg-orange-50/60 text-gray-700' : 'border-gray-200 bg-gray-50 text-gray-600' }}" data-testid="tracking-disclosure">
                    @if(!($sendPreview['tracking']['enabled'] ?? false))
                        <i class="fas fa-link-slash mr-1"></i> Link tracking is off: links are sent exactly as shown.
                    @elseif($sendPreview['tracking']['links'] === [])
                        <i class="fas fa-link mr-1"></i> Link tracking is on, but this email has no web links to track. The text is sent exactly as shown, with an invisible image to record opens.
                    @else
                        <p class="font-medium text-gray-900"><i class="fas fa-link mr-1 text-orange-500"></i> Link tracking is on for {{ count($sendPreview['tracking']['links']) }} link(s)</p>
                        <p class="mt-1">In the sent email these links will point to a {{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'CustomerNearMe' }} tracking address that forwards straight to the same page. The text, subject and recipient do not change. The unsubscribe link is never tracked.</p>
                        <ul class="mt-1 list-disc list-inside break-all">
                            @foreach($sendPreview['tracking']['links'] as $link)<li>{{ $link }}</li>@endforeach
                        </ul>
                        <p class="mt-1 text-gray-500">Turn this off in Email Sending settings to send links unchanged.</p>
                    @endif
                </div>
                <p class="text-xs text-gray-500">Sent today: {{ $sendPreview['sent_today'] }} / {{ $sendPreview['daily_limit'] === -1 ? 'unlimited' : $sendPreview['daily_limit'] }}. To change the text, close this window, edit the draft and approve it again.</p>
                <label class="flex items-start gap-2 text-gray-800">
                    <input type="checkbox" name="confirm" value="1" required class="mt-0.5">
                    <span>I have reviewed this email, the facts in it are accurate, and I want to send it from my Gmail account.</span>
                </label>
            </div>
            <div class="px-5 py-4 border-t border-gray-100 bg-white flex flex-col-reverse sm:flex-row sm:justify-end gap-2 shrink-0">
                <button type="button" onclick="document.getElementById('send-modal').classList.add('hidden')" class="w-full sm:w-auto px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm hover:bg-gray-50">Cancel</button>
                <button type="submit" class="w-full sm:w-auto px-4 py-2 rounded-lg bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold"><i class="fas fa-paper-plane mr-1"></i> Send email</button>
            </div>
        </form>
    </div>
@endif
