{{-- Click a lead row: what happened to this lead, step by step. --}}
<dialog id="leadActivity" class="m-auto w-[calc(100%-1.5rem)] max-w-2xl rounded-2xl p-0 shadow-2xl backdrop:bg-black/50" aria-labelledby="leadActivityName" data-testid="lead-activity-modal">
    <div class="flex flex-col max-h-[88vh]">
        <div class="flex items-center justify-between gap-3 px-4 sm:px-5 py-3 border-b border-slate-200">
            <h2 class="min-w-0">
                <span class="block text-[11.5px] text-slate-500">Lead activity</span>
                <span id="leadActivityName" class="block text-[15px] font-bold text-gray-900 truncate"></span>
            </h2>
            <div class="flex items-center gap-2 flex-shrink-0">
                <button type="button" class="cnm-btn cnm-btn-neutral" id="leadActivityDetails"><i class="fas fa-eye text-slate-500" aria-hidden="true"></i> Lead details</button>
                <button type="button" class="w-9 h-9 rounded-lg text-slate-500 hover:bg-slate-100" onclick="document.getElementById('leadActivity').close()" aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
        </div>
        <div class="overflow-y-auto px-4 sm:px-5 py-4" id="leadActivityBody" aria-live="polite"></div>
    </div>
</dialog>
<script>
(() => {
    const modal = document.getElementById('leadActivity');
    const body = document.getElementById('leadActivityBody');
    const note = text => { body.innerHTML = '<p class="py-10 text-center text-[13px] text-slate-500"></p>'; body.firstChild.textContent = text; };
    let current = 0;

    window.openLeadActivity = (id, name) => {
        current = id;
        document.getElementById('leadActivityName').textContent = name;
        note('Loading activity…');
        if (!modal.open) modal.showModal();
        fetch(`{{ url('/user/leads') }}/${id}/activity`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => { if (!r.ok || r.redirected) throw new Error(r.status); return r.text(); })
            .then(html => { if (current === id) { body.innerHTML = html; body.scrollTop = 0; } }) // rendered and escaped by Blade
            .catch(() => { if (current === id) note('The activity could not be loaded. Please close this and try again.'); });
    };
    document.getElementById('leadActivityDetails').addEventListener('click', () => { modal.close(); openLeadDetails(current); });
    modal.addEventListener('click', e => { if (e.target === modal) modal.close(); });

    document.addEventListener('click', e => {
        const row = e.target.closest('.lead-row');
        // Links, buttons and fields in the row keep their own job; selecting text is not a click
        if (!row || e.target.closest('a, button, input, select, textarea, label') || String(window.getSelection())) return;
        openLeadActivity(parseInt(row.dataset.leadId, 10), row.dataset.leadName);
    });
})();
</script>
