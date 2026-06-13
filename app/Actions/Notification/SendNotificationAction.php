<?php

declare(strict_types=1);

namespace App\Actions\Notification;

use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\DTOs\NotificationSendContext;
use App\Enums\NotificationStatus;
use App\Exceptions\InvalidContactException;
use App\Jobs\ConfirmDeliveryJob;
use App\Models\Notification;
use App\Services\Notification\NotificationDispatchService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

final readonly class SendNotificationAction
{
    public function __construct(
        private NotificationRepositoryInterface $notificationRepository,
        private NotificationDispatchService $dispatchService,
    ) {
    }

    public function execute(string $notificationId): void
    {
        $context = DB::transaction(function () use ($notificationId): ?NotificationSendContext {
            $notification = $this->notificationRepository->findForUpdate($notificationId);

            if (!$notification instanceof Notification || $notification->status !== NotificationStatus::Queued) {
                return null;
            }

            $notification->loadMissing('subscriber');

            if ($notification->subscriber === null) {
                $this->notificationRepository->markDropped($notification, 'Subscriber not found.');

                return null;
            }

            return new NotificationSendContext(
                notificationId: $notification->id,
                channel: $notification->channel,
                priority: $notification->priority,
                message: $notification->message,
                subscriber: $notification->subscriber,
            );
        });

        if (!$context instanceof NotificationSendContext) {
            return;
        }

        // Gateway I/O runs outside the row lock to avoid holding DB locks during provider calls.
        // Retries are safe for mock gateways (deterministic provider ref); real providers need outbox/idempotency keys.
        try {
            $providerReference = $this->dispatchService->send(
                $context->channel,
                $context->subscriber,
                $context->message,
                $context->notificationId,
            );
        } catch (InvalidContactException $exception) {
            $notification = $this->notificationRepository->find($notificationId);

            if ($notification instanceof Notification && $notification->status === NotificationStatus::Queued) {
                $this->notificationRepository->markDropped($notification, $exception->getMessage());
            }

            return;
        }

        DB::transaction(function () use ($context, $providerReference): void {
            $notification = $this->notificationRepository->findForUpdate($context->notificationId);

            if (!$notification instanceof Notification || $notification->status !== NotificationStatus::Queued) {
                return;
            }

            $this->notificationRepository->markSent($notification, $providerReference);

            $confirmDelivery = dispatch(new ConfirmDeliveryJob($notification->id))
                ->afterCommit()
                ->onQueue($notification->priority->queueName());

            $delaySeconds = Config::integer('notifications.delivery_confirmation_delay_seconds', 2);

            if ($delaySeconds > 0) {
                $confirmDelivery->delay(now()->addSeconds($delaySeconds));
            }
        });
    }
}
