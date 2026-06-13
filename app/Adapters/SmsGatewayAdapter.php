<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Models\Subscriber;
use App\Support\NotificationContactRules;

final class SmsGatewayAdapter extends AbstractGatewayAdapter
{
    protected function channelPrefix(): string
    {
        return 'sms';
    }

    protected function isValidContact(Subscriber $subscriber): bool
    {
        return NotificationContactRules::isValidPhone($subscriber->phone);
    }

    protected function invalidContactMessage(): string
    {
        return NotificationContactRules::invalidPhoneMessage();
    }

    protected function transientErrorMessage(): string
    {
        return 'SMS gateway temporarily unavailable.';
    }
}
