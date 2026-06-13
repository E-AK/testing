<?php

declare(strict_types=1);

use App\Actions\Notification\ConfirmDeliveryAction;
use App\Actions\Notification\SendNotificationAction;
use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\TransientGatewayException;
use App\Jobs\ConfirmDeliveryJob;
use App\Jobs\SendNotificationJob;
use App\Models\Notification;
use App\Models\NotificationBatch;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('accepts bulk send and marks notification as delivered', function (): void {
    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79005554433',
    ]);

    $response = $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Your code: 1234',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders());

    $response->assertAccepted()
        ->assertJsonPath('data.queued_count', 1)
        ->assertJsonPath('data.skipped_count', 0);

    $notification = Notification::query()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->status)->toBe(NotificationStatus::Delivered)
        ->and($notification->provider_reference)->toStartWith('sms-');
});

it('accepts bulk email send and marks notification as delivered', function (): void {
    $subscriber = Subscriber::factory()->emailOnly()->create([
        'email' => 'user@example.com',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Email->value,
        'priority' => NotificationPriority::Marketing->value,
        'message' => 'Your invoice is ready',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders())->assertAccepted();

    $notification = Notification::query()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->status)->toBe(NotificationStatus::Delivered)
        ->and($notification->provider_reference)->toStartWith('email-');
});

it('confirms delivery after confirm action runs', function (): void {
    $notification = Notification::factory()->create([
        'status' => NotificationStatus::Sent,
        'provider_reference' => 'sms-test123',
        'sent_at' => now(),
    ]);

    resolve(ConfirmDeliveryAction::class)->execute($notification->id);

    expect($notification->fresh()->status)->toBe(NotificationStatus::Delivered);
});

it('routes transactional jobs to high priority queue', function (): void {
    Queue::fake();

    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79003334455',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Route update',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders())->assertAccepted();

    Queue::assertPushed(SendNotificationJob::class, fn (SendNotificationJob $job): bool => $job->queue === 'notifications-high');
});

it('keeps notifications queued when dispatch is faked', function (): void {
    Queue::fake();

    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79004445566',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Async only',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders())->assertAccepted();

    expect(Notification::query()->first()?->status)->toBe(NotificationStatus::Queued);
});

it('routes marketing jobs to low priority queue', function (): void {
    Queue::fake();

    $subscriber = Subscriber::factory()->emailOnly()->create([
        'email' => 'marketing@example.com',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Email->value,
        'priority' => NotificationPriority::Marketing->value,
        'message' => 'Summer sale',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders())->assertAccepted();

    Queue::assertPushed(SendNotificationJob::class, fn (SendNotificationJob $job): bool => $job->queue === 'notifications-low');
});

it('dispatches confirm delivery job to priority queue', function (): void {
    Queue::fake();

    $notification = Notification::factory()->create([
        'channel' => NotificationChannel::Sms,
        'priority' => NotificationPriority::Transactional,
        'status' => NotificationStatus::Queued,
    ]);

    $notification->subscriber()->associate(
        Subscriber::factory()->smsOnly()->create(['phone' => '+79001234567']),
    );
    $notification->save();

    resolve(SendNotificationAction::class)->execute($notification->id);

    Queue::assertPushed(
        ConfirmDeliveryJob::class,
        fn (ConfirmDeliveryJob $job): bool => $job->queue === 'notifications-high',
    );
});

it('returns existing batch for duplicate idempotency key', function (): void {
    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79006667788',
    ]);

    $payload = [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Idempotent message',
        'recipient_ids' => [$subscriber->id],
    ];

    $first = $this->postJson('/api/notifications/bulk', $payload, [
        'Idempotency-Key' => 'key-123',
    ])->assertAccepted();

    $second = $this->postJson('/api/notifications/bulk', $payload, [
        'Idempotency-Key' => 'key-123',
    ])->assertOk();

    expect($first->json('data.batch_id'))->toBe($second->json('data.batch_id'))
        ->and($first->json('data.skipped_count'))->toBe($second->json('data.skipped_count'))
        ->and(NotificationBatch::query()->count())->toBe(1)
        ->and(Notification::query()->count())->toBe(1);
});

it('returns persisted skipped count on idempotent replay', function (): void {
    $invalid = Subscriber::factory()->invalidPhone()->create();

    $payload = [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Skip replay',
        'recipient_ids' => [$invalid->id],
    ];

    $this->postJson('/api/notifications/bulk', $payload, [
        'Idempotency-Key' => 'skip-replay-key',
    ])->assertAccepted()
        ->assertJsonPath('data.skipped_count', 1);

    $this->postJson('/api/notifications/bulk', $payload, [
        'Idempotency-Key' => 'skip-replay-key',
    ])->assertOk()
        ->assertJsonPath('data.skipped_count', 1);
});

it('returns 409 when idempotency key is reused with different payload', function (): void {
    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79007778899',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'First message',
        'recipient_ids' => [$subscriber->id],
    ], [
        'Idempotency-Key' => 'conflict-key',
    ])->assertAccepted();

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Different message',
        'recipient_ids' => [$subscriber->id],
    ], [
        'Idempotency-Key' => 'conflict-key',
    ])->assertConflict();
});

it('skips invalid contacts during bulk send', function (): void {
    $subscriber = Subscriber::factory()->invalidPhone()->create();

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Will skip',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders())
        ->assertAccepted()
        ->assertJsonPath('data.queued_count', 0)
        ->assertJsonPath('data.skipped_count', 1);

    expect(Notification::query()->count())->toBe(0);
});

it('retries transient gateway failures through job handler', function (): void {
    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79009998877',
    ]);

    $job = new SendNotificationJob(
        notificationId: Notification::factory()->create([
            'subscriber_id' => $subscriber->id,
            'channel' => NotificationChannel::Sms,
            'priority' => NotificationPriority::Transactional,
            'message' => 'Retry please [FAIL_TRANSIENT]',
            'status' => NotificationStatus::Queued,
        ])->id,
        channel: NotificationChannel::Sms,
        notificationPriority: NotificationPriority::Transactional,
    );

    try {
        $job->handle(resolve(SendNotificationAction::class));
    } catch (TransientGatewayException) {
        // expected on first attempt
    }

    $notification = Notification::query()->first();

    expect($notification->status)->toBe(NotificationStatus::Queued);

    $notification->update(['message' => 'Retry without marker']);

    $job->handle(resolve(SendNotificationAction::class));

    expect($notification->fresh()->status)->toBe(NotificationStatus::Delivered);
});

it('leaves notification in sent status until delivery confirmation runs', function (): void {
    Queue::fake([ConfirmDeliveryJob::class]);

    config(['notifications.delivery_confirmation_delay_seconds' => 60]);

    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79005556677',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Sent only',
        'recipient_ids' => [$subscriber->id],
    ], idempotencyHeaders())->assertAccepted();

    expect(Notification::query()->first()?->status)->toBe(NotificationStatus::Sent);
});

it('drops notification when subscriber contact becomes invalid during send', function (): void {
    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79004443322',
    ]);

    $notification = Notification::factory()->create([
        'subscriber_id' => $subscriber->id,
        'channel' => NotificationChannel::Sms,
        'priority' => NotificationPriority::Transactional,
        'status' => NotificationStatus::Queued,
    ]);

    $subscriber->update(['phone' => '+000']);

    resolve(SendNotificationAction::class)->execute($notification->id);

    expect($notification->fresh()->status)->toBe(NotificationStatus::Dropped)
        ->and($notification->fresh()->error_message)->toContain('phone');
});

it('retries pending delivery confirmation', function (): void {
    $notification = Notification::factory()->create([
        'status' => NotificationStatus::Sent,
        'provider_reference' => 'sms-pending123',
        'sent_at' => now(),
    ]);

    try {
        resolve(ConfirmDeliveryAction::class)->execute($notification->id);
    } catch (TransientGatewayException) {
        // expected while confirmation is pending
    }

    expect($notification->fresh()->status)->toBe(NotificationStatus::Sent);

    $notification->update(['provider_reference' => 'sms-confirmed123']);

    resolve(ConfirmDeliveryAction::class)->execute($notification->id);

    expect($notification->fresh()->status)->toBe(NotificationStatus::Delivered);
});

it('drops notification when delivery confirmation exhausts retries', function (): void {
    $notification = Notification::factory()->create([
        'status' => NotificationStatus::Sent,
        'provider_reference' => 'sms-pending123',
        'sent_at' => now(),
    ]);

    $job = new ConfirmDeliveryJob($notification->id);
    $job->failed(new TransientGatewayException('Delivery confirmation pending.'));

    expect($notification->fresh()->status)->toBe(NotificationStatus::Dropped)
        ->and($notification->fresh()->error_message)->toContain('Delivery confirmation pending');
});

it('lists subscriber notifications with optional status filter', function (): void {
    $subscriber = Subscriber::factory()->create();

    Notification::factory()->create([
        'subscriber_id' => $subscriber->id,
        'status' => NotificationStatus::Delivered,
    ]);

    Notification::factory()->create([
        'subscriber_id' => $subscriber->id,
        'status' => NotificationStatus::Queued,
    ]);

    $this->getJson("/api/subscribers/{$subscriber->id}/notifications?status=delivered")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', NotificationStatus::Delivered->value);
});

it('returns 404 when subscriber does not exist', function (): void {
    $this->getJson('/api/subscribers/00000000-0000-0000-0000-000000000099/notifications')
        ->assertNotFound();
});

it('drops notification when send exhausts retries', function (): void {
    $notification = Notification::factory()->create([
        'status' => NotificationStatus::Queued,
        'message' => 'Retry please [FAIL_TRANSIENT]',
    ]);

    $job = new SendNotificationJob(
        $notification->id,
        $notification->channel,
        $notification->priority,
    );
    $job->failed(new TransientGatewayException('SMS gateway temporarily unavailable.'));

    expect($notification->fresh()->status)->toBe(NotificationStatus::Dropped)
        ->and($notification->fresh()->error_message)->toContain('SMS gateway temporarily unavailable');
});

it('applies rate limit middleware only for marketing jobs', function (): void {
    $marketing = new SendNotificationJob(
        'notification-id',
        NotificationChannel::Sms,
        NotificationPriority::Marketing,
    );
    $transactional = new SendNotificationJob(
        'notification-id',
        NotificationChannel::Sms,
        NotificationPriority::Transactional,
    );

    expect($marketing->middleware())->toHaveCount(2)
        ->and($transactional->middleware())->toHaveCount(1);
});

it('rejects bulk send when recipient ids do not exist', function (): void {
    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Hello',
        'recipient_ids' => ['00000000-0000-0000-0000-000000000099'],
    ], idempotencyHeaders())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['recipient_ids']);
});

it('validates bulk request payload', function (): void {
    $this->postJson('/api/notifications/bulk', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['idempotency_key', 'channel', 'priority', 'message', 'recipient_ids']);
});

it('rejects api requests outside local/testing when api token is not configured', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->postJson('/api/notifications/bulk', [], idempotencyHeaders())
        ->assertServiceUnavailable();

    app()->detectEnvironment(fn (): string => 'staging');

    $this->postJson('/api/notifications/bulk', [], idempotencyHeaders())
        ->assertServiceUnavailable();
});

it('rejects requests without bearer token when api token configured', function (): void {
    config(['notifications.api_token' => 'secret-token']);

    $this->postJson('/api/notifications/bulk', [], idempotencyHeaders())
        ->assertUnauthorized();
});

it('accepts requests with valid bearer token when api token configured', function (): void {
    config(['notifications.api_token' => 'secret-token']);

    $subscriber = Subscriber::factory()->smsOnly()->create([
        'phone' => '+79008887766',
    ]);

    $this->postJson('/api/notifications/bulk', [
        'channel' => NotificationChannel::Sms->value,
        'priority' => NotificationPriority::Transactional->value,
        'message' => 'Authorized send',
        'recipient_ids' => [$subscriber->id],
    ], array_merge(idempotencyHeaders(), [
        'Authorization' => 'Bearer secret-token',
    ]))->assertAccepted();
});
