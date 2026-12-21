<?php

namespace App\Notifications\Concerns;

use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * How WarePro reaches people: every alert is kept on their Notifications page and pushed to every
 * device where they turned notifications on; only the few alerts that pass `$email` are emailed too.
 * Nothing at all while `warepro.notifications_paused` is set (demo builds).
 */
trait ReachesPeople
{
    /**
     * The alert itself, as shown in a push and on the Notifications page.
     *
     * @return array{title: string, body: string, path: string, tag: string}
     */
    abstract protected function message(): array;

    /**
     * @return list<string>
     */
    protected function channels(object $notifiable, bool $email = false): array
    {
        if (config('warepro.notifications_paused')) {
            return [];
        }

        return [
            'database',
            ...($email ? ['mail'] : []),
            ...(method_exists($notifiable, 'pushSubscriptions') && $notifiable->pushSubscriptions()->exists() ? [WebPushChannel::class] : []),
        ];
    }

    /**
     * A phone or desktop notification that opens the alert's page when tapped.
     */
    public function toWebPush(object $notifiable, mixed $notification): WebPushMessage
    {
        $message = $this->message();

        return (new WebPushMessage)
            ->title($message['title'])
            ->body($message['body'])
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->tag($message['tag'])
            ->data(['url' => url($message['path'])])
            ->options(['TTL' => 86400]);
    }

    /**
     * What the Notifications page keeps.
     *
     * @return array{title: string, body: string, path: string}
     */
    public function toArray(object $notifiable): array
    {
        $message = $this->message();

        return ['title' => $message['title'], 'body' => $message['body'], 'path' => $message['path']];
    }
}
