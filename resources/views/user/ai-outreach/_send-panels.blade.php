{{-- Gmail / Resend send panels for one draft. Expects $draft, $outbound, $sendPreview, $resendPreview. Used by AI Outreach and follow-ups. --}}
                    {{-- Phase 3: individual Gmail sending (approved drafts only, always user-confirmed) --}}
                    @if($outbound->isNotEmpty() || $sendPreview || $errors->has('send'))
                        <div class="mx-5 mb-5 border border-orange-100 bg-orange-50/40 rounded-xl p-4" id="gmail-send">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-semibold text-gray-900 flex items-center gap-2"><i class="fab fa-google text-orange-500"></i> Send via Gmail</h3>
                                <a href="{{ route('user.email-sending.index') }}" class="text-xs text-orange-700 hover:underline">Sending history</a>
                            </div>

                            @if($errors->has('send'))
                                <div class="mt-3 bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-sm text-red-700" role="alert">{{ $errors->first('send') }}</div>
                            @endif

                            @foreach($outbound as $o)
                                <div class="mt-2 text-sm text-gray-700" data-testid="outbound-status">
                                    <span class="font-medium">{{ $o->label() }}</span> to {{ $o->to_email }}
                                    <span class="text-xs text-gray-500">· {{ ($o->sent_at ?? $o->updated_at)?->format('M d, H:i') }}</span>
                                    @if($o->status === 'failed' && $o->error_message)<div class="text-xs {{ $o->outcome_unknown ? 'text-amber-700' : 'text-red-600' }}">{{ $o->error_message }}</div>@endif
                                </div>
                            @endforeach

                            @if($sendPreview)
                                @php $blocking = $sendPreview['problems']; @endphp
                                @if($blocking !== [])
                                    <ul class="mt-3 text-sm text-amber-800 list-disc list-inside space-y-0.5">
                                        @foreach($blocking as $p)<li>{{ $p }}</li>@endforeach
                                    </ul>
                                @endif
                                @if(!$outbound->contains(fn ($o) => in_array($o->status, \App\Models\OutboundEmail::ACTIVE_STATUSES, true)))
                                    <button type="button" onclick="document.getElementById('send-modal').classList.remove('hidden')"
                                            class="mt-3 inline-flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg bg-orange-500 hover:bg-orange-600 text-white">
                                        <i class="fas fa-paper-plane"></i> Review & send
                                    </button>
                                @endif
                            @endif
                        </div>
                    @endif

                    {{-- Phase 5: Resend (opted-in contacts only, always user-confirmed) --}}
                    @if($resendPreview || $errors->has('resend_send'))
                        <div class="mx-5 mb-5 border border-gray-200 bg-white rounded-xl p-4" id="resend-send">
                            <h3 class="text-sm font-semibold text-gray-900 flex items-center gap-2"><i class="fas fa-envelope-circle-check text-orange-500"></i> Send via Resend</h3>
                            @if(($resendPreview['mode'] ?? null) === 'lead' && $resendPreview['problems'] === [])
                                <p class="text-xs text-amber-800 mt-1">One-to-one email to this saved lead (not an opted-in contact). Allowed because you switched on Resend emails to leads; Resend's policy does not allow cold outreach, so complaints can limit your Resend account.</p>
                            @else
                                <p class="text-xs text-gray-500 mt-1">Only for people who opted in to your emails (Resend does not allow cold outreach). For a first contact with a business from your leads, use Gmail, or allow one-to-one Resend emails to leads in Email Sending → Resend.</p>
                            @endif
                            @if($errors->has('resend_send'))
                                <div class="mt-3 bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-sm text-red-700" role="alert">{{ $errors->first('resend_send') }}</div>
                            @endif
                            @foreach($outbound->where('provider', 'resend') as $o)
                                <div class="mt-2 text-sm text-gray-700" data-testid="resend-status">
                                    <span class="font-medium">{{ $o->label() }}</span> to {{ $o->to_email }} · <span class="text-xs text-gray-500">Delivery: {{ $o->deliveryLabel() }}</span>
                                    @if($o->status === 'failed' && $o->error_message)<div class="text-xs {{ $o->outcome_unknown ? 'text-amber-700' : 'text-red-600' }}">{{ $o->error_message }}</div>@endif
                                </div>
                            @endforeach
                            @if($resendPreview)
                                @if($resendPreview['problems'] !== [])
                                    <ul class="mt-3 text-sm text-amber-800 list-disc list-inside space-y-0.5" data-testid="resend-problems">
                                        @foreach($resendPreview['problems'] as $p)<li>{{ $p }}</li>@endforeach
                                    </ul>
                                @endif
                                @if($resendPreview['problems'] === [] && !$outbound->contains(fn ($o) => in_array($o->status, \App\Models\OutboundEmail::ACTIVE_STATUSES, true)))
                                    <button type="button" onclick="document.getElementById('resend-modal').classList.remove('hidden')"
                                            class="mt-3 inline-flex items-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg border border-orange-300 text-orange-700 bg-orange-50 hover:bg-orange-100">
                                        <i class="fas fa-paper-plane"></i> Review & send via Resend
                                    </button>
                                @endif
                            @endif
                        </div>
                    @endif
