<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Adapters\EmailGatewayAdapter;
use App\Adapters\SmsGatewayAdapter;
use App\Contracts\NotificationSenderInterface;
use App\Enums\NotificationChannel;

final class NotificationChannelResolver
{
    public function resolve(NotificationChannel $channel): NotificationSenderInterface
    {
        return match ($channel) {
            NotificationChannel::Sms => resolve(SmsGatewayAdapter::class),
            NotificationChannel::Email => resolve(EmailGatewayAdapter::class),
        };
    }

    public function rateLimiterName(NotificationChannel $channel): string
    {
        return match ($channel) {
            NotificationChannel::Sms => 'sms-gateway',
            NotificationChannel::Email => 'email-gateway',
        };
    }
}
