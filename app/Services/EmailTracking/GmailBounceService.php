<?php

namespace App\Services\EmailTracking;

use App\Models\EmailSuppression;
use App\Models\EmailTrackingEvent;
use App\Models\OutboundEmail;
use Illuminate\Support\Carbon;

/**
 * Gmail gives no delivery report. When a Gmail email cannot be delivered, Gmail puts a
 * bounce notice from mailer-daemon into the same thread; email:detect-replies finds it
 * (read-only, headers only) and records it here, the same way as a Resend bounce:
 * bounced_at + delivery_status, a "Bounced" event, the do-not-email list and no follow-ups.
 */
class GmailBounceService
{
    public function __construct(private readonly FollowUpService $followUps)
    {
    }

    /** @return bool true when the bounce was new */
    public function recordGmailBounce(OutboundEmail $email, Carbon $at): bool
    {
        if ($email->bounced_at || $email->provider !== OutboundEmail::PROVIDER_GMAIL) {
            return false;
        }

        $email->forceFill(['bounced_at' => $at, 'delivery_status' => 'bounced'])->save();

        EventRecorder::forEmail($email, EmailTrackingEvent::BOUNCED, EmailTrackingEvent::SOURCE_GMAIL_INBOX,
            'gmail_bounce:' . $email->id, null, ['via' => 'mailer-daemon'], $at);

        EmailSuppression::suppress($email->owner_user_id, $email->to_email, EmailSuppression::REASON_BOUNCED, $email->id);
        $this->followUps->cancelAllForEmailRecipient(null, $email, EmailSuppression::REASON_BOUNCED);
        LeadSync::applyOptOut($email->lead);

        return true;
    }
}
