<?php

namespace App\Http\Controllers\EmailTracking;

use App\Http\Controllers\Controller;
use App\Models\LeadFolderSend;
use App\Models\ResendIntegration;
use App\Models\ResendSender;
use App\Services\Outreach\FolderSendService;
use App\Services\Outreach\FollowUpCampaignService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Follow-ups → "Follow-up campaign": choose the reminders, check every email, confirm once.
 * Progress, stop and retry use the folder-send pages.
 */
class FollowUpCampaignController extends Controller
{
    public function __construct(private readonly FollowUpCampaignService $campaigns, private readonly FolderSendService $sends)
    {
    }

    public function create(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(array_keys(FollowUpCampaignService::SCOPES))],
            'provider' => ['nullable', Rule::in(array_keys(LeadFolderSend::PROVIDERS))],
            'sender_id' => ['nullable', 'integer'],
            'message' => ['nullable', Rule::in(array_keys(FollowUpCampaignService::MESSAGES))],
        ]);
        $providers = $this->sends->providers($user);
        abort_if($providers === [], 403, 'Your plan does not include email sending.');
        $provider = isset($providers[$data['provider'] ?? '']) ? $data['provider'] : array_key_first($providers);
        $senders = ResendSender::where('owner_user_id', $user->getAccountOwner()->id)->with('domain')->get()->filter(fn ($s) => $s->canSend())->values();
        $senderId = $provider === 'resend' ? (int) ($data['sender_id'] ?? $senders->first()?->id) : null;
        $scope = $data['scope'] ?? 'due';
        $message = $data['message'] ?? FollowUpCampaignService::MESSAGE_TEMPLATE;

        return view('user.email-follow-ups.campaign', [
            'rows' => $this->campaigns->plan($user, $scope, $provider, $message, $senderId),
            'scope' => $scope,
            'message' => $message,
            'provider' => $provider,
            'providers' => $providers,
            'senders' => $senders,
            'senderId' => $senderId,
            'problems' => $this->sends->providerProblems($user, $provider, $senderId),
            'leadOutreach' => $provider === 'resend' && (bool) ResendIntegration::forSender($senders->firstWhere('id', $senderId), $user->getAccountOwner())?->allowsLeadOutreach(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'follow_ups' => ['required', 'array', 'min:1', 'max:' . FolderSendService::MAX_LEADS],
            'follow_ups.*' => ['integer', 'distinct'],
            'scope' => ['nullable', Rule::in(array_keys(FollowUpCampaignService::SCOPES))],
            'provider' => ['required', Rule::in(array_keys($this->sends->providers($user)))],
            'sender_id' => ['nullable', 'integer'],
            'interval' => ['required', 'integer', Rule::in(FolderSendService::INTERVALS)],
            'message' => ['required', Rule::in(array_keys(FollowUpCampaignService::MESSAGES))],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'required_if:message,' . FolderSendService::MESSAGE_CUSTOM, 'string', 'max:10000'],
            'confirm' => ['accepted'],
            'start_mode' => ['nullable', Rule::in(['now', 'schedule'])],
            'start_at' => ['nullable', 'required_if:start_mode,schedule', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['nullable', 'timezone:all'],
        ], [
            'follow_ups.required' => 'Select at least one follow-up.',
            'body.required_if' => 'Write the message you want to send to everyone.',
            'confirm.accepted' => 'Confirm that you reviewed these emails and want them sent.',
            'provider.in' => 'This sending method is not available for your account.',
            'start_at.required_if' => 'Pick the date and time to start sending.',
            'start_at.date_format' => 'Pick a valid start date and time.',
        ]);
        $senderId = isset($data['sender_id']) ? (int) $data['sender_id'] : null;
        $back = fn (string $key, string $text) => redirect()->route('user.email-follow-ups.campaign', array_filter([
            'scope' => $data['scope'] ?? null, 'message' => $data['message'], 'provider' => $data['provider'], 'sender_id' => $senderId,
        ]))->withErrors([$key => $text])->withInput();

        if ($problems = $this->sends->providerProblems($user, $data['provider'], $senderId)) {
            return $back('provider', implode(' ', $problems));
        }
        [$startAt, $problem] = FolderSendService::startTime($data);
        if ($problem) {
            return $back('start_at', $problem);
        }

        $custom = $data['message'] === FolderSendService::MESSAGE_CUSTOM ? ['subject' => trim((string) ($data['subject'] ?? '')), 'body' => trim($data['body'])] : null;
        $send = $this->campaigns->start($user, array_map('intval', $data['follow_ups']), $data['provider'], $senderId, (int) $data['interval'], $custom, $startAt);
        if (!$send) {
            return $back('follow_ups', 'Some of these follow-ups changed since you reviewed them (closed, replied or already in a campaign). Please review the list again.');
        }

        $when = $startAt ? ' starting ' . $startAt->copy()->setTimezone($data['timezone'] ?? config('app.timezone'))->format('M j, Y g:i A') : '';

        return redirect()->route('user.folder-sends.show', $send->id)
            ->with('success', "{$send->total} follow-up(s) approved and scheduled{$when}: one every {$data['interval']} minute(s) through " . LeadFolderSend::PROVIDERS[$data['provider']] . '.');
    }
}
