<?php

namespace App\Notifications\Concerns;

use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Email when the company sends email, and a push to every device where the person turned
 * notifications on. Nothing at all while `warepro.notifications_paused` is set (demo builds).
 */
trait ReachesPeople
{
    /**
     * @return list<string>
     */
    protected function channels(object $notifiable, bool $email): array
    {
        if (config('warepro.notifications_paused')) {
            return [];
        }

        return [
            ...($email ? ['mail'] : []),
            ...(method_exists($notifiable, 'pushSubscriptions') && $notifiable->pushSubscriptions()->exists() ? [WebPushChannel::class] : []),
        ];
    }

    /**
     * A phone or desktop notification that opens `$path` when tapped.
     */
    protected function push(string $title, string $body, string $path, string $tag): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($title)
            ->body($body)
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->tag($tag)
            ->data(['url' => url($path)])
            ->options(['TTL' => 86400]);
    }
}
