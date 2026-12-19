{{-- Admin -> Settings -> Queues: background work (jobs per queue, failed jobs, AI analyses, scheduler). Data comes from admin.settings.queues.status. --}}
<div id="content-queues" class="tab-content hidden">
    <div class="max-w-6xl space-y-4">

        <div id="q-problems" class="hidden bg-red-50 border border-red-200 rounded-lg px-4 py-3 text-sm text-red-800"></div>

        {{-- Scheduler --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="fas fa-clock text-indigo-600 mr-2 text-xs"></i> Scheduler (cron)
                </h2>
                <div class="flex items-center gap-3 text-xs text-gray-500">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" id="q-auto" checked class="rounded"> Auto refresh (15s)</label>
                    <button type="button" onclick="loadQueues()" class="px-2.5 py-1 border border-gray-300 rounded-md hover:bg-gray-50"><i class="fas fa-sync-alt mr-1"></i>Refresh</button>
                </div>
            </div>
            <div class="p-4 text-sm" id="q-scheduler">
                <p class="text-gray-500"><i class="fas fa-spinner fa-spin mr-1"></i>Loading…</p>
            </div>
        </div>

        {{-- Queues --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="fas fa-layer-group text-orange-600 mr-2 text-xs"></i> Queues
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">Waiting = ready to run · Running = a worker has it now · Later = retry or scheduled for later · Failed = gave up after all tries.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead class="bg-gray-50 text-gray-500 text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">Queue</th>
                            <th class="px-3 py-2 font-medium text-right">Waiting</th>
                            <th class="px-3 py-2 font-medium text-right">Running</th>
                            <th class="px-3 py-2 font-medium text-right">Later</th>
                            <th class="px-3 py-2 font-medium text-right">Failed</th>
                            <th class="px-3 py-2 font-medium">Oldest waiting</th>
                            <th class="px-3 py-2 font-medium">Jobs</th>
                            <th class="px-4 py-2 font-medium text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody id="q-rows"><tr><td colspan="8" class="px-4 py-3 text-gray-500">Loading…</td></tr></tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap items-center gap-2">
                <button type="button" onclick="queueAction('retry')" class="px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-md text-xs font-medium" data-testid="q-retry"><i class="fas fa-redo mr-1"></i>Retry failed jobs</button>
                <button type="button" onclick="queueAction('recover')" class="px-3 py-1.5 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-md text-xs font-medium"><i class="fas fa-life-ring mr-1"></i>Close stuck items</button>
                <span class="text-[11px] text-gray-500">"Close stuck items" marks AI analyses / emails whose worker died as failed, so users can retry them.</span>
            </div>
            <div id="q-result" class="px-4 pb-3"></div>
        </div>

        {{-- AI analyses --}}
        <div class="bg-white rounded-lg shadow-sm border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <h2 class="text-sm font-semibold text-gray-900 flex items-center">
                    <i class="fas fa-wand-magic-sparkles text-purple-600 mr-2 text-xs"></i> AI lead analyses
                </h2>
            </div>
            <div class="p-4 grid grid-cols-2 md:grid-cols-6 gap-3" id="q-analyses"></div>
        </div>
    </div>
</div>

<script>
    (function () {
        const urls = {
            status: @json(route('admin.settings.queues.status')),
            process: @json(route('admin.settings.queues.process')),
            retry: @json(route('admin.settings.queues.retry')),
            recover: @json(route('admin.settings.queues.recover')),
        };
        const csrf = @json(csrf_token());
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const ago = s => s == null ? '—' : (s < 90 ? s + ' sec' : s < 5400 ? Math.round(s / 60) + ' min' : s < 172800 ? Math.round(s / 3600) + ' hours' : Math.round(s / 86400) + ' days');
        let busy = false;

        function render(d) {
            const sch = d.scheduler;
            document.getElementById('q-scheduler').innerHTML = sch.ok
                ? `<div class="flex items-center gap-2 text-green-700"><i class="fas fa-check-circle"></i><span><strong>Running.</strong> Last run ${esc(sch.last_run_text)}. Workers start every minute.</span></div>`
                : `<div class="text-red-700"><div class="flex items-center gap-2"><i class="fas fa-exclamation-triangle"></i><span><strong>Not running</strong> (last run: ${esc(sch.last_run_text)}). AI analysis and emails wait until it runs again.</span></div>
                   <p class="text-xs text-gray-600 mt-2">Hostinger → Advanced → Cron Jobs → Custom, every minute:</p>
                   <code class="block mt-1 bg-gray-900 text-green-300 rounded px-3 py-2 text-[11px] break-all select-all">${esc(sch.command)}</code>
                   <p class="text-xs text-gray-600 mt-2">Until then you can use <strong>Process now</strong> below.</p></div>`;

            const p = document.getElementById('q-problems');
            if (d.problems.length) {
                p.innerHTML = '<p class="font-semibold mb-1"><i class="fas fa-exclamation-circle mr-1"></i>Needs attention</p><ul class="list-disc pl-5 space-y-0.5">' + d.problems.map(x => `<li>${esc(x)}</li>`).join('') + '</ul>';
                p.classList.remove('hidden');
            } else {
                p.classList.add('hidden');
            }
            document.getElementById('queues-badge').classList.toggle('hidden', !d.problems.length);

            document.getElementById('q-rows').innerHTML = d.queues.map(q => {
                const jobs = Object.entries(q.jobs).map(([n, c]) => `${esc(n)} (${c})`).join(', ') || '—';
                const slow = q.oldest_seconds > 600;
                const action = q.group
                    ? `<button type="button" onclick="queueAction('process','${q.group}')" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded text-[11px] font-medium" data-testid="q-process-${esc(q.group)}"><i class="fas fa-play mr-1"></i>Process now</button>`
                    : `<span class="text-[11px] text-gray-400" title="No worker is scheduled for this queue">not automatic</span>`;
                return `<tr class="border-t border-gray-100 align-top">
                    <td class="px-4 py-2"><div class="font-medium text-gray-900">${esc(q.label)}</div><div class="text-[11px] text-gray-400">${esc(q.name)}${q.auto ? ' · every minute' : ''}</div></td>
                    <td class="px-3 py-2 text-right font-semibold ${q.pending ? 'text-gray-900' : 'text-gray-400'}">${q.pending}</td>
                    <td class="px-3 py-2 text-right ${q.running ? 'text-blue-700 font-semibold' : 'text-gray-400'}">${q.running}</td>
                    <td class="px-3 py-2 text-right ${q.delayed ? 'text-amber-700' : 'text-gray-400'}">${q.delayed}</td>
                    <td class="px-3 py-2 text-right ${q.failed ? 'text-red-700 font-semibold' : 'text-gray-400'}">${q.failed}</td>
                    <td class="px-3 py-2 ${slow ? 'text-red-700 font-semibold' : 'text-gray-600'}">${q.oldest_seconds == null ? '—' : ago(q.oldest_seconds)}</td>
                    <td class="px-3 py-2 text-gray-600 max-w-[260px]">${jobs}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">${action}</td></tr>`;
            }).join('');

            const a = d.analyses;
            const tile = (label, v, cls) => `<div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2"><div class="text-[11px] text-gray-500">${label}</div><div class="text-lg font-bold ${cls}">${esc(v)}</div></div>`;
            document.getElementById('q-analyses').innerHTML = a
                ? tile('Waiting', a.pending, 'text-gray-900') + tile('In progress', a.analyzing, 'text-blue-700')
                  + tile('Stuck (15+ min)', a.stuck, a.stuck ? 'text-red-700' : 'text-gray-400')
                  + tile('Completed today', a.completed_today, 'text-green-700') + tile('Failed (all time)', a.failed, 'text-amber-700')
                  + tile('Last completed', a.last_completed || '—', 'text-gray-700 text-sm')
                : '<p class="text-xs text-gray-500 col-span-6">No AI analysis table.</p>';
        }

        window.loadQueues = function () {
            return fetch(urls.status, {headers: {'Accept': 'application/json'}})
                .then(r => r.json()).then(render)
                .catch(() => { document.getElementById('q-scheduler').innerHTML = '<p class="text-red-700 text-xs">Could not load the queue status.</p>'; });
        };

        window.queueAction = function (action, group) {
            if (busy) return;
            busy = true;
            const box = document.getElementById('q-result');
            box.innerHTML = `<div class="bg-blue-50 border border-blue-200 text-blue-800 px-3 py-2 rounded-lg text-xs"><i class="fas fa-spinner fa-spin mr-1"></i>${action === 'process' ? 'Processing jobs for up to 90 seconds… keep this page open.' : 'Working…'}</div>`;
            fetch(urls[action], {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
                body: JSON.stringify(group ? {group} : {}),
            }).then(r => r.json()).then(d => {
                box.innerHTML = `<div class="${d.success ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-800'} border px-3 py-2 rounded-lg text-xs">${esc(d.message || 'Failed')}</div>`;
                if (d.status) render(d.status);
            }).catch(() => {
                box.innerHTML = '<div class="bg-red-50 border border-red-200 text-red-800 px-3 py-2 rounded-lg text-xs">Request failed (it may have timed out). Refresh to see the current state.</div>';
            }).finally(() => { busy = false; });
        };

        // Load when the tab opens, refresh while it is visible; also show the "!" badge on page load
        document.addEventListener('DOMContentLoaded', function () {
            loadQueues();
            if (location.hash === '#queues') switchTab('queues');
            setInterval(function () {
                const visible = !document.getElementById('content-queues').classList.contains('hidden');
                if (visible && document.getElementById('q-auto').checked && !busy) loadQueues();
            }, 15000);
        });
    })();
</script>
