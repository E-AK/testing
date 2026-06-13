<?php

declare(strict_types=1);

use App\Adapters\EmailGatewayAdapter;
use App\Adapters\SmsGatewayAdapter;
use App\Enums\NotificationChannel;
use App\Exceptions\InvalidContactException;
use App\Exceptions\TransientGatewayException;
use App\Models\Subscriber;
use App\Services\Notification\NotificationChannelResolver;
use App\Services\Notification\SubscriberContactValidator;
use App\Support\NotificationContactRules;

it('resolves sms adapter for sms channel', function (): void {
    $resolver = resolve(NotificationChannelResolver::class);

    expect($resolver->resolve(NotificationChannel::Sms))->toBeInstanceOf(SmsGatewayAdapter::class);
});

it('resolves email adapter for email channel', function (): void {
    $resolver = resolve(NotificationChannelResolver::class);

    expect($resolver->resolve(NotificationChannel::Email))->toBeInstanceOf(EmailGatewayAdapter::class);
});

it('throws invalid contact for bad phone', function (): void {
    $subscriber = new Subscriber([
        'phone' => NotificationContactRules::INVALID_PHONE,
        'email' => 'test@example.com',
    ]);
    $adapter = resolve(SmsGatewayAdapter::class);

    $adapter->send($subscriber, 'hello', 'notification-id');
})->throws(InvalidContactException::class);

it('throws transient exception when marker present', function (): void {
    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79001231212',
    ]);
    $adapter = resolve(SmsGatewayAdapter::class);

    $adapter->send($subscriber, 'hello [FAIL_TRANSIENT]', 'notification-id');
})->throws(TransientGatewayException::class);

it('returns deterministic provider reference for idempotency key', function (): void {
    $subscriber = new Subscriber([
        'phone' => '+79001231212',
        'email' => null,
    ]);
    $adapter = resolve(SmsGatewayAdapter::class);

    $first = $adapter->send($subscriber, 'hello', 'same-notification-id');
    $second = $adapter->send($subscriber, 'hello', 'same-notification-id');

    expect($first)->toBe($second)->toStartWith('sms-');
});

it('confirms sms delivery for valid provider reference', function (): void {
    $adapter = resolve(SmsGatewayAdapter::class);

    expect($adapter->confirmDelivery('sms-abc123'))->toBeTrue()
        ->and($adapter->confirmDelivery('sms-pending123'))->toBeFalse()
        ->and($adapter->confirmDelivery('email-abc123'))->toBeFalse();
});

it('confirms email delivery for valid provider reference', function (): void {
    $adapter = resolve(EmailGatewayAdapter::class);

    expect($adapter->confirmDelivery('email-abc123'))->toBeTrue()
        ->and($adapter->confirmDelivery('email-pending123'))->toBeFalse()
        ->and($adapter->confirmDelivery('sms-abc123'))->toBeFalse();
});

it('skips invalid phone during contact validation', function (): void {
    $subscriber = new Subscriber([
        'phone' => NotificationContactRules::INVALID_PHONE,
        'email' => 'test@example.com',
    ]);
    $validator = resolve(SubscriberContactValidator::class);

    expect($validator->canReceive($subscriber, NotificationChannel::Sms))->toBeFalse();
});

it('skips invalid email during contact validation', function (): void {
    $subscriber = new Subscriber([
        'phone' => '+79001234567',
        'email' => NotificationContactRules::INVALID_EMAIL,
    ]);
    $validator = resolve(SubscriberContactValidator::class);

    expect($validator->canReceive($subscriber, NotificationChannel::Email))->toBeFalse();
});
