@extends('layouts.app')

@section('title', 'Guideline - CustomerNearMe')

@section('content')
@include('user._ui-kit')
<style>
    .gl-ch { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; padding: 8px 10px; border-radius: 10px; border: 1px solid transparent; transition: background-color .15s, border-color .15s; }
    .gl-ch:hover { background: #FFF7ED; }
    .gl-ch:focus-visible { outline: 2px solid #F97316; outline-offset: 1px; }
    .gl-ch.is-active { background: #FFF1E7; border-color: #FDBA74; }
    .gl-ch.is-active .gl-time { background: #F97316; color: #fff; }
    .gl-time { flex-shrink: 0; min-width: 52px; text-align: center; font-variant-numeric: tabular-nums; font-size: 12px; font-weight: 600; padding: 3px 6px; border-radius: 6px; background: #F1F5F9; color: #334155; }
</style>

<div class="cnm-ui ui-page ui-stack">
    <!-- Heading -->
    <div class="ui-head">
        <div class="ui-head-main">
            <span class="ui-head-icon"><i class="fas fa-play-circle"></i></span>
            <div class="min-w-0">
                <h1 class="ui-title">Guideline</h1>
                <p class="ui-sub">One complete video guide to CustomerNearMe. Click any chapter to jump straight to that part.</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-1.5">
            <span class="ui-badge is-brand"><i class="fas fa-list-ol text-[10px]"></i>{{ count($chapters) }} Chapters</span>
            <span class="ui-badge"><i class="far fa-clock text-[10px]"></i>{{ ceil(end($chapters)['seconds'] / 60) }}+ Min</span>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        <!-- Video -->
        <section class="ui-card overflow-hidden xl:col-span-2">
            <div class="aspect-video bg-black">
                <iframe id="glPlayer" class="w-full h-full" frameborder="0" allowfullscreen
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                        src="https://www.youtube.com/embed/{{ $videoId }}?enablejsapi=1&rel=0&origin={{ urlencode(request()->getSchemeAndHttpHost()) }}"
                        title="CustomerNearMe complete guide"></iframe>
            </div>
            <div class="px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                <p class="text-[13px] font-semibold text-gray-900">CustomerNearMe: Complete Guide</p>
                <a href="https://youtu.be/{{ $videoId }}" target="_blank" rel="noopener noreferrer" class="ui-btn-light ui-sm">
                    <i class="fab fa-youtube text-red-600" aria-hidden="true"></i>Watch on YouTube
                </a>
            </div>
        </section>

        <!-- Chapters -->
        <section class="ui-card" aria-labelledby="gl-chapters-title">
            <div class="ui-card-h">
                <div>
                    <h2 id="gl-chapters-title" class="ui-card-t"><i class="fas fa-list-ol"></i> Chapters</h2>
                    <p class="ui-card-d">Click a time to jump to that part of the video.</p>
                </div>
            </div>
            <ol class="p-2 space-y-0.5" id="glChapters">
                @foreach($chapters as $ch)
                    <li>
                        <button type="button" class="gl-ch" id="{{ $ch['anchor'] }}" data-chapter
                                data-seconds="{{ $ch['seconds'] }}" aria-label="Play from {{ $ch['time'] }}: {{ $ch['title'] }}">
                            <span class="gl-time">{{ $ch['time'] }}</span>
                            <span class="text-[12.5px] text-gray-800 leading-snug">@if($ch['number']){{ $ch['number'] }}. @endif{{ $ch['title'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</div>

<script>
    (function () {
        const player = document.getElementById('glPlayer');
        const buttons = Array.from(document.querySelectorAll('[data-chapter]'));

        function command(func, args) {
            player.contentWindow.postMessage(JSON.stringify({ event: 'command', func: func, args: args || [] }), '*');
        }

        function markActive(btn) {
            buttons.forEach(b => b.classList.toggle('is-active', b === btn));
        }

        function playFrom(btn, scroll) {
            command('seekTo', [Number(btn.dataset.seconds), true]);
            command('playVideo');
            markActive(btn);
            if (scroll) player.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        buttons.forEach(btn => btn.addEventListener('click', () => playFrom(btn, window.innerWidth < 1280)));

        // Links like /user/tutorials#add-extension open the video at that chapter
        const hash = decodeURIComponent(window.location.hash.replace('#', ''));
        const target = hash && buttons.find(b => b.id === hash);
        if (target) {
            const src = new URL(player.src);
            src.searchParams.set('start', target.dataset.seconds);
            player.src = src.toString();
            markActive(target);
        }
    })();
</script>
@endsection
