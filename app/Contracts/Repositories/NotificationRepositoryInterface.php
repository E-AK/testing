<?php

declare(strict_types=1);

namespace App\Contracts\Repositories;

use App\Models\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface NotificationRepositoryInterface
{
    public function find(string $id): ?Notification;

    public function findForUpdate(string $id): ?Notification;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Notification;

    public function markSent(Notification $notification, string $providerReference): Notification;

    public function markDelivered(Notification $notification): Notification;

    public function markDropped(Notification $notification, string $errorMessage): Notification;

    /** @return LengthAwarePaginator<int, Notification> */
    public function paginateBySubscriber(string $subscriberId, ?string $status, int $perPage): LengthAwarePaginator;

    public function countByBatch(string $batchId): int;
}
