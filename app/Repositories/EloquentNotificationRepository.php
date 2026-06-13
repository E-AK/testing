<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EloquentNotificationRepository implements NotificationRepositoryInterface
{
    public function find(string $id): ?Notification
    {
        return Notification::query()->find($id);
    }

    public function findForUpdate(string $id): ?Notification
    {
        return Notification::query()->lockForUpdate()->find($id);
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Notification
    {
        return Notification::query()->create($attributes);
    }

    public function markSent(Notification $notification, string $providerReference): Notification
    {
        $notification->update([
            'status' => NotificationStatus::Sent,
            'provider_reference' => $providerReference,
            'sent_at' => now(),
        ]);

        return $notification->refresh();
    }

    public function markDelivered(Notification $notification): Notification
    {
        $notification->update([
            'status' => NotificationStatus::Delivered,
            'delivered_at' => now(),
        ]);

        return $notification->refresh();
    }

    public function markDropped(Notification $notification, string $errorMessage): Notification
    {
        $notification->update([
            'status' => NotificationStatus::Dropped,
            'error_message' => $errorMessage,
            'dropped_at' => now(),
        ]);

        return $notification->refresh();
    }

    public function paginateBySubscriber(string $subscriberId, ?string $status, int $perPage): LengthAwarePaginator
    {
        return Notification::query()
            ->where('subscriber_id', $subscriberId)
            ->when($status !== null, fn ($query) => $query->where('status', $status))->latest()
            ->paginate($perPage);
    }

    public function countByBatch(string $batchId): int
    {
        return Notification::query()
            ->where('batch_id', $batchId)
            ->count();
    }
}
