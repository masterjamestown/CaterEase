<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A persistent in-app notification stored with Laravel's database channel.
 *
 * $data must contain "kind", "title" and "message"; other keys (link,
 * violation details, report details, ...) are passed through to the client.
 *
 * Each notice is stamped with an "audience" (customer or team) taken from the
 * recipient's role when it is sent, so a user whose role later changes only
 * sees the notices meant for their current role. Nothing is deleted: switching
 * the role back shows the earlier notices again.
 */
class InAppNotice extends Notification
{
    public const AUDIENCE_CUSTOMER = 'customer';
    public const AUDIENCE_TEAM = 'team';

    /** Kinds sent before the audience stamp existed, grouped by who received them. */
    public const CUSTOMER_KINDS = ['booking_status', 'booking_payment', 'booking_refund', 'report_update'];
    public const TEAM_KINDS = ['refund_needed', 'booking_cancelled', 'report_submitted', 'report_assigned', 'appeal_submitted'];

    public function __construct(private array $data)
    {
    }

    public static function audienceFor(?string $role): string
    {
        return $role === 'customer' ? self::AUDIENCE_CUSTOMER : self::AUDIENCE_TEAM;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->data + ['audience' => self::audienceFor($notifiable->role ?? null)];
    }
}
