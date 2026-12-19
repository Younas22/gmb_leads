{{-- My Leads → Import: choose a file, check its columns, import. Opened with openLeadImport(). --}}
<div id="leadImportModal" class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="leadImportTitle">
    <div class="absolute inset-0 bg-black/50" onclick="closeLeadImport()"></div>
    <div class="relative flex items-center justify-center min-h-full p-4 pointer-events-none">
        <div class="cnm-leads bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col pointer-events-auto">
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200">
                <h3 id="leadImportTitle" class="text-base font-semibold text-slate-900">Import Leads</h3>
                <button type="button" onclick="closeLeadImport()" class="text-slate-400 hover:text-slate-600" aria-label="Close"><i class="fas fa-times text-lg" aria-hidden="true"></i></button>
            </div>

            <div class="px-5 py-4 overflow-y-auto space-y-4">
                <div id="liForm" class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3">
                        <p class="text-[13px] text-slate-700 flex-1 min-w-[200px]">Download the sample, fill its "Leads" sheet, then upload it here.</p>
                        <a href="{{ route('user.leads.import.sample') }}" class="cnm-btn cnm-btn-neutral" data-testid="import-sample">
                            <i class="fas fa-download" aria-hidden="true"></i> Download sample
                        </a>
                    </div>

                    <div>
                        <label for="liFile" class="cnm-label">Excel or CSV file</label>
                        <input type="file" id="liFile" accept=".xlsx,.xls,.csv" onchange="previewLeadImport()"
                               class="block w-full text-[13px] text-slate-700 border border-slate-200 rounded-lg file:mr-3 file:px-4 file:py-2.5 file:border-0 file:bg-slate-100 file:text-slate-700 file:font-medium">
                        <p class="mt-1.5 text-xs text-slate-500">Up to {{ number_format(\App\Services\Leads\LeadSheetReader::MAX_ROWS) }} rows and 5 MB. Imported leads count towards your daily leads limit.</p>
                    </div>

                    <div id="liColumns" class="hidden">
                        <div id="liMissing" class="hidden mb-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[13px] text-red-800">
                            <p id="liMissingText"></p>
                            <button type="button" onclick="uncheckMissingColumns()" class="mt-2 font-semibold underline">Uncheck missing columns</button>
                        </div>
                        <p class="cnm-label">Columns to import</p>
                        <div id="liColumnList" class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1"></div>
                        <p id="liUnknown" class="hidden mt-3 text-xs text-slate-500"></p>
                    </div>
                </div>

                <div id="liResult" class="hidden" aria-live="polite"></div>
                <p id="liError" class="hidden rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-[13px] text-red-800" role="alert"></p>
            </div>

            <div class="flex justify-end gap-2 px-5 py-4 border-t border-slate-200">
                <button type="button" id="liCancel" onclick="closeLeadImport()" class="cnm-btn cnm-btn-neutral">Cancel</button>
                <a id="liViewImported" href="{{ route('user.leads', ['source' => 'import']) }}" class="hidden"><span class="cnm-btn cnm-btn-primary">View imported leads</span></a>
                <button type="button" id="liSubmit" onclick="submitLeadImport()" disabled class="cnm-btn cnm-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">Import</button>
            </div>
        </div>
    </div>
</div>

<script>
let _liPreview = null, _liBusy = false, _liSaved = false;
const _li = id => document.getElementById(id);

function openLeadImport() {
    _liPreview = null;
    _liSaved = false;
    _li('liFile').value = '';
    _li('liForm').classList.remove('hidden');
    ['liColumns', 'liResult', 'liError', 'liViewImported'].forEach(id => _li(id).classList.add('hidden'));
    _li('liSubmit').classList.remove('hidden');
    _li('liCancel').textContent = 'Cancel';
    refreshLeadImport();
    _li('leadImportModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeLeadImport() {
    if (_liBusy) return;
    if (_liSaved) { location.reload(); return; }
    _li('leadImportModal').classList.add('hidden');
    document.body.style.overflow = '';
}

async function leadImportRequest(url, columns) {
    const body = new FormData();
    body.append('file', _li('liFile').files[0]);
    (columns || []).forEach(key => body.append('columns[]', key));
    _liBusy = true;
    _li('liError').classList.add('hidden');
    refreshLeadImport();
    try {
        const res = await fetch(url, {
            method: 'POST', body,
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) throw new Error(data.message || 'The file could not be imported. Please try again.');
        return data;
    } catch (e) {
        // A file that was edited after it was chosen can no longer be read by the browser
        _li('liError').textContent = e instanceof TypeError ? 'The upload failed. Choose the file again and retry.' : e.message;
        _li('liError').classList.remove('hidden');
        return null;
    } finally {
        _liBusy = false;
        refreshLeadImport();
    }
}

async function previewLeadImport() {
    _liPreview = null;
    _li('liColumns').classList.add('hidden');
    if (!_li('liFile').files.length) { refreshLeadImport(); return; }

    const data = await leadImportRequest(@json(route('user.leads.import.preview')));
    if (!data) return;
    _liPreview = data;
    _li('liColumnList').innerHTML = data.columns.map(c => `
        <label class="flex items-center gap-2.5 py-1.5 text-[13px] text-slate-800">
            <input type="checkbox" class="li-col w-4 h-4 accent-orange-500" value="${cnmEscape(c.key)}" data-found="${c.found ? 1 : 0}" data-label="${cnmEscape(c.label)}"
                   checked ${c.required ? 'disabled' : ''} onchange="refreshLeadImport()">
            <span class="flex-1">${cnmEscape(c.label)}${c.required ? ' <span class="text-xs text-slate-500">(required)</span>' : ''}</span>
            <span class="text-xs font-medium ${c.found ? 'text-green-700' : 'text-red-700'}">${c.found ? 'Found' : 'Missing'}</span>
        </label>`).join('');
    _li('liUnknown').textContent = 'Not imported, because these columns are not known: ' + data.unknown.join(', ');
    _li('liUnknown').classList.toggle('hidden', !data.unknown.length);
    _li('liColumns').classList.remove('hidden');
    refreshLeadImport();
}

const checkedImportColumns = () => [...document.querySelectorAll('.li-col:checked')];

function uncheckMissingColumns() {
    checkedImportColumns().forEach(box => { if (box.dataset.found === '0' && !box.disabled) box.checked = false; });
    refreshLeadImport();
}

function refreshLeadImport() {
    const submit = _li('liSubmit');
    const missing = _liPreview ? checkedImportColumns().filter(box => box.dataset.found === '0') : [];
    const rows = _liPreview ? _liPreview.rows : 0;

    _li('liMissing').classList.toggle('hidden', !missing.length);
    _li('liMissingText').textContent = 'These columns are not in your file: ' + missing.map(box => box.dataset.label).join(', ')
        + '. Add them to the file, or uncheck them to import without them.';
    _li('liMissing').querySelector('button').classList.toggle('hidden', !missing.some(box => !box.disabled));
    _li('liFile').disabled = _liBusy;
    submit.disabled = _liBusy || !rows || missing.length > 0;
    submit.textContent = _liBusy ? (_liPreview ? 'Importing…' : 'Reading file…')
        : _liPreview ? (rows ? `Import ${rows} row${rows === 1 ? '' : 's'}` : 'No rows to import') : 'Import';
}

async function submitLeadImport() {
    const data = await leadImportRequest(@json(route('user.leads.import')), checkedImportColumns().map(box => box.value));
    if (!data) return;
    _liSaved = data.saved > 0;

    const skipped = [
        [data.duplicates, 'already in your leads or repeated in the file'],
        [data.no_name, 'without a company name'],
        [data.over_limit, 'over your daily leads limit'],
        [data.failed, 'could not be saved'],
    ].filter(([n]) => n > 0);
    const hidden = data.warning_count - data.warnings.length;

    _li('liResult').innerHTML = `
        <p class="text-[15px] font-semibold text-slate-900">${data.saved} lead${data.saved === 1 ? '' : 's'} imported</p>
        ${skipped.length ? `<p class="mt-3 text-[13px] font-medium text-slate-800">Skipped rows</p>
            <ul class="mt-1 text-[13px] text-slate-700 list-disc pl-5">${skipped.map(([n, why]) => `<li>${n} ${why}</li>`).join('')}</ul>` : ''}
        ${data.duplicate_rows.length ? `<details class="mt-2 text-[13px] text-slate-700"><summary class="cursor-pointer font-medium">Show duplicate rows</summary>
            <ul class="mt-1 list-disc pl-5 max-h-40 overflow-y-auto">${data.duplicate_rows.map(d => `<li>${cnmEscape(d)}</li>`).join('')}${data.duplicates > data.duplicate_rows.length ? `<li>and ${data.duplicates - data.duplicate_rows.length} more</li>` : ''}</ul></details>` : ''}
        ${data.warnings.length ? `<p class="mt-3 text-[13px] font-medium text-slate-800">Please check</p>
            <ul class="mt-1 text-[13px] text-slate-700 list-disc pl-5 max-h-52 overflow-y-auto">${data.warnings.map(w => `<li>${cnmEscape(w)}</li>`).join('')}${hidden > 0 ? `<li>and ${hidden} more</li>` : ''}</ul>` : ''}`;
    _li('liViewImported').classList.toggle('hidden', !_liSaved);
    _li('liForm').classList.add('hidden');
    _li('liResult').classList.remove('hidden');
    _li('liSubmit').classList.add('hidden');
    _li('liCancel').textContent = 'Done';
}

document.addEventListener('keydown', e => { if (e.key === 'Escape' && !_li('leadImportModal').classList.contains('hidden')) closeLeadImport(); });
</script>
