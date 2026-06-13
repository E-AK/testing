<?php

declare(strict_types=1);

namespace App\Actions\Notification;

use App\Models\Notification;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Enums\NotificationStatus;
use App\Exceptions\TransientGatewayException;
use App\Services\Notification\NotificationDispatchService;
use Illuminate\Support\Facades\DB;

final readonly class ConfirmDeliveryAction
{
    public function __construct(
        private NotificationRepositoryInterface $notificationRepository,
        private NotificationDispatchService $dispatchService,
    ) {
    }

    public function execute(string $notificationId): void
    {
        DB::transaction(function () use ($notificationId): void {
            $notification = $this->notificationRepository->findForUpdate($notificationId);

            if (!$notification instanceof Notification || $notification->status !== NotificationStatus::Sent) {
                return;
            }

            $providerReference = $notification->provider_reference;

            if ($providerReference === null || $providerReference === '') {
                $this->notificationRepository->markDropped($notification, 'Missing provider reference.');

                return;
            }

            if (! $this->dispatchService->confirmDelivery($notification->channel, $providerReference)) {
                throw new TransientGatewayException('Delivery confirmation pending.');
            }

            $this->notificationRepository->markDelivered($notification);
        });
    }
}
