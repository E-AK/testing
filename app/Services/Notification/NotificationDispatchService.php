<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\NotificationChannel;
use App\Models\Subscriber;

final readonly class NotificationDispatchService
{
    public function __construct(
        private NotificationChannelResolver $channelResolver,
    ) {
    }

    public function send(
        NotificationChannel $channel,
        Subscriber $subscriber,
        string $message,
        string $idempotencyKey,
    ): string {
        return $this->channelResolver
            ->resolve($channel)
            ->send($subscriber, $message, $idempotencyKey);
    }

    public function confirmDelivery(NotificationChannel $channel, ?string $providerReference): bool
    {
        if ($providerReference === null || $providerReference === '') {
            return false;
        }

        return $this->channelResolver
            ->resolve($channel)
            ->confirmDelivery($providerReference);
    }
}
