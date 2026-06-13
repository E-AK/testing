<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Models\Subscriber;
use Spatie\LaravelData\Data;

final class NotificationSendContext extends Data
{
    public function __construct(
        public string $notificationId,
        public NotificationChannel $channel,
        public NotificationPriority $priority,
        public string $message,
        public Subscriber $subscriber,
    ) {
    }
}
