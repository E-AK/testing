<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Models\Subscriber;
use App\Support\NotificationContactRules;

final class EmailGatewayAdapter extends AbstractGatewayAdapter
{
    protected function channelPrefix(): string
    {
        return 'email';
    }

    protected function isValidContact(Subscriber $subscriber): bool
    {
        return NotificationContactRules::isValidEmail($subscriber->email);
    }

    protected function invalidContactMessage(): string
    {
        return NotificationContactRules::invalidEmailMessage();
    }

    protected function transientErrorMessage(): string
    {
        return 'Email gateway temporarily unavailable.';
    }
}
