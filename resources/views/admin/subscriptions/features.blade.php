@extends('layouts.admin')

@section('title', 'Custom Features')

@section('content')
@php
    $user = $subscription->user;
    $userName = $user ? (trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->name) : 'Unknown user';
    $on = ['true', '1', 'yes', 'on'];

    // How a feature row (package or override) reads, in plain words
    $describe = function ($row, string $type) use ($on) {
        if (!$row) {
            return ['Not set', 'text-gray-400'];
        }
        if (!empty($row->is_locked)) {
            return ['Locked', 'text-amber-700'];
        }
        if ($row->is_unlimited || strtolower((string) $row->feature_value) === 'unlimited') {
            return [$type === 'bool' ? 'On' : 'Unlimited', 'text-green-700'];
        }
        $v = strtolower(trim((string) $row->feature_value));
        if ($type === 'bool') {
            return in_array($v, $on, true) ? ['On', 'text-green-700'] : ['Off', 'text-gray-500'];
        }

        return [$v === '' ? 'Not set' : (string) $row->feature_value, 'text-gray-900'];
    };
    $grouped = collect($rows)->groupBy('group', true);
@endphp

<div class="p-4 lg:p-8 max-w-6xl">
    <a href="{{ route('admin.subscriptions.index') }}" class="inline-flex items-center gap-2 text-sm text-gray-600 hover:text-gray-900 mb-4">
        <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> Back to subscriptions
    </a>

    <div class="bg-white rounded-2xl border border-gray-200 p-5 mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-gray-900">Custom features</h1>
            <p class="text-sm text-gray-600 mt-1">
                For <strong class="text-gray-900">{{ $userName }}</strong>@if($user) ({{ $user->email }})@endif
                · Package: <strong class="text-gray-900">{{ $subscription->package->name ?? '—' }}</strong>
            </p>
            <p class="text-xs text-gray-500 mt-2 max-w-2xl">
                Change features for this user only. "Use package" keeps the package setting. "Custom" gives this user another value.
                "Locked" shows the feature with a lock and your message in their sidebar, and they cannot use it.
                Saved per user: it stays after a renewal or a package change. Team members of a company follow the company owner.
            </p>
        </div>
        @php $customCount = collect($rows)->filter(fn ($r) => $r['override'])->count(); @endphp
        <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full text-xs font-semibold {{ $customCount ? 'bg-orange-50 border border-orange-200 text-orange-700' : 'bg-gray-100 text-gray-600' }}">
            <i class="fas fa-sliders" aria-hidden="true"></i> {{ $customCount }} custom
        </span>
    </div>

    @if(!$installed)
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i>
            The database is not updated yet. Run <code class="font-mono">php artisan migrate</code> on the server to turn on feature locks and custom features.
        </div>
    @endif

    @if(session('success'))
        <div class="mb-5 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"><i class="fas fa-circle-check mr-1" aria-hidden="true"></i>{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @if(\App\Support\AddonCatalog::enabled())
        @php
            $adQty = \App\Support\AddonCatalog::quantities($subscription);
            $adHasQty = \App\Support\AddonCatalog::quantityInstalled();
            // Price of one unit for this package: monthly price x months left on the plan
            $adMonthsLeft = \App\Support\AddonCatalog::monthsLeft($subscription);
            $adUnitPrices = collect(\App\Support\AddonCatalog::all())->map(fn ($a, $k) => \App\Support\AddonCatalog::priceForRunning($k, $subscription, 1));
            $adCurrency = $subscription->package->currency ?? 'USD';
        @endphp
        {{-- Paid add-ons of this subscription: totals, every purchase, give more by hand, remove --}}
        <section class="bg-white rounded-2xl border border-gray-200 mb-5 overflow-hidden" id="addons" data-testid="admin-addons">
            <h2 class="px-5 py-3 border-b border-gray-100 bg-gray-50 text-sm font-semibold text-gray-800"><i class="fas fa-puzzle-piece text-orange-500 mr-1.5" aria-hidden="true"></i>Add-ons</h2>
            <div class="p-5 space-y-4">
                <div class="grid sm:grid-cols-3 gap-3">
                    @foreach(\App\Support\AddonCatalog::all() as $akey => $acfg)
                        @php $aAct = $adQty[$akey]['active'] ?? 0; $aPen = $adQty[$akey]['pending'] ?? 0; @endphp
                        <div class="rounded-xl border p-3 {{ $aAct ? 'border-green-300 bg-green-50/50' : 'border-gray-200' }}">
                            <p class="text-sm font-semibold text-gray-900">{{ $acfg['name'] }}</p>
                            <p class="text-xs mt-0.5 {{ $aAct ? 'text-green-700' : 'text-gray-500' }}">{{ $aAct ? 'Active × ' . $aAct : 'Not active' }}@if($aPen) · <span class="text-yellow-700">{{ $aPen }} pending payment</span>@endif</p>
                            @if($aAct)
                                <p class="text-[11px] text-gray-500 mt-1">{{ collect(\App\Support\AddonCatalog::lines($akey, $aAct))->filter(fn ($l) => $l[1])->map(fn ($l) => $l[0] . ': ' . $l[1])->implode(' · ') }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.subscriptions.addons.grant', $subscription) }}" id="grant-addon-form" data-unit-prices='@json($adUnitPrices)' class="flex flex-wrap items-end gap-2 rounded-xl bg-gray-50 border border-gray-200 p-3">
                    @csrf
                    <label class="text-xs text-gray-600">Add-on
                        <select name="addon_key" onchange="grantAddonPrice()" class="mt-1 block border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
                            @foreach(\App\Support\AddonCatalog::all() as $akey => $acfg)<option value="{{ $akey }}">{{ $acfg['name'] }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-xs text-gray-600">Quantity
                        <input type="number" name="quantity" value="1" min="1" max="{{ \App\Support\AddonCatalog::MAX_QUANTITY }}" oninput="grantAddonPrice()" class="mt-1 block w-20 border border-gray-300 rounded-lg px-2 py-1.5 text-sm" @disabled(!$adHasQty)>
                        @if(!$adHasQty)<input type="hidden" name="quantity" value="1">@endif
                    </label>
                    <label class="text-xs text-gray-600">Amount ({{ $adCurrency }})
                        <input type="number" name="amount" step="0.01" min="0" value="{{ $adUnitPrices->first() }}" class="mt-1 block w-32 border border-gray-300 rounded-lg px-2 py-1.5 text-sm" data-testid="grant-amount">
                    </label>
                    <p id="grant-addon-calc" class="text-xs text-gray-500 pb-2"></p>
                    <button type="submit" class="h-9 px-4 rounded-lg bg-orange-500 hover:bg-orange-600 text-white text-sm font-semibold"><i class="fas fa-plus mr-1" aria-hidden="true"></i>Give add-on</button>
                    <p class="w-full text-[11px] text-gray-500">Amount is filled in from the package: monthly price × {{ $adMonthsLeft }} month{{ $adMonthsLeft > 1 ? 's' : '' }} left × quantity. Change it if you agreed another price, or set 0 for free. Active at once, until this subscription ends. Limits add up: AI Outreach × 2 = 400 analyses/month. Paid add-ons the user buys turn on when you approve their payment.@if(!$adHasQty) <strong class="text-amber-700">Run php artisan migrate to allow quantities.</strong>@endif</p>
                </form>
                <script>
                    // Fill the amount from the package price whenever the add-on or quantity changes
                    function grantAddonPrice() {
                        var form = document.getElementById('grant-addon-form');
                        var prices = JSON.parse(form.dataset.unitPrices || '{}');
                        var key = form.querySelector('[name=addon_key]').value;
                        var qtyInput = form.querySelector('input[type=number][name=quantity]');
                        var qty = Math.max(1, parseInt(qtyInput && !qtyInput.disabled ? qtyInput.value : 1, 10) || 1);
                        var unit = parseFloat(prices[key]) || 0;
                        var total = Math.round(unit * qty * 100) / 100;
                        form.querySelector('[name=amount]').value = total;
                        document.getElementById('grant-addon-calc').textContent = @js($adCurrency) + ' ' + unit + ' × ' + qty + ' = ' + @js($adCurrency) + ' ' + total;
                    }
                    grantAddonPrice();
                </script>

                @if($addonRows->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-xs text-gray-500 text-left">
                                <tr><th class="py-2 pr-3">Date</th><th class="py-2 pr-3">Add-on</th><th class="py-2 pr-3">Qty</th><th class="py-2 pr-3">Amount</th><th class="py-2 pr-3">Source</th><th class="py-2 pr-3">Status</th><th></th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($addonRows as $ar)
                                    <tr>
                                        <td class="py-2 pr-3 whitespace-nowrap text-gray-600">{{ $ar->created_at?->format('M d, Y') }}</td>
                                        <td class="py-2 pr-3 font-medium text-gray-900">{{ $ar->name }}</td>
                                        <td class="py-2 pr-3">× {{ $adHasQty ? max(1, (int) $ar->quantity) : 1 }}</td>
                                        <td class="py-2 pr-3 whitespace-nowrap">{{ $subscription->package->currency ?? '' }} {{ number_format((float) $ar->amount, 2) }}</td>
                                        <td class="py-2 pr-3 text-gray-600 whitespace-nowrap">
                                            @if($adHasQty && $ar->granted_by) Given by {{ $ar->grantedBy?->name ?? 'admin' }}
                                            @elseif($ar->payment_id) Payment #{{ $ar->payment_id }}{{ $ar->with_plan ? ' (with plan)' : '' }}
                                            @else — @endif
                                        </td>
                                        <td class="py-2 pr-3">
                                            <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold {{ ['active' => 'bg-green-100 text-green-700', 'pending' => 'bg-yellow-100 text-yellow-700'][$ar->status] ?? 'bg-gray-100 text-gray-500' }}">{{ ucfirst($ar->status) }}</span>
                                        </td>
                                        <td class="py-2 text-right">
                                            @if(in_array($ar->status, ['active', 'pending'], true))
                                                <form method="POST" action="{{ route('admin.subscriptions.addons.cancel', [$subscription, $ar->id]) }}" onsubmit="return confirm('Remove this add-on from the subscription? The user loses its limits at once.')">
                                                    @csrf
                                                    <button type="submit" class="text-xs text-red-600 hover:text-red-800"><i class="fas fa-xmark mr-0.5" aria-hidden="true"></i>Remove</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>
    @endif

    <form method="POST" action="{{ route('admin.subscriptions.features.update', $subscription) }}">
        @csrf
        @method('PUT')

        @foreach($grouped as $group => $groupRows)
            <section class="bg-white rounded-2xl border border-gray-200 mb-5 overflow-hidden">
                <h2 class="px-5 py-3 border-b border-gray-100 bg-gray-50 text-sm font-semibold text-gray-800">{{ $group }}</h2>
                <div class="divide-y divide-gray-100">
                    @foreach($groupRows as $key => $r)
                        @php
                            $o = $r['override'];
                            $mode = old("features.$key.mode", $o ? ($o->is_locked ? 'locked' : 'custom') : 'package');
                            [$pkgText, $pkgClass] = $describe($r['package'], $r['type']);
                            $val = old("features.$key.value", $o && !$o->is_locked ? (string) $o->feature_value : '');
                            $unl = old("features.$key.is_unlimited", $o && $o->is_unlimited);
                            $msg = old("features.$key.lock_message", $o->lock_message ?? '');
                        @endphp
                        <div class="px-5 py-4 grid grid-cols-1 lg:grid-cols-12 gap-3 items-start {{ $mode !== 'package' ? 'bg-orange-50/40' : '' }}" data-feature-row>
                            <div class="lg:col-span-4">
                                <p class="text-sm font-semibold text-gray-900">{{ $r['name'] }}</p>
                                <p class="text-xs text-gray-500 font-mono">{{ $key }}</p>
                                @if($r['desc'])<p class="text-xs text-gray-500 mt-0.5">{{ $r['desc'] }}</p>@endif
                            </div>
                            <div class="lg:col-span-2 text-sm">
                                <p class="text-xs text-gray-500">Package</p>
                                <p class="font-medium {{ $pkgClass }}">
                                    @if($pkgText === 'Locked')<i class="fas fa-lock text-[11px] mr-1" aria-hidden="true"></i>@endif{{ $pkgText }}
                                </p>
                                @if($r['package'] && !empty($r['package']->is_locked) && $r['package']->lock_message)
                                    <p class="text-xs text-amber-700 mt-0.5">"{{ $r['package']->lock_message }}"</p>
                                @endif
                            </div>
                            <div class="lg:col-span-6 space-y-2">
                                <label class="sr-only" for="mode-{{ $key }}">For this user: {{ $r['name'] }}</label>
                                <select id="mode-{{ $key }}" name="features[{{ $key }}][mode]" class="w-full sm:w-56 h-10 px-3 border border-gray-300 rounded-lg text-sm bg-white cursor-pointer disabled:cursor-not-allowed focus:ring-2 focus:ring-primary-500" onchange="cnmFeatureMode(this)" @disabled(!$installed)>
                                    <option value="package" @selected($mode === 'package')>Use package</option>
                                    <option value="custom" @selected($mode === 'custom')>Custom for this user</option>
                                    <option value="locked" @selected($mode === 'locked')>Locked for this user</option>
                                </select>

                                <div data-mode="custom" class="{{ $mode === 'custom' ? '' : 'hidden' }} flex flex-wrap items-center gap-3">
                                    @if($r['type'] === 'bool')
                                        <select name="features[{{ $key }}][value]" class="h-10 px-3 border border-gray-300 rounded-lg text-sm bg-white cursor-pointer disabled:cursor-not-allowed focus:ring-2 focus:ring-primary-500" aria-label="{{ $r['name'] }} value" @disabled(!$installed)>
                                            <option value="true" @selected(in_array(strtolower($val), $on, true) || $unl)>On</option>
                                            <option value="false" @selected(!in_array(strtolower($val), $on, true) && !$unl)>Off</option>
                                        </select>
                                    @else
                                        <input type="{{ $r['type'] === 'value' ? 'number' : 'text' }}" @if($r['type'] === 'value') min="0" @endif name="features[{{ $key }}][value]" value="{{ $val }}" maxlength="255"
                                               placeholder="{{ $r['type'] === 'value' ? 'e.g. 100' : 'Value' }}" aria-label="{{ $r['name'] }} value"
                                               class="w-36 h-10 px-3 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500" @disabled(!$installed)>
                                        <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer select-none">
                                            <input type="checkbox" name="features[{{ $key }}][is_unlimited]" value="1" @checked($unl) class="rounded border-gray-300 text-primary-600 cursor-pointer disabled:cursor-not-allowed focus:ring-primary-500" @disabled(!$installed)>
                                            Unlimited
                                        </label>
                                    @endif
                                </div>

                                <div data-mode="locked" class="{{ $mode === 'locked' ? '' : 'hidden' }}">
                                    <input type="text" name="features[{{ $key }}][lock_message]" value="{{ $msg }}" maxlength="255"
                                           placeholder="Message this user sees, e.g. Ask support to unlock this"
                                           aria-label="{{ $r['name'] }} lock message"
                                           class="w-full h-10 px-3 border border-amber-300 rounded-lg text-sm focus:ring-2 focus:ring-amber-500" @disabled(!$installed)>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        <div class="sticky bottom-0 bg-gray-50 py-4 flex justify-end gap-3">
            <a href="{{ route('admin.subscriptions.index') }}" class="h-10 inline-flex items-center px-4 border border-gray-300 rounded-lg text-sm text-gray-700 bg-white hover:bg-gray-50">Cancel</a>
            <button type="submit" class="h-10 inline-flex items-center px-5 rounded-lg bg-primary-600 hover:bg-primary-700 text-white text-sm font-semibold cursor-pointer disabled:bg-gray-300 disabled:cursor-not-allowed" @disabled(!$installed)>
                <i class="fas fa-save mr-2" aria-hidden="true"></i>Save custom features
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
function cnmFeatureMode(select) {
    const row = select.closest('[data-feature-row]');
    row.querySelectorAll('[data-mode]').forEach(el => el.classList.toggle('hidden', el.dataset.mode !== select.value));
    row.classList.toggle('bg-orange-50/40', select.value !== 'package');
}
</script>
@endpush
