<?php

declare(strict_types=1);

namespace App\Adapters;

use App\Contracts\NotificationSenderInterface;
use App\Exceptions\InvalidContactException;
use App\Exceptions\TransientGatewayException;
use App\Models\Subscriber;

abstract class AbstractGatewayAdapter implements NotificationSenderInterface
{
    private const string TRANSIENT_MARKER = '[FAIL_TRANSIENT]';

    abstract protected function channelPrefix(): string;

    abstract protected function isValidContact(Subscriber $subscriber): bool;

    abstract protected function invalidContactMessage(): string;

    abstract protected function transientErrorMessage(): string;

    public function send(Subscriber $subscriber, string $message, string $idempotencyKey): string
    {
        throw_if(
            ! $this->isValidContact($subscriber),
            InvalidContactException::class,
            $this->invalidContactMessage(),
        );

        throw_if(
            str_contains($message, self::TRANSIENT_MARKER),
            TransientGatewayException::class,
            $this->transientErrorMessage(),
        );

        return $this->channelPrefix().'-'.substr(hash('sha256', $idempotencyKey), 0, 12);
    }

    public function confirmDelivery(string $providerReference): bool
    {
        if (! str_starts_with($providerReference, $this->channelPrefix().'-')) {
            return false;
        }

        return ! str_contains($providerReference, 'pending');
    }
}
