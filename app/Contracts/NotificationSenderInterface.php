<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Subscriber;

interface NotificationSenderInterface
{
    public function send(Subscriber $subscriber, string $message, string $idempotencyKey): string;

    public function confirmDelivery(string $providerReference): bool;
}
