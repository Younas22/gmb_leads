@extends('layouts.app')

@section('title', 'Subscription')

@section('content')
@include('user._ui-kit')
<style>
    .sub-page { font-family: 'Poppins', ui-sans-serif, system-ui, sans-serif; }
    .sub-plans ul.space-y-4 > * + * { margin-top: .5rem; }
    .sub-plans ul.mb-8 { margin-bottom: 1.1rem; font-size: 13px; }
    .sub-plans ul svg.w-5 { width: 1rem; height: 1rem; margin-right: .5rem; }
    .sub-plans ul svg.w-4 { width: .875rem; height: .875rem; margin-right: .5rem; }
</style>
<div class="sub-page cnm-ui">
        <!-- Free Trial Banner -->
        @if($currentPlan && $currentPlan['subscription']->is_trial)
            @php $trialEndTs = $currentPlan['subscription']->created_at->addDays(3)->timestamp; @endphp
            <div class="max-w-[1180px] mx-auto px-4 lg:px-6 mt-4">
                <div class="bg-orange-50 border border-orange-200 px-4 py-3 rounded-xl">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-hourglass-half text-orange-500 text-xl flex-shrink-0 mt-1"></i>
                            <div>
                                <p class="font-semibold text-[13px] text-orange-800 mb-1.5">Free Trial Active — Time Remaining</p>
                                <div class="flex items-center gap-2">
                                    <div class="bg-white border border-orange-200 rounded-lg px-2 py-1 text-center min-w-[44px]">
                                        <div id="trial-cd-days" class="text-lg font-bold text-orange-600 leading-none">—</div>
                                        <div class="text-xs font-semibold text-orange-400 uppercase tracking-wide mt-0.5">days</div>
                                    </div>
                                    <span class="text-orange-400 font-bold">:</span>
                                    <div class="bg-white border border-orange-200 rounded-lg px-2 py-1 text-center min-w-[44px]">
                                        <div id="trial-cd-hrs" class="text-lg font-bold text-orange-600 leading-none">—</div>
                                        <div class="text-xs font-semibold text-orange-400 uppercase tracking-wide mt-0.5">hrs</div>
                                    </div>
                                    <span class="text-orange-400 font-bold">:</span>
                                    <div class="bg-white border border-orange-200 rounded-lg px-2 py-1 text-center min-w-[44px]">
                                        <div id="trial-cd-min" class="text-lg font-bold text-orange-600 leading-none">—</div>
                                        <div class="text-xs font-semibold text-orange-400 uppercase tracking-wide mt-0.5">min</div>
                                    </div>
                                    <span class="text-orange-400 font-bold">:</span>
                                    <div class="bg-white border border-orange-200 rounded-lg px-2 py-1 text-center min-w-[44px]">
                                        <div id="trial-cd-sec" class="text-lg font-bold text-orange-600 leading-none">—</div>
                                        <div class="text-xs font-semibold text-orange-400 uppercase tracking-wide mt-0.5">sec</div>
                                    </div>
                                </div>
                                <p class="text-[11.5px] text-orange-700 mt-1.5">Upgrade before the timer hits zero to keep your leads, AI tools and campaigns running without a break.</p>
                            </div>
                        </div>
                        <a href="#pricing-plans" class="ui-btn flex-shrink-0">
                            Upgrade Now
                        </a>
                    </div>
                </div>
            </div>
            <script>
            (function() {
                var endTs = {{ $trialEndTs }} * 1000;
                function pad(n) { return n < 10 ? '0' + n : '' + n; }
                function tick() {
                    var diff = Math.floor((endTs - Date.now()) / 1000);
                    if (diff <= 0) {
                        ['days','hrs','min','sec'].forEach(function(id) {
                            var el = document.getElementById('trial-cd-' + id);
                            if (el) el.textContent = '00';
                        });
                        var badge = document.getElementById('trial-badge-text');
                        if (badge) badge.textContent = 'Expired';
                        return;
                    }
                    var d = Math.floor(diff / 86400);
                    var h = Math.floor((diff % 86400) / 3600);
                    var m = Math.floor((diff % 3600) / 60);
                    var s = diff % 60;
                    var dEl = document.getElementById('trial-cd-days');
                    var hEl = document.getElementById('trial-cd-hrs');
                    var mEl = document.getElementById('trial-cd-min');
                    var sEl = document.getElementById('trial-cd-sec');
                    if (dEl) dEl.textContent = d;
                    if (hEl) hEl.textContent = pad(h);
                    if (mEl) mEl.textContent = pad(m);
                    if (sEl) sEl.textContent = pad(s);
                    var badge = document.getElementById('trial-badge-text');
                    if (badge) badge.textContent = d + 'd ' + pad(h) + 'h ' + pad(m) + 'm left';
                    setTimeout(tick, 1000);
                }
                tick();
            })();
            </script>
        @endif

        <!-- Flash Messages -->
        @if(session('payment_success'))
        <div class="max-w-[1180px] mx-auto px-4 lg:px-6 mt-4">
            <div class="ui-note is-ok items-center">
                <svg class="w-5 h-5 mr-3 flex-shrink-0 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                <div>
                    <strong>Payment Submitted!</strong> We've received your payment screenshot. Our team will verify it and activate your subscription shortly.
                </div>
            </div>
        </div>
        @endif

        <div class="ui-page">
            <div class="ui-head mb-3.5">
                <div class="ui-head-main">
                    <span class="ui-head-icon"><i class="fas fa-crown"></i></span>
                    <div class="min-w-0">
                        <h1 class="ui-title">Subscription</h1>
                        <p class="ui-sub">Your plan, usage and invoices in one place. Upgrade any time to unlock more leads, AI audits and email drafts.</p>
                    </div>
                </div>
            </div>
            <!-- Current Plan Overview -->
            @php
                // The row that applies to this user: admin "Custom features" first, else the package.
                // Locked rows (package or per-user) are shown as Locked with the admin's message, like the sidebar.
                $featureRows    = app(\App\Services\FeatureOverrides::class);
                $subRow         = fn (string $key) => $currentPlan ? $featureRows->row($currentPlan['subscription'], $key) : null;
                $lockOf         = fn (string $key) => \App\Services\FeatureOverrides::lockMessageOf($subRow($key));
                $openRow        = fn (string $key) => (($r = $subRow($key)) && empty($r->is_locked)) ? $r : null;
                $dailyLimit     = $openRow('daily_leads_limit');
                $exportLeads    = $openRow('export_leads');
                $maxDevices     = $openRow('max_devices');
                $prioritySupport= $openRow('priority_support');
                $unlimitedMap   = $openRow('unlimited_map_scraping');
            @endphp
            <div class="ui-card mb-5 overflow-hidden">
                <!-- Header -->
                <div class="px-4 py-3 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2.5 border-b border-slate-100">
                    <div class="flex items-center flex-wrap gap-2">
                        <h3 class="text-[15px] font-semibold text-gray-900">Current Plan</h3>
                        @if($currentPlan)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold
                                {{ $currentPlan['is_active'] ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' }}">
                                <i class="fas {{ $currentPlan['subscription']->is_trial ? 'fa-clock' : ($currentPlan['package']->price > 0 ? 'fa-crown' : 'fa-gift') }} mr-1.5 text-xs"></i>
                                {{ $currentPlan['package']->name }}
                                @if($currentPlan['is_pending']) &nbsp;· Pending @endif
                            </span>
                            @if($currentPlan['subscription']->is_trial)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">
                                    <i class="fas fa-hourglass-half mr-1 text-xs"></i>
                                    <span id="trial-badge-text">...</span>
                                </span>
                            @elseif($currentPlan['package']->billing_type === 'yearly')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">Yearly</span>
                            @elseif($currentPlan['package']->billing_type === 'monthly' && $currentPlan['package']->price > 0)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">Monthly</span>
                            @endif
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">
                                <i class="fas fa-gift mr-1.5 text-xs"></i>No Active Plan
                            </span>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        @if($currentPlan && $currentPlan['end_date'])
                            <span class="text-xs text-gray-400">
                                @if($currentPlan['subscription']->is_trial)
                                    Trial ends <strong class="text-orange-600">{{ $currentPlan['end_date']->format('M d, Y') }}</strong>
                                @else
                                    Renews <strong class="text-gray-600">{{ $currentPlan['end_date']->format('M d, Y') }}</strong>
                                @endif
                            </span>
                        @endif
                        @if(!$currentPlan || $currentPlan['package']->price == 0)
                            <a href="#pricing-plans" class="ui-btn ui-sm">
                                <i class="fas fa-arrow-up mr-1 text-xs"></i>Upgrade Now
                            </a>
                        @endif
                    </div>
                </div>

                @if($currentPlan && $currentPlan['is_active'] && \App\Support\AddonCatalog::availableFor($currentPlan['package']))
                    @php
                        $mySub = $currentPlan['subscription'];
                        $myAddonQty = \App\Support\AddonCatalog::quantities($mySub);
                        $myMonthsLeft = \App\Support\AddonCatalog::monthsLeft($mySub);
                        $myFmt = function ($v) { $v = (float) $v; return number_format($v, floor($v) == $v ? 0 : 2); };
                    @endphp
                    <!-- Paid add-ons for the current plan: buy once or many times; units add up -->
                    <div class="px-4 py-3 border-b border-slate-100" id="plan-addons">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <p class="text-[13px] font-semibold text-gray-900"><i class="fas fa-puzzle-piece text-orange-500 mr-1.5"></i>Add-ons</p>
                            <p class="text-[11.5px] text-gray-400">Monthly limits reset every month{{ $currentPlan['end_date'] ? ' · active until ' . $currentPlan['end_date']->format('M d, Y') : '' }} · Used up a limit? Add more any time.</p>
                        </div>
                        <div class="grid sm:grid-cols-3 gap-2.5">
                            @foreach(\App\Support\AddonCatalog::all() as $adKey => $adon)
                                @php
                                    $adActive = $myAddonQty[$adKey]['active'] ?? 0;
                                    $adPending = $myAddonQty[$adKey]['pending'] ?? 0;
                                    $adMonthly = \App\Services\CurrencyHelper::convert(\App\Support\AddonCatalog::monthlyPrice($adKey), $currency);
                                    // One unit for the rest of this plan (monthly price x months left)
                                    $adUnit = \App\Services\CurrencyHelper::convert(\App\Support\AddonCatalog::priceForRunning($adKey, $mySub, 1), $currency);
                                @endphp
                                <div class="rounded-xl border p-3 flex flex-col {{ $adActive ? 'border-green-300 bg-green-50/40' : 'border-slate-200' }}" data-testid="addon-{{ $adKey }}">
                                    <div class="flex items-start justify-between gap-2">
                                        <span class="text-[13px] font-semibold text-gray-900">{{ $adon['name'] }}</span>
                                        <span class="text-[12px] font-bold text-orange-500 whitespace-nowrap">+{{ $currency['symbol'] }}{{ $myFmt($adMonthly) }}<span class="font-medium text-gray-500">/month</span></span>
                                    </div>
                                    <p class="text-[11px] text-gray-400 mt-0.5">Per unit:</p>
                                    <ul class="mt-0.5 mb-2 space-y-0.5 text-[11.5px] text-gray-500">
                                        @foreach(\App\Support\AddonCatalog::lines($adKey) as [$adLine, $adVal])
                                            <li><i class="fas fa-check text-[9px] text-orange-400 mr-1"></i>{{ $adLine }}@if($adVal): <strong class="text-gray-700">{{ $adVal }}</strong>@endif</li>
                                        @endforeach
                                    </ul>
                                    @if($adActive)
                                        <div class="mb-2 rounded-lg bg-green-100 text-green-800 px-2.5 py-1.5 text-[11.5px]" data-testid="addon-{{ $adKey }}-active">
                                            <p class="font-semibold"><i class="fas fa-circle-check mr-1"></i>Active{{ $adActive > 1 ? ' × ' . $adActive : '' }}</p>
                                            @if($adActive > 1)
                                                <p class="mt-0.5">You now get: {{ collect(\App\Support\AddonCatalog::lines($adKey, $adActive))->filter(fn ($l) => $l[1])->map(fn ($l) => $l[0] . ' ' . $l[1])->implode(' · ') }}</p>
                                            @endif
                                        </div>
                                    @endif
                                    @if($adPending)
                                        <p class="mb-2 rounded-lg bg-yellow-100 text-yellow-800 px-2.5 py-1.5 text-[11.5px] font-semibold"><i class="fas fa-clock mr-1"></i>{{ $adPending }} unit{{ $adPending > 1 ? 's' : '' }} waiting for approval</p>
                                    @endif
                                    <div class="mt-auto flex items-center gap-2" data-addon-buy="{{ $adKey }}" data-unit="{{ $adUnit }}" data-name="{{ $adon['name'] }}" data-selected="0">
                                        <div class="inline-flex items-center rounded-lg border border-slate-200 bg-white" role="group" aria-label="Quantity">
                                            <button type="button" class="w-7 h-8 text-slate-500 hover:text-slate-900" onclick="addonQty(this, -1)" aria-label="Less">−</button>
                                            <span class="addon-qty w-6 text-center text-[13px] font-semibold text-gray-900" data-testid="addon-{{ $adKey }}-qty">1</span>
                                            <button type="button" class="w-7 h-8 text-slate-500 hover:text-slate-900" onclick="addonQty(this, 1)" aria-label="More">+</button>
                                        </div>
                                        <button type="button" class="addon-select ui-btn ui-sm flex-1 justify-center" aria-pressed="false" data-testid="addon-{{ $adKey }}-select"
                                                onclick="toggleAddonSelect(this.closest('[data-addon-buy]'))">
                                            <i class="fas fa-plus mr-1 text-xs"></i><span class="addon-select-label">{{ $adActive || $adPending ? 'Add more' : 'Add' }}</span> · <span class="addon-price">{{ $currency['symbol'] }}{{ $myFmt($adUnit) }}</span>
                                        </button>
                                    </div>
                                    <p class="mt-1 text-[10.5px] text-gray-400">{{ $myMonthsLeft > 1 ? 'For the ' . $myMonthsLeft . ' months left on your plan' : 'Until your plan ends' }}</p>
                                </div>
                            @endforeach
                        </div>
                        {{-- One payment for everything selected above --}}
                        <div id="addon-cart" class="hidden mt-3 rounded-xl border border-orange-200 bg-orange-50 px-3 py-2.5 flex flex-col sm:flex-row sm:items-center gap-2" data-testid="addon-cart">
                            <div class="flex-1 min-w-0 text-[12.5px] text-gray-700">
                                <span class="font-semibold text-gray-900">Selected:</span> <span id="addon-cart-items"></span>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-[14px] font-bold text-gray-900">Total <span id="addon-cart-total" class="text-orange-600"></span></span>
                                <button type="button" class="ui-btn-dark ui-sm" onclick="payAddonCart()" data-testid="addon-cart-pay"><i class="fas fa-credit-card mr-1 text-xs"></i>Pay once</button>
                            </div>
                        </div>
                    </div>
                    <script>
                        // Add-on cards: select one or more add-ons (each with a quantity), then pay ONE amount for all
                        (function () {
                            var symbol = @js($currency['symbol']);
                            var fmt = function (v) { return symbol + (Math.round(v * 100) / 100).toLocaleString(undefined, {maximumFractionDigits: 2}); };
                            var boxes = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-addon-buy]')); };
                            var qtyOf = function (box) { return parseInt(box.querySelector('.addon-qty').textContent, 10) || 1; };

                            function refresh() {
                                var picked = boxes().filter(function (b) { return b.dataset.selected === '1'; });
                                var total = 0;
                                var names = picked.map(function (b) {
                                    var q = qtyOf(b);
                                    total += parseFloat(b.dataset.unit) * q;
                                    return b.dataset.name + (q > 1 ? ' × ' + q : '');
                                });
                                document.getElementById('addon-cart').classList.toggle('hidden', picked.length === 0);
                                document.getElementById('addon-cart-items').textContent = names.join(', ');
                                document.getElementById('addon-cart-total').textContent = fmt(total);
                            }

                            window.addonQty = function (btn, step) {
                                var box = btn.closest('[data-addon-buy]'), el = box.querySelector('.addon-qty');
                                el.textContent = Math.max(1, Math.min({{ \App\Support\AddonCatalog::MAX_QUANTITY }}, qtyOf(box) + step));
                                box.querySelector('.addon-price').textContent = fmt(parseFloat(box.dataset.unit) * qtyOf(box));
                                refresh();
                            };

                            window.toggleAddonSelect = function (box) {
                                var on = box.dataset.selected !== '1';
                                box.dataset.selected = on ? '1' : '0';
                                var btn = box.querySelector('.addon-select');
                                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                                btn.classList.toggle('!bg-orange-500', on);
                                btn.classList.toggle('!text-white', on);
                                btn.classList.toggle('!border-orange-500', on);
                                btn.querySelector('i').className = (on ? 'fas fa-check' : 'fas fa-plus') + ' mr-1 text-xs';
                                var label = btn.querySelector('.addon-select-label');
                                if (!label.dataset.off) label.dataset.off = label.textContent;
                                label.textContent = on ? 'Selected' : label.dataset.off;
                                refresh();
                            };

                            window.payAddonCart = function () {
                                var keys = [], qty = {}, total = 0, names = [];
                                boxes().forEach(function (b) {
                                    if (b.dataset.selected !== '1') return;
                                    var q = qtyOf(b);
                                    keys.push(b.dataset.addonBuy);
                                    qty[b.dataset.addonBuy] = q;
                                    total += parseFloat(b.dataset.unit) * q;
                                    names.push(b.dataset.name + (q > 1 ? ' × ' + q : ''));
                                });
                                if (!keys.length) return;
                                openAddonPayment(keys, (keys.length > 1 ? 'Add-ons: ' : '') + names.join(', '), Math.round(total * 100) / 100, qty);
                            };
                        })();
                    </script>
                @endif

                @if($currentPlan)
                <!-- Feature Stats -->
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-gray-100">
                    <!-- Daily Leads Limit -->
                    <div class="px-4 py-3">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-7 h-7 rounded-lg bg-orange-50 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-map-marker-alt text-orange-500 text-xs"></i>
                            </div>
                            <span class="text-xs font-medium text-gray-500">Daily Leads Limit</span>
                        </div>
                        @if($dlLock = $lockOf('daily_leads_limit'))
                            <div class="mt-2">@include('user._lock-badge', ['message' => $dlLock])</div>
                        @else
                        <div class="mt-2">
                            @if($usageData['daily_leads']['unlimited'])
                                <span class="text-[17px] font-bold text-gray-800"><i class="fas fa-infinity mr-1 text-green-500"></i>Unlimited</span>
                            @elseif($dailyLimit)
                                <span class="text-[17px] font-bold {{ $usageData['daily_leads']['percentage'] >= 85 ? 'text-red-600' : 'text-gray-800' }}">
                                    {{ number_format($usageData['daily_leads']['used']) }}
                                </span>
                                <span class="text-sm text-gray-500">/ {{ number_format((int)$dailyLimit->feature_value) }} today</span>
                            @else
                                <span class="text-[17px] font-bold text-gray-400">—</span>
                            @endif
                        </div>
                        @if(!$usageData['daily_leads']['unlimited'] && $dailyLimit)
                            <div class="w-full bg-gray-100 rounded-full h-1.5 mt-2 mb-1">
                                <div class="h-1.5 rounded-full {{ $usageData['daily_leads']['percentage'] >= 85 ? 'bg-red-500' : 'bg-orange-400' }}"
                                     style="width: {{ min($usageData['daily_leads']['percentage'], 100) }}%"></div>
                            </div>
                            <p class="text-xs {{ $usageData['daily_leads']['percentage'] >= 85 ? 'text-red-500' : 'text-gray-400' }} mt-1">
                                {{ number_format($usageData['daily_leads']['remaining']) }} remaining today
                            </p>
                        @else
                            <p class="text-xs text-gray-400 mt-1">No daily limit on your plan</p>
                        @endif
                        @endif
                    </div>

                    <!-- Export Leads -->
                    <div class="px-4 py-3">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-7 h-7 rounded-lg bg-green-50 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-download text-green-500 text-xs"></i>
                            </div>
                            <span class="text-xs font-medium text-gray-500">Export Leads</span>
                        </div>
                        @if($exportLock = $lockOf('export_leads'))
                            <div class="mt-2">@include('user._lock-badge', ['message' => $exportLock])</div>
                        @else
                        <div class="mt-2">
                            @if($exportLeads && $exportLeads->feature_value === 'unlimited')
                                <span class="text-[17px] font-bold text-gray-800">Unlimited</span>
                            @elseif($exportLeads && $exportLeads->feature_value !== 'false')
                                <span class="text-[17px] font-bold text-gray-800">{{ number_format((int)$exportLeads->feature_value) }}</span>
                                <span class="text-sm text-gray-500">/mo</span>
                            @else
                                <span class="text-[17px] font-bold text-gray-400">Not included</span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-1">CSV / Excel downloads</p>
                        @endif
                    </div>

                    <!-- Devices Access -->
                    <div class="px-4 py-3">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-7 h-7 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-laptop text-blue-500 text-xs"></i>
                            </div>
                            <span class="text-xs font-medium text-gray-500">Devices Access</span>
                        </div>
                        @if($devicesLock = $lockOf('max_devices'))
                            <div class="mt-2">@include('user._lock-badge', ['message' => $devicesLock])</div>
                        @else
                        <div class="mt-2">
                            @if($maxDevices)
                                <span class="text-[17px] font-bold text-gray-800">{{ $myDevices->count() }}</span>
                                <span class="text-sm text-gray-500">/ {{ ($maxDevices->is_unlimited || $maxDevices->feature_value === 'unlimited') ? '∞' : $maxDevices->feature_value }} {{ (int)$maxDevices->feature_value === 1 ? 'Device' : 'Devices' }}</span>
                            @else
                                <span class="text-[17px] font-bold text-gray-400">—</span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Simultaneous logins</p>
                        @endif
                    </div>

                    <!-- Priority Support -->
                    <div class="px-4 py-3">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-7 h-7 rounded-lg bg-purple-50 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-headset text-purple-500 text-xs"></i>
                            </div>
                            <span class="text-xs font-medium text-gray-500">Priority Support</span>
                        </div>
                        <div class="mt-2 flex items-center gap-2">
                            @if($supportLock = $lockOf('priority_support'))
                                @include('user._lock-badge', ['message' => $supportLock])
                            @elseif(\App\Services\PlanFeatures::enabled($user, 'priority_support'))
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-green-100 text-green-700 text-sm font-semibold">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                    Included
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-gray-100 text-gray-500 text-sm font-semibold">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                    Not included
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Fast-track support response</p>
                    </div>
                </div>

                <!-- AI & email usage (this plan) -->
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-gray-100 border-t border-gray-100" data-testid="ai-email-usage">
                    @foreach($featureUsage as [$label, $icon, $used, $limit, $period, $tileLock])
                        <div class="px-4 py-3">
                            <div class="flex items-center gap-2 mb-1">
                                <div class="w-7 h-7 rounded-lg bg-orange-50 flex items-center justify-center flex-shrink-0"><i class="fas {{ $icon }} text-orange-500 text-xs"></i></div>
                                <span class="text-xs font-medium text-gray-500">{{ $label }}</span>
                            </div>
                            <div class="mt-2">
                                @if($tileLock)
                                    @include('user._lock-badge', ['message' => $tileLock])
                                @elseif($limit === 0)
                                    <span class="text-[17px] font-bold text-gray-400">Not included</span>
                                @elseif($limit === -1)
                                    <span class="text-[17px] font-bold text-gray-800">{{ number_format($used) }}</span>
                                    <span class="text-sm text-gray-500">/ <i class="fas fa-infinity text-green-500"></i> {{ $period }}</span>
                                @else
                                    @php $pct = $limit > 0 ? min(100, (int) round($used / $limit * 100)) : 0; @endphp
                                    <span class="text-[17px] font-bold {{ $pct >= 85 ? 'text-red-600' : 'text-gray-800' }}">{{ number_format($used) }}</span>
                                    <span class="text-sm text-gray-500">/ {{ number_format($limit) }} {{ $period }}</span>
                                    <div class="w-full bg-gray-100 rounded-full h-1.5 mt-2"><div class="h-1.5 rounded-full {{ $pct >= 85 ? 'bg-red-500' : 'bg-orange-400' }}" style="width: {{ $pct }}%"></div></div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <!-- Active Features Row -->
                <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-100 flex flex-wrap gap-1.5">
                    @foreach(collect(\App\Support\PlanFeatureCatalog::FEATURES)->filter(fn ($m) => $m[2] === 'bool')->map(fn ($m) => $m[0]) as $key => $label)
                        @if($featLock = $lockOf($key))
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 text-slate-500 text-xs font-medium" title="{{ $featLock }}" data-testid="locked-feature">
                                <i class="fas fa-lock text-[9px]" aria-hidden="true"></i>
                                {{ $label }} <span class="sr-only">(locked: {{ $featLock }})</span>
                            </span>
                        @elseif(\App\Services\PlanFeatures::enabled($user, $key))
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white border border-green-200 text-green-700 text-xs font-medium">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                {{ $label }}
                            </span>
                        @endif
                    @endforeach
                </div>

                <!-- My Devices -->
                @if($myDevices->count() > 0)
                <div class="px-4 py-3 border-t border-slate-100">
                    <h4 class="text-[12px] font-semibold text-gray-700 mb-2">My Registered Devices</h4>
                    <div class="space-y-2">
                        @foreach($myDevices as $device)
                        <div class="flex items-center justify-between bg-gray-50 rounded-lg px-3 py-2">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-laptop text-blue-400 text-sm"></i>
                                <span class="text-sm text-gray-700">{{ $device->device_name ?: 'Unknown Device' }}</span>
                            </div>
                            <span class="text-xs text-gray-400">Registered {{ $device->created_at->format('M d, Y') }}</span>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif

                @else
                <!-- No Plan -->
                <div class="px-4 py-6 text-center">
                    <div class="ui-empty-i">
                        <i class="fas fa-box-open text-gray-400 text-xl"></i>
                    </div>
                    <p class="text-gray-600 font-medium mb-1">No active plan yet</p>
                    <p class="text-[12.5px] text-slate-500 mb-3">Pick a plan below and start finding, qualifying and contacting leads today.</p>
                    <a href="#pricing-plans" class="ui-btn ui-sm">
                        View Plans
                    </a>
                </div>
                @endif
            </div>

            <!-- Pricing Plans -->
            <div class="mb-5 sub-plans scroll-mt-4" id="pricing-plans">
                <div class="text-center">
                    <h3 class="text-[19px] font-bold text-gray-900">Choose Your Plan</h3>
                    <p class="text-[12.5px] text-slate-500 mt-0.5">Every plan includes the Chrome extension. Higher plans add more daily leads, AI website audits, AI email drafts and email sending.</p>
                </div>

                @php
                    $featureLabels = [
                        'unlimited_map_scraping'  => 'Unlimited Map Scraping',
                        'daily_leads_limit'       => 'Daily Leads Limit',
                        'basic_business_signals'  => 'Basic Business Signals',
                        'contact_ready_leads'     => 'Contact-Ready Leads',
                        'email_scraping'          => 'Email Scraping',
                        'social_media_scraping'   => 'Social Media Scraping',
                        'website_extraction'      => 'Website Extraction',
                        'latest_review_insights'  => 'Latest Review Insights',
                        'advanced_review_filters' => 'Advanced Review Filters',
                        'export_leads'            => 'Export Leads',
                        'max_devices'             => 'Devices Access',
                        'priority_support'        => 'Priority Support',
                    ];
                    $boolFeatures = [
                        'unlimited_map_scraping', 'basic_business_signals', 'contact_ready_leads',
                        'email_scraping', 'social_media_scraping', 'website_extraction',
                        'latest_review_insights', 'advanced_review_filters', 'priority_support',
                    ];
                    $intelligenceFeatures = [
                        'unlimited_map_scraping', 'basic_business_signals', 'contact_ready_leads',
                        'email_scraping', 'social_media_scraping', 'website_extraction',
                        'latest_review_insights', 'advanced_review_filters',
                    ];
                    $hideFromCards = $intelligenceFeatures;
                    $monthlyPlans = $availablePlans->filter(fn($p) => $p->billing_type === 'monthly');
                    $yearlyPlans  = $availablePlans->filter(fn($p) => $p->price == 0 || $p->billing_type === 'yearly');
                @endphp

                <!-- Monthly / Yearly Billing Toggle -->
                <div class="flex justify-center mb-5 mt-3">
                    <div class="inline-flex items-center bg-gray-100 rounded-full p-1 gap-1">
                        <button id="sub-billing-monthly-btn" onclick="subSwitchBilling('monthly')"
                                class="sub-billing-btn px-4 py-1.5 rounded-full text-[13px] font-semibold transition-colors bg-orange-500 text-white cursor-pointer">
                            Monthly
                        </button>
                        <button id="sub-billing-yearly-btn" onclick="subSwitchBilling('yearly')"
                                class="sub-billing-btn px-4 py-1.5 rounded-full text-[13px] font-semibold transition-colors text-gray-600 hover:text-gray-900 cursor-pointer flex items-center gap-2">
                            Yearly
                            <span class="bg-green-100 text-green-700 text-xs font-bold px-2 py-0.5 rounded-full">Save 2 months</span>
                        </button>
                    </div>
                </div>

                {{-- Monthly Grid --}}
                <div id="sub-billing-monthly-grid">
                    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 max-w-5xl mx-auto pt-2">
                        @forelse($monthlyPlans as $package)
                        @php
                            $isCurrentPlan = $currentPlan && $currentPlan['package']->id === $package->id;
                            $borderClass   = $isCurrentPlan ? 'border-green-500 !border-2' : ($package->is_popular ? 'border-orange-500' : 'border-slate-200');
                        @endphp
                        <div class="rounded-2xl p-5 flex flex-col relative text-[13px] {{ $package->is_popular ? 'bg-[#111827] text-white ring-2 ring-orange-500' : 'bg-white border ' . $borderClass . ' hover:border-orange-300 transition-colors' }}">
                            @if($isCurrentPlan)
                                <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-green-500 text-white px-3 py-0.5 rounded-full text-[11.5px] font-semibold whitespace-nowrap">Your Active Plan</div>
                            @elseif($package->is_popular)
                                <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-orange-500 text-white px-3 py-0.5 rounded-full text-[11.5px] font-semibold">Most Popular</div>
                            @endif
                            <div class="text-center mb-4">
                                <h3 class="text-[16px] font-semibold {{ $package->is_popular ? '' : 'text-gray-900' }} mb-0.5">{{ $package->name }}</h3>
                                @if($package->description)
                                    <p class="text-[12px] {{ $package->is_popular ? 'opacity-75' : 'text-gray-500' }} mb-2">{{ $package->description }}</p>
                                @endif
                                <div class="text-[28px] leading-tight font-bold {{ $package->is_popular ? '' : 'text-gray-900' }}">
                                    @if($package->price == 0)
                                        {{ $currency['symbol'] }}0<span class="text-[13px] font-medium {{ $package->is_popular ? 'opacity-80' : 'text-gray-500' }}">/month</span>
                                    @else
                                        {{ $currency['symbol'] }}{{ number_format(\App\Services\CurrencyHelper::convert((float)$package->price, $currency), 2) }}<span class="text-[13px] font-medium {{ $package->is_popular ? 'opacity-80' : 'text-gray-500' }}">/month</span>
                                    @endif
                                </div>
                            </div>
                            @include('partials.pricing-features', compact('package', 'boolFeatures', 'featureLabels', 'hideFromCards'))
                            @if($isCurrentPlan)
                                @if($package->price == 0 || !$currentPlan['is_active'])
                                    <button class="w-full bg-gray-200 text-gray-500 py-2.5 rounded-lg text-[13px] font-semibold cursor-not-allowed">
                                        {{ $currentPlan['is_pending'] ? 'Payment Pending' : 'Current Plan' }}
                                    </button>
                                @else
                                    <button onclick="openPaymentModal(this.dataset.packageId, this.dataset.packageName, this.dataset.packagePrice)"
                                            data-package-id="{{ $package->id }}" data-package-name="{{ e($package->name) }}"
                                            data-package-price="{{ \App\Services\CurrencyHelper::convert((float)$package->price, $currency) }}"
                                            data-currency-symbol="{{ $currency['symbol'] }}"
                                            title="Submit next month's payment now — your access continues without interruption once approved."
                                            class="w-full bg-green-600 hover:bg-green-700 text-white py-2.5 rounded-lg text-[13px] font-semibold transition-colors">
                                        <i class="fas fa-rotate mr-1"></i> Renew Plan
                                    </button>
                                @endif
                            @elseif($package->price == 0)
                                <form method="POST" action="{{ route('user.subscription.apply-free') }}">
                                    @csrf
                                    <input type="hidden" name="package_id" value="{{ $package->id }}">
                                    <button type="submit"
                                            class="w-full {{ $package->is_popular ? 'bg-orange-500 text-white hover:bg-orange-600' : 'border border-orange-500 text-orange-600 hover:bg-orange-500 hover:text-white' }} py-2.5 rounded-lg text-[13px] font-semibold transition-colors">
                                        Select Free Plan
                                    </button>
                                </form>
                            @else
                                <button onclick="openPaymentModal(this.dataset.packageId, this.dataset.packageName, this.dataset.packagePrice)"
                                        data-package-id="{{ $package->id }}" data-package-name="{{ e($package->name) }}"
                                        data-package-price="{{ \App\Services\CurrencyHelper::convert((float)$package->price, $currency) }}"
                                        data-currency-symbol="{{ $currency['symbol'] }}"
                                        class="w-full {{ $package->is_popular ? 'bg-orange-500 text-white hover:bg-orange-600' : 'border border-orange-500 text-orange-600 hover:bg-orange-500 hover:text-white' }} py-2.5 rounded-lg text-[13px] font-semibold transition-colors">
                                    Get Started
                                </button>
                            @endif
                        </div>
                        @empty
                            <div class="col-span-3 text-center py-8"><p class="text-gray-500">No packages available.</p></div>
                        @endforelse
                    </div>
                </div>

                {{-- Yearly Grid --}}
                <div id="sub-billing-yearly-grid" class="hidden">
                    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 max-w-5xl mx-auto pt-2">
                        @forelse($yearlyPlans as $package)
                        @php
                            $isCurrentPlan = $currentPlan && $currentPlan['package']->id === $package->id;
                            $borderClass   = $isCurrentPlan ? 'border-green-500 !border-2' : ($package->is_popular ? 'border-orange-500' : 'border-slate-200');
                        @endphp
                        <div class="rounded-2xl p-5 flex flex-col relative text-[13px] {{ $package->is_popular ? 'bg-[#111827] text-white ring-2 ring-orange-500' : 'bg-white border ' . $borderClass . ' hover:border-orange-300 transition-colors' }}">
                            @if($isCurrentPlan)
                                <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-green-500 text-white px-3 py-0.5 rounded-full text-[11.5px] font-semibold whitespace-nowrap">Your Active Plan</div>
                            @elseif($package->is_popular)
                                <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2 bg-orange-500 text-white px-3 py-0.5 rounded-full text-[11.5px] font-semibold">Most Popular</div>
                            @endif
                            <div class="text-center mb-4">
                                <h3 class="text-[16px] font-semibold {{ $package->is_popular ? '' : 'text-gray-900' }} mb-0.5">{{ $package->name }}</h3>
                                @if($package->description)
                                    <p class="text-[12px] {{ $package->is_popular ? 'opacity-75' : 'text-gray-500' }} mb-2">{{ $package->description }}</p>
                                @endif
                                <div class="text-[28px] leading-tight font-bold {{ $package->is_popular ? '' : 'text-gray-900' }}">
                                    @if($package->price == 0)
                                        {{ $currency['symbol'] }}0<span class="text-[13px] font-medium {{ $package->is_popular ? 'opacity-80' : 'text-gray-500' }}">/month</span>
                                    @else
                                        {{ $currency['symbol'] }}{{ number_format(\App\Services\CurrencyHelper::convert((float)$package->price / 12, $currency), 2) }}<span class="text-[13px] font-medium {{ $package->is_popular ? 'opacity-80' : 'text-gray-500' }}">/mo</span>
                                    @endif
                                </div>
                                @if($package->billing_type === 'yearly' && $package->price > 0)
                                    <div class="text-[12px] {{ $package->is_popular ? 'opacity-70' : 'text-gray-500' }} mt-0.5">
                                        billed {{ $currency['symbol'] }}{{ number_format(\App\Services\CurrencyHelper::convert((float)$package->price, $currency), 2) }}/year
                                    </div>
                                @endif
                            </div>
                            @include('partials.pricing-features', compact('package', 'boolFeatures', 'featureLabels', 'hideFromCards'))
                            @if($isCurrentPlan)
                                @if($package->price == 0 || !$currentPlan['is_active'])
                                    <button class="w-full bg-gray-200 text-gray-500 py-2.5 rounded-lg text-[13px] font-semibold cursor-not-allowed">
                                        {{ $currentPlan['is_pending'] ? 'Payment Pending' : 'Current Plan' }}
                                    </button>
                                @else
                                    <button onclick="openPaymentModal(this.dataset.packageId, this.dataset.packageName, this.dataset.packagePrice)"
                                            data-package-id="{{ $package->id }}" data-package-name="{{ e($package->name) }}"
                                            data-package-price="{{ \App\Services\CurrencyHelper::convert((float)$package->price, $currency) }}"
                                            data-currency-symbol="{{ $currency['symbol'] }}"
                                            title="Submit next month's payment now — your access continues without interruption once approved."
                                            class="w-full bg-green-600 hover:bg-green-700 text-white py-2.5 rounded-lg text-[13px] font-semibold transition-colors">
                                        <i class="fas fa-rotate mr-1"></i> Renew Plan
                                    </button>
                                @endif
                            @elseif($package->price == 0)
                                <form method="POST" action="{{ route('user.subscription.apply-free') }}">
                                    @csrf
                                    <input type="hidden" name="package_id" value="{{ $package->id }}">
                                    <button type="submit"
                                            class="w-full {{ $package->is_popular ? 'bg-orange-500 text-white hover:bg-orange-600' : 'border border-orange-500 text-orange-600 hover:bg-orange-500 hover:text-white' }} py-2.5 rounded-lg text-[13px] font-semibold transition-colors">
                                        Select Free Plan
                                    </button>
                                </form>
                            @else
                                <button onclick="openPaymentModal(this.dataset.packageId, this.dataset.packageName, this.dataset.packagePrice)"
                                        data-package-id="{{ $package->id }}" data-package-name="{{ e($package->name) }}"
                                        data-package-price="{{ \App\Services\CurrencyHelper::convert((float)$package->price, $currency) }}"
                                        data-currency-symbol="{{ $currency['symbol'] }}"
                                        class="w-full {{ $package->is_popular ? 'bg-orange-500 text-white hover:bg-orange-600' : 'border border-orange-500 text-orange-600 hover:bg-orange-500 hover:text-white' }} py-2.5 rounded-lg text-[13px] font-semibold transition-colors">
                                    Get Started
                                </button>
                            @endif
                        </div>
                        @empty
                            <div class="col-span-3 text-center py-8"><p class="text-gray-500">No packages available.</p></div>
                        @endforelse
                    </div>
                </div>

                <!-- Everything Included by Plan -->
                @if($availablePlans->count() > 0)
                <div class="mt-8">
                    <div class="text-center mb-4">
                        <p class="text-[11px] font-bold text-orange-500 uppercase tracking-widest mb-1">What's Included</p>
                        <h3 class="text-[19px] font-bold text-gray-900 mb-1">Everything Included by Plan</h3>
                        <p class="text-[12.5px] text-gray-500 max-w-xl mx-auto">Each plan unlocks deeper business data and more AI. See exactly what you get at every tier.</p>
                    </div>

                    <div class="max-w-5xl mx-auto overflow-x-auto ui-card">
                        <table class="w-full">
                            <thead>
                                <tr class="border-b border-slate-200 bg-slate-50">
                                    <th class="text-left py-2.5 px-4 text-[11px] font-semibold text-gray-500 uppercase tracking-wider w-2/5">Feature</th>
                                    @foreach($monthlyPlans as $package)
                                        <th class="text-center py-2.5 px-3 w-1/5">
                                            <span class="text-[13px] font-bold {{ $package->is_popular ? 'text-orange-600' : 'text-gray-900' }}">{{ $package->name }}</span>
                                            <div class="text-xs text-gray-400 mt-0.5">
                                                @if($package->price == 0)
                                                    Free
                                                @else
                                                    {{ $currency['symbol'] }}{{ number_format(\App\Services\CurrencyHelper::convert((float)$package->price, $currency), 2) }}/mo
                                                @endif
                                            </div>
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $intelligenceLabels = \App\Support\PlanFeatureCatalog::comparisonRows();
                                @endphp
                                @foreach($intelligenceLabels as $featureKey => $meta)
                                @if($meta['type'] === 'group')
                                    <tr class="bg-gray-50"><td colspan="{{ 1 + $monthlyPlans->count() }}" class="py-2 px-4 text-[11px] font-bold text-gray-700 uppercase tracking-wider">{{ $meta['name'] }}</td></tr>
                                    @continue
                                @endif
                                    <tr class="border-b border-gray-100 hover:bg-gray-50/50 transition-colors">
                                        <td class="py-2 px-4">
                                            <div class="font-medium text-gray-900 text-[13px]">{{ $meta['name'] }}</div>
                                            <div class="text-[11px] text-gray-400">{{ $meta['desc'] }}</div>
                                        </td>
                                        @foreach($monthlyPlans as $package)
                                            @php
                                                $val = \App\Support\PlanFeatureCatalog::legacyValue($package, $featureKey);
                                            @endphp
                                            <td class="text-center py-2 px-3">
                                                @if($adCell = \App\Support\PlanFeatureCatalog::addonCell($package, $featureKey))
                                                    <span class="inline-flex flex-col items-center gap-0.5" title="{{ \App\Support\AddonCatalog::name($adCell['addon']) }} add-on">
                                                        @if($adCell['value'] !== 'true')<span class="text-xs font-semibold text-gray-800">{{ $adCell['value'] === 'unlimited' ? 'Unlimited' : number_format((int) $adCell['value']) . $adCell['suffix'] }}</span>@endif
                                                        <span class="px-2 py-0.5 rounded-full bg-orange-50 border border-orange-200 text-orange-700 text-[10.5px] font-semibold whitespace-nowrap">+ Add-on</span>
                                                    </span>
                                                @elseif(\App\Support\PlanFeatureCatalog::isLocked($package, $featureKey))
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-orange-50 border border-orange-200 text-orange-700 text-[11px] font-semibold whitespace-nowrap" title="Coming soon"><i class="far fa-clock text-[9px]" aria-hidden="true"></i>Soon</span>
                                                @elseif($meta['type'] === 'bool')
                                                    @if($val === 'true')
                                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-green-100">
                                                            <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                                                            </svg>
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-gray-100">
                                                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                            </svg>
                                                        </span>
                                                    @endif
                                                @else
                                                    @if(!$val || $val === 'false')
                                                        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-gray-100">
                                                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                            </svg>
                                                        </span>
                                                    @elseif($val === 'unlimited')
                                                        <span class="inline-flex items-center justify-center px-3 py-1 rounded-full bg-green-100 text-green-700 text-xs font-semibold">Unlimited</span>
                                                    @else
                                                        <span class="text-sm font-semibold text-gray-800">
                                                            @if($featureKey === 'max_devices')
                                                                {{ $val }} {{ (int)$val === 1 ? 'Device' : 'Devices' }}
                                                            @else
                                                                {{ number_format((int)$val) }}{{ $meta['suffix'] }}
                                                            @endif
                                                        </span>
                                                    @endif
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @endif
            </div>

            <!-- Billing History -->
            <div class="ui-card p-4">
                <h3 class="ui-card-t mb-2.5">
                    <i class="fas fa-receipt"></i>Billing History
                </h3>
                @if($billingHistory && $billingHistory->count() > 0)
                    <div class="space-y-2">
                        @foreach($billingHistory as $payment)
                            @php
                                $invoiceDate   = ($payment->paid_at ?? $payment->created_at)->format('M d, Y');
                                $invoiceDateFull = ($payment->paid_at ?? $payment->created_at)->format('d F Y');
                                $packageName   = $payment->subscription->package->name ?? 'Subscription';
                                $payMethodName = $payment->paymentMethod->name ?? '';
                                $currency      = $payment->currency ?? 'PKR';
                                $amount        = number_format($payment->amount, 2);
                                $invoiceNo     = 'INV-' . str_pad($payment->id, 6, '0', STR_PAD_LEFT);
                                $screenshot    = $payment->screenshot ?? '';
                                $status        = $payment->status ?? 'paid';
                                $billingType   = optional(optional($payment->subscription)->package)->billing_type ?? '';
                            @endphp
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between px-3 py-2.5 bg-slate-50 border border-slate-100 rounded-xl gap-2.5">
                                <div class="flex items-center gap-3">
                                    <div class="ui-head-icon !w-8 !h-8 !text-[13px]">
                                        <i class="fas fa-file-invoice-dollar"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-semibold text-gray-800">{{ $packageName }}</p>
                                        <p class="text-xs text-gray-500">
                                            {{ $invoiceNo }} &bull; {{ $invoiceDate }}
                                            @if($payMethodName) &bull; {{ $payMethodName }} @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3 sm:flex-shrink-0">
                                    <div class="text-right">
                                        <p class="text-sm font-bold text-gray-800">{{ $currency }} {{ $amount }}</p>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold
                                            {{ $status === 'approved' || $status === 'paid' ? 'bg-green-100 text-green-700' : ($status === 'pending' ? 'bg-yellow-100 text-yellow-700' : 'bg-gray-100 text-gray-600') }}">
                                            {{ ucfirst($status) }}
                                        </span>
                                    </div>
                                    <button type="button"
                                        onclick="openInvoiceModal({
                                            invoiceNo: '{{ $invoiceNo }}',
                                            date: '{{ $invoiceDateFull }}',
                                            package: '{{ addslashes($packageName) }}',
                                            billingType: '{{ $billingType }}',
                                            method: '{{ addslashes($payMethodName) }}',
                                            currency: '{{ $currency }}',
                                            amount: '{{ $amount }}',
                                            status: '{{ $status }}',
                                            screenshot: '{{ $screenshot ? asset('public/' . $screenshot) : '' }}',
                                            customerName: '{{ addslashes(auth()->user()->first_name . ' ' . auth()->user()->last_name) }}',
                                            customerEmail: '{{ auth()->user()->email }}'
                                        })"
                                        class="ui-btn-light ui-sm">
                                        <i class="fas fa-eye text-xs"></i>
                                        View Invoice
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="ui-empty">
                        <div class="ui-empty-i"><i class="fas fa-receipt"></i></div>
                        <p class="text-sm text-gray-500">No billing history yet</p>
                        <p class="text-xs text-gray-400">Your payment history will appear here</p>
                    </div>
                @endif
            </div>

            <!-- Invoice Modal -->
            <div id="invoiceModal" class="fixed inset-0 z-50 flex items-center justify-center hidden" style="background:rgba(17,24,39,0.55);backdrop-filter:blur(3px);">
                <div style="width:100%;max-width:600px;margin:0 16px;max-height:94vh;display:flex;flex-direction:column;border-radius:12px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.25);">

                    <!-- Modal chrome bar -->
                    <div style="background:#fff;display:flex;align-items:center;justify-content:space-between;padding:14px 24px;border-bottom:1px solid #f3f4f6;flex-shrink:0;">
                        <span style="font-size:14px;font-weight:700;color:#111827;display:flex;align-items:center;gap:8px;">
                            <i class="fas fa-file-invoice" style="color:#ea580c;"></i> Payment Invoice
                        </span>
                        <button onclick="closeInvoiceModal()" style="background:none;border:none;font-size:22px;color:#9ca3af;cursor:pointer;line-height:1;padding:0;" onmouseover="this.style.color='#374151'" onmouseout="this.style.color='#9ca3af'">&times;</button>
                    </div>

                    <!-- Scrollable invoice body -->
                    <div style="overflow-y:auto;flex:1;background:#f9fafb;">
                        <div id="invoicePrintArea" style="background:#f9fafb;padding:16px;">
                            <div style="max-width:520px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">

                                <!-- Header -->
                                <div style="padding:18px 32px 14px;text-align:center;border-bottom:1px solid #f3f4f6;">
                                    <img src="https://customernearme.com/public/images/logo/logo_1770443906.png"
                                         alt="CustomerNearMe"
                                         style="height:36px;object-fit:contain;display:inline-block;">
                                    <p style="margin:5px 0 0;font-size:10px;color:#9ca3af;font-weight:500;letter-spacing:1.5px;text-transform:uppercase;">Payment Invoice</p>
                                </div>

                                <!-- Body -->
                                <div style="padding:18px 32px;">

                                    <!-- Customer + Invoice meta side by side -->
                                    <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px;gap:12px;">
                                        <div>
                                            <p style="font-size:10px;color:#9ca3af;font-weight:500;letter-spacing:1px;text-transform:uppercase;margin:0 0 3px;">Bill To</p>
                                            <p id="inv-customer-name" style="font-size:13px;font-weight:700;color:#111827;margin:0;"></p>
                                            <p id="inv-customer-email" style="font-size:11px;color:#6b7280;margin:2px 0 0;word-break:break-all;"></p>
                                        </div>
                                        <div style="text-align:right;flex-shrink:0;">
                                            <p id="inv-number" style="font-size:12px;font-weight:700;color:#111827;margin:0;"></p>
                                            <p id="inv-date" style="font-size:11px;color:#6b7280;margin:2px 0 0;"></p>
                                        </div>
                                    </div>

                                    <!-- Info Box -->
                                    <div style="background:#fff7ed;border-left:3px solid #ea580c;padding:10px 14px;margin-bottom:14px;border-radius:0 6px 6px 0;">
                                        <table style="width:100%;border-collapse:collapse;font-size:12px;">
                                            <tr>
                                                <td style="padding:3px 0;color:#6b7280;width:40%;">Plan</td>
                                                <td id="inv-package" style="padding:3px 0;color:#111827;font-weight:600;text-align:right;"></td>
                                            </tr>
                                            <tr id="inv-billing-row">
                                                <td style="padding:3px 0;color:#6b7280;">Billing Cycle</td>
                                                <td id="inv-billing" style="padding:3px 0;color:#111827;font-weight:600;text-align:right;text-transform:capitalize;"></td>
                                            </tr>
                                            <tr>
                                                <td style="padding:3px 0;color:#6b7280;">Payment Method</td>
                                                <td id="inv-method" style="padding:3px 0;color:#111827;font-weight:600;text-align:right;"></td>
                                            </tr>
                                            <tr>
                                                <td style="padding:3px 0;color:#6b7280;">Status</td>
                                                <td style="padding:3px 0;text-align:right;">
                                                    <span id="inv-status" style="font-size:11px;font-weight:700;"></span>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>

                                    <!-- Total row -->
                                    <div style="display:flex;justify-content:space-between;align-items:center;border-top:2px solid #f3f4f6;padding-top:12px;margin-bottom:12px;">
                                        <span style="font-size:13px;font-weight:700;color:#111827;">Total Amount Paid</span>
                                        <span id="inv-amount" style="font-size:20px;font-weight:800;color:#ea580c;"></span>
                                    </div>

                                    <!-- Screenshot link -->
                                    <div id="inv-screenshot-wrap" style="display:none;margin-bottom:10px;">
                                        <a id="inv-screenshot" href="#" target="_blank"
                                           style="display:inline-flex;align-items:center;gap:5px;font-size:12px;color:#ea580c;font-weight:600;text-decoration:none;">
                                            <i class="fas fa-image"></i> View Payment Screenshot
                                        </a>
                                    </div>

                                    <p style="font-size:11px;color:#9ca3af;margin:0;">
                                        Questions? Contact our support team. This is a computer-generated invoice.
                                    </p>
                                </div>

                                <!-- Footer -->
                                <div style="background:#f9fafb;padding:12px 32px;text-align:center;border-top:1px solid #f3f4f6;">
                                    <p style="font-size:13px;font-weight:700;color:#111827;margin:0 0 2px;">{{ config('app.name') }}</p>
                                    <p style="font-size:11px;color:#9ca3af;margin:0 0 8px;">Professional GMB Lead Generation</p>
                                    <p style="font-size:10px;color:#9ca3af;margin:0;">
                                        &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
                                    </p>
                                </div>

                            </div>
                        </div>
                    </div>

                    <!-- Actions bar -->
                    <div style="background:#fff;display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:14px 24px;border-top:1px solid #f3f4f6;flex-shrink:0;">
                        <button onclick="closeInvoiceModal()" style="background:none;border:1px solid #e5e7eb;padding:9px 18px;border-radius:8px;font-size:13px;font-weight:500;color:#6b7280;cursor:pointer;" onmouseover="this.style.background='#f9fafb'" onmouseout="this.style.background='none'">Close</button>
                        <button onclick="printInvoice()" style="background:#ea580c;border:none;padding:9px 20px;border-radius:8px;font-size:13px;font-weight:600;color:#fff;cursor:pointer;display:inline-flex;align-items:center;gap:7px;" onmouseover="this.style.background='#c2410c'" onmouseout="this.style.background='#ea580c'">
                            <i class="fas fa-file-pdf"></i> Download / Print PDF
                        </button>
                    </div>
                </div>
            </div>

            <!-- Plan Management Actions -->
            @php
                $currentPrice    = $currentPlan ? (float)$currentPlan['package']->price : 0;
                $hasHigherPlan   = $availablePlans->filter(fn($p) => (float)$p->price > $currentPrice)->count() > 0;
                $showUpgrade     = !$currentPlan || (!$currentPlan['is_pending'] && $hasHigherPlan);
                $showCancel      = $currentPlan && $currentPlan['is_active'];
                $showManagement  = $showUpgrade || $showCancel;
            @endphp
            @if($showManagement)
            <div class="ui-card p-4 mt-4">
                <h3 class="ui-card-t mb-2.5"><i class="fas fa-sliders"></i>Plan Management</h3>

                <div class="grid grid-cols-1 {{ $showUpgrade && $showCancel ? 'md:grid-cols-2' : 'md:grid-cols-1' }} gap-3 sm:gap-4">
                    @if($showUpgrade)
                    <a href="#pricing-plans" class="ui-btn">
                        <i class="fas fa-{{ $currentPlan ? 'arrow-up' : 'rocket' }} mr-1 sm:mr-2 text-xs sm:text-sm"></i>
                        {{ $currentPlan ? 'Upgrade Plan' : 'Get Started' }}
                    </a>
                    @endif

                    @if($showCancel)
                    <button onclick="document.getElementById('cancelPlanModal').classList.remove('hidden'); document.body.style.overflow='hidden';"
                            class="ui-btn-danger">
                        <i class="fas fa-times mr-1 sm:mr-2 text-xs sm:text-sm"></i>
                        Cancel Plan
                    </button>
                    @endif
                </div>
            </div>
            @endif
                
            @php
                $showWarning = false;
                $warningMessage = '';

                if (!empty($usageData['daily_leads']) && $usageData['daily_leads']['percentage'] >= 85) {
                    $showWarning = true;
                    $warningMessage = "You've used " . $usageData['daily_leads']['percentage'] . "% of your daily leads limit. Consider upgrading to avoid interruptions.";
                } elseif ($currentPlan && $currentPlan['is_pending']) {
                    $showWarning = true;
                    $warningMessage = "Your subscription is pending approval. You'll have limited access until your payment is verified.";
                }
            @endphp

            @if($showWarning)
            <div class="mt-4 ui-note is-warn">
                <div class="flex items-start space-x-3">
                    <i class="fas fa-exclamation-triangle text-yellow-600 mt-1"></i>
                    <div>
                        <p class="text-sm font-medium text-yellow-800">
                            @if($currentPlan && $currentPlan['is_pending'])
                                Subscription Pending
                            @else
                                Approaching Usage Limit
                            @endif
                        </p>
                        <p class="text-xs text-yellow-700 mt-1">{{ $warningMessage }}</p>
                    </div>
                </div>
            </div>
            @endif
            </div>
        </div>

    {{-- Payment Modal --}}
    @include('partials.payment-modal')

    {{-- Cancel Plan Confirmation Modal --}}
    <div id="cancelPlanModal" class="fixed inset-0 z-50 flex items-center justify-center hidden" style="background:rgba(17,24,39,0.55);backdrop-filter:blur(3px);">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4">
            <div class="p-6">
                <div class="flex items-center mb-4">
                    <div class="w-10 h-10 bg-red-100 rounded-full flex items-center justify-center mr-3">
                        <i class="fas fa-exclamation-triangle text-red-600"></i>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800">Cancel Plan</h3>
                </div>
                <p class="text-gray-600 mb-6">Are you sure you want to cancel your current plan? You will lose access to all premium features immediately.</p>
                <div class="flex gap-3 justify-end">
                    <button onclick="document.getElementById('cancelPlanModal').classList.add('hidden'); document.body.style.overflow='';"
                            class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
                        Keep Plan
                    </button>
                    <form action="{{ route('user.subscription.cancel') }}" method="POST" style="display:inline;">
                        @csrf
                        <button type="submit" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium">
                            Yes, Cancel Plan
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openInvoiceModal(data) {
            document.getElementById('inv-number').textContent  = data.invoiceNo;
            document.getElementById('inv-date').textContent    = data.date;
            document.getElementById('inv-package').textContent = data.package;
            document.getElementById('inv-amount').textContent  = data.currency + ' ' + data.amount;
            document.getElementById('inv-method').textContent  = data.method || '—';

            // Customer info (from auth user passed via blade)
            document.getElementById('inv-customer-name').textContent  = data.customerName  || '—';
            document.getElementById('inv-customer-email').textContent = data.customerEmail || '';

            var billingCell = document.getElementById('inv-billing');
            billingCell.textContent = data.billingType || '—';
            document.getElementById('inv-billing-row').style.display = data.billingType ? '' : 'none';

            var statusEl = document.getElementById('inv-status');
            var statusLabel = data.status.charAt(0).toUpperCase() + data.status.slice(1);
            statusEl.textContent = statusLabel;
            statusEl.removeAttribute('style');
            if (data.status === 'approved' || data.status === 'paid') {
                statusEl.style.cssText = 'display:inline-block;padding:3px 10px;border-radius:99px;font-size:11px;font-weight:700;background:#dcfce7;color:#15803d;';
            } else if (data.status === 'pending') {
                statusEl.style.cssText = 'display:inline-block;padding:3px 10px;border-radius:99px;font-size:11px;font-weight:700;background:#fef9c3;color:#a16207;';
            } else {
                statusEl.style.cssText = 'display:inline-block;padding:3px 10px;border-radius:99px;font-size:11px;font-weight:700;background:#f3f4f6;color:#6b7280;';
            }

            var ssWrap = document.getElementById('inv-screenshot-wrap');
            if (data.screenshot) {
                document.getElementById('inv-screenshot').href = data.screenshot;
                ssWrap.style.display = 'block';
            } else {
                ssWrap.style.display = 'none';
            }

            document.getElementById('invoiceModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeInvoiceModal() {
            document.getElementById('invoiceModal').classList.add('hidden');
            document.body.style.overflow = '';
        }

        function printInvoice() {
            var content = document.getElementById('invoicePrintArea').innerHTML;
            var win = window.open('', '_blank', 'width=620,height=700');
            win.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Invoice</title>');
            win.document.write('<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">');
            win.document.write('<style>');
            win.document.write('@page{size:A4;margin:12mm;}');
            win.document.write('*{box-sizing:border-box;margin:0;padding:0;}');
            win.document.write('html,body{height:100%;}');
            win.document.write('body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;font-size:12px;line-height:1.5;color:#374151;background:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact;}');
            win.document.write('table{width:100%;border-collapse:collapse;}');
            win.document.write('img{display:inline-block;max-width:100%;}');
            win.document.write('a{color:#ea580c;text-decoration:none;}');
            win.document.write('</style></head><body>');
            win.document.write(content);
            win.document.write('</body></html>');
            win.document.close();
            win.focus();
            setTimeout(function(){ win.print(); }, 500);
        }

        // Close modal on backdrop click
        document.getElementById('invoiceModal').addEventListener('click', function(e) {
            if (e.target === this) closeInvoiceModal();
        });

        function subSwitchBilling(type) {
            var monthlyGrid = document.getElementById('sub-billing-monthly-grid');
            var yearlyGrid  = document.getElementById('sub-billing-yearly-grid');
            var monthlyBtn  = document.getElementById('sub-billing-monthly-btn');
            var yearlyBtn   = document.getElementById('sub-billing-yearly-btn');
            var isMonthly   = type === 'monthly';

            monthlyGrid.classList.toggle('hidden', !isMonthly);
            yearlyGrid.classList.toggle('hidden', isMonthly);

            monthlyBtn.classList.toggle('bg-orange-500', isMonthly);
            monthlyBtn.classList.toggle('text-white', isMonthly);
            monthlyBtn.classList.toggle('text-gray-600', !isMonthly);

            yearlyBtn.classList.toggle('bg-orange-500', !isMonthly);
            yearlyBtn.classList.toggle('text-white', !isMonthly);
            yearlyBtn.classList.toggle('text-gray-600', isMonthly);
        }
    </script>
</div>
@endsection
