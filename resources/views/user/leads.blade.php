@extends('layouts.app')

@section('title', 'Saved Leads')

@section('content')
{{-- My Leads look: Poppins + custom controls (this page only) --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    body.bg-gray-50 { background-color: #f8fafc; }
    .cnm-leads, .cnm-leads button, .cnm-leads input, .cnm-leads select, body .select2-dropdown,
    #sidebar, #main-content > header { font-family: 'Poppins', ui-sans-serif, system-ui, sans-serif; }

    /* Search input */
    .cnm-search { width: 100%; height: 44px; padding: 0 14px 0 42px; border: 1px solid #dce3ed; border-radius: 12px; background: #fff; color: #111827; font-size: 13.5px; transition: border-color .15s, box-shadow .15s; }
    .cnm-search::placeholder { color: #94a3b8; }
    .cnm-search:hover { border-color: #b6c2d2; }
    .cnm-search:focus { outline: none; border-color: #f97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, .15); }

    /* Native selects */
    .cnm-select { width: 100%; height: 38px; padding: 0 30px 0 11px; border: 1px solid #dce3ed; border-radius: 9px; background-color: #fff; color: #111827; font-size: 12.5px; cursor: pointer; transition: border-color .15s, box-shadow .15s;
        -webkit-appearance: none; -moz-appearance: none; appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
        background-repeat: no-repeat; background-position: right 10px center; background-size: 12px; }
    .cnm-select:hover { border-color: #b6c2d2; }
    .cnm-select:focus { outline: none; border-color: #f97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, .15); }
    .cnm-select:disabled { background-color: #f1f5f9; border-color: #e2e8f0; color: #94a3b8; cursor: not-allowed; }
    .cnm-select.is-sm { height: 32px; border-radius: 8px; font-size: 12px; padding-left: 10px; padding-right: 28px; background-position: right 9px center; }
    .cnm-leads #userFilter { height: 36px; padding: 0 30px 0 11px; border: 1px solid #dce3ed; border-radius: 9px; font-size: 12.5px; background-color: #fff; }
    .cnm-label { display: block; margin-bottom: 6px; font-size: 12px; font-weight: 600; color: #334155; }

    /* Select2 (Country / State / City) */
    .cnm-leads .select2-container { width: 100% !important; }
    .cnm-leads .select2-container--default .select2-selection--single { height: 38px !important; border: 1px solid #dce3ed !important; border-radius: 9px !important; background: #fff !important; transition: border-color .15s, box-shadow .15s; }
    .cnm-leads .select2-container--default .select2-selection--single:hover { border-color: #b6c2d2 !important; }
    .cnm-leads .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px !important; padding-left: 11px !important; padding-right: 30px !important; color: #111827 !important; font-size: 12.5px !important; }
    .cnm-leads .select2-container--default .select2-selection--single .select2-selection__placeholder { color: #94a3b8 !important; }
    .cnm-leads .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px !important; width: 30px !important; right: 2px !important; top: 0 !important;
        background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat center / 12px; }
    .cnm-leads .select2-container--default .select2-selection--single .select2-selection__arrow b { display: none !important; }
    .cnm-leads .select2-container--default.select2-container--focus .select2-selection--single,
    .cnm-leads .select2-container--default.select2-container--open .select2-selection--single { border-color: #f97316 !important; box-shadow: 0 0 0 3px rgba(249, 115, 22, .15) !important; border-radius: 9px !important; }
    .cnm-leads .select2-container--default.select2-container--disabled .select2-selection--single { background: #f1f5f9 !important; border-color: #e2e8f0 !important; cursor: not-allowed !important; }
    body .select2-dropdown { border: 1px solid #e2e8f0 !important; border-radius: 12px !important; box-shadow: 0 16px 32px -12px rgba(15, 23, 42, .25) !important; overflow: hidden; margin-top: 6px !important; }
    body .select2-container--default .select2-results__option { padding: 7px 12px !important; font-size: 13px !important; }
    body .select2-container--default .select2-results__option--highlighted[aria-selected],
    body .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable { background-color: #fff7ed !important; color: #c2410c !important; }
    body .select2-container--default .select2-search--dropdown .select2-search__field { height: 34px; border: 1px solid #dce3ed !important; border-radius: 10px !important; padding: 0 12px !important; }
    body .select2-container--default .select2-search--dropdown .select2-search__field:focus { border-color: #f97316 !important; box-shadow: 0 0 0 3px rgba(249, 115, 22, .16) !important; outline: none; }

    /* Filters are always visible (one compact row) */
    .filters-container { display: block; }

    /* Buttons */
    .cnm-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 36px; padding: 0 14px; border-radius: 9px; font-size: 12.5px; font-weight: 500; white-space: nowrap; transition: background-color .15s, border-color .15s, color .15s; }
    .cnm-btn:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }
    .cnm-btn-neutral { background: #fff; border: 1px solid #e2e8f0; color: #334155; }
    .cnm-btn-lg { height: 44px; border-radius: 12px; font-size: 14px; font-weight: 600; }
    .cnm-btn-navy { background: #1e293b; border: 1px solid #1e293b; color: #fff; font-weight: 600; }
    .cnm-btn-navy:hover { background: #0f172a; }
    .cnm-btn-neutral:hover { background: #f8fafc; border-color: #cbd5e1; color: #111827; }
    .cnm-btn-primary { background: linear-gradient(180deg, #fb8a2e, #f97316); border: 1px solid #f97316; color: #fff; font-weight: 600; box-shadow: 0 4px 10px -4px rgba(249, 115, 22, .55); }
    .cnm-btn-primary:hover { background: #ea580c; border-color: #ea580c; }
    .cnm-btn-danger { background: #fff; border: 1px solid #fecaca; color: #dc2626; }
    .cnm-btn-danger:hover { background: #fef2f2; }
    .cnm-btn-locked { background: #f1f5f9; border: 1px solid #e2e8f0; color: #94a3b8; }
    .cnm-btn-indigo { background: #eef2ff; border: 1px solid #c7d2fe; color: #4338ca; }
    .cnm-btn-indigo:hover { background: #e0e7ff; }
    .cnm-btn-purple { background: linear-gradient(180deg, #8b5cf6, #7c3aed); border: 1px solid #7c3aed; color: #fff; font-weight: 600; box-shadow: 0 4px 10px -4px rgba(124, 58, 237, .55); }
    .cnm-btn-purple:hover { background: #6d28d9; }
    .cnm-btn-blue { background: #2563eb; border: 1px solid #2563eb; color: #fff; font-weight: 600; }
    .cnm-btn-blue:hover { background: #1d4ed8; }

    /* Stat cards */
    .cnm-stat { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; border: 1px solid #e2e8f0; background: #fff; transition: border-color .15s, box-shadow .15s; min-width: 0; }
    .cnm-stat:hover { border-color: #cbd5e1; }
    .cnm-stat[aria-current="true"] { border-color: #fb923c; box-shadow: 0 0 0 2px #ffedd5; background: #fffaf5; }
    .cnm-stat:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }
    .cnm-stat-i { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 12px; }

    /* Type / folder pills */
    .cnm-pill { display: inline-flex; align-items: center; gap: 5px; height: 28px; padding: 0 10px; border-radius: 999px; border: 1px solid; font-size: 12px; font-weight: 600; white-space: nowrap; flex-shrink: 0; transition: background-color .15s, border-color .15s; }
    .cnm-pill i { font-size: 10px !important; }
    .cnm-pill:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }
    .cnm-pill .n { font-size: 10.5px; font-weight: 500; opacity: .75; }

    /* Rows that scroll sideways on small screens: thin rounded scrollbar instead of the browser's default */
    .cnm-scroll { scrollbar-width: thin; scrollbar-color: #e2e8f0 transparent; padding-bottom: 4px; }
    .cnm-scroll::-webkit-scrollbar { height: 5px; }
    .cnm-scroll::-webkit-scrollbar-track { background: transparent; }
    .cnm-scroll::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 999px; }
    .cnm-scroll:hover::-webkit-scrollbar-thumb { background: #cbd5e1; }
    /* Type pills wrap onto a second line on large screens, so there is nothing to scroll */
    @media (min-width: 1024px) { .cnm-pills { flex-wrap: wrap; overflow: visible; padding-bottom: 0; } }

    /* Filter row: wide location selects, compact rating/review selects (sized to their text) */
    @media (min-width: 1280px) {
        .cnm-fgrid { grid-template-columns: repeat(3, minmax(0, 1.6fr)) minmax(125px, 1.1fr) repeat(3, auto); }
        .cnm-fgrid .cnm-f.is-compact .cnm-select { padding-right: 26px; }
        .cnm-fgrid .cnm-f.is-locked .cnm-select { padding-right: 104px; }
    }

    /* Folder dropdown: name on the left, count on the right */
    .cnm-fdd-btn { width: 100%; height: 36px; display: flex; align-items: center; gap: 8px; padding: 0 10px; border: 1px solid #dce3ed; border-radius: 10px; background: #fff; color: #0f172a; font-size: 12.5px; font-weight: 500; transition: border-color .15s, box-shadow .15s; }
    .cnm-fdd-btn:hover { border-color: #b6c2d2; }
    .cnm-fdd-btn:focus-visible, .cnm-fdd-btn[aria-expanded="true"] { outline: none; border-color: #f97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, .15); }
    .cnm-fdd-n { margin-left: auto; flex-shrink: 0; min-width: 22px; height: 20px; padding: 0 7px; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
    .cnm-fdd-menu { position: absolute; left: 0; top: calc(100% + 6px); z-index: 40; width: max-content; min-width: 100%; max-width: min(560px, calc(100vw - 64px)); background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 16px 32px -12px rgba(15, 23, 42, .25); padding: 6px; }
    @media (max-width: 639px) { .cnm-fdd-menu { width: 100%; max-width: 100%; } }
    .cnm-fdd-head { display: flex; align-items: center; justify-content: space-between; padding: 4px 8px 6px; font-size: 11px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: #94a3b8; }
    .cnm-fdd-ai { color: #047857; font-weight: 700; }
    .cnm-fdd-sub { color: #94a3b8; font-weight: 400; flex-shrink: 0; }
    /* Folder chips scroll sideways without a visible bar: "+N more" and the dropdown always show every folder */
    .cnm-noscroll { scrollbar-width: none; }
    .cnm-noscroll::-webkit-scrollbar { display: none; }
    .cnm-fmore { color: #c2410c !important; border-color: #fdba74 !important; border-style: dashed !important; background: #fff7ed !important; font-weight: 600 !important; }
    .cnm-fmore:hover { background: #ffedd5 !important; }
    .cnm-fdd-item { display: flex; align-items: center; gap: 8px; padding: 7px 8px; border-radius: 8px; font-size: 12.5px; color: #0f172a; }
    .cnm-fdd-item:hover, .cnm-fdd-item:focus-visible { background: #fff7ed; color: #c2410c; outline: none; }
    .cnm-fdd-item.is-active { background: #f8fafc; font-weight: 600; }
    .cnm-fdd-item.is-active .cnm-fdd-n { background: #0f172a; color: #fff; }
    .cnm-fdd-item.is-active .cnm-fdd-ai { color: #6ee7b7; }

    /* Filter selects with a leading icon */
    .cnm-f { position: relative; }
    .cnm-f-i { position: absolute; left: 12px; top: 19px; transform: translateY(-50%); z-index: 2; color: #64748b; font-size: 13px; pointer-events: none; }
    .cnm-f .cnm-select { padding-left: 34px; }
    .cnm-leads .cnm-f .select2-container--default .select2-selection--single .select2-selection__rendered { padding-left: 34px !important; }

    /* Folder chips */
    .cnm-fchip { display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 11px; border-radius: 10px; border: 1px solid #e2e8f0; background: #fff; color: #0f172a; font-size: 12.5px; flex-shrink: 0; font-weight: 500; white-space: nowrap; transition: background-color .15s, border-color .15s; }
    .cnm-fchip:hover { background: #f8fafc; border-color: #cbd5e1; }
    .cnm-fchip .n { color: #64748b; font-weight: 400; }
    .cnm-fchip.is-active { background: #0f172a; border-color: #0f172a; color: #fff; }
    .cnm-fchip.is-active i, .cnm-fchip.is-active .n { color: #fff; }
    .cnm-fchip:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }

    /* Actions row: phones stack; wider screens stay on one row, shortening labels and
       only then wrapping, so nothing spills out of the card (see cnmFitActions) */
    .cnm-actions { flex-wrap: wrap; }
    @media (min-width: 640px) {
        .cnm-actions { flex-wrap: nowrap; }
        .cnm-actions.is-wrap { flex-wrap: wrap; }
        .cnm-actions.is-compact, .cnm-actions.is-compact .cnm-actions-group { gap: 6px; }
        .cnm-actions.is-compact .cnm-btn { padding: 0 10px; }
        .cnm-actions.is-compact .cnm-lbl-x { display: none !important; }
    }

    /* Row actions */
    .cnm-act { width: 30px; height: 26px; display: inline-flex; align-items: center; justify-content: center; border-radius: 7px; color: #fff; font-size: 11px; transition: background-color .15s; }
    .cnm-act:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }
    .cnm-act.is-view { background: #2563eb; } .cnm-act.is-view:hover { background: #1d4ed8; }
    .cnm-act.is-copy { background: #16a34a; } .cnm-act.is-copy:hover { background: #15803d; }
    .cnm-act.is-activity { background: #ea580c; } .cnm-act.is-activity:hover { background: #c2410c; }

    /* Table */
    .cnm-table th { padding: 9px 12px; font-size: 12px; font-weight: 600; color: #111827; text-align: left; white-space: nowrap; }
    .cnm-table td { padding: 8px 12px; vertical-align: middle; }
    .cnm-icon-btn { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; border: 1px solid #e2e8f0; background: #fff; color: #475569; transition: all .15s; }
    .cnm-icon-btn:hover { border-color: #fdba74; background: #fff7ed; color: #c2410c; }
    .cnm-icon-btn:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }
    .cnm-copy { width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; border-radius: 7px; color: #94a3b8; flex-shrink: 0; transition: all .15s; }
    .cnm-copy:hover { background: #fff7ed; color: #ea580c; }
    .cnm-copy:focus-visible { outline: 2px solid #f97316; outline-offset: 1px; }

    /* Pagination (Laravel's Tailwind view) */
    .cnm-pagination nav .shadow-sm { box-shadow: none !important; }
    .cnm-pagination nav .relative.inline-flex.items-center { min-width: 32px; height: 32px; padding: 0 8px !important; justify-content: center; margin-left: 4px !important; border-radius: 8px !important; border-color: #e2e8f0 !important; font-size: 13px; }
    .cnm-pagination nav a.relative.inline-flex:hover { background: #fff7ed !important; color: #c2410c !important; border-color: #fdba74 !important; }
    .cnm-pagination nav span[aria-current="page"] > span { background: #f97316 !important; border-color: #f97316 !important; color: #fff !important; font-weight: 600; }
    .cnm-pagination nav span[aria-disabled="true"] > span { color: #cbd5e1 !important; }

    @media (prefers-reduced-motion: reduce) { .cnm-leads * { transition: none !important; } }
</style>

<div class="p-4 lg:px-6 lg:py-5 cnm-leads">
    <!-- Package Export Info -->
    @php
        $exportLimit = Auth::user()->getFeatureLimit('export_leads');
        $todayExportCount = \App\Models\ExportHistory::where('user_id', Auth::id())
            ->whereDate('created_at', today())
            ->count();
        $_sub = Auth::user()->activeSubscription();
        $hasSeoAccess = $_sub
            && !$_sub->is_trial
            && !str_contains(strtolower($_sub->package->slug ?? ''), 'trial')
            && !str_contains(strtolower($_sub->package->name ?? ''), 'trial')
            && (($_sub->package->price ?? 0) > 0);

        // Advanced filters in use (the Filters panel opens when any is set)
        $activeFilterCount = collect([$countryId ?? null, request('state_id'), request('city_id'), $status ?? null, $rating ?? null, $lastReview ?? null, $reviewsCount ?? null, $selectedUserId ?? null])
            ->filter(fn ($v) => $v !== null && $v !== '')->count();
    @endphp

    <!-- Page heading + export allowance -->
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-[18px] font-bold text-gray-900 tracking-tight">My Leads</h1>
            {{-- Manual: the statuses you set · Auto: email responses (sent, opened, clicked, replied…) --}}
            <div class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5 text-[12px] font-semibold" role="group" aria-label="Lead status view" data-testid="leads-mode-switch">
                <a href="{{ route('user.leads', array_merge(request()->except(['mode', 'email_status', 'follow_up', 'page']), ['mode' => 'manual'])) }}"
                   @if(($mode ?? 'manual') === 'manual') aria-current="true" @endif
                   class="px-3 py-1 rounded-md {{ ($mode ?? 'manual') === 'manual' ? 'bg-orange-500 text-white' : 'text-slate-600 hover:bg-slate-50' }}"
                   title="Statuses you set yourself (Pending, Contacted, Responded…)"><i class="fas fa-hand-pointer mr-1" aria-hidden="true"></i>Manual</a>
                <a href="{{ route('user.leads', array_merge(request()->except(['mode', 'status', 'has_follow_up', 'page']), ['mode' => 'auto'])) }}"
                   @if(($mode ?? 'manual') === 'auto') aria-current="true" @endif
                   class="px-3 py-1 rounded-md {{ ($mode ?? 'manual') === 'auto' ? 'bg-orange-500 text-white' : 'text-slate-600 hover:bg-slate-50' }}"
                   title="Email responses, updated automatically from Email Analytics"><i class="fas fa-bolt mr-1" aria-hidden="true"></i>Auto</a>
            </div>
            @if(($mode ?? 'manual') === 'auto' && \Illuminate\Support\Facades\Route::has('user.email-analytics.index'))
                <a href="{{ route('user.email-analytics.index') }}" class="text-[12px] text-orange-600 hover:underline"><i class="fas fa-chart-line mr-1" aria-hidden="true"></i>Email Analytics</a>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
        <button type="button" onclick="openLeadImport()" class="cnm-btn cnm-btn-neutral" data-testid="import-leads">
            <i class="fas fa-file-import text-orange-500" aria-hidden="true"></i> Import Leads
        </button>
        @if($exportLimit !== -1)
            <div class="flex items-center gap-2.5 rounded-lg border border-blue-100 bg-white pl-3 pr-2 py-1">
                <i class="fas fa-download text-blue-600 text-sm" aria-hidden="true"></i>
                <p class="text-[11.5px] text-slate-600 leading-snug">
                    <span class="font-semibold text-gray-900">Monthly Export Limit:</span>
                    Used <span class="font-semibold text-gray-900">{{ $todayExportCount }}</span> of
                    <span class="font-semibold text-gray-900">{{ $exportLimit }}</span> exports this month.
                </p>
                @if($todayExportCount >= $exportLimit)
                    <a href="{{ route('user.subscription') }}" class="cnm-btn cnm-btn-primary !h-8 !px-3 !text-xs">
                        <i class="fas fa-arrow-up" aria-hidden="true"></i>Upgrade
                    </a>
                @endif
            </div>
        @endif
        </div>
    </div>

    <!-- Success/Error Messages -->
    @if(session('success'))
        <div class="bg-green-50 border border-green-200 rounded-xl px-3.5 py-2 mb-3 flex items-center gap-2.5 text-[13px]" role="status">
            <i class="fas fa-check-circle text-green-600" aria-hidden="true"></i>
            <p class="text-sm text-green-800">{{ session('success') }}</p>
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-50 border border-red-200 rounded-xl px-3.5 py-2 mb-3 flex items-center gap-2.5 text-[13px]" role="alert">
            <i class="fas fa-exclamation-circle text-red-600" aria-hidden="true"></i>
            <p class="text-sm text-red-800">{{ session('error') }}</p>
        </div>
    @endif

    <!-- A · Lead status overview (each card filters the table, as before) -->
    <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-8 gap-2 mb-3">
        @php
        if (($mode ?? 'manual') === 'auto') {
            // Auto: email responses (same evidence as Email Analytics)
            $statCards = [[
                'href' => route('user.leads', array_merge(request()->except(['email_status', 'follow_up', 'page']), ['email_status' => ''])),
                'active' => ($emailStatus ?? '') === '' && empty($followUpFilter), 'tint' => 'bg-orange-50 text-orange-600', 'icon' => 'fa-bookmark', 'label' => 'Total', 'value' => $stats['total'],
            ]];
            foreach (\App\Services\EmailTracking\LeadEmailStatus::STATES as $k => $st) {
                $statCards[] = [
                    'href' => route('user.leads', array_merge(request()->except(['email_status', 'follow_up', 'page']), ['email_status' => $k])),
                    'active' => ($emailStatus ?? '') === $k, 'tint' => $st['tint'], 'icon' => $st['icon'], 'label' => $st['label'], 'value' => $emailStats[$k] ?? 0,
                ];
            }
        } else
        $statCards = [
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => ''])),              'active' => !request('status') && !request('has_follow_up'), 'tint' => 'bg-orange-50 text-orange-600', 'icon' => 'fa-bookmark',       'label' => 'Total',      'value' => $stats['total']],
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => 'not_contacted'])), 'active' => request('status') === 'not_contacted', 'tint' => 'bg-amber-50 text-amber-600',   'icon' => 'fa-clock',          'label' => 'Pending',    'value' => $stats['pending']],
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => 'contacted'])),     'active' => request('status') === 'contacted',     'tint' => 'bg-blue-50 text-blue-600',     'icon' => 'fa-phone',          'label' => 'Contacted',  'value' => $stats['contacted']],
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => 'responded'])),     'active' => request('status') === 'responded',     'tint' => 'bg-teal-50 text-teal-600',     'icon' => 'fa-reply',          'label' => 'Responded',  'value' => $stats['responded']],
            ['href' => route('user.leads', array_merge(request()->except(['status','has_follow_up']), ['has_follow_up' => '1'])), 'active' => request('has_follow_up') === '1', 'tint' => 'bg-indigo-50 text-indigo-600', 'icon' => 'fa-calendar-alt', 'label' => 'Scheduled', 'value' => $stats['scheduled']],
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => 'follow_up'])),     'active' => request('status') === 'follow_up',     'tint' => 'bg-purple-50 text-purple-600', 'icon' => 'fa-calendar-check', 'label' => 'Follow Up',  'value' => $stats['follow_up']],
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => 'converted'])),     'active' => request('status') === 'converted',     'tint' => 'bg-green-50 text-green-600',   'icon' => 'fa-check-circle',   'label' => 'Converted',  'value' => $stats['converted']],
            ['href' => route('user.leads', array_merge(request()->except('status'), ['status' => 'closed'])),        'active' => request('status') === 'closed',        'tint' => 'bg-slate-100 text-slate-500',  'icon' => 'fa-times-circle',   'label' => 'Closed',     'value' => $stats['closed']],
        ];
        @endphp

        @foreach($statCards as $card)
        <a href="{{ $card['href'] }}" @if($card['active']) aria-current="true" @endif class="cnm-stat">
            <span class="cnm-stat-i {{ $card['tint'] }}" aria-hidden="true"><i class="fas {{ $card['icon'] }}"></i></span>
            <span class="min-w-0">
                <span class="block text-[18px] font-bold text-gray-900 leading-tight">{{ $card['value'] }}</span>
                <span class="block text-[11.5px] {{ $card['active'] ? 'text-orange-700 font-semibold' : 'text-slate-500' }} truncate">{{ $card['label'] }}</span>
            </span>
        </a>
        @endforeach
    </div>

    @if(!empty($followUpStages))
        <div class="mb-3">
            @include('user.email-follow-ups._stages', ['stages' => $followUpStages, 'activeStage' => $followUpFilter[0] ?? null, 'activeState' => $followUpFilter[1] ?? null,
                'stageUrl' => fn ($n, $state) => route('user.leads', array_merge(request()->except(['email_status', 'follow_up', 'page']), ['mode' => 'auto', 'follow_up' => $n . '_' . $state]))])
            <p class="mt-1 text-[11.5px] text-slate-500">Converted, closed, not interested, unsubscribed and bounced leads are not counted as ready or upcoming. <a href="{{ route('user.email-follow-ups.index') }}" class="text-orange-600 hover:underline">Open Follow-ups</a> to send.</p>
        </div>
    @endif

<!-- B · Search & filter workspace -->
<div class="bg-white rounded-2xl border border-slate-200 mb-3 overflow-hidden">
<form method="GET" action="{{ route('user.leads') }}" class="p-3 sm:p-4">

    <!-- Primary search row -->
    <div class="flex flex-col sm:flex-row gap-2.5">
        <div class="flex-1 relative min-w-0">
            <label for="leadSearch" class="sr-only">Search leads</label>
            <input type="text"
                   id="leadSearch"
                   name="search"
                   value="{{ $search }}"
                   placeholder="Search by business name, email, phone, or website..."
                   class="cnm-search">
            <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-orange-500 text-sm pointer-events-none" aria-hidden="true"></i>
        </div>
        <div class="grid grid-cols-2 sm:flex gap-2.5">
            <button type="submit" class="cnm-btn cnm-btn-primary cnm-btn-lg !px-7">
                <i class="fas fa-search text-[12px]" aria-hidden="true"></i>Search
            </button>
            <a href="{{ route('user.leads') }}" class="cnm-btn cnm-btn-neutral cnm-btn-lg !px-5">
                <i class="fas fa-rotate-right text-[12px] text-slate-500" aria-hidden="true"></i>Clear{{ $activeFilterCount ? ' (' . $activeFilterCount . ')' : '' }}
            </a>
        </div>
    </div>

    <!-- Include Email / Phone / Website (switches submit the form, as before) -->
    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 mt-3">
        <span class="text-[13px] font-semibold text-slate-800">Include:</span>
        @foreach([
            ['has_email',   $hasEmail ?? '1',   'Email',   'fa-envelope', 'text-orange-500'],
            ['has_phone',   $hasPhone ?? '1',   'Phone',   'fa-phone',    'text-orange-500'],
            ['has_website', $hasWebsite ?? '1', 'Website', 'fa-globe',    'text-slate-500'],
        ] as [$field, $raw, $label, $icon, $iconTone])
            @php $on = $raw !== '0'; @endphp
            <label class="inline-flex items-center gap-2 cursor-pointer select-none min-h-[28px]">
                <input type="hidden" name="{{ $field }}" value="{{ $on ? '1' : '0' }}">
                <button type="button"
                    onclick="toggleFilter(this, '{{ $field }}')"
                    role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="Has {{ strtolower($label) }}"
                    data-active="{{ $on ? '1' : '0' }}"
                    class="relative inline-flex h-6 w-11 flex-shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-orange-500 focus-visible:ring-offset-2 {{ $on ? 'bg-orange-500' : 'bg-slate-300' }}">
                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition duration-200 {{ $on ? 'translate-x-5' : 'translate-x-0' }}"></span>
                </button>
                <span class="text-[13px] text-slate-800"><i class="fas {{ $icon }} {{ $iconTone }} text-[12px] mr-1" aria-hidden="true"></i>{{ $label }}</span>
            </label>
        @endforeach
    </div>

    <!-- Filters -->
    <div id="filtersContainer" class="filters-container open">
        <div class="mt-3 space-y-2">

            <!-- User Filter (Company Only) -->
            @if(auth()->user()->isCompany() || auth()->user()->isTeamMember())
                <x-user-filter :selectedUserId="$selectedUserId ?? null" />
            @endif

            <div class="cnm-fgrid grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <!-- Country -->
                <div class="min-w-0 cnm-f">
                    <i class="fas fa-location-dot cnm-f-i" aria-hidden="true"></i>
                    <label for="country_select" class="cnm-label sr-only">Country</label>
                    <select name="country_id" id="country_select" class="cnm-select">
                        <option value="">Country</option>
                        @foreach($countries as $country)
                            <option value="{{ $country->id }}" {{ $countryId == $country->id ? 'selected' : '' }}>
                                {{ $country->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- State -->
                <div class="min-w-0 cnm-f">
                    <i class="fas fa-location-dot cnm-f-i" aria-hidden="true"></i>
                    <label for="state_select" class="cnm-label sr-only">State</label>
                    <select name="state_id" id="state_select" class="cnm-select" disabled>
                        <option value="">State</option>
                    </select>
                </div>

                <!-- City -->
                <div class="min-w-0 cnm-f">
                    <i class="fas fa-city cnm-f-i" aria-hidden="true"></i>
                    <label for="city_select" class="cnm-label sr-only">City</label>
                    <select name="city_id" id="city_select" class="cnm-select" disabled>
                        <option value="">City</option>
                    </select>
                </div>

                <!-- Status -->
                <div class="min-w-0 cnm-f">
                    <i class="fas fa-layer-group cnm-f-i" aria-hidden="true"></i>
                    <label for="statusFilter" class="cnm-label sr-only">Status</label>
                    <select name="status" id="statusFilter" class="cnm-select">
                        <option value="">Status</option>
                        <option value="not_contacted"  {{ $status == 'not_contacted'  ? 'selected' : '' }}>Pending</option>
                        <option value="contacted"      {{ $status == 'contacted'      ? 'selected' : '' }}>Contacted</option>
                        <option value="responded"      {{ $status == 'responded'      ? 'selected' : '' }}>Responded</option>
                        <option value="converted"      {{ $status == 'converted'      ? 'selected' : '' }}>Converted</option>
                        <option value="closed"         {{ $status == 'closed'         ? 'selected' : '' }}>Closed</option>
                        <option value="follow_up"      {{ $status == 'follow_up'      ? 'selected' : '' }}>Follow Up</option>
                    </select>
                </div>

                @if(auth()->user()->hasFeature('advanced_review_filters'))
                    <div class="min-w-0 cnm-f is-compact">
                        <i class="far fa-star cnm-f-i" aria-hidden="true"></i>
                        <label for="ratingFilter" class="cnm-label sr-only">Rating</label>
                        <select name="rating" id="ratingFilter" class="cnm-select">
                            <option value="">Rating</option>
                            <option value="4.5" {{ $rating == '4.5' ? 'selected' : '' }}>4.5+</option>
                            <option value="4.0" {{ $rating == '4.0' ? 'selected' : '' }}>4.0+</option>
                            <option value="3.5" {{ $rating == '3.5' ? 'selected' : '' }}>3.5+</option>
                            <option value="3.0" {{ $rating == '3.0' ? 'selected' : '' }}>3.0+</option>
                        </select>
                    </div>

                    <div class="min-w-0 cnm-f is-compact">
                        <i class="far fa-comment cnm-f-i" aria-hidden="true"></i>
                        <label for="lastReviewFilter" class="cnm-label sr-only">Review</label>
                        <select name="last_review" id="lastReviewFilter" class="cnm-select">
                            <option value="">Review</option>
                            <option value="1-day"    {{ $lastReview == '1-day'    ? 'selected' : '' }}>1 day</option>
                            <option value="1-week"   {{ $lastReview == '1-week'   ? 'selected' : '' }}>1 week</option>
                            <option value="1-month"  {{ $lastReview == '1-month'  ? 'selected' : '' }}>1 month</option>
                            <option value="3-months" {{ $lastReview == '3-months' ? 'selected' : '' }}>3 months</option>
                            <option value="6-months" {{ $lastReview == '6-months' ? 'selected' : '' }}>6 months</option>
                        </select>
                    </div>

                    <div class="min-w-0 cnm-f is-compact">
                        <i class="fas fa-hashtag cnm-f-i" aria-hidden="true"></i>
                        <label for="reviewsCountFilter" class="cnm-label sr-only">Reviews #</label>
                        <select name="reviews_count" id="reviewsCountFilter" class="cnm-select">
                            <option value="">Reviews #</option>
                            <option value="lt30"   {{ $reviewsCount == 'lt30'   ? 'selected' : '' }}>&lt; 30</option>
                            <option value="gte30"  {{ $reviewsCount == 'gte30'  ? 'selected' : '' }}>30+</option>
                            <option value="lt50"   {{ $reviewsCount == 'lt50'   ? 'selected' : '' }}>&lt; 50</option>
                            <option value="gte50"  {{ $reviewsCount == 'gte50'  ? 'selected' : '' }}>50+</option>
                            <option value="lt100"  {{ $reviewsCount == 'lt100'  ? 'selected' : '' }}>&lt; 100</option>
                            <option value="gte100" {{ $reviewsCount == 'gte100' ? 'selected' : '' }}>100+</option>
                        </select>
                    </div>
                @else
                    @foreach([['Rating', 'Upgrade to unlock rating filters', 'far fa-star'], ['Review', 'Upgrade to unlock review filters', 'far fa-comment'], ['Reviews #', 'Upgrade to unlock review count filters', 'fas fa-hashtag']] as [$lockedLabel, $lockedTitle, $lockedIcon])
                        <!-- {{ $lockedLabel }} Filter - Locked -->
                        <div class="min-w-0 cnm-f is-locked">
                            <i class="{{ $lockedIcon }} cnm-f-i" aria-hidden="true"></i>
                            <span class="cnm-label sr-only">{{ $lockedLabel }}</span>
                            <div class="relative">
                                <select disabled class="cnm-select" aria-label="{{ $lockedLabel }} (locked on your plan)">
                                    <option value="">{{ $lockedLabel }}</option>
                                </select>
                                <a href="{{ route('user.subscription') }}"
                                   class="absolute top-1/2 -translate-y-1/2 right-7 z-10 inline-flex items-center gap-1 h-6 px-2 rounded-md bg-orange-500 hover:bg-orange-600 text-white text-[11px] font-semibold transition-colors"
                                   title="{{ $lockedTitle }}">
                                    <i class="fas fa-lock text-[9px]" aria-hidden="true"></i>Upgrade
                                </a>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>

    <!-- Preserve lead_category / folder across search form submissions -->
    <input type="hidden" name="lead_category" value="{{ $leadCategory ?? '' }}">
    @if(!empty($folderId))<input type="hidden" name="folder_id" value="{{ $folderId }}">@endif
    @if($importedOnly)<input type="hidden" name="source" value="import">@endif
    @if(!empty($emailStatus))<input type="hidden" name="email_status" value="{{ $emailStatus }}">@endif
    @if(!empty($followUpFilter))<input type="hidden" name="follow_up" value="{{ implode('_', $followUpFilter) }}">@endif
</form>

<!-- C · Lead types -->
@php
    $baseParams = request()->except(['lead_category', 'page']);
    $catPills = [
        ''            => ['label' => 'All Leads',   'icon' => 'fa-layer-group',    'tone' => 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50',          'count' => $stats['total']],
        'seo_weak'    => ['label' => 'SEO Weak',    'icon' => 'fa-layer-group',    'tone' => 'bg-orange-50/60 border-orange-200 text-orange-600 hover:bg-orange-50', 'count' => $categoryStats['seo_weak']],
        'low_rating'  => ['label' => 'Low Rating',  'icon' => 'fa-star',           'tone' => 'bg-pink-50/60 border-pink-200 text-pink-600 hover:bg-pink-50',         'count' => $categoryStats['low_rating']],
        'hot'         => ['label' => 'Hot',         'icon' => 'fa-fire',           'tone' => 'bg-red-50/60 border-red-200 text-red-600 hover:bg-red-50',             'count' => $categoryStats['hot']],
        'good'        => ['label' => 'Good',        'icon' => 'fa-thumbs-up',      'tone' => 'bg-amber-50/60 border-amber-200 text-amber-700 hover:bg-amber-50',     'count' => $categoryStats['good']],
        'competitive' => ['label' => 'Competitive', 'icon' => 'fa-scale-balanced', 'tone' => 'bg-violet-50/60 border-violet-200 text-violet-600 hover:bg-violet-50', 'count' => $categoryStats['competitive']],
        'inactive'    => ['label' => 'Inactive',    'icon' => 'fa-xmark',          'tone' => 'bg-white border-slate-300 text-slate-600 hover:bg-slate-50',          'count' => $categoryStats['inactive']],
    ];
    $chip = 'cnm-pill';
@endphp
<div class="mx-3 sm:mx-4 border-t border-slate-100"></div>
<div class="flex items-center gap-3 px-3 sm:px-4 py-2.5">
    <span class="text-[13px] font-semibold text-slate-800 flex-shrink-0">Filter by Type:</span>
    <div class="cnm-pills cnm-scroll flex items-center gap-1.5 overflow-x-auto min-w-0">
        @foreach($catPills as $catKey => $pill)
            @php
                $isActive = ($leadCategory ?? '') === $catKey && !($catKey === '' && $importedOnly);
                // "All Leads" also leaves the Imported filter
                $url = route('user.leads', $catKey === '' ? \Illuminate\Support\Arr::except($baseParams, ['source']) : array_merge($baseParams, ['lead_category' => $catKey]));
                $isSeoWeakPill = $catKey === 'seo_weak';
            @endphp
            @if($isSeoWeakPill && !$hasSeoAccess)
                <button type="button" onclick="showSeoUpgradeModal()"
                        class="{{ $chip }} bg-slate-50 border-slate-200 text-slate-400" title="Upgrade to unlock">
                    <i class="fas {{ $pill['icon'] }} text-[11px]" aria-hidden="true"></i>
                    {{ $pill['label'] }}
                    <i class="fas fa-lock text-[10px] text-purple-400" aria-hidden="true"></i>
                </button>
            @else
                <a href="{{ $url }}" @if($isActive) aria-current="true" @endif
                   class="{{ $chip }} {{ $isActive ? 'bg-slate-900 border-slate-900 text-white' : $pill['tone'] }}">
                    <i class="fas {{ $pill['icon'] }} text-[11px]" aria-hidden="true"></i>
                    {{ $pill['label'] }}
                    <span class="n">({{ $pill['count'] }})</span>
                </a>
            @endif
        @endforeach
        @if($importedCount > 0 || $importedOnly)
            <span class="w-px h-5 bg-slate-200 flex-shrink-0" aria-hidden="true"></span>
            <a href="{{ route('user.leads', $importedOnly ? request()->except(['source', 'page']) : array_merge(request()->except('page'), ['source' => 'import'])) }}"
               @if($importedOnly) aria-current="true" @endif data-testid="imported-filter" title="Leads you added with Import"
               class="{{ $chip }} {{ $importedOnly ? 'bg-slate-900 border-slate-900 text-white' : 'bg-sky-50/60 border-sky-200 text-sky-700 hover:bg-sky-50' }}">
                <i class="fas fa-file-import text-[11px]" aria-hidden="true"></i>
                Imported
                <span class="n">({{ $importedCount }})</span>
            </a>
        @endif
    </div>
</div>
</div>

<!-- C2 · Folders -->
@php
    $folderBaseParams = request()->except(['folder_id', 'page']);
    $folderDots = ['blue' => 'text-blue-500', 'green' => 'text-green-500', 'purple' => 'text-purple-500', 'red' => 'text-red-500', 'orange' => 'text-orange-500', 'pink' => 'text-pink-500', 'teal' => 'text-teal-500'];
    // Quick chips: the 3 biggest folders (plus the open one); the rest live in the dropdown and in Manage Folders
    $chipFolders = $folders->sortByDesc('leads_count')->take(3);
    if ($folderId && $folderId !== 'none' && !$chipFolders->contains('id', (int) $folderId)) {
        $openFolder = $folders->firstWhere('id', (int) $folderId);
        if ($openFolder) {
            $chipFolders = $chipFolders->take(2)->push($openFolder);
        }
    }
    $moreFolders = $folders->count() - $chipFolders->count();
@endphp
<div class="bg-white rounded-2xl border border-slate-200 mb-3 px-3 sm:px-4 py-2.5 flex flex-wrap xl:flex-nowrap items-center gap-2.5" data-testid="folders-bar">
    <span class="inline-flex items-center gap-2 text-[14px] font-semibold text-slate-900 flex-shrink-0 pr-1">
        <i class="far fa-folder text-orange-500 text-[17px]" aria-hidden="true"></i> Folders
        @if($folders->count() > 0)<span class="text-[12px] font-normal text-slate-400">({{ $folders->count() }})</span>@endif
    </span>

    @if($folders->count() > 0)
        @php
            $folderMenu = collect([
                ['key' => '', 'name' => 'All Folders', 'count' => $stats['total'], 'ai' => $analysedCount, 'icon' => 'fas fa-layer-group text-slate-400', 'params' => $folderBaseParams],
                ['key' => 'none', 'name' => 'No folder', 'count' => $noFolderCount, 'ai' => $noFolderAnalysed, 'icon' => 'far fa-folder text-slate-400', 'params' => array_merge($folderBaseParams, ['folder_id' => 'none'])],
            ])->concat($folders->map(fn ($folder) => [
                'key' => (string) $folder->id, 'name' => $folder->name, 'count' => $folder->leads_count, 'ai' => $folder->analysed_count,
                'icon' => 'fas fa-folder ' . ($folderDots[$folder->color] ?? $folderDots['blue']),
                'params' => array_merge($folderBaseParams, ['folder_id' => $folder->id]),
            ]));
            $folderCurrent = $folderMenu->firstWhere('key', (string) ($folderId ?? '')) ?? $folderMenu->first();
        @endphp
        <div class="relative order-1 sm:order-none w-full sm:w-80 flex-none min-w-0" data-testid="folder-dropdown">
            <button type="button" id="folderJump" class="cnm-fdd-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="folderJumpMenu"
                    aria-label="Folder: {{ $folderCurrent['name'] }}" title="{{ $folderCurrent['name'] }}" onclick="cnmFolderMenu()">
                <i class="{{ $folderCurrent['icon'] }} text-[13px]" aria-hidden="true"></i>
                <span class="truncate min-w-0 text-left">{{ $folderCurrent['name'] }}</span>
                @if($folderCurrent['key'] === '')<span class="cnm-fdd-sub">({{ $folders->count() }})</span>@endif
                @include('user.leads._folder-count', ['count' => $folderCurrent['count'], 'ai' => $folderCurrent['ai']])
                <i class="fas fa-chevron-down text-[10px] text-slate-400 flex-shrink-0" aria-hidden="true"></i>
            </button>
            <div id="folderJumpMenu" class="cnm-fdd-menu hidden" role="listbox" aria-label="Folders">
                <div class="cnm-fdd-head" data-testid="folder-menu-total">
                    <span>{{ $folders->count() }} {{ \Illuminate\Support\Str::plural('folder', $folders->count()) }}</span>
                    @if($analysedCount === null)<span>Leads</span>@else<span><span class="cnm-fdd-ai">AI analysed</span> / not yet</span>@endif
                </div>
                @if($folders->count() > 6)
                    <div class="relative mb-1.5">
                        <i class="fas fa-search absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] text-slate-400" aria-hidden="true"></i>
                        <input type="text" id="folderJumpSearch" placeholder="Search folders..." autocomplete="off" aria-label="Search folders"
                               oninput="cnmFolderMenuFilter(this.value)"
                               class="w-full h-8 pl-7 pr-2 border border-slate-200 rounded-lg text-[12.5px] focus:outline-none focus:border-orange-400">
                    </div>
                @endif
                <div class="max-h-72 overflow-y-auto cnm-scroll">
                    @foreach($folderMenu as $item)
                        <a href="{{ route('user.leads', $item['params']) }}" role="option" aria-selected="{{ $item['key'] === $folderCurrent['key'] ? 'true' : 'false' }}"
                           data-name="{{ \Illuminate\Support\Str::lower($item['name']) }}" title="{{ $item['name'] }}"
                           class="cnm-fdd-item {{ $item['key'] === $folderCurrent['key'] ? 'is-active' : '' }}">
                            <i class="{{ $item['icon'] }} text-[12px] w-4 text-center flex-shrink-0" aria-hidden="true"></i>
                            <span class="min-w-0 break-words">{{ $item['name'] }}</span>
                            @include('user.leads._folder-count', ['count' => $item['count'], 'ai' => $item['ai']])
                        </a>
                        @if($loop->index === 1 && $folders->count() > 0)<div class="my-1 border-t border-slate-100" aria-hidden="true"></div>@endif
                    @endforeach
                    <p id="folderJumpEmpty" class="hidden px-2 py-3 text-center text-[12px] text-slate-400">No folder found</p>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2 min-w-0 w-full xl:w-auto xl:flex-1 order-last xl:order-none">
        <div id="folderChipRow" class="cnm-noscroll flex items-center gap-2 overflow-hidden min-w-0 flex-1">
            <a href="{{ route('user.leads', array_merge($folderBaseParams, ['folder_id' => 'none'])) }}" @if($folderId === 'none') aria-current="true" @endif
               data-testid="folder-filter-none" title="Leads that are not in any folder"
               class="cnm-fchip {{ $folderId === 'none' ? 'is-active' : '' }}">
                <i class="far fa-folder text-slate-500" aria-hidden="true"></i>
                No folder
                <span class="n">({{ $noFolderCount }})</span>
            </a>

            @foreach($chipFolders as $folder)
                @php $isActive = (string) $folderId === (string) $folder->id; @endphp
                <a href="{{ route('user.leads', array_merge($folderBaseParams, ['folder_id' => $folder->id])) }}" @if($isActive) aria-current="true" @endif
                   class="cnm-fchip {{ $isActive ? 'is-active' : '' }}" title="{{ $folder->name }}" data-folder-chip @if($isActive) data-keep @endif>
                    <i class="fas fa-folder {{ $folderDots[$folder->color] ?? $folderDots['blue'] }}" aria-hidden="true"></i>
                    <span class="max-w-[90px] sm:max-w-[110px] truncate">{{ $folder->name }}</span>
                    <span class="n">({{ $folder->leads_count }})</span>
                </a>
            @endforeach

        </div>
            {{-- Always on screen; chips that do not fit are hidden and added to this count (cnmFitFolderChips) --}}
            <button type="button" id="folderMore" data-base="{{ $moreFolders }}" onclick="event.stopPropagation(); cnmFolderMenu(true)"
                    class="cnm-fchip cnm-fmore" data-testid="folders-more" title="Show all {{ $folders->count() }} folders"
                    @if($moreFolders === 0) style="display:none" @endif>
                <span>+<span id="folderMoreN">{{ $moreFolders }}</span> more</span>
                <i class="fas fa-chevron-down text-[9px]" aria-hidden="true"></i>
            </button>
        </div>
    @else
        <span class="text-[12.5px] text-slate-500 flex-1">No folders yet. Create one to group your leads.</span>
    @endif

    <span class="hidden xl:block w-px h-7 bg-slate-200 flex-shrink-0" aria-hidden="true"></span>
    <button type="button" onclick="openFolderModal([], 'manage')" class="cnm-btn cnm-btn-neutral flex-shrink-0 ml-auto xl:ml-0">
        <i class="fas fa-plus text-[11px]" aria-hidden="true"></i> Manage Folders
    </button>
</div>

    @if($leads->count() > 0)
        <!-- D · Bulk / page actions: one row on large screens, stacked on phones -->
        @php
            $exportLimit = Auth::user()->getFeatureLimit('export_leads');
            $todayExportCount = \App\Models\ExportHistory::where('user_id', Auth::id())
                ->whereDate('created_at', today())
                ->count();
            $canExport = $exportLimit === -1 || $todayExportCount < $exportLimit;
        @endphp

        <div class="bg-white rounded-t-2xl border border-slate-200 border-b-0">
            <div id="cnmActions" class="cnm-actions px-3 sm:px-4 py-2.5 flex items-center gap-2">

                <!-- Select all -->
                <div class="flex items-center gap-2 flex-shrink-0">
                    <label for="selectAll" class="inline-flex items-center gap-2.5 h-9 pr-1 cursor-pointer">
                        <input type="checkbox" id="selectAll" class="w-[18px] h-[18px] rounded border-slate-300 accent-orange-500 cursor-pointer">
                        <span class="text-[13.5px] font-semibold text-slate-900 whitespace-nowrap">Select All</span>
                    </label>
                    <span id="selectedCount" class="text-[12.5px] text-slate-500 whitespace-nowrap" aria-live="polite">(0 selected)</span>
                </div>

                <!-- Delete (phones: top row, right; larger screens: last) -->
                <div id="bulkDeleteWrap" class="hidden ml-auto sm:order-last flex-shrink-0">
                    <button onclick="bulkDelete()" class="cnm-btn cnm-btn-danger">
                        <i class="fas fa-trash-can" aria-hidden="true"></i> Delete
                    </button>
                </div>

                <!-- Bulk actions (shown when rows are checked) -->
                <div id="bulkActions" class="hidden w-full sm:w-auto flex-shrink-0">
                    <div class="cnm-actions-group grid grid-cols-2 gap-2 sm:flex sm:items-center">
                        <span class="hidden sm:block w-px h-7 bg-slate-200 mx-1" aria-hidden="true"></span>
                        <label for="bulkStatus" class="sr-only">Change Status</label>
                        <select id="bulkStatus" class="cnm-select is-sm sm:!w-auto">
                            <option value="">Change Status</option>
                            <option value="not_contacted">Not Contacted</option>
                            <option value="contacted">Contacted</option>
                            <option value="responded">Responded</option>
                            <option value="converted">Converted</option>
                            <option value="closed">Closed</option>
                        </select>
                        <button onclick="bulkUpdateStatus()" class="cnm-btn cnm-btn-navy">
                            <i class="fas fa-check" aria-hidden="true"></i> Update<span class="cnm-lbl-x">&nbsp;Status</span>
                        </button>
                        <button onclick="openFolderModal(getSelectedLeadIds(), 'move')" class="cnm-btn cnm-btn-neutral" title="Move to Folder" aria-label="Move to Folder">
                            <i class="fas fa-folder-open text-slate-500" aria-hidden="true"></i><span class="cnm-lbl-x">Move to Folder</span>
                        </button>
                        <button onclick="addSelectedToLeadCenter()" class="cnm-btn cnm-btn-neutral" title="Add to Lead Center" aria-label="Add to Lead Center">
                            <i class="fas fa-bullseye text-slate-500" aria-hidden="true"></i><span class="cnm-lbl-x">Add to Lead Center</span>
                        </button>
                        @if(\App\Services\PlanFeatures::enabled(auth()->user(), 'ai_sales_profile_enabled'))
                            <button type="button" onclick="cnmOpenAnalyze(getSelectedLeadIds())" class="cnm-btn cnm-btn-primary col-span-2" data-testid="analyze-with-ai" title="Analyze with AI">
                                <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Analyze<span class="cnm-lbl-x">&nbsp;with AI</span>
                            </button>
                            <button type="button" onclick="cnmOwnAgent(getSelectedLeadIds())" class="cnm-btn cnm-btn-neutral col-span-2" data-testid="own-agent" title="Use your own AI agent (Muse, ChatGPT…)" aria-label="Use your own AI agent">
                                <i class="fas fa-robot text-slate-500" aria-hidden="true"></i><span class="cnm-lbl-x">Own AI agent</span>
                            </button>
                        @endif
                    </div>
                </div>

                <!-- Always-visible tools -->
                <div class="cnm-actions-group grid grid-cols-3 gap-2 w-full sm:w-auto sm:flex sm:items-center flex-shrink-0">
                    @if($hasSeoAccess)
                        <button type="button" onclick="startSeoAnalytics()" id="seoAnalyticsBtn" class="cnm-btn cnm-btn-purple" title="SEO Analytics">
                            <i class="fas fa-chart-simple" aria-hidden="true"></i> SEO<span class="hidden sm:inline cnm-lbl-x">&nbsp;Analytics</span>
                        </button>
                    @else
                        <button type="button" onclick="showSeoUpgradeModal()" class="cnm-btn cnm-btn-locked" title="SEO Analytics (upgrade)">
                            <i class="fas fa-lock" aria-hidden="true"></i> SEO<span class="hidden sm:inline cnm-lbl-x">&nbsp;Analytics</span>
                        </button>
                    @endif

                    <div class="relative">
                        @if($canExport)
                            <button type="button" onclick="toggleExportDropdown()" aria-haspopup="true" class="cnm-btn cnm-btn-neutral w-full">
                                <i class="fas fa-download text-slate-600" aria-hidden="true"></i> Export
                                <i class="fas fa-chevron-down text-[10px] text-slate-500" aria-hidden="true"></i>
                            </button>
                            <div id="exportDropdown" class="hidden absolute right-0 mt-2 w-48 rounded-xl shadow-lg bg-white border border-slate-200 z-20 overflow-hidden py-1">
                                <a href="{{ route('user.leads.export', request()->all()) }}"
                                   class="flex items-center gap-2.5 px-3.5 py-2 text-[13px] text-slate-700 hover:bg-orange-50 hover:text-orange-700 transition-colors">
                                    <i class="fas fa-file-csv text-blue-500 w-4 text-center" aria-hidden="true"></i> Export as CSV
                                </a>
                                <a href="{{ route('user.leads.export.excel', request()->all()) }}"
                                   class="flex items-center gap-2.5 px-3.5 py-2 text-[13px] text-slate-700 hover:bg-orange-50 hover:text-orange-700 transition-colors">
                                    <i class="fas fa-file-excel text-green-600 w-4 text-center" aria-hidden="true"></i> Export as Excel
                                </a>
                            </div>
                        @else
                            <button type="button" onclick="showExportLimitModal()" class="cnm-btn cnm-btn-locked w-full">
                                <i class="fas fa-download" aria-hidden="true"></i> Export <i class="fas fa-lock text-[10px]" aria-hidden="true"></i>
                            </button>
                        @endif
                    </div>

                    <button type="button" onclick="toggleLeadsVisibility()" id="toggleVisibilityBtn" class="cnm-btn cnm-btn-neutral" title="Hide or show contact details">
                        <i class="fas fa-eye-slash text-slate-500" id="visibilityIcon"></i>
                        <span id="visibilityText" class="cnm-lbl-x">Hide Details</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- E · Leads Table -->
        <div class="bg-white rounded-b-2xl border border-slate-200">
            <div class="overflow-x-auto">
                <table class="cnm-table w-full min-w-[1000px]">
                    <thead class="bg-slate-50 border-y border-slate-200">
                        <tr>
                            <th class="w-12"><span class="sr-only">Select</span></th>
                            <th class="min-w-[180px]">Business</th>
                            <th class="w-36">Lead Type</th>
                            <th class="min-w-[230px]">Contact</th>
                            <th class="w-40">Location</th>
                            <th class="w-36">Rating</th>
                            <th class="{{ ($mode ?? 'manual') === 'auto' ? 'min-w-[200px]' : 'w-36' }}">{{ ($mode ?? 'manual') === 'auto' ? 'Email response' : 'Status' }}</th>
                            <th class="w-24 !text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($leads as $lead)
                            @php $aiState = $aiStates[$lead->id] ?? null; @endphp
                            <tr class="{{ $aiState === 'completed' ? 'bg-emerald-50/70 hover:bg-emerald-50' : ($aiState === 'open' ? 'bg-sky-50/60 hover:bg-sky-50' : 'hover:bg-slate-50') }} cursor-pointer lead-row transition-colors"
                                data-lead-id="{{ $lead->id }}" data-ai-state="{{ $aiState }}" data-lead-name="{{ $lead->name }}">
                                <td class="w-12 {{ $aiState === 'completed' ? 'border-l-4 border-emerald-400' : ($aiState === 'open' ? 'border-l-4 border-sky-400' : '') }}">
                                    <input type="checkbox"
                                           class="w-4 h-4 rounded border-slate-300 accent-orange-500 lead-checkbox"
                                           value="{{ $lead->id }}"
                                           aria-label="Select {{ $lead->name }}"
                                           onclick="event.stopPropagation()">
                                </td>

                                <td>
                                    <div class="text-[13px] font-semibold text-gray-900 leading-snug break-words contact-detail" data-type="name" data-original="{{ $lead->name }}">{{ $lead->name }}</div>
                                    @if($lead->found_via_api === \App\Models\SavedLead::SOURCE_IMPORT)
                                        <span class="mt-1 inline-flex items-center gap-1 text-[10.5px] font-semibold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-700" title="Imported on {{ $lead->created_at->format('M d, Y') }}" data-testid="imported-badge">
                                            <i class="fas fa-file-import" aria-hidden="true"></i> Imported
                                        </span>
                                    @endif
                                    @if($aiState === 'completed')
                                        <span class="mt-1 inline-flex items-center gap-1 text-[10.5px] font-semibold px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800" title="This lead was analysed with AI" data-testid="ai-analyzed-badge">
                                            <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> AI analysed
                                        </span>
                                    @elseif($aiState === 'open')
                                        <span class="mt-1 inline-flex items-center gap-1 text-[10.5px] font-semibold px-1.5 py-0.5 rounded-md bg-sky-100 text-sky-800" title="AI analysis is queued or running">
                                            <i class="fas fa-spinner fa-spin" aria-hidden="true"></i> AI analysing
                                        </span>
                                    @endif
                                </td>

                                {{-- Lead Type Badge --}}
                                @php
                                    $cat = $lead->lead_category;
                                    $catCfg = [
                                        'hot'         => ['cls' => 'bg-red-50 text-red-700 border-red-200',          'icon' => 'fa-fire',           'label' => 'Hot Lead',    'sub' => 'Contact now',  'tip' => 'No website · low reviews · recently active'],
                                        'good'        => ['cls' => 'bg-yellow-50 text-yellow-800 border-yellow-100', 'icon' => 'fa-thumbs-up',      'label' => 'Good Lead',   'sub' => 'Worth trying', 'tip' => 'Moderate reviews · recently active'],
                                        'competitive' => ['cls' => 'bg-violet-50 text-violet-700 border-violet-200',       'icon' => 'fa-scale-balanced', 'label' => 'Competitive', 'sub' => 'Strong pitch', 'tip' => 'High reviews or older activity'],
                                        'inactive'    => ['cls' => 'bg-slate-50 text-slate-600 border-slate-200',    'icon' => 'fa-circle-xmark',   'label' => 'Inactive',    'sub' => 'Skip this',    'tip' => 'No activity in 365+ days'],
                                    ];
                                    $cfg = $catCfg[$cat] ?? $catCfg['inactive'];
                                @endphp
                                <td class="w-36">
                                    <div class="relative group inline-block" title="{{ $cfg['tip'] }}">
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md border text-[11.5px] font-medium whitespace-nowrap {{ $cfg['cls'] }}">
                                            <i class="fas {{ $cfg['icon'] }} text-[10px]" aria-hidden="true"></i>{{ $cfg['label'] }}
                                        </span>
                                        <span class="sr-only">{{ $cfg['sub'] }}</span>
                                        {{-- Tooltip --}}
                                        <div class="absolute bottom-full left-0 mb-2 px-2.5 py-1.5 bg-gray-900 text-white text-xs rounded-lg opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none whitespace-nowrap z-20 shadow-lg" aria-hidden="true">
                                            {{ $cfg['tip'] }}
                                        </div>
                                    </div>
                                </td>

                                <td class="max-w-[300px]">
                                    <div class="space-y-0.5">
                                        @if($lead->phone)
                                            <div class="flex items-center gap-1.5 text-[12px] text-slate-700 min-w-0 leading-5">
                                                <i class="fas fa-phone w-3.5 text-center text-slate-500 text-[10px] flex-shrink-0" aria-hidden="true"></i>
                                                <span class="contact-detail break-all" data-type="phone" data-original="{{ $lead->phone }}">{{ $lead->phone }}</span>
                                                <button onclick="event.stopPropagation(); copyToClipboard(@js($lead->phone), this)"
                                                        class="cnm-copy copy-btn"
                                                        title="Copy phone" aria-label="Copy phone">
                                                    <i class="fas fa-copy text-[10px]"></i>
                                                </button>
                                            </div>
                                        @endif
                                        {{-- Email, or "No email" + Add email (saved on the lead, so AI Outreach shows it too) --}}
                                        @include('user.partials._lead-email', ['lead' => $lead])
                                        @if($lead->website)
                                            <div class="flex items-center gap-1.5 text-[12px] min-w-0 leading-5">
                                                <i class="fas fa-globe w-3.5 text-center text-slate-500 text-[10px] flex-shrink-0" aria-hidden="true"></i>
                                                <a href="{{ \App\Support\SafeUrl::href($lead->website) }}" rel="noopener noreferrer" target="_blank" class="text-blue-600 hover:text-blue-800 hover:underline break-all contact-detail" data-type="website" data-original="{{ str_replace(['http://', 'https://'], '', $lead->website) }}">
                                                    {{ str_replace(['http://', 'https://'], '', $lead->website) }}
                                                </a>
                                                <button onclick="event.stopPropagation(); copyToClipboard(@js($lead->website), this)"
                                                        class="cnm-copy copy-btn"
                                                        title="Copy website" aria-label="Copy website">
                                                    <i class="fas fa-copy text-[10px]"></i>
                                                </button>
                                            </div>
                                            {{-- SEO Score Badge --}}
                                            <div id="seo-score-{{ $lead->id }}" class="pl-5">
                                                @if(!$hasSeoAccess)
                                                    <button onclick="event.stopPropagation(); showSeoUpgradeModal()"
                                                            class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-md bg-purple-50 text-purple-600 border border-purple-100 hover:bg-purple-100 transition-colors">
                                                        <i class="fas fa-lock text-[9px]" aria-hidden="true"></i> SEO Score
                                                    </button>
                                                @elseif($lead->seo_score === null)
                                                    {{-- Not checked yet; will be filled by SEO Analytics button --}}
                                                @elseif($lead->seo_score < 0)
                                                    {{-- Checked, but no score was available — never show an invented number --}}
                                                    <span class="inline-flex items-center gap-1.5 text-[11px] text-slate-500">
                                                        <i class="fas fa-exclamation-circle text-orange-400" aria-hidden="true"></i>
                                                        SEO N/A
                                                        <button onclick="event.stopPropagation(); retrySeoCheck({{ (int) $lead->id }}, this)"
                                                                class="ml-0.5 inline-flex items-center gap-1 text-[11px] font-medium px-1.5 py-0.5 rounded-md bg-orange-50 text-orange-700 hover:bg-orange-100 transition-colors">
                                                            <i class="fas fa-redo text-[8px]" aria-hidden="true"></i> Retry
                                                        </button>
                                                    </span>
                                                @else
                                                    @php
                                                        $seoScore = $lead->seo_score;
                                                        if ($seoScore <= 50) {
                                                            $seoBg = 'bg-red-50'; $seoText = 'text-red-700'; $seoLabel = 'Weak';
                                                        } elseif ($seoScore <= 70) {
                                                            $seoBg = 'bg-yellow-50'; $seoText = 'text-yellow-800'; $seoLabel = 'OK';
                                                        } else {
                                                            $seoBg = 'bg-green-50'; $seoText = 'text-green-700'; $seoLabel = 'Strong';
                                                        }
                                                    @endphp
                                                    <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-md {{ $seoBg }} {{ $seoText }}">
                                                        <i class="fas fa-tachometer-alt" aria-hidden="true"></i> SEO {{ $seoScore }} · {{ $seoLabel }}
                                                    </span>
                                                @endif
                                            </div>
                                        @else
                                            <div>
                                                <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-md bg-red-50 text-red-700">
                                                    <i class="fas fa-ban" aria-hidden="true"></i> No Website · SEO Weak
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                </td>

                                <td class="w-40">
                                    <div class="text-[12px] text-slate-600 leading-snug break-words contact-detail" data-type="location" data-original="{{ $lead->search_location }}">
                                        {{ $lead->search_location }}
                                    </div>
                                </td>

                                <td class="w-36">
                                    @if($lead->rating && $lead->rating > 0)
                                        <div class="flex items-center gap-1.5">
                                            <div class="flex text-amber-400 text-[11px] gap-px" aria-hidden="true">
                                                @for($i = 1; $i <= 5; $i++)
                                                    @if($i <= floor($lead->rating))
                                                        <i class="fas fa-star"></i>
                                                    @elseif($i <= $lead->rating)
                                                        <i class="fas fa-star-half-alt"></i>
                                                    @else
                                                        <i class="far fa-star"></i>
                                                    @endif
                                                @endfor
                                            </div>
                                            <span class="text-[13px] font-semibold text-gray-900">{{ number_format($lead->rating, 1) }}</span>
                                        </div>
                                        @if($lead->total_reviews > 0)
                                            <div class="text-[11.5px] text-slate-500">{{ number_format($lead->total_reviews) }} reviews</div>

                                            @php
                                                // Try reviews_sample first (pro plan), then fall back to last_review_date column (growth plan)
                                                $reviewsSample = $lead->reviews_sample ? json_decode($lead->reviews_sample, true) : [];
                                                $latestReviewDate = null;

                                                if (!empty($reviewsSample) && is_array($reviewsSample)) {
                                                    $latestTime = 0;
                                                    foreach ($reviewsSample as $review) {
                                                        if (isset($review['time']) && $review['time'] > $latestTime) {
                                                            $latestTime = $review['time'];
                                                        }
                                                    }
                                                    if ($latestTime > 0) {
                                                        $latestReviewDate = \Carbon\Carbon::createFromTimestamp($latestTime);
                                                    }
                                                }

                                                // Fallback to last_review_date DB column (saved from API's latest_review_date)
                                                if (!$latestReviewDate && $lead->last_review_date) {
                                                    $latestReviewDate = \Carbon\Carbon::parse($lead->last_review_date);
                                                }
                                            @endphp

                                            @if($latestReviewDate)
                                                <p class="text-[10.5px] text-slate-400">
                                                    Last: {{ $latestReviewDate->diffForHumans() }}
                                                </p>
                                            @endif
                                        @endif
                                    @else
                                        <span class="text-xs text-slate-400">No rating</span>
                                    @endif
                                </td>

                                <td class="w-44">
                                @if(($mode ?? 'manual') === 'auto')
                                    @php
                                        $es = $emailStates[$lead->id] ?? null;
                                        $esKey = $es['state'] ?? 'not_emailed';
                                        $esDef = \App\Services\EmailTracking\LeadEmailStatus::STATES[$esKey];
                                    @endphp
                                    <div class="space-y-1" data-testid="lead-email-status">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11.5px] font-medium {{ $esDef['badge'] }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $esDef['dot'] }}" aria-hidden="true"></span>
                                            {{ $esDef['label'] }}
                                        </span>
                                        @if($es)
                                            <a href="{{ route('user.email-analytics.email', $es['last']->id) }}" onclick="event.stopPropagation()" class="block text-[11px] text-slate-700 hover:text-orange-600 hover:underline leading-snug line-clamp-2" title="{{ $es['last']->subject }}">{{ \Illuminate\Support\Str::limit($es['last']->subject, 60) }}</a>
                                            <div class="text-[11px] text-slate-500 leading-tight">
                                                {{ $es['last']->provider === \App\Models\OutboundEmail::PROVIDER_RESEND ? 'Resend' : 'Gmail' }}
                                                · {{ $es['at']?->format('M d, H:i') }}
                                                @if($es['emails'] > 1) · {{ $es['emails'] }} emails @endif
                                            </div>
                                        @else
                                            <div class="text-[11px] text-slate-400 leading-tight">No email sent yet</div>
                                        @endif
                                        @if($fp = $followUpPeople[$lead->id] ?? null)
                                            <div class="text-[11px] leading-tight" data-testid="lead-follow-up">
                                                @if($fp['state'])
                                                    <span class="font-medium {{ $fp['state'] === 'ready' ? 'text-orange-600' : 'text-slate-600' }}">Follow-up {{ count($fp['done']) + 1 }} {{ $fp['state'] === 'ready' ? 'ready' : 'on ' . \Illuminate\Support\Carbon::parse(min($fp['open']))->format('M j') }}</span>
                                                @endif
                                                @if($fp['done'])
                                                    <span class="text-green-700">{{ $fp['state'] ? '· ' : '' }}{{ count($fp['done']) }} done</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    @php
                                        $statusColors = [
                                            'not_contacted' => 'bg-amber-50 text-amber-800 border-amber-200',
                                            'contacted'     => 'bg-blue-50 text-blue-700 border-blue-200',
                                            'responded'     => 'bg-teal-50 text-teal-700 border-teal-200',
                                            'converted'     => 'bg-green-50 text-green-700 border-green-200',
                                            'closed'        => 'bg-slate-100 text-slate-600 border-slate-200',
                                            'follow_up'     => 'bg-purple-50 text-purple-700 border-purple-200',
                                        ];
                                        $statusDots = [
                                            'not_contacted' => 'bg-amber-500', 'contacted' => 'bg-blue-500', 'responded' => 'bg-teal-500',
                                            'converted' => 'bg-green-500', 'closed' => 'bg-slate-400', 'follow_up' => 'bg-purple-500',
                                        ];
                                        $statusLabels = [
                                            'not_contacted' => 'Pending',
                                            'contacted'     => 'Contacted',
                                            'responded'     => 'Responded',
                                            'converted'     => 'Converted',
                                            'closed'        => 'Closed',
                                            'follow_up'     => 'Follow Up',
                                        ];

                                        // Build channel link from follow_up_source
                                        $fuSource   = $lead->follow_up_source;
                                        $fuDate     = $lead->follow_up_date;
                                        $chUrl      = '';
                                        $chIcon     = '';
                                        $chLabel    = '';
                                        if ($fuSource && $fuDate) {
                                            $socials = is_array($lead->social_links)
                                                ? $lead->social_links
                                                : (json_decode($lead->social_links ?? '[]', true) ?? []);
                                            if ($fuSource === 'email') {
                                                $chUrl   = $lead->email ? 'mailto:' . $lead->email : '';
                                                $chIcon  = 'fas fa-envelope';
                                                $chLabel = 'Email';
                                            } elseif ($fuSource === 'whatsapp') {
                                                $ph = preg_replace('/\D/', '', $lead->phone ?? '');
                                                $chUrl   = $ph ? 'https://wa.me/' . $ph : '';
                                                $chIcon  = 'fab fa-whatsapp';
                                                $chLabel = 'WhatsApp';
                                            } else {
                                                $pMap = ['facebook'=>['facebook.com'],'linkedin'=>['linkedin.com'],'x'=>['twitter.com','x.com'],'instagram'=>['instagram.com']];
                                                $iMap = ['facebook'=>'fab fa-facebook','linkedin'=>'fab fa-linkedin','x'=>'fab fa-x-twitter','instagram'=>'fab fa-instagram'];
                                                $lMap = ['facebook'=>'Facebook','linkedin'=>'LinkedIn','x'=>'X','instagram'=>'Instagram'];
                                                foreach ($socials as $sl) {
                                                    foreach ($pMap[$fuSource] ?? [] as $p) {
                                                        if (str_contains($sl, $p)) { $chUrl = $sl; break 2; }
                                                    }
                                                }
                                                $chIcon  = $iMap[$fuSource] ?? 'fas fa-link';
                                                $chLabel = $lMap[$fuSource] ?? $fuSource;
                                            }
                                        }
                                    @endphp
                                    <div class="space-y-1">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-[11.5px] font-medium {{ $statusColors[$lead->contact_status] ?? 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                            <span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$lead->contact_status] ?? 'bg-slate-400' }}" aria-hidden="true"></span>
                                            {{ $statusLabels[$lead->contact_status] ?? 'Unknown' }}
                                        </span>

                                        @if($fuDate)
                                            @if($lead->contact_status === 'follow_up')
                                                {{-- Done --}}
                                                <div class="flex items-center gap-1 text-[11px] font-medium text-green-700">
                                                    <i class="fas fa-check-circle text-[10px]" aria-hidden="true"></i>
                                                    Follow up was done on {{ \Carbon\Carbon::parse($fuDate)->format('M d, Y') }}
                                                </div>
                                            @else
                                                {{-- Pending follow-up --}}
                                                <div class="flex items-center gap-1 flex-wrap">
                                                    <span class="inline-flex items-center gap-1 text-[11px] font-medium text-purple-700 bg-purple-50 border border-purple-200 px-1.5 py-0.5 rounded-md">
                                                        <i class="fas fa-calendar-alt text-[9px]" aria-hidden="true"></i>
                                                        {{ \Carbon\Carbon::parse($fuDate)->format('M d') }}
                                                    </span>
                                                    @if($chUrl)
                                                        <a href="{{ $chUrl }}"
                                                           target="{{ $fuSource === 'email' ? '_self' : '_blank' }}"
                                                           onclick="event.stopPropagation()"
                                                           title="Open {{ $chLabel }}"
                                                           class="inline-flex items-center gap-1 text-[11px] font-medium text-white bg-purple-600 hover:bg-purple-700 px-1.5 py-0.5 rounded-md transition-colors">
                                                            <i class="{{ $chIcon }} text-[9px]" aria-hidden="true"></i> {{ $chLabel }}
                                                        </a>
                                                    @endif
                                                </div>
                                                <div class="text-[11px] text-slate-500 leading-tight">Do follow up on this date</div>
                                            @endif
                                        @endif
                                    </div>
                                @endif
                                </td>

                                <td class="w-24">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button type="button" class="cnm-act is-activity" data-testid="lead-activity-button"
                                                onclick="event.stopPropagation(); openLeadActivity({{ $lead->id }}, @js($lead->name))"
                                                title="Lead activity" aria-label="Lead activity">
                                            <i class="fas fa-clock-rotate-left"></i>
                                        </button>
                                        <button class="cnm-act is-view view-btn"
                                                onclick="event.stopPropagation(); openLeadDetails({{ $lead->id }})"
                                                title="View lead details" aria-label="View lead details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="cnm-act is-copy copy-all-btn"
                                                onclick="event.stopPropagation(); copyAllLeadData({{ json_encode([
                                                    'name' => $lead->name,
                                                    'category' => $lead->category,
                                                    'phone' => $lead->phone,
                                                    'email' => $lead->email,
                                                    'website' => $lead->website,
                                                    'location' => $lead->search_location,
                                                    'address' => $lead->address,
                                                    'rating' => $lead->rating,
                                                    'total_reviews' => $lead->total_reviews,
                                                    'status' => $lead->contact_status
                                                ]) }})"
                                                title="Copy all lead data" aria-label="Copy all lead data">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- F · Pagination -->
        <div class="mt-3 bg-white rounded-2xl border border-slate-200 px-3 sm:px-4 py-2.5 flex flex-col lg:flex-row items-center justify-between gap-2.5 cnm-pagination">
            <div class="flex flex-wrap items-center justify-center gap-3">
                <div class="text-[12.5px] text-slate-600">
                    Showing <span class="font-semibold text-gray-900">{{ $leads->firstItem() }}</span> to
                    <span class="font-semibold text-gray-900">{{ $leads->lastItem() }}</span> of
                    <span class="font-semibold text-gray-900">{{ $leads->total() }}</span> results
                </div>
                <!-- Per Page Selector -->
                <div class="flex items-center gap-2">
                    <label for="perPage" class="text-xs text-slate-500">Per page:</label>
                    <select id="perPage" onchange="changePerPage(this.value)" class="cnm-select is-sm !w-20">
                        <option value="10"  {{ request('per_page', 30) == 10  ? 'selected' : '' }}>10</option>
                        <option value="20"  {{ request('per_page', 30) == 20  ? 'selected' : '' }}>20</option>
                        <option value="30"  {{ request('per_page', 30) == 30  ? 'selected' : '' }}>30</option>
                        <option value="50"  {{ request('per_page', 30) == 50  ? 'selected' : '' }}>50</option>
                        <option value="100" {{ request('per_page', 30) == 100 ? 'selected' : '' }}>100</option>
                        <option value="all" {{ request('per_page') == 'all'   ? 'selected' : '' }}>All</option>
                    </select>
                </div>
            </div>
            {{ $leads->links('pagination::tailwind') }}
        </div>
    @else
        <!-- Empty State -->
        <div class="bg-white rounded-2xl border border-slate-200 px-6 py-10 text-center">
            <span class="mx-auto mb-4 w-14 h-14 rounded-2xl bg-orange-50 flex items-center justify-center" aria-hidden="true">
                <i class="fas fa-bookmark text-orange-500 text-xl"></i>
            </span>
            <h3 class="text-lg font-semibold text-gray-900 mb-1">No Saved Leads</h3>
            <p class="text-[13px] text-slate-500 mb-4 max-w-md mx-auto">You haven't saved any leads yet. Search Google Maps for businesses in your niche, save the best ones, then let AI qualify them for you.</p>
            <a href="{{ route('user.search') }}" class="cnm-btn cnm-btn-primary !h-9 !px-5 !text-[13px]">
                <i class="fas fa-search" aria-hidden="true"></i>Search for Leads
            </a>
        </div>
    @endif
</div>


@include('user.leads._import-modal')
@include('user.leads._activity-modal')

<!-- Lead Details Panel -->
<div id="leadDetailsPanel" class="fixed inset-y-0 right-0 w-96 bg-white shadow-2xl transform translate-x-full transition-transform duration-300 ease-in-out z-50">
    <div class="h-full flex flex-col">
        <!-- Panel Header -->
        <div class="bg-primary-600 px-6 py-4 flex items-center justify-between">
            <h3 class="text-lg font-semibold text-white">Lead Details</h3>
            <button onclick="closeLeadDetails()" class="text-white hover:text-gray-200">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>

        <!-- Panel Content -->
        <div class="flex-1 overflow-y-auto p-6" id="leadDetailsContent">
            <!-- Content will be dynamically populated -->
        </div>
    </div>
</div>

<!-- Overlay -->
<div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 hidden z-40" onclick="closeLeadDetails()"></div>

<!-- SEO Progress Bar (fixed bottom, non-dismissible) -->
<div id="seoProgressBar" class="hidden fixed bottom-0 left-0 right-0 z-[60] bg-white border-t-4 border-blue-500 shadow-2xl px-6 py-4">
    <div class="max-w-4xl mx-auto">
        <div class="flex items-center justify-between mb-2">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-tachometer-alt text-blue-600 text-sm animate-pulse"></i>
                </div>
                <div>
                    <p class="text-sm font-semibold text-gray-800">SEO Analysis Running...</p>
                    <p class="text-xs text-gray-500" id="seoProgressText">Preparing checks...</p>
                </div>
            </div>
            <div class="text-right">
                <span class="text-2xl font-bold text-blue-600" id="seoProgressPct">0%</span>
                <p class="text-[10px] text-gray-400 mt-0.5">Do not close this page</p>
            </div>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-3 overflow-hidden">
            <div id="seoProgressFill"
                 class="h-3 rounded-full transition-all duration-500 ease-out bg-orange-500"
                 style="width: 0%"></div>
        </div>
        <p class="text-[10px] text-center text-gray-400 mt-1.5">
            <i class="fas fa-lock text-[9px] mr-1"></i>Analysis will complete automatically — please keep this page open
        </p>
    </div>
</div>

<!-- SEO Upgrade Modal -->
<div id="seoUpgradeModal" class="hidden fixed inset-0 z-[70] flex items-center justify-center">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="closeSeoUpgradeModal()"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl max-w-md w-full mx-4 p-8 text-center">
        <div class="w-16 h-16 bg-purple-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-tachometer-alt text-purple-600 text-2xl"></i>
        </div>
        <h2 class="text-xl font-bold text-gray-900 mb-2">SEO Analytics — Paid Feature</h2>
        <p class="text-gray-600 text-sm mb-6">Upgrade to a paid plan to unlock SEO Analytics and see the performance score of every lead's website.</p>
        <div class="flex gap-3 justify-center">
            <a href="{{ route('user.subscription') }}" class="bg-purple-600 hover:bg-purple-700 text-white px-6 py-2.5 rounded-lg font-medium text-sm transition-colors">
                <i class="fas fa-arrow-up mr-1"></i> Upgrade Now
            </a>
            <button onclick="closeSeoUpgradeModal()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-6 py-2.5 rounded-lg font-medium text-sm transition-colors">
                Cancel
            </button>
        </div>
    </div>
</div>

<!-- Export Limit Modal -->
<div id="exportLimitModal" class="hidden fixed inset-0 z-[70] flex items-center justify-center">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="closeExportLimitModal()"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl max-w-md w-full mx-4 p-8 text-center">
        <div class="w-16 h-16 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-download text-orange-500 text-2xl"></i>
        </div>
        @if($exportLimit === 0)
            <h2 class="text-xl font-bold text-gray-900 mb-2">Export Not Available</h2>
            <p class="text-gray-600 text-sm mb-2">Export leads is not available on the <span class="font-semibold">Free Trial</span> plan.</p>
            <p class="text-gray-500 text-xs mb-6">Upgrade to a paid plan to unlock CSV & Excel export.</p>
        @else
            <h2 class="text-xl font-bold text-gray-900 mb-2">Export Limit Reached</h2>
            <p class="text-gray-600 text-sm mb-2">
                You have used <span class="font-semibold text-orange-600">{{ $todayExportCount }}</span>
                of <span class="font-semibold">{{ $exportLimit }}</span> exports this month.
            </p>
            <p class="text-gray-500 text-xs mb-6">Upgrade your package to get more exports or unlimited access.</p>
        @endif
        <div class="flex gap-3 justify-center">
            <a href="{{ route('user.subscription') }}" class="bg-orange-500 hover:bg-orange-600 text-white px-6 py-2.5 rounded-lg font-medium text-sm transition-colors">
                <i class="fas fa-arrow-up mr-1"></i> Upgrade Now
            </a>
            <button onclick="closeExportLimitModal()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-6 py-2.5 rounded-lg font-medium text-sm transition-colors">
                Cancel
            </button>
        </div>
    </div>
</div>

<!-- ===== Move to Folder Modal ===== -->
<div id="folderModal" class="fixed inset-0 z-50 hidden" aria-modal="true" role="dialog">
    <!-- Backdrop -->
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeFolderModal()"></div>

    <!-- Panel -->
    <div class="relative flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden" onclick.stop="">

            <!-- Header -->
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <div class="bg-indigo-100 p-2 rounded-lg">
                        <i class="fas fa-folder-open text-indigo-600 text-sm"></i>
                    </div>
                    <div>
                        <h3 id="folderModalTitle" class="text-base font-semibold text-gray-900">Move to Folder</h3>
                        <p id="folderModalSub" class="text-xs text-gray-400"></p>
                    </div>
                </div>
                <button onclick="closeFolderModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>

            <div class="px-6 py-4">

                <!-- Existing Folders -->
                <div id="folderListSection">
                    <div class="flex items-center justify-between gap-3 mb-2">
                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Your Folders <span id="folderListCount" class="normal-case font-normal text-gray-400"></span></p>
                    </div>
                    <div class="relative mb-2" id="folderSearchWrap">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none" aria-hidden="true"></i>
                        <input id="folderSearch" type="search" placeholder="Search folders…" oninput="filterFolderList(this.value)" aria-label="Search folders"
                               class="w-full border border-gray-200 rounded-lg pl-8 pr-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-200 focus:border-orange-400">
                    </div>
                    <div id="folderList" class="space-y-2 max-h-[45vh] overflow-y-auto pr-1">
                        <p class="text-sm text-gray-400 italic">Loading folders…</p>
                    </div>
                </div>

                <!-- Divider -->
                <div class="flex items-center gap-3 my-4">
                    <div class="flex-1 h-px bg-gray-200"></div>
                    <span class="text-xs text-gray-400 font-medium">or create new</span>
                    <div class="flex-1 h-px bg-gray-200"></div>
                </div>

                <!-- Create New Folder -->
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">New Folder</p>
                    <div class="flex gap-2 mb-3">
                        <input id="newFolderName" type="text" placeholder="Folder name…"
                               class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-300 focus:border-indigo-400"
                               maxlength="100" onkeydown="if(event.key==='Enter') createFolder()">
                        <div class="flex gap-1.5 items-center">
                            @foreach(['blue','green','purple','red','orange','pink','teal'] as $clr)
                            @php
                                $dotColors = [
                                    'blue'=>'bg-blue-500','green'=>'bg-green-500','purple'=>'bg-purple-500',
                                    'red'=>'bg-red-500','orange'=>'bg-orange-500','pink'=>'bg-pink-500','teal'=>'bg-teal-500'
                                ];
                            @endphp
                            <button type="button" data-color="{{ $clr }}"
                                    onclick="selectColor(this)"
                                    class="color-dot w-5 h-5 rounded-full {{ $dotColors[$clr] }} ring-2 ring-transparent hover:ring-gray-300 transition-all {{ $clr==='blue' ? 'ring-gray-500' : '' }}"
                                    title="{{ ucfirst($clr) }}"></button>
                            @endforeach
                        </div>
                    </div>
                    <button onclick="createFolder()"
                            class="w-full bg-indigo-600 hover:bg-indigo-700 text-white py-2 rounded-lg text-sm font-medium transition-colors flex items-center justify-center gap-2">
                        <i class="fas fa-plus"></i> Create Folder
                        <span id="createFolderAndMove" class="hidden"> &amp; Move Here</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<!-- Custom Select2 Styling -->
<style>
    /* Custom Select2 styling to match your design */
    .select2-container--default .select2-selection--single {
        border: 1px solid #d1d5db !important;
        border-radius: 0.5rem !important;
        height: 38px !important;
        line-height: 36px !important;
        background: rgba(255,255,255,0.8) !important;
    }

    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important;
        padding-left: 8px !important;
        padding-right: 20px !important;
        color: #374151 !important;
        font-size: 0.875rem !important;
    }

    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px !important;
        right: 6px !important;
        top: 1px !important;
    }

    .select2-container--default.select2-container--focus .select2-selection--single,
    .select2-container--default.select2-container--open .select2-selection--single {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1) !important;
        outline: none !important;
        background: white !important;
    }

    .select2-dropdown {
        border: 1px solid #d1d5db !important;
        border-radius: 0.5rem !important;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
        margin-top: 4px !important;
    }

    .select2-container--default .select2-results__option {
        padding: 8px 12px !important;
        font-size: 0.875rem !important;
    }

    .select2-container--default .select2-results__option--highlighted[aria-selected],
    .select2-container--default .select2-results__option--highlighted[aria-selected]:hover {
        background-color: #3b82f6 !important;
        color: white !important;
    }

    .select2-container--default .select2-results__option[aria-selected="true"] {
        background-color: #dbeafe !important;
        color: #1e40af !important;
    }

    .select2-container--default .select2-search--dropdown {
        padding: 8px !important;
    }

    .select2-container--default .select2-search--dropdown .select2-search__field {
        border: 1px solid #d1d5db !important;
        border-radius: 0.375rem !important;
        padding: 6px 12px !important;
        font-size: 0.875rem !important;
        outline: none !important;
    }

    .select2-container--default .select2-search--dropdown .select2-search__field:focus {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1) !important;
    }

    .select2-container {
        width: 100% !important;
        font-family: inherit !important;
    }

    .select2-selection__placeholder {
        color: #9ca3af !important;
    }

    /* Disabled state */
    .select2-container--default.select2-container--disabled .select2-selection--single {
        background-color: #f9fafb !important;
        cursor: not-allowed !important;
    }

    /* Clear button styling */
    .select2-container--default .select2-selection__clear {
        color: #6b7280 !important;
        font-size: 1.2em !important;
        margin-right: 10px !important;
    }

    .select2-container--default .select2-selection__clear:hover {
        color: #ef4444 !important;
    }

    /* Compact select styling for leads page */
    .select2-container.compact-select {
        min-width: 120px;
        max-width: 140px;
    }
</style>

<!-- Select2 JS -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
// Select All functionality
document.getElementById('selectAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.lead-checkbox');
    checkboxes.forEach(cb => cb.checked = this.checked);
    updateBulkActions();
});

// Individual checkbox change
document.querySelectorAll('.lead-checkbox').forEach(cb => {
    cb.addEventListener('change', updateBulkActions);
});

// Keep the actions row inside the card: full labels if they fit, else short labels, else wrap
function cnmFitActions() {
    const row = document.getElementById('cnmActions');
    if (!row) return;
    row.classList.remove('is-compact', 'is-wrap');
    if (window.innerWidth < 640) return; // phones use the stacked layout
    const overflows = () => row.scrollWidth > row.clientWidth + 1;
    if (overflows()) row.classList.add('is-compact');
    if (overflows()) row.classList.add('is-wrap');
}
document.addEventListener('DOMContentLoaded', () => {
    const row = document.getElementById('cnmActions');
    if (!row) return;
    cnmFitActions();
    if (window.ResizeObserver) new ResizeObserver(() => cnmFitActions()).observe(row.parentElement);
    else window.addEventListener('resize', cnmFitActions);
    document.fonts?.ready.then(cnmFitActions);
});

function updateBulkActions() {
    const checkboxes = document.querySelectorAll('.lead-checkbox');
    const checkedBoxes = document.querySelectorAll('.lead-checkbox:checked');
    const selectAll = document.getElementById('selectAll');
    const bulkActions = document.getElementById('bulkActions');
    const selectedCount = document.getElementById('selectedCount');
    
    selectedCount.textContent = `(${checkedBoxes.length} selected)`;
    
    bulkActions.classList.toggle('hidden', checkedBoxes.length === 0);
    document.getElementById('bulkDeleteWrap')?.classList.toggle('hidden', checkedBoxes.length === 0);
    cnmFitActions();
    
    selectAll.checked = checkedBoxes.length === checkboxes.length && checkboxes.length > 0;
    selectAll.indeterminate = checkedBoxes.length > 0 && checkedBoxes.length < checkboxes.length;
}

// Bulk update status
function bulkUpdateStatus() {
    const checkedBoxes = document.querySelectorAll('.lead-checkbox:checked');
    const status = document.getElementById('bulkStatus').value;
    
    if (!status) {
        alert('Please select a status');
        return;
    }
    
    if (checkedBoxes.length === 0) {
        alert('Please select leads to update');
        return;
    }
    
    const leadIds = Array.from(checkedBoxes).map(cb => cb.value);
    
    fetch('{{ route("user.leads.bulk") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({
            action: 'update_status',
            lead_ids: leadIds,
            status: status
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Error updating leads');
        }
    })
    .catch(error => {
        alert('Error updating leads');
    });
}

// Bulk delete
function bulkDelete() {
    const checkedBoxes = document.querySelectorAll('.lead-checkbox:checked');
    
    if (checkedBoxes.length === 0) {
        alert('Please select leads to delete');
        return;
    }
    
    if (!confirm(`Are you sure you want to delete ${checkedBoxes.length} selected leads? This action cannot be undone.`)) {
        return;
    }
    
    const leadIds = Array.from(checkedBoxes).map(cb => cb.value);
    
    fetch('{{ route("user.leads.bulk") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({
            action: 'delete',
            lead_ids: leadIds
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Error deleting leads');
        }
    })
    .catch(error => {
        alert('Error deleting leads');
    });
}

// Add selected leads to Lead Center
function addSelectedToLeadCenter() {
    const checkedBoxes = document.querySelectorAll('.lead-checkbox:checked');

    if (checkedBoxes.length === 0) {
        alert('Please select leads to add to Lead Center');
        return;
    }

    const leadIds = Array.from(checkedBoxes).map(cb => cb.value);

    fetch('{{ route("user.leads.bulk") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({
            action: 'add_to_lead_center',
            lead_ids: leadIds
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'success');
        } else {
            alert(data.message || 'Error adding leads to Lead Center');
        }
    })
    .catch(error => {
        alert('Error adding leads to Lead Center');
    });
}

// Open lead details
function openLeadDetails(leadId) {
    fetch(`{{ url('/user/leads') }}/${leadId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                showLeadDetails(data.lead);
            } else {
                console.error('API error:', data);
                alert('Error loading lead details: ' + (data.message || 'Unknown error'));
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            alert('Error loading lead details: ' + error.message);
        });
}

// Global: currently open lead (used by channel info functions)
let _currentLead = null;

function showLeadDetails(rawLead) {
    // Raw values are kept for saving / editing; everything rendered below uses an
    // HTML-escaped copy, and URLs are restricted to http(s).
    _currentLead = rawLead;
    const lead = cnmEscapeDeep(rawLead);
    const safeWebsite = cnmSafeUrl(rawLead.website);
    lead.website = safeWebsite ? cnmEscape(safeWebsite) : '';
    const safeProfile = cnmSafeUrl(rawLead.google_profile_url);
    lead.google_profile_url = safeProfile ? cnmEscape(safeProfile) : '';
    lead.id = parseInt(rawLead.id, 10);

    const panel = document.getElementById('leadDetailsPanel');
    const overlay = document.getElementById('overlay');
    const content = document.getElementById('leadDetailsContent');
    
    // Build opening hours display
    let openingHoursHtml = '';
    if (lead.opening_hours && Array.isArray(lead.opening_hours) && lead.opening_hours.length > 0) {
        openingHoursHtml = lead.opening_hours.map(hour => `<div class="text-sm">${hour}</div>`).join('');
    } else {
        openingHoursHtml = '<div class="text-sm text-gray-500">No hours available</div>';
    }
    
    // Build reviews display
    let reviewsHtml = '';
    if (lead.reviews_sample && Array.isArray(lead.reviews_sample) && lead.reviews_sample.length > 0) {
        reviewsHtml = lead.reviews_sample.slice(0, 3).map(review => `
            <div class="border-l-4 border-primary-200 pl-4 py-2">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-sm font-medium text-gray-800">${review.author_name || 'Anonymous'}</span>
                    <div class="flex items-center space-x-1">
                        <div class="flex text-yellow-400 text-xs">
                            ${'★'.repeat(Math.min(review.rating || 5, 5))}
                        </div>
                        <span class="text-xs text-gray-500">${review.relative_time_description || ''}</span>
                    </div>
                </div>
                <p class="text-sm text-gray-600">${(review.text || 'No review text').substring(0, 200)}${review.text && review.text.length > 200 ? '...' : ''}</p>
            </div>
        `).join('');
    } else {
        reviewsHtml = '<div class="text-sm text-gray-500">No reviews available</div>';
    }
    
    // Build social links
    let socialLinksHtml = '';
    let socialLinksData = rawLead.social_links;
    if (typeof socialLinksData === 'string') {
        try { socialLinksData = JSON.parse(socialLinksData); } catch(e) { socialLinksData = null; }
    }
    // Normalize: object {platform: url} or array of urls
    let socialUrls = [];
    if (socialLinksData && Array.isArray(socialLinksData)) {
        socialUrls = socialLinksData;
    } else if (socialLinksData && typeof socialLinksData === 'object') {
        socialUrls = Object.values(socialLinksData);
    }
    // Keep _currentLead.social_links always as a normalized array so getChannelContact works
    _currentLead.social_links = socialUrls;
    if (socialUrls.length > 0) {
        socialLinksHtml = socialUrls.map(rawLink => {
            const safeLink = cnmSafeUrl(String(rawLink || '').replace(/\/+$/, ''));
            if (!safeLink) return '';
            const link = cnmEscape(safeLink);
            let icon = 'fas fa-link';
            let color = 'text-gray-600';
            if (link.includes('facebook.com')) { icon = 'fab fa-facebook'; color = 'text-blue-600'; }
            else if (link.includes('instagram.com')) { icon = 'fab fa-instagram'; color = 'text-pink-600'; }
            else if (link.includes('linkedin.com')) { icon = 'fab fa-linkedin'; color = 'text-blue-700'; }
            else if (link.includes('youtube.com')) { icon = 'fab fa-youtube'; color = 'text-red-600'; }
            else if (link.includes('tiktok.com')) { icon = 'fab fa-tiktok'; color = 'text-gray-800'; }
            else if (link.includes('twitter.com') || link.includes('x.com')) { icon = 'fab fa-x-twitter'; color = 'text-gray-800'; }
            return `<a href="${link}" target="_blank" class="${color} hover:opacity-80 transition-opacity" title="${link}"><i class="${icon} text-lg"></i></a>`;
        }).join(' ');
    }
    
    // Status color mapping
    const statusColors = {
        'not_contacted': 'orange',
        'contacted':     'blue',
        'responded':     'yellow',
        'converted':     'green',
        'closed':        'gray',
        'follow_up':     'purple'
    };

    const statusLabels = {
        'not_contacted': 'Pending',
        'contacted':     'Contacted',
        'responded':     'Responded',
        'converted':     'Converted',
        'closed':        'Closed',
        'follow_up':     'Follow Up'
    };
    
    const statusColor = statusColors[lead.status] || 'gray';
    const statusLabel = statusLabels[lead.status] || 'Unknown';
    
    // Generate star rating display
    let starsHtml = '';
    if (lead.rating && lead.rating > 0) {
        const fullStars = Math.floor(lead.rating);
        const hasHalfStar = lead.rating % 1 !== 0;
        
        starsHtml = `
            <div class="flex items-center space-x-1">
                <div class="flex text-yellow-400">
                    ${'★'.repeat(fullStars)}${hasHalfStar ? '☆' : ''}${'☆'.repeat(5 - fullStars - (hasHalfStar ? 1 : 0))}
                </div>
                <span class="text-sm font-medium text-gray-700">${parseFloat(lead.rating).toFixed(1)}</span>
            </div>
        `;
    }
    
    content.innerHTML = `
        <div class="space-y-6">
            <!-- Business Info -->
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h4 class="text-xl font-bold text-gray-800">${lead.name || 'Unknown Business'}</h4>
                    ${starsHtml}
                </div>
                
                <div class="flex items-center space-x-2 mb-4">
                    ${lead.category ? `<span class="px-3 py-1 bg-orange-100 text-orange-800 text-sm font-medium rounded-full">${lead.category}</span>` : ''}
                    <span class="px-3 py-1 bg-${statusColor}-100 text-${statusColor}-800 text-sm font-medium rounded-full">${statusLabel}</span>
                </div>
            </div>

            <!-- Contact Information -->
            <div class="bg-gray-50 rounded-lg p-4">
                <h5 class="font-semibold text-gray-800 mb-3">Contact Information</h5>
                <div class="space-y-2">
                    ${lead.address ? `
                        <div class="flex items-start space-x-3">
                            <i class="fas fa-map-marker-alt text-primary-600 mt-0.5"></i>
                            <span class="text-sm text-gray-600">${lead.address}</span>
                        </div>
                    ` : ''}
                    ${lead.phone ? `
                        <div class="flex items-center space-x-3">
                            <i class="fas fa-phone text-primary-600"></i>
                            <a href="tel:${lead.phone}" class="text-sm text-gray-600 hover:text-blue-600">${lead.phone}</a>
                        </div>
                    ` : ''}
                    ${lead.email ? `
                        <div class="flex items-center space-x-3">
                            <i class="fas fa-envelope text-primary-600"></i>
                            <a href="mailto:${lead.email}" class="text-sm text-gray-600 hover:text-blue-600">${lead.email}</a>
                        </div>
                    ` : ''}
                    ${lead.website ? `
                        <div class="flex items-center space-x-3">
                            <i class="fas fa-globe text-primary-600"></i>
                            <a href="${lead.website.startsWith('http') ? lead.website : 'https://' + lead.website}" target="_blank" class="text-sm text-blue-600 hover:text-blue-800">${lead.website}</a>
                        </div>
                    ` : ''}
                    ${socialLinksHtml ? `
                        <div class="flex items-center space-x-3">
                            <i class="fas fa-share-alt text-primary-600"></i>
                            <div class="flex space-x-2">${socialLinksHtml}</div>
                        </div>
                    ` : ''}
                </div>
            </div>

            <!-- Opening Hours -->
            ${openingHoursHtml !== '<div class="text-sm text-gray-500">No hours available</div>' ? `
                <div class="bg-gray-50 rounded-lg p-4">
                    <h5 class="font-semibold text-gray-800 mb-3">Opening Hours</h5>
                    <div class="space-y-1">${openingHoursHtml}</div>
                </div>
            ` : ''}

            <!-- Follow Up Section -->
            <div class="bg-purple-50 border border-purple-200 rounded-lg p-4 space-y-3">
                <h5 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-calendar-check text-purple-600"></i> Follow Up
                </h5>

                <!-- Response Channel -->
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Response Channel</label>
                    <select id="followUpSource"
                            onchange="renderChannelInfo(this.value)"
                            class="w-full p-2 border border-gray-300 rounded text-sm bg-white focus:border-purple-400 focus:ring-1 focus:ring-purple-200 outline-none">
                        <option value="">-- Select Channel --</option>
                        <option value="email"     ${lead.follow_up_source === 'email'     ? 'selected' : ''}>📧 Email</option>
                        <option value="facebook"  ${lead.follow_up_source === 'facebook'  ? 'selected' : ''}>📘 Facebook</option>
                        <option value="linkedin"  ${lead.follow_up_source === 'linkedin'  ? 'selected' : ''}>💼 LinkedIn</option>
                        <option value="x"         ${lead.follow_up_source === 'x'         ? 'selected' : ''}>𝕏 X (Twitter)</option>
                        <option value="whatsapp"  ${lead.follow_up_source === 'whatsapp'  ? 'selected' : ''}>💬 WhatsApp</option>
                        <option value="instagram" ${lead.follow_up_source === 'instagram' ? 'selected' : ''}>📸 Instagram</option>
                    </select>
                    <!-- Channel contact info (auto-populated on select) -->
                    <div id="channelInfoBox" class="mt-2"></div>
                </div>

                <!-- Follow-up Date -->
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Follow Up Date</label>
                    <input type="date" id="followUpDate"
                           value="${lead.follow_up_date || defaultFollowUpDate()}"
                           class="w-full p-2 border border-gray-300 rounded text-sm bg-white focus:border-purple-400 focus:ring-1 focus:ring-purple-200 outline-none">
                </div>

                <!-- Notes -->
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Note (Client Response)</label>
                    <textarea id="leadNotes"
                              class="w-full p-2 border border-gray-300 rounded text-sm bg-white focus:border-purple-400 focus:ring-1 focus:ring-purple-200 outline-none"
                              rows="3"
                              placeholder="e.g. Client said call back next week, interested in SEO...">${lead.notes || ''}</textarea>
                </div>

                <button onclick="saveFollowUp(${lead.id})"
                        class="w-full bg-purple-600 hover:bg-purple-700 text-white px-3 py-2 rounded text-sm font-medium flex items-center justify-center gap-2 transition-colors">
                    <i class="fas fa-save"></i> Save Follow Up
                </button>
                <p class="text-xs text-gray-400">Added: ${lead.added_date}</p>
            </div>

            <!-- Reviews -->
            ${reviewsHtml !== '<div class="text-sm text-gray-500">No reviews available</div>' ? `
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h5 class="font-semibold text-gray-800">Recent Reviews</h5>
                        ${lead.total_reviews ? `<span class="text-sm text-gray-500">${lead.total_reviews} total reviews</span>` : ''}
                    </div>
                    <div class="space-y-3">${reviewsHtml}</div>
                </div>
            ` : ''}

            <!-- Action Buttons -->
            <div class="space-y-3 pt-4 border-t border-gray-200">
                <select id="statusSelect" class="w-full p-2 border border-gray-300 rounded text-sm">
                    <option value="not_contacted"  ${lead.status === 'not_contacted'  ? 'selected' : ''}>Pending</option>
                    <option value="contacted"      ${lead.status === 'contacted'      ? 'selected' : ''}>Contacted</option>
                    <option value="responded"      ${lead.status === 'responded'      ? 'selected' : ''}>Responded</option>
                    <option value="converted"      ${lead.status === 'converted'      ? 'selected' : ''}>Converted</option>
                    <option value="closed"         ${lead.status === 'closed'         ? 'selected' : ''}>Closed</option>
                    <option value="follow_up"      ${lead.status === 'follow_up'      ? 'selected' : ''}>Follow Up</option>
                </select>
                
                <button onclick="updateStatus(${lead.id})" 
                        class="w-full bg-green-600 hover:bg-green-700 text-white py-2 px-4 rounded-lg font-medium">
                    <i class="fas fa-save mr-2"></i>Update Status
                </button>
                
                ${lead.google_profile_url ? `
                    <a href="${lead.google_profile_url}" target="_blank" 
                       class="w-full bg-blue-600 hover:bg-blue-700 text-white py-2 px-4 rounded-lg font-medium text-center block">
                        <i class="fab fa-google mr-2"></i>View Google Profile
                    </a>
                ` : ''}

                ${window.cnmAiOutreachEnabled ? `
                <button type="button" onclick="cnmOpenAnalyze([${lead.id}])"
                        class="w-full bg-orange-500 hover:bg-orange-600 text-white py-2 px-4 rounded-lg font-medium">
                    <i class="fas fa-wand-magic-sparkles mr-2"></i>Analyze with AI
                </button>` : ''}

                <button onclick="deleteLead(${lead.id})"
                        class="w-full bg-red-600 hover:bg-red-700 text-white py-2 px-4 rounded-lg font-medium">
                    <i class="fas fa-trash mr-2"></i>Delete Lead
                </button>
            </div>
        </div>
    `;

    // Show panel
    overlay.classList.remove('hidden');
    panel.classList.remove('translate-x-full');

    // Auto-render channel info if a source is already saved
    setTimeout(() => {
        if (lead.follow_up_source) renderChannelInfo(lead.follow_up_source);
    }, 0);
}

function closeLeadDetails() {
    const panel = document.getElementById('leadDetailsPanel');
    const overlay = document.getElementById('overlay');

    panel.classList.add('translate-x-full');
    overlay.classList.add('hidden');
}

// Update lead status
function updateStatus(leadId) {
    const status = document.getElementById('statusSelect').value;
    
    fetch(`{{ url('/user/leads') }}/${leadId}/status`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({ status: status })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'Error updating status');
        }
    })
    .catch(error => {
        alert('Error updating status');
    });
}

// Default follow-up date: today + 3 days
function defaultFollowUpDate() {
    const d = new Date();
    d.setDate(d.getDate() + 3);
    return d.toISOString().split('T')[0];
}

// Save follow-up (source + date + notes together)
function saveFollowUp(leadId) {
    const source = document.getElementById('followUpSource').value;
    const date   = document.getElementById('followUpDate').value;
    const notes  = document.getElementById('leadNotes').value;

    const btn = event.currentTarget;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';

    fetch(`{{ url('/user/leads') }}/${leadId}/follow-up`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({ follow_up_source: source, follow_up_date: date, notes: notes })
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-save"></i> Save Follow Up';
        if (data.success) {
            showToast('Follow-up saved!', 'success');
            // Refresh row badge without full reload
            setTimeout(() => location.reload(), 800);
        } else {
            showToast(data.message || 'Error saving follow-up', 'error');
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-save"></i> Save Follow Up';
        showToast('Error saving follow-up', 'error');
    });
}

// Update notes (kept for backward compat)
function updateNotes(leadId) {
    const notes = document.getElementById('leadNotes').value;

    fetch(`{{ url('/user/leads') }}/${leadId}/notes`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({ notes: notes })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast('Notes saved!', 'success');
        } else {
            showToast(data.message || 'Error updating notes', 'error');
        }
    })
    .catch(() => showToast('Error updating notes', 'error'));
}

// ─── Channel Info (Follow-Up Panel) ────────────────────────────────────────

// Extract the contact value for a given channel from the current lead
function getChannelContact(channel) {
    const lead = _currentLead;
    if (!lead) return null;

    const social = (Array.isArray(lead.social_links) ? lead.social_links : []);

    const platformKeys = {
        facebook:  ['facebook.com'],
        linkedin:  ['linkedin.com'],
        x:         ['twitter.com', 'x.com'],
        instagram: ['instagram.com'],
    };

    switch (channel) {
        case 'email':
            return { type: 'email', value: lead.email || '', href: lead.email ? `mailto:${lead.email}` : '' };
        case 'whatsapp': {
            const digits = (lead.phone || '').replace(/\D/g, '');
            return { type: 'phone', value: lead.phone || '', href: digits ? `https://wa.me/${digits}` : '' };
        }
        default: {
            const patterns = platformKeys[channel] || [];
            const found = social.find(u => patterns.some(p => u.includes(p))) || '';
            return { type: 'social', value: found, href: found };
        }
    }
}

// Render the channel info box below the source select
function renderChannelInfo(channel) {
    const box = document.getElementById('channelInfoBox');
    if (!box) return;
    if (!channel) { box.innerHTML = ''; return; }

    const info = getChannelContact(channel);
    const icons = { email: '📧', whatsapp: '💬', facebook: '📘', linkedin: '💼', x: '𝕏', instagram: '📸' };
    const icon  = icons[channel] || '🔗';

    if (info && info.value) {
        // mailto: links are built from the stored email; everything else must be http(s)
        let safeHref = '';
        if (info.href) {
            safeHref = info.href.startsWith('mailto:') ? info.href : (cnmSafeUrl(info.href) || '');
        }
        const linkAttr = safeHref ? `href="${cnmEscape(safeHref)}" target="_blank" rel="noopener noreferrer"` : '';
        box.innerHTML = `
            <div class="flex items-center gap-2 bg-white border border-purple-200 rounded-lg px-3 py-2">
                <span class="text-base">${icon}</span>
                <a ${linkAttr} class="flex-1 text-sm text-blue-600 hover:underline truncate">${cnmEscape(info.value)}</a>
                <button onclick="startEditChannel('${channel}')"
                        class="flex-shrink-0 text-xs bg-gray-100 hover:bg-gray-200 text-gray-600 px-2 py-1 rounded transition-colors">
                    <i class="fas fa-edit mr-1"></i>Change
                </button>
            </div>`;
    } else {
        box.innerHTML = `
            <div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                <p class="text-xs text-amber-700 mb-2">${icon} Not found — add it:</p>
                ${buildEditInput(channel, '')}
            </div>`;
    }
}

// Show inline edit input
function startEditChannel(channel) {
    const info = getChannelContact(channel);
    const box  = document.getElementById('channelInfoBox');
    box.innerHTML = `
        <div class="bg-white border border-purple-300 rounded-lg px-3 py-2">
            ${buildEditInput(channel, info ? info.value : '')}
        </div>`;
    document.getElementById('channelEditInput').focus();
}

// Build the edit input + save button HTML
function buildEditInput(channel, value) {
    const placeholders = {
        email:     'email@example.com',
        whatsapp:  '+1234567890',
        facebook:  'https://facebook.com/...',
        linkedin:  'https://linkedin.com/in/...',
        x:         'https://x.com/...',
        instagram: 'https://instagram.com/...',
    };
    const ph   = placeholders[channel] || 'https://...';
    const type = channel === 'email' ? 'email' : 'text';
    return `
        <div class="flex gap-2">
            <input type="${type}" id="channelEditInput" value="${cnmEscape(value)}"
                   placeholder="${ph}"
                   class="flex-1 p-1.5 border border-gray-300 rounded text-sm focus:border-purple-400 outline-none">
            <button onclick="saveChannelContact('${channel}')"
                    class="flex-shrink-0 bg-purple-600 hover:bg-purple-700 text-white px-3 py-1 rounded text-sm transition-colors">
                Save
            </button>
            <button onclick="renderChannelInfo('${channel}')"
                    class="flex-shrink-0 bg-gray-100 hover:bg-gray-200 text-gray-500 px-2 py-1 rounded text-sm transition-colors">
                <i class="fas fa-times"></i>
            </button>
        </div>`;
}

// Save updated contact via API then refresh display
function saveChannelContact(channel) {
    const input = document.getElementById('channelEditInput');
    if (!input || !_currentLead) return;

    const value  = input.value.trim();
    const leadId = _currentLead.id;
    const saveBtn = input.nextElementSibling;
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

    fetch(`{{ url('/user/leads') }}/${leadId}/contact`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({ channel, value })
    })
    .then(r => r.json())
    .then(data => {
        saveBtn.disabled = false;
        saveBtn.innerHTML = 'Save';
        if (data.success) {
            // Update local lead cache
            if (channel === 'email') {
                _currentLead.email = value;
            } else if (channel === 'whatsapp') {
                _currentLead.phone = value;
            } else {
                const patterns = { facebook: 'facebook.com', linkedin: 'linkedin.com', x: ['twitter.com','x.com'], instagram: 'instagram.com' };
                const pats = [].concat(patterns[channel] || []);
                let links = Array.isArray(_currentLead.social_links) ? [..._currentLead.social_links] : [];
                const idx = links.findIndex(u => pats.some(p => u.includes(p)));
                if (value) {
                    if (idx >= 0) links[idx] = value; else links.push(value);
                } else if (idx >= 0) {
                    links.splice(idx, 1);
                }
                _currentLead.social_links = links;
            }
            showToast('Saved!', 'success');
            renderChannelInfo(channel);
        } else {
            showToast(data.message || 'Error saving', 'error');
        }
    })
    .catch(() => {
        saveBtn.disabled = false;
        saveBtn.innerHTML = 'Save';
        showToast('Error saving', 'error');
    });
}

// ─── Simple toast notification ───────────────────────────────────────────────

// Simple toast notification
function showToast(message, type) {
    const existing = document.getElementById('leadToast');
    if (existing) existing.remove();
    const colors = { success: 'bg-green-600', error: 'bg-red-600' };
    const toast = document.createElement('div');
    toast.id = 'leadToast';
    toast.className = `fixed bottom-6 left-1/2 -translate-x-1/2 ${colors[type] || 'bg-gray-700'} text-white px-5 py-2.5 rounded-lg shadow-lg text-sm font-medium z-[9999] transition-all`;
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// Delete lead
function deleteLead(leadId) {
    if (!confirm('Are you sure you want to delete this lead? This action cannot be undone.')) {
        return;
    }
    
    fetch(`{{ url('/user/leads') }}/${leadId}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            closeLeadDetails();
            location.reload();
        } else {
            alert(data.message || 'Error deleting lead');
        }
    })
    .catch(error => {
        alert('Error deleting lead');
    });
}

// Close panel with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeLeadDetails();
    }
});



// Use jQuery ready for Select2 compatibility
$(document).ready(function() {
    const countrySelect = $('#country_select');
    const stateSelect = $('#state_select');
    const citySelect = $('#city_select');

    // Get the current selected values from the server
    const selectedCountryId = "{{ $countryId ?? '' }}";
    const selectedStateId = "{{ $stateId ?? '' }}";
    const selectedCityId = "{{ $cityId ?? '' }}";
    const baseUrl = "{{ url('/') }}";

    // Flag to prevent change handlers firing during initialization
    let isInitializing = false;

    // Initialize Select2 on all three dropdowns
    countrySelect.select2({
        placeholder: 'Country',
        allowClear: true,
        width: '100%'
    });

    stateSelect.select2({
        placeholder: 'State',
        allowClear: true,
        width: '100%'
    });

    citySelect.select2({
        placeholder: 'City',
        allowClear: true,
        width: '100%'
    });

    // Set initial values
    if (selectedCountryId) {
        isInitializing = true;
        countrySelect.val(selectedCountryId).trigger('change.select2');
        loadStates(selectedCountryId, selectedStateId);
    }

    // Event listeners using Select2 events
    countrySelect.on('change', function() {
        if (isInitializing) return;
        resetSelect(stateSelect, 'State');
        resetSelect(citySelect, 'City');
        if (this.value) {
            loadStates(this.value);
        }
    });

    stateSelect.on('change', function() {
        if (isInitializing) return;
        resetSelect(citySelect, 'City');
        if (this.value) {
            loadCities(this.value);
        }
    });

    function resetSelect(select, defaultText) {
        // Destroy Select2 before resetting
        if (select.hasClass("select2-hidden-accessible")) {
            select.select2('destroy');
        }

        select[0].innerHTML = `<option value="">${defaultText}</option>`;
        select[0].disabled = true;

        // Reinitialize Select2
        select.select2({
            placeholder: defaultText,
            allowClear: true,
            width: '100%'
        });
    }

    function loadStates(countryId, selectedStateId = null) {
        console.log('Loading states for country:', countryId);

        fetch(`${baseUrl}/user/api/states/${countryId}`)
            .then(res => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then(states => {
                console.log('States loaded:', states.length);

                resetSelect(stateSelect, 'State');
                states.forEach(state => {
                    const option = new Option(state.name, state.id);
                    if (selectedStateId && state.id == selectedStateId) {
                        option.selected = true;
                        console.log('State selected:', state.name);
                    }
                    stateSelect[0].add(option);
                });
                stateSelect[0].disabled = false;

                // Refresh Select2 after adding options
                stateSelect.trigger('change.select2');

                // Load cities if state is selected
                if (selectedStateId) {
                    loadCities(selectedStateId, selectedCityId);
                } else {
                    isInitializing = false;
                }
            })
            .catch(error => {
                console.error('Error loading states:', error);
                stateSelect[0].innerHTML = '<option value="">Error loading states</option>';
                isInitializing = false;
            });
    }

    function loadCities(stateId, selectedCityId = null) {
        console.log('Loading cities for state:', stateId);

        fetch(`${baseUrl}/user/api/cities/${stateId}`)
            .then(res => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then(cities => {
                console.log('Cities loaded:', cities.length);

                resetSelect(citySelect, 'City');
                cities.forEach(city => {
                    const option = new Option(city.name, city.id);
                    if (selectedCityId && city.id == selectedCityId) {
                        option.selected = true;
                        console.log('City selected:', city.name);
                    }
                    citySelect[0].add(option);
                });
                citySelect[0].disabled = false;

                // Refresh Select2 after adding options
                citySelect.trigger('change.select2');

                // Initialization complete — user-triggered changes can now fire
                isInitializing = false;
            })
            .catch(error => {
                console.error('Error loading cities:', error);
                citySelect[0].innerHTML = '<option value="">Error loading cities</option>';
                isInitializing = false;
            });
    }
});

// Toggle Email/Phone/Website filter buttons
function toggleFilter(btn, fieldName) {
    const isActive = btn.dataset.active === '1';
    const newActive = !isActive;

    btn.dataset.active = newActive ? '1' : '0';
    btn.setAttribute('aria-checked', newActive ? 'true' : 'false');
    btn.classList.toggle('bg-orange-500', newActive);
    btn.classList.toggle('bg-slate-300', !newActive);

    const knob = btn.querySelector('span');
    knob.classList.toggle('translate-x-5', newActive);
    knob.classList.toggle('translate-x-0', !newActive);

    // Update the hidden input value
    const hiddenInput = btn.closest('label').querySelector('input[type="hidden"]');
    hiddenInput.value = newActive ? '1' : '0';

    // Auto-submit form
    btn.closest('form') && btn.closest('form').submit();
}

// Per page change
function changePerPage(value) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', value);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

// Mobile filters toggle
function toggleFilters() {
    const filters = document.getElementById('filtersContainer');
    if (!filters) return;
    const open = filters.classList.toggle('open');
    const toggle = document.getElementById('filtersToggle');
    if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
}

// Export dropdown toggle
function toggleExportDropdown() {
    const dropdown = document.getElementById('exportDropdown');
    dropdown.classList.toggle('hidden');
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('exportDropdown');
    const button = event.target.closest('button[onclick="toggleExportDropdown()"]');

    if (dropdown && !dropdown.contains(event.target) && !button) {
        dropdown.classList.add('hidden');
    }
});

// Toggle leads visibility (hide/show contact details)
let isDetailsHidden = false;

function toggleLeadsVisibility() {
    const contactDetails = document.querySelectorAll('.contact-detail');
    const copyButtons = document.querySelectorAll('.copy-btn');
    const copyAllButtons = document.querySelectorAll('.copy-all-btn');
    const visibilityIcon = document.getElementById('visibilityIcon');
    const visibilityText = document.getElementById('visibilityText');

    isDetailsHidden = !isDetailsHidden;

    contactDetails.forEach(function(element) {
        const original = element.getAttribute('data-original');
        const type = element.getAttribute('data-type');

        if (isDetailsHidden) {
            // Mask the second half
            let masked = maskText(original, type);
            element.textContent = masked;

            // If it's a link, update href too
            if (element.tagName === 'A') {
                element.href = 'javascript:void(0)';
                element.classList.add('pointer-events-none');
            }
        } else {
            // Show original
            element.textContent = original;

            // If it's a link, restore href
            if (element.tagName === 'A') {
                const fullWebsite = element.getAttribute('data-original');
                element.href = fullWebsite.startsWith('http') ? fullWebsite : 'https://' + fullWebsite;
                element.classList.remove('pointer-events-none');
            }
        }
    });

    // Toggle individual copy buttons visibility
    copyButtons.forEach(function(btn) {
        if (isDetailsHidden) {
            btn.style.display = 'none';
        } else {
            btn.style.display = 'inline-block';
        }
    });

    // Toggle "Copy All" buttons visibility
    copyAllButtons.forEach(function(btn) {
        if (isDetailsHidden) {
            btn.style.display = 'none';
        } else {
            btn.style.display = '';
        }
    });

    // Update button text and icon
    if (isDetailsHidden) {
        visibilityIcon.className = 'fas fa-eye';
        visibilityText.textContent = 'Show Details';
    } else {
        visibilityIcon.className = 'fas fa-eye-slash';
        visibilityText.textContent = 'Hide Details';
    }
}

function maskText(text, type) {
    if (!text) return '';

    const length = text.length;
    const halfLength = Math.ceil(length / 2);

    if (type === 'email') {
        // For email: show part before @ and mask rest
        const atIndex = text.indexOf('@');
        if (atIndex > 0) {
            const beforeAt = text.substring(0, Math.min(3, atIndex));
            return beforeAt + '***@***';
        }
    } else if (type === 'name') {
        // For name: show first word, mask rest
        const words = text.split(' ');
        if (words.length > 1) {
            return words[0] + ' ***';
        }
        // If single word, show first half
        const firstHalf = text.substring(0, Math.ceil(length / 2));
        return firstHalf + '***';
    } else if (type === 'location') {
        // For location: show first part, mask rest
        const parts = text.split(',');
        if (parts.length > 1) {
            return parts[0] + ', ***';
        }
        // If no comma, show first half
        const firstHalf = text.substring(0, Math.ceil(length / 2));
        return firstHalf + '***';
    }

    // For phone and website: show first half, mask second half
    const firstHalf = text.substring(0, halfLength);
    const stars = '*'.repeat(Math.min(length - halfLength, 10)); // Limit stars to 10 for readability
    return firstHalf + stars;
}

// Copy to clipboard function
function copyToClipboard(text, button) {
    navigator.clipboard.writeText(text).then(function() {
        // Store original HTML and classes
        const originalHTML = button.innerHTML;
        const originalClass = button.className;

        // Change icon to check
        button.innerHTML = '<i class="fas fa-check text-xs"></i>';
        button.classList.add('!text-green-600');

        // Reset after 2 seconds
        setTimeout(function() {
            button.innerHTML = originalHTML;
            button.className = originalClass;
        }, 2000);
    }).catch(function(err) {
        console.error('Could not copy text: ', err);
        alert('Failed to copy to clipboard');
    });
}

// ─── SEO Analytics with Progress Bar ─────────────────────────────────────────
const checkSeoUrl = '{{ url("/user/leads") }}';
const csrfToken   = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

const seoBar  = document.getElementById('seoProgressBar');
const seoFill = document.getElementById('seoProgressFill');
const seoPct  = document.getElementById('seoProgressPct');
const seoText = document.getElementById('seoProgressText');

let seoTotal   = 0;
let seoDone    = 0;
let seoRunning = false;

function showSeoProgress() {
    seoBar.classList.remove('hidden');
    // Pad bottom of page so content isn't hidden behind bar
    document.body.style.paddingBottom = '110px';
}

function updateSeoProgress() {
    const pct = seoTotal > 0 ? Math.round((seoDone / seoTotal) * 100) : 100;
    seoFill.style.width  = pct + '%';
    seoPct.textContent   = pct + '%';
    seoText.textContent  = `Checked ${seoDone} of ${seoTotal} websites`;
}

function hideSeoProgress() {
    seoPct.textContent  = '100%';
    seoFill.style.width = '100%';
    seoText.textContent = `All ${seoTotal} websites checked!`;
    seoFill.classList.remove('from-blue-500', 'to-indigo-500');
    seoFill.classList.add('from-green-500', 'to-emerald-500');
    document.querySelector('#seoProgressBar p.text-\\[10px\\]').textContent = 'SEO analysis complete ✓';
    setTimeout(() => {
        seoBar.classList.add('hidden');
        document.body.style.paddingBottom = '';
    }, 3000);
    seoRunning = false;
    window.removeEventListener('beforeunload', seoBeforeUnload);
}

function seoBeforeUnload(e) {
    e.preventDefault();
    e.returnValue = 'SEO analysis is in progress. If you leave, checking will stop and some websites may not be analysed. Are you sure?';
    return e.returnValue;
}

function getSeoScoreHtml(score) {
    if (score === null || score === undefined || score < 0) {
        return '<span class="inline-flex items-center gap-1 text-[10px] text-gray-400"><i class="fas fa-minus-circle"></i> SEO N/A</span>';
    }
    let bg, txt, label;
    if (score <= 50)      { bg = 'bg-red-100';    txt = 'text-red-700';    label = 'Weak'; }
    else if (score <= 70) { bg = 'bg-yellow-100'; txt = 'text-yellow-700'; label = 'OK'; }
    else                  { bg = 'bg-green-100';  txt = 'text-green-700';  label = 'Strong'; }
    return `<span class="inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded ${bg} ${txt}"><i class="fas fa-tachometer-alt"></i> SEO ${score} · ${label}</span>`;
}

async function checkOneLead(id) {
    try {
        const res  = await fetch(`${checkSeoUrl}/${id}/check-seo`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        });
        const data = await res.json();
        const el   = document.getElementById(`seo-score-${id}`);
        if (el) el.innerHTML = getSeoScoreHtml(data.score ?? -1);
    } catch (e) {
        const el = document.getElementById(`seo-score-${id}`);
        if (el) el.innerHTML = '';
    } finally {
        seoDone++;
        updateSeoProgress();
    }
}

async function runSeoChecks(idsToCheck) {
    if (!idsToCheck || idsToCheck.length === 0) return;

    seoTotal   = idsToCheck.length;
    seoDone    = 0;
    seoRunning = true;
    showSeoProgress();
    updateSeoProgress();
    window.addEventListener('beforeunload', seoBeforeUnload);

    const batchSize = 3;
    for (let i = 0; i < idsToCheck.length; i += batchSize) {
        const batch = idsToCheck.slice(i, i + batchSize);
        await Promise.all(batch.map(id => checkOneLead(id)));
    }

    hideSeoProgress();
}

function startSeoAnalytics() {
    if (seoRunning) return;

    const idsToCheck = Array.from(document.querySelectorAll('[id^="seo-score-"]'))
        .map(el => parseInt(el.id.replace('seo-score-', '')));

    if (idsToCheck.length === 0) {
        alert('No leads with websites found on this page.');
        return;
    }

    // Show spinner on each lead before starting
    idsToCheck.forEach(id => {
        const el = document.getElementById(`seo-score-${id}`);
        if (el) el.innerHTML = '<span class="inline-flex items-center gap-1 text-[10px] text-gray-400"><i class="fas fa-spinner fa-spin"></i> Checking...</span>';
    });

    runSeoChecks(idsToCheck);
}

function showSeoUpgradeModal() {
    document.getElementById('seoUpgradeModal').classList.remove('hidden');
}

function closeSeoUpgradeModal() {
    document.getElementById('seoUpgradeModal').classList.add('hidden');
}

function showExportLimitModal() {
    document.getElementById('exportLimitModal').classList.remove('hidden');
}

function closeExportLimitModal() {
    document.getElementById('exportLimitModal').classList.add('hidden');
}

// Close export modal with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeExportLimitModal();
});

async function retrySeoCheck(id, btn) {
    const container = document.getElementById(`seo-score-${id}`);
    if (!container) return;

    // Show spinner while retrying
    container.innerHTML = '<span class="seo-pending inline-flex items-center gap-1 text-[10px] text-gray-400"><i class="fas fa-spinner fa-spin"></i> Retrying...</span>';

    try {
        const res  = await fetch(`${checkSeoUrl}/${id}/check-seo`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        });
        const data = await res.json();

        if (data.success && data.score !== null && data.score >= 0) {
            container.innerHTML = getSeoScoreHtml(data.score);
        } else {
            // Still N/A — show retry button again
            container.innerHTML = `<span class="inline-flex items-center gap-1.5 text-[10px] text-gray-400">
                <i class="fas fa-exclamation-circle text-orange-400"></i>
                SEO N/A
                <button onclick="event.stopPropagation(); retrySeoCheck(${id}, this)"
                        class="ml-0.5 inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-orange-100 text-orange-600 hover:bg-orange-200 transition-colors">
                    <i class="fas fa-redo text-[8px]"></i> Retry
                </button>
            </span>`;
        }
    } catch (e) {
        container.innerHTML = `<span class="inline-flex items-center gap-1.5 text-[10px] text-gray-400">
            <i class="fas fa-exclamation-circle text-orange-400"></i>
            SEO N/A
            <button onclick="event.stopPropagation(); retrySeoCheck(${id}, this)"
                    class="ml-0.5 inline-flex items-center gap-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-orange-100 text-orange-600 hover:bg-orange-200 transition-colors">
                <i class="fas fa-redo text-[8px]"></i> Retry
            </button>
        </span>`;
    }
}
// ─────────────────────────────────────────────────────────────────────────────

// Copy all lead data function
function copyAllLeadData(leadData) {
    // Format the lead data as a readable string
    let text = '';

    if (leadData.name) text += `Business Name: ${leadData.name}\n`;
    if (leadData.category) text += `Category: ${leadData.category}\n`;
    if (leadData.phone) text += `Phone: ${leadData.phone}\n`;
    if (leadData.email) text += `Email: ${leadData.email}\n`;
    if (leadData.website) text += `Website: ${leadData.website}\n`;
    if (leadData.location) text += `Location: ${leadData.location}\n`;
    if (leadData.address) text += `Address: ${leadData.address}\n`;
    if (leadData.rating) text += `Rating: ${leadData.rating} (${leadData.total_reviews || 0} reviews)\n`;
    if (leadData.status) text += `Status: ${leadData.status}\n`;

    navigator.clipboard.writeText(text).then(function() {
        // Show success message
        alert('All lead data copied to clipboard!');
    }).catch(function(err) {
        console.error('Could not copy text: ', err);
        alert('Failed to copy to clipboard');
    });
}

// ===== FOLDER SYSTEM =====
let _folderLeadIds = [];
let _folderMode    = 'move'; // 'move' | 'create'
let _selectedColor = 'blue';

function getSelectedLeadIds() {
    return Array.from(document.querySelectorAll('.lead-checkbox:checked')).map(cb => parseInt(cb.value));
}

function openFolderModal(leadIds, mode) {
    _folderLeadIds = leadIds || [];
    _folderMode    = mode || 'move';
    _selectedColor = 'blue';

    const modal    = document.getElementById('folderModal');
    const title    = document.getElementById('folderModalTitle');
    const sub      = document.getElementById('folderModalSub');
    const createBtn= document.getElementById('createFolderAndMove');

    if (mode === 'move') {
        title.textContent = 'Move to Folder';
        sub.textContent   = _folderLeadIds.length + ' lead(s) selected';
        createBtn.classList.remove('hidden');
    } else {
        title.textContent = 'Manage Folders';
        sub.textContent   = 'Open, find or delete folders, or create a new one';
        createBtn.classList.add('hidden');
    }
    const folderSearch = document.getElementById('folderSearch');
    if (folderSearch) folderSearch.value = '';

    // Reset color picker
    document.querySelectorAll('.color-dot').forEach(d => {
        d.classList.remove('ring-gray-500');
        d.classList.add('ring-transparent');
        if (d.dataset.color === 'blue') {
            d.classList.remove('ring-transparent');
            d.classList.add('ring-gray-500');
        }
    });
    document.getElementById('newFolderName').value = '';

    loadFolders();
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeFolderModal() {
    document.getElementById('folderModal').classList.add('hidden');
    document.body.style.overflow = '';
}

function selectColor(btn) {
    _selectedColor = btn.dataset.color;
    document.querySelectorAll('.color-dot').forEach(d => {
        d.classList.remove('ring-gray-500');
        d.classList.add('ring-transparent');
    });
    btn.classList.remove('ring-transparent');
    btn.classList.add('ring-gray-500');
}

function loadFolders() {
    const list = document.getElementById('folderList');
    list.innerHTML = '<p class="text-sm text-gray-400 italic">Loading…</p>';

    fetch('{{ route("user.folders.index") }}', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(folders => {
        if (!folders.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 italic">No folders yet. Create one below.</p>';
            return;
        }
        const colorMap = {
            blue:'bg-blue-100 text-blue-700', green:'bg-green-100 text-green-700',
            purple:'bg-purple-100 text-purple-700', red:'bg-red-100 text-red-700',
            orange:'bg-orange-100 text-orange-700', pink:'bg-pink-100 text-pink-700',
            teal:'bg-teal-100 text-teal-700'
        };
        list.innerHTML = folders.map(f => {
            const cc = colorMap[f.color] || colorMap.blue;
            return `<div class="cnm-folder-row flex items-center justify-between p-2.5 border border-gray-100 rounded-xl hover:bg-gray-50 transition-colors group" data-name="${cnmEscape(String(f.name).toLowerCase())}">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg ${cc} text-xs font-bold">
                        <i class="fas fa-folder"></i>
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">${cnmEscape(f.name)}</p>
                        <p class="text-xs text-gray-400">${f.leads_count} lead${f.leads_count !== 1 ? 's' : ''}</p>
                    </div>
                </div>
                <div class="flex items-center gap-1.5">
                    ${_folderMode === 'move' ? `<button onclick="moveLeadsToFolder(${parseInt(f.id, 10)}, ${cnmEscape(JSON.stringify(String(f.name)))})"
                        class="bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                        Move Here
                    </button>` : `<a href="${cnmFolderUrl(f.id)}" class="text-xs font-medium text-slate-700 border border-slate-200 hover:border-orange-300 hover:text-orange-600 px-2.5 py-1.5 rounded-lg transition-colors">View</a>`}
                    <button onclick="deleteFolder(${parseInt(f.id, 10)}, ${cnmEscape(JSON.stringify(String(f.name)))}, this)"
                        class="text-red-400 hover:text-red-600 hover:bg-red-50 w-7 h-7 flex items-center justify-center rounded-lg transition-all"
                        title="Delete folder">
                        <i class="fas fa-trash-alt text-xs"></i>
                    </button>
                </div>
            </div>`;
        }).join('') + '<p id="folderNoMatch" class="hidden text-sm text-gray-400 italic">No folder matches your search.</p>';
        const countEl = document.getElementById('folderListCount');
        if (countEl) countEl.textContent = '(' + folders.length + ')';
        filterFolderList(document.getElementById('folderSearch')?.value || '');
    })
    .catch(() => { list.innerHTML = '<p class="text-sm text-red-400">Failed to load folders.</p>'; });
}

// Folder list in the modal: filter by name
function filterFolderList(q) {
    q = String(q || '').trim().toLowerCase();
    let shown = 0;
    document.querySelectorAll('#folderList .cnm-folder-row').forEach(row => {
        const match = !q || row.dataset.name.includes(q);
        row.classList.toggle('hidden', !match);
        if (match) shown++;
    });
    document.getElementById('folderNoMatch')?.classList.toggle('hidden', shown > 0);
}

// Leads list filtered to one folder (keeps the other filters)
function cnmFolderUrl(id) {
    const url = new URL(@json(route('user.leads', request()->except(['folder_id', 'page']))), window.location.origin);
    url.searchParams.set('folder_id', parseInt(id, 10));
    return url.toString();
}

function moveLeadsToFolder(folderId, folderName) {
    if (!_folderLeadIds.length) {
        alert('No leads selected.');
        return;
    }
    fetch(`{{ url('user/folders') }}/${folderId}/add-leads`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({ lead_ids: _folderLeadIds })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(`Moved ${data.count} lead(s) to "${folderName}"`, 'success');
            closeFolderModal();
            setTimeout(() => location.reload(), 900);
        }
    })
    .catch(() => { alert('Failed to move leads.'); });
}

function createFolder() {
    const name = document.getElementById('newFolderName').value.trim();
    if (!name) {
        document.getElementById('newFolderName').focus();
        return;
    }
    fetch('{{ route("user.folders.store") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({ name, color: _selectedColor })
    })
    .then(r => r.json())
    .then(folder => {
        if (_folderMode === 'move' && _folderLeadIds.length) {
            _folderLeadIds; // already set
            moveLeadsToFolder(folder.id, folder.name);
        } else {
            showToast(`Folder "${folder.name}" created!`, 'success');
            closeFolderModal();
            setTimeout(() => location.reload(), 900);
        }
    })
    .catch(() => { alert('Failed to create folder.'); });
}

function deleteFolder(id, name, btn) {
    if (!confirm(`Delete folder "${name}"? Leads will not be deleted.`)) return;
    fetch(`{{ url('user/folders') }}/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(`Folder "${name}" deleted.`, 'success');
            loadFolders();
            setTimeout(() => location.reload(), 900);
        }
    })
    .catch(() => { alert('Failed to delete folder.'); });
}

function showToast(message, type) {
    const t = document.createElement('div');
    t.className = `fixed bottom-6 right-6 z-[999] px-4 py-3 rounded-xl shadow-lg text-sm font-medium flex items-center gap-2 transition-all
        ${type === 'success' ? 'bg-green-600 text-white' : 'bg-red-600 text-white'}`;
    t.innerHTML = `<i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i> ${cnmEscape(message)}`;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}

// Close modal on Escape
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeFolderModal(); });

// Folder chips: hide the ones that do not fit (never the open folder) and count them in "+N more"
function cnmFitFolderChips() {
    const row = document.getElementById('folderChipRow'), more = document.getElementById('folderMore');
    if (!row || !more) return;
    const chips = [...row.querySelectorAll('[data-folder-chip]')];
    chips.forEach(c => c.style.display = '');
    let hidden = 0;
    const base = +more.dataset.base;
    const fits = () => row.scrollWidth <= row.clientWidth + 1;
    more.style.display = base > 0 ? '' : 'none';
    for (let i = chips.length - 1; i >= 0 && !fits(); i--) {
        if (chips[i].hasAttribute('data-keep')) continue;
        chips[i].style.display = 'none';
        hidden++;
        more.style.display = '';
    }
    document.getElementById('folderMoreN').textContent = base + hidden;
}
// Re-fit whenever the bar changes size (window resize, sidebar toggle, late CSS or fonts)
document.addEventListener('DOMContentLoaded', () => {
    const bar = document.querySelector('[data-testid="folders-bar"]');
    cnmFitFolderChips();
    if (bar && window.ResizeObserver) {
        let w = 0;
        new ResizeObserver(([e]) => {
            if (Math.round(e.contentRect.width) === w) return;
            w = Math.round(e.contentRect.width);
            requestAnimationFrame(cnmFitFolderChips);
        }).observe(bar);
    }
});
window.addEventListener('load', cnmFitFolderChips);
document.fonts?.ready.then(cnmFitFolderChips);

// Folders dropdown in the folders bar
function cnmFolderMenu(open) {
    const btn = document.getElementById('folderJump'), menu = document.getElementById('folderJumpMenu');
    if (!btn || !menu) return;
    open = open ?? menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !open);
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
        const search = document.getElementById('folderJumpSearch');
        (search || menu.querySelector('.cnm-fdd-item.is-active') || menu.querySelector('.cnm-fdd-item'))?.focus();
        menu.querySelector('.cnm-fdd-item.is-active')?.scrollIntoView({ block: 'nearest' });
    }
}
function cnmFolderMenuFilter(q) {
    q = q.trim().toLowerCase();
    let shown = 0;
    document.querySelectorAll('#folderJumpMenu .cnm-fdd-item').forEach(a => {
        const hit = !q || a.dataset.name.includes(q);
        a.classList.toggle('hidden', !hit);
        shown += hit ? 1 : 0;
    });
    document.getElementById('folderJumpEmpty')?.classList.toggle('hidden', shown > 0);
}
document.addEventListener('click', e => {
    if (!e.target.closest('[data-testid="folder-dropdown"]')) cnmFolderMenu(false);
});
document.addEventListener('keydown', e => {
    const menu = document.getElementById('folderJumpMenu');
    if (!menu || menu.classList.contains('hidden')) return;
    if (e.key === 'Escape') { cnmFolderMenu(false); document.getElementById('folderJump').focus(); return; }
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const items = [...menu.querySelectorAll('.cnm-fdd-item:not(.hidden)')];
    if (!items.length) return;
    e.preventDefault();
    const i = items.indexOf(document.activeElement);
    items[e.key === 'ArrowDown' ? Math.min(i + 1, items.length - 1) : Math.max(i - 1, 0)].focus();
});
</script>
@if(\App\Services\PlanFeatures::enabled(auth()->user(), 'ai_sales_profile_enabled'))
    @include('user.ai-outreach._analyze-modal')
@endif
@endpush
