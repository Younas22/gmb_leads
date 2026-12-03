{{-- Paid add-ons on a pricing card (config/addons.php). Clicking one adds its price to the card's
     buy button (data-package-price) and remembers the choice in data-addons; the payment modal
     sends it as addons[]. The server recalculates every price. Expects $package, $onDark, $currency. --}}
@php
    $apCur = $currency ?? ['symbol' => '$', 'code' => 'USD', 'rate' => 1];
    $apYearly = \App\Support\AddonCatalog::months($package) === 12;
    $apFmt = function ($v) { $v = (float) $v; return number_format($v, floor($v) == $v ? 0 : 2); };
    $apBase = \App\Services\CurrencyHelper::convert((float) $package->price, $apCur);
@endphp
<div class="addon-picker -mt-2 mb-5" data-base-price="{{ $apBase }}" data-yearly="{{ $apYearly ? 1 : 0 }}" data-symbol="{{ $apCur['symbol'] }}">
    <p class="text-[11px] font-semibold uppercase tracking-wide mb-2 {{ $onDark ? 'opacity-70' : 'text-gray-500' }}">Add-ons <span class="normal-case font-normal">(optional, per month)</span></p>
    <div class="space-y-2">
        @foreach(\App\Support\AddonCatalog::all() as $apKey => $apAddon)
            @php
                $apMonthly = \App\Services\CurrencyHelper::convert(\App\Support\AddonCatalog::monthlyPrice($apKey), $apCur);
                $apCharge  = \App\Services\CurrencyHelper::convert(\App\Support\AddonCatalog::price($apKey, $package), $apCur);
            @endphp
            <button type="button" class="addon-toggle w-full text-left rounded-xl border px-3 py-2 transition-colors {{ $onDark ? 'border-white/20 hover:border-orange-300' : 'border-gray-200 hover:border-orange-300 bg-white' }}"
                    data-addon="{{ $apKey }}" data-price="{{ $apCharge }}" aria-pressed="false" onclick="toggleAddon(this)">
                <span class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-2 min-w-0">
                        <span class="addon-check w-4 h-4 rounded border flex-shrink-0 flex items-center justify-center {{ $onDark ? 'border-white/40' : 'border-gray-300' }}"><i class="fas fa-check text-[9px] hidden"></i></span>
                        <span class="text-[13px] font-semibold {{ $onDark ? '' : 'text-gray-900' }}">{{ $apAddon['name'] }}</span>
                    </span>
                    <span class="text-[12.5px] font-bold whitespace-nowrap text-orange-500">+{{ $apCur['symbol'] }}{{ $apFmt($apMonthly) }}<span class="font-medium {{ $onDark ? 'opacity-70' : 'text-gray-500' }}">/month</span></span>
                </span>
                <span class="block mt-1 pl-6 text-[11.5px] leading-snug {{ $onDark ? 'opacity-70' : 'text-gray-500' }}">
                    {{ collect($apAddon['lines'] ?? [])->map(fn ($l) => $l[1] ? $l[0] . ': ' . $l[1] : $l[0])->implode(' · ') }}
                    @if($apYearly)<br><span class="font-medium">Billed {{ $apCur['symbol'] }}{{ $apFmt($apCharge) }}/year (12 months)</span>@endif
                </span>
            </button>
        @endforeach
    </div>
    <p class="addon-total hidden mt-2 text-[12.5px] font-semibold {{ $onDark ? '' : 'text-gray-800' }}"></p>
</div>
@once
<script>
    // Pricing cards: add or remove an add-on, then update the card's buy button and total line
    window.toggleAddon = function (btn) {
        var on = btn.getAttribute('aria-pressed') !== 'true';
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        btn.classList.toggle('!border-orange-500', on);
        btn.classList.toggle('ring-1', on);
        btn.classList.toggle('ring-orange-500', on);
        var check = btn.querySelector('.addon-check');
        check.classList.toggle('bg-orange-500', on);
        check.classList.toggle('!border-orange-500', on);
        check.classList.toggle('text-white', on);
        check.querySelector('i').classList.toggle('hidden', !on);

        var picker = btn.closest('.addon-picker');
        var base = parseFloat(picker.dataset.basePrice) || 0, total = base, keys = [];
        picker.querySelectorAll('.addon-toggle[aria-pressed="true"]').forEach(function (b) {
            total += parseFloat(b.dataset.price) || 0;
            keys.push(b.dataset.addon);
        });
        total = Math.round(total * 100) / 100;

        var line = picker.querySelector('.addon-total');
        line.classList.toggle('hidden', keys.length === 0);
        line.textContent = 'Total with add-ons: ' + picker.dataset.symbol + total.toLocaleString(undefined, {maximumFractionDigits: 2})
            + (picker.dataset.yearly === '1' ? '/year' : '/month');

        // The card's buy / renew button
        var card = picker.parentElement;
        card.querySelectorAll('button[data-package-id]').forEach(function (b) {
            if (!b.dataset.basePrice) b.dataset.basePrice = b.dataset.packagePrice;
            b.dataset.packagePrice = keys.length ? total : b.dataset.basePrice;
            b.dataset.addons = keys.join(',');
        });
    };
</script>
@endonce
