{{--
    Folder dropdown with the same look as the folders bar on My Leads: name on the left,
    lead count on the right, "N folders" header and a search box for long lists.
    $folders: LeadFolder models with leads_count (and optionally ready_count).
    autosubmit: submit the surrounding form when a folder is picked.
    empty / emptyIcon: an extra first item with an empty value ("All folders", "+ New folder…").
    onpick: name of a global JS function called with (value, root) after a pick.
    size: "md" for a 36px button, "sm" for 30px.
--}}
@props(['folders', 'name' => 'folder_id', 'selected' => null, 'id' => 'folderPicker', 'autosubmit' => false, 'required' => false,
        'placeholder' => 'Choose a folder…', 'empty' => null, 'emptyIcon' => 'fas fa-layer-group text-slate-400', 'onpick' => null, 'size' => null])
@php
    $dots = ['blue' => 'text-blue-500', 'green' => 'text-green-500', 'purple' => 'text-purple-500', 'red' => 'text-red-500', 'orange' => 'text-orange-500', 'pink' => 'text-pink-500', 'teal' => 'text-teal-500'];
    $current = $selected ? $folders->firstWhere('id', (int) $selected) : null;
    $iconFor = fn ($f) => 'fas fa-folder ' . ($dots[$f->color ?? 'blue'] ?? $dots['blue']);
@endphp
<div {{ $attributes->merge(['class' => 'cnm-fp relative min-w-0' . ($size ? ' is-' . $size : '')]) }} data-folder-picker data-autosubmit="{{ $autosubmit ? '1' : '0' }}" data-required="{{ $required ? '1' : '0' }}" @if($onpick) data-onpick="{{ $onpick }}" @endif>
    <input type="hidden" name="{{ $name }}" value="{{ $current?->id }}" data-fp-input>
    <button type="button" id="{{ $id }}" class="cnm-fp-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="{{ $id }}Menu" onclick="cnmFp.toggle(this)">
        <i class="{{ $current ? $iconFor($current) : ($empty ? $emptyIcon : 'far fa-folder text-slate-400') }} text-[13px] flex-shrink-0" aria-hidden="true" data-fp-icon></i>
        <span class="truncate min-w-0 text-left {{ $current || $empty ? '' : 'text-slate-400' }}" data-fp-label>{{ $current?->name ?? $empty ?? $placeholder }}</span>
        <span class="cnm-fp-n {{ $current ? '' : 'hidden' }}" data-fp-count title="Leads">{{ $current ? number_format($current->leads_count) : '' }}</span>
        <i class="fas fa-chevron-down text-[10px] text-slate-400 flex-shrink-0 ml-auto" aria-hidden="true"></i>
    </button>
    <div id="{{ $id }}Menu" class="cnm-fp-menu hidden" role="listbox" aria-label="Lead folders">
        <div class="cnm-fp-head">
            <span>{{ $folders->count() }} {{ \Illuminate\Support\Str::plural('folder', $folders->count()) }}</span>
            <span>Leads</span>
        </div>
        @if($folders->count() > 6)
            <div class="relative mb-1.5">
                <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] text-slate-400" aria-hidden="true"></i>
                <input type="text" placeholder="Search folders..." autocomplete="off" aria-label="Search folders" data-fp-search oninput="cnmFp.filter(this)"
                       class="w-full h-8 pl-7 pr-2 border border-slate-200 rounded-lg text-[12.5px] focus:outline-none focus:border-orange-400">
            </div>
        @endif
        <div class="max-h-72 overflow-y-auto">
            @if($empty)
                <button type="button" role="option" aria-selected="{{ $current ? 'false' : 'true' }}" class="cnm-fp-item {{ $current ? '' : 'is-active' }}"
                        data-value="" data-name="{{ $empty }}" data-search="{{ \Illuminate\Support\Str::lower($empty) }}" data-icon="{{ $emptyIcon }}" data-count="" onclick="cnmFp.pick(this)">
                    <i class="{{ $emptyIcon }} text-[12px] w-4 text-center flex-shrink-0" aria-hidden="true"></i>
                    <span class="min-w-0 flex-1 text-left truncate">{{ $empty }}</span>
                </button>
                @if($folders->isNotEmpty())<div class="my-1 border-t border-slate-100" aria-hidden="true"></div>@endif
            @endif
            @foreach($folders as $f)
                <button type="button" role="option" aria-selected="{{ $current?->id === $f->id ? 'true' : 'false' }}"
                        class="cnm-fp-item {{ $current?->id === $f->id ? 'is-active' : '' }}" title="{{ $f->name }}"
                        data-value="{{ $f->id }}" data-name="{{ $f->name }}" data-search="{{ \Illuminate\Support\Str::lower($f->name) }}"
                        data-icon="{{ $iconFor($f) }}" data-count="{{ number_format($f->leads_count) }}" onclick="cnmFp.pick(this)">
                    <i class="{{ $iconFor($f) }} text-[12px] w-4 text-center flex-shrink-0" aria-hidden="true"></i>
                    <span class="min-w-0 flex-1 text-left">
                        <span class="block truncate">{{ $f->name }}</span>
                        @isset($f->ready_count)
                            <span class="block text-[11px] font-normal {{ $f->ready_count ? 'text-green-600' : 'text-slate-400' }}">{{ $f->ready_count }} AI {{ \Illuminate\Support\Str::plural('email', $f->ready_count) }} ready</span>
                        @endisset
                    </span>
                    <span class="cnm-fp-n" title="{{ number_format($f->leads_count) }} leads">{{ number_format($f->leads_count) }}</span>
                </button>
            @endforeach
            <p class="hidden px-2 py-3 text-center text-[12px] text-slate-400" data-fp-empty>No folder found</p>
        </div>
    </div>
</div>

@once
@push('scripts')
<style>
    .cnm-fp-btn { width: 100%; height: 38px; display: flex; align-items: center; gap: 8px; padding: 0 10px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; color: #0f172a; font-size: 13px; font-weight: 500; transition: border-color .15s, box-shadow .15s; }
    .cnm-fp-btn:hover { border-color: #9ca3af; }
    .cnm-fp-btn:focus-visible, .cnm-fp-btn[aria-expanded="true"] { outline: none; border-color: #f97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, .15); }
    .cnm-fp.is-md .cnm-fp-btn { height: 36px; border-color: #cbd5e1; border-radius: 9px; }
    .cnm-fp.is-sm .cnm-fp-btn { height: 30px; font-size: 12px; padding: 0 9px; gap: 6px; }
    .cnm-fp.is-sm .cnm-fp-n { height: 18px; min-width: 20px; padding: 0 6px; font-size: 10.5px; }
    .cnm-fp.is-invalid .cnm-fp-btn { border-color: #ef4444; box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }
    .cnm-fp-n { flex-shrink: 0; min-width: 22px; height: 20px; padding: 0 7px; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
    .cnm-fp-n.hidden { display: none; }
    .cnm-fp-menu { position: absolute; left: 0; top: calc(100% + 6px); z-index: 40; width: max(100%, 280px); max-width: calc(100vw - 24px); background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 16px 32px -12px rgba(15, 23, 42, .25); padding: 6px; }
    .cnm-fp-head { display: flex; align-items: center; justify-content: space-between; padding: 4px 8px 6px; font-size: 11px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: #94a3b8; }
    .cnm-fp-item { width: 100%; display: flex; align-items: center; gap: 8px; padding: 7px 8px; border-radius: 8px; font-size: 13px; color: #0f172a; }
    .cnm-fp-item:hover, .cnm-fp-item:focus-visible { background: #fff7ed; color: #c2410c; outline: none; }
    .cnm-fp-item.is-active { background: #f8fafc; font-weight: 600; }
    .cnm-fp-item.is-active .cnm-fp-n { background: #0f172a; color: #fff; }
</style>
@endpush
@push('scripts')
<script>
window.cnmFp = {
    root: el => el.closest('[data-folder-picker]'),
    toggle(btn, open) {
        const root = this.root(btn), menu = root.querySelector('[role=listbox]');
        open = open ?? menu.classList.contains('hidden');
        document.querySelectorAll('[data-folder-picker]').forEach(r => r !== root && this.close(r));
        menu.classList.toggle('hidden', !open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) (root.querySelector('[data-fp-search]') || root.querySelector('.cnm-fp-item.is-active') || root.querySelector('.cnm-fp-item'))?.focus();
    },
    close(root) {
        root.querySelector('[role=listbox]').classList.add('hidden');
        root.querySelector('.cnm-fp-btn').setAttribute('aria-expanded', 'false');
    },
    pick(item) {
        const root = this.root(item);
        root.querySelector('[data-fp-input]').value = item.dataset.value;
        const label = root.querySelector('[data-fp-label]');
        label.textContent = item.dataset.name;
        label.classList.remove('text-slate-400');
        root.querySelector('[data-fp-icon]').className = item.dataset.icon + ' text-[13px] flex-shrink-0';
        const count = root.querySelector('[data-fp-count]');
        count.textContent = item.dataset.count;
        count.classList.toggle('hidden', item.dataset.count === '');
        root.querySelectorAll('.cnm-fp-item').forEach(i => { i.classList.toggle('is-active', i === item); i.setAttribute('aria-selected', i === item ? 'true' : 'false'); });
        root.classList.remove('is-invalid');
        this.close(root);
        root.querySelector('.cnm-fp-btn').focus();
        if (root.dataset.onpick && typeof window[root.dataset.onpick] === 'function') window[root.dataset.onpick](item.dataset.value, root);
        if (root.dataset.autosubmit === '1') root.closest('form')?.submit();
    },
    filter(input) {
        const root = this.root(input), q = input.value.trim().toLowerCase();
        let shown = 0;
        root.querySelectorAll('.cnm-fp-item').forEach(i => { const hit = !q || i.dataset.search.includes(q); i.classList.toggle('hidden', !hit); shown += hit; });
        root.querySelector('[data-fp-empty]').classList.toggle('hidden', shown > 0);
    },
};
document.addEventListener('click', e => {
    document.querySelectorAll('[data-folder-picker]').forEach(r => { if (!r.contains(e.target)) cnmFp.close(r); });
});
document.addEventListener('keydown', e => {
    const root = document.activeElement?.closest?.('[data-folder-picker]');
    if (!root || root.querySelector('[role=listbox]').classList.contains('hidden')) return;
    if (e.key === 'Escape') { cnmFp.close(root); root.querySelector('.cnm-fp-btn').focus(); return; }
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const items = [...root.querySelectorAll('.cnm-fp-item:not(.hidden)')];
    if (!items.length) return;
    e.preventDefault();
    const i = items.indexOf(document.activeElement);
    items[e.key === 'ArrowDown' ? Math.min(i + 1, items.length - 1) : Math.max(i - 1, 0)].focus();
});
// A required picker blocks its form until a folder is chosen
document.addEventListener('submit', e => {
    const root = e.target.querySelector?.('[data-folder-picker][data-required="1"]');
    if (root && !root.querySelector('[data-fp-input]').value) {
        e.preventDefault();
        root.classList.add('is-invalid');
        cnmFp.toggle(root.querySelector('.cnm-fp-btn'), true);
    }
}, true);
</script>
@endpush
@endonce
