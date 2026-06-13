<?php

declare(strict_types=1);

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function rabbitMqAvailable(): bool
{
    $host = env('RABBITMQ_HOST', '127.0.0.1');
    $port = (int) env('RABBITMQ_PORT', 5672);
    $connection = @fsockopen($host, $port, $errorCode, $errorMessage, 1);

    if ($connection === false) {
        return false;
    }

    fclose($connection);

    return true;
}

function requireRabbitMqOrSkip(): void
{
    if (rabbitMqAvailable()) {
        return;
    }

    if (filter_var(env('REQUIRE_RABBITMQ', false), FILTER_VALIDATE_BOOL)) {
        test()->fail('RabbitMQ is required but not available.');
    }

    test()->markTestSkipped('RabbitMQ is not available.');
}

it('processes notification end to end through rabbitmq', function (): void {
    requireRabbitMqOrSkip();

    config([
        'queue.default' => 'rabbitmq',
        'notifications.delivery_confirmation_delay_seconds' => 0,
    ]);

    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79001112233',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Integration test message',
        'recipient_ids' => [$subscriber->id],
    ], [
        'Idempotency-Key' => 'integration-'.uniqid('', true),
    ])->assertAccepted();

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    $notification = Notification::query()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->status)->toBe(NotificationStatus::Sent);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    expect($notification->fresh()->status)->toBe(NotificationStatus::Delivered);
});

it('retries transient send failures through rabbitmq worker', function (): void {
    requireRabbitMqOrSkip();

    config([
        'queue.default' => 'rabbitmq',
        'notifications.delivery_confirmation_delay_seconds' => 0,
    ]);

    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79002223344',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Retry please [FAIL_TRANSIENT]',
        'recipient_ids' => [$subscriber->id],
    ], [
        'Idempotency-Key' => 'integration-retry-'.uniqid('', true),
    ])->assertAccepted();

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    expect(Notification::query()->first()?->status)->toBe(NotificationStatus::Queued);

    Notification::query()->first()?->update(['message' => 'Retry without marker']);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    expect(Notification::query()->first()?->status)->toBe(NotificationStatus::Delivered);
});

it('processes transactional high queue independently from marketing low queue', function (): void {
    requireRabbitMqOrSkip();

    config([
        'queue.default' => 'rabbitmq',
        'notifications.delivery_confirmation_delay_seconds' => 0,
    ]);

    $marketingSubscriber = Subscriber::factory()->emailOnly()->create([
        'email' => 'marketing@example.com',
    ]);
    $transactionalSubscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79003334455',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Email->value,
        'priority' => NotificationPriority::Marketing->value,
        'message' => 'Marketing backlog',
        'recipient_ids' => [$marketingSubscriber->id],
    ], [
        'Idempotency-Key' => 'integration-marketing-'.uniqid('', true),
    ])->assertAccepted();

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Transactional urgent',
        'recipient_ids' => [$transactionalSubscriber->id],
    ], [
        'Idempotency-Key' => 'integration-transactional-'.uniqid('', true),
    ])->assertAccepted();

    $marketingNotification = Notification::query()
        ->where('subscriber_id', $marketingSubscriber->id)
        ->first();
    $transactionalNotification = Notification::query()
        ->where('subscriber_id', $transactionalSubscriber->id)
        ->first();

    expect($marketingNotification?->status)->toBe(NotificationStatus::Queued)
        ->and($transactionalNotification?->status)->toBe(NotificationStatus::Queued);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-high',
        '--once' => true,
    ]);

    expect($transactionalNotification?->fresh()->status)->toBe(NotificationStatus::Delivered)
        ->and($marketingNotification?->fresh()->status)->toBe(NotificationStatus::Queued);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-low',
        '--once' => true,
    ]);

    Artisan::call('queue:work', [
        'connection' => 'rabbitmq',
        '--queue' => 'notifications-low',
        '--once' => true,
    ]);

    expect($marketingNotification?->fresh()->status)->toBe(NotificationStatus::Delivered);
});
