<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\Subscriber;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Contracts\Repositories\SubscriberRepositoryInterface;
use App\Models\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class SubscriberNotificationQueryService
{
    public function __construct(
        private SubscriberRepositoryInterface $subscriberRepository,
        private NotificationRepositoryInterface $notificationRepository,
    ) {
    }

    /** @return LengthAwarePaginator<int, Notification> */
    public function listForSubscriber(string $subscriberId, ?string $status, int $perPage): LengthAwarePaginator
    {
        throw_if(!$this->subscriberRepository->find($subscriberId) instanceof Subscriber, NotFoundHttpException::class, 'Subscriber not found.');

        return $this->notificationRepository->paginateBySubscriber(
            subscriberId: $subscriberId,
            status: $status,
            perPage: $perPage,
        );
    }
}
