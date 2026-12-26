<?php

namespace App\Http\Controllers\EmailTracking;

use App\Http\Controllers\Controller;
use App\Models\EmailFollowUp;
use App\Models\OutboundEmail;
use App\Models\SavedLead;
use App\Services\EmailTracking\FollowUpService;
use App\Services\EmailTracking\FollowUpStages;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Follow-up reminders: ready, upcoming, done. Nothing is sent from here. */
class FollowUpController extends Controller
{
    public function __construct(private readonly FollowUpService $followUps)
    {
    }

    public function index(Request $request, FollowUpStages $stages)
    {
        $owner = $request->user()->getAccountOwner();
        $people = $stages->people($owner);
        // ?stage=2&show=ready opens one number of the boxes; anything else shows everything
        $stage = in_array((int) $request->query('stage'), range(1, FollowUpStages::MAX), true) ? (int) $request->query('stage') : null;
        $show = $stage && array_key_exists((string) $request->query('show'), FollowUpStages::STATES) ? (string) $request->query('show') : null;

        $today = today()->toDateString();
        $base = EmailFollowUp::ownedBy($owner)->with(['lead:id,name,email', 'contact', 'email:id,subject', 'completedBy:id,name']);
        $list = function (string $state) use ($base, $owner, $people, $stage, $show, $today) {
            if ($show && $show !== $state) {
                return null;
            }
            $query = match ($state) {
                FollowUpStages::READY => (clone $base)->active($owner)->where('due_date', '<=', $today)->orderBy('due_date')->orderBy('id'),
                FollowUpStages::UPCOMING => (clone $base)->active($owner)->where('due_date', '>', $today)->orderBy('due_date')->orderBy('id'),
                FollowUpStages::DONE => (clone $base)->where('status', EmailFollowUp::COMPLETED)->latest('completed_at')->latest('id'),
            };
            if ($show) {
                $in = array_filter($people, fn ($p) => FollowUpStages::matches($p, $stage, $state));
                $query->whereIn('id', $state === FollowUpStages::DONE
                    ? array_values(array_map(fn ($p) => $p['done'][$stage - 1], $in))
                    : array_merge([], ...array_values(array_map(fn ($p) => array_keys($p['open']), $in))));
            }

            return $query->paginate(25, ['*'], $state . '_page')->withQueryString();
        };

        return view('user.email-follow-ups.index', [
            'canCampaign' => app(\App\Services\Outreach\FolderSendService::class)->providers($request->user()) !== [],
            'inCampaign' => \App\Services\Outreach\FollowUpCampaignService::waitingIds($owner->id),
            'campaigns' => \App\Models\LeadFolderSend::where('owner_user_id', $owner->id)->where('kind', \App\Models\LeadFolderSend::KIND_FOLLOW_UP)->latest('id')->limit(10)->get(),
            'stages' => FollowUpStages::counts($people),
            'numbers' => FollowUpStages::numbers($people),
            'stage' => $show ? $stage : null,
            'show' => $show,
            'ready' => $list(FollowUpStages::READY),
            'upcoming' => $list(FollowUpStages::UPCOMING),
            'done' => $list(FollowUpStages::DONE),
            'hidden' => count(EmailFollowUp::hiddenIds($owner->id)),
            'cancelled' => $show ? collect() : (clone $base)->where('status', EmailFollowUp::CANCELLED)->latest('updated_at')->limit(20)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'saved_lead_id' => ['required_without:marketing_contact_id', 'nullable', 'integer'],
            'marketing_contact_id' => ['nullable', 'integer'],
            'outbound_email_id' => ['nullable', 'integer'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:' . now()->addYears(2)->toDateString()],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $due = Carbon::createFromFormat('Y-m-d', $data['due_date']);

        if (empty($data['saved_lead_id'])) {
            // Phase 5: an opted-in contact (Resend) that is not a saved lead
            $contact = \App\Models\MarketingContact::ownedBy($user->getAccountOwner())->findOrFail($data['marketing_contact_id']);
            $email = !empty($data['outbound_email_id'])
                ? OutboundEmail::ownedBy($user->getAccountOwner())->where('marketing_contact_id', $contact->id)->findOrFail($data['outbound_email_id'])
                : null;
            $result = $this->followUps->scheduleForContact($user, $contact, $due, $data['notes'] ?? null, $email);
        } else {
            $lead = SavedLead::whereIn('user_id', $user->getQuotaUserIds())->findOrFail($data['saved_lead_id']);
            $email = null;
            if (!empty($data['outbound_email_id'])) {
                $email = OutboundEmail::ownedBy($user->getAccountOwner())->where('saved_lead_id', $lead->id)->findOrFail($data['outbound_email_id']);
            }
            $result = $this->followUps->schedule($user, $lead, $due, $data['notes'] ?? null, $email);
        }

        return $result['problem']
            ? back()->withErrors(['follow_up' => $result['problem']])->withInput()
            : back()->with('success', 'Follow-up reminder saved for ' . $result['follow_up']->due_date->format('M j, Y') . '. Nothing will be sent automatically.');
    }

    public function complete(Request $request, int $followUp)
    {
        $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $model = EmailFollowUp::ownedBy($request->user()->getAccountOwner())->findOrFail($followUp);

        return $this->followUps->complete($request->user(), $model, $request->input('notes'))
            ? back()->with('success', 'Follow-up marked as done.')
            : back()->with('error', 'This follow-up is already closed.');
    }

    public function cancel(Request $request, int $followUp)
    {
        $model = EmailFollowUp::ownedBy($request->user()->getAccountOwner())->findOrFail($followUp);

        return $this->followUps->cancel($request->user(), $model)
            ? back()->with('success', 'Follow-up cancelled.')
            : back()->with('error', 'This follow-up is already closed.');
    }
}
