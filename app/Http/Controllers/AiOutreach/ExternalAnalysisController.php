<?php

namespace App\Http\Controllers\AiOutreach;

use App\Http\Controllers\Controller;
use App\Models\LeadFolder;
use App\Services\Ai\Outreach\AnalysisLauncher;
use App\Services\Ai\Outreach\ExternalAnalysis;
use Illuminate\Http\Request;

/** "Use your own AI agent": an outside agent reads the leads and saves its analysis and emails here. */
class ExternalAnalysisController extends Controller
{
    public function __construct(private readonly ExternalAnalysis $external, private readonly AnalysisLauncher $launcher)
    {
    }

    public function create(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['leads' => ['nullable', 'string', 'max:2000'], 'folder' => ['nullable', 'integer']]);
        $folders = LeadFolder::where('user_id', $user->getAccountOwner()->id)->orderBy('name')->get(['id', 'name']);
        $folder = $folders->firstWhere('id', (int) ($data['folder'] ?? 0));

        // ?leads=1,2,3 = chosen on My Leads; otherwise the next leads without an analysis
        $picked = array_slice(explode(',', $data['leads'] ?? ''), 0, ExternalAnalysis::MAX_LEADS);
        $chosen = filled($data['leads'] ?? null);
        $pending = $this->external->pending($user, $folder);
        $leads = $chosen ? $this->launcher->ownedLeads($user, $picked) : (clone $pending)->limit(ExternalAnalysis::PAGE_SIZE)->get();
        $leads->load(['cityRelation', 'stateRelation', 'countryRelation']);

        return view('user.ai-outreach.external', [
            'leads' => $leads,
            'chosen' => $chosen,
            'left' => $pending->count(),
            'folders' => $folders,
            'folder' => $folder,
            'offers' => $this->external->offers($user),
            'instructions' => $leads->isEmpty() ? '' : $this->external->instructions($user, $leads),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'answer' => ['nullable', 'string', 'max:500000'],
            'items' => ['nullable', 'array', 'max:' . ExternalAnalysis::MAX_LEADS],
            'items.*' => ['array'],
            'folder_name' => ['nullable', 'string', 'max:100'],
        ]);

        if (filled($data['answer'] ?? null)) {
            $entries = ExternalAnalysis::parse($data['answer']);
            if ($entries === null) {
                return back()->withInput()->withErrors(['answer' => 'No valid JSON was found. Paste the full answer, in the format shown in the instructions.']);
            }
        } else {
            // Leads whose form was left empty are simply not saved
            $entries = [];
            foreach ($data['items'] ?? [] as $id => $item) {
                if (collect($item)->except('offer_id')->contains(fn ($v) => filled($v))) {
                    $entries[] = ['lead_id' => $id] + $item;
                }
            }
            if ($entries === []) {
                return back()->withInput()->withErrors(['items' => 'Fill in at least one lead, or paste the JSON answer.']);
            }
        }

        $result = $this->external->save($request->user(), $entries, $data['folder_name'] ?? null);
        if (!$result['batch']) {
            return back()->withInput()->withErrors(['items' => array_merge(['Nothing was saved yet. Fix this and save again:'], $result['problems'])]);
        }

        $count = $result['batch']->total_items;

        return redirect()->route('user.ai-outreach.batch', $result['batch']->id)
            ->with('success', "{$count} lead(s) saved as AI analysed, each with its own email draft. Nothing was sent.")
            ->with('external_saved', ['folder_id' => $result['folder']?->id, 'folder_name' => $result['folder']?->name]);
    }
}
