<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A persistent in-app notification stored with Laravel's database channel.
 *
 * $data must contain "kind", "title" and "message"; other keys (link,
 * violation details, report details, ...) are passed through to the client.
 */
class InAppNotice extends Notification
{
    public function __construct(private array $data)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
