<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\NotificationChannel;
use App\Models\Subscriber;
use App\Support\NotificationContactRules;

final class SubscriberContactValidator
{
    public function canReceive(Subscriber $subscriber, NotificationChannel $channel): bool
    {
        return match ($channel) {
            NotificationChannel::Sms => NotificationContactRules::isValidPhone($subscriber->phone),
            NotificationChannel::Email => NotificationContactRules::isValidEmail($subscriber->email),
        };
    }
}
