<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Contracts\Repositories\NotificationBatchRepositoryInterface;
use App\Models\NotificationBatch;

final class EloquentNotificationBatchRepository implements NotificationBatchRepositoryInterface
{
    public function find(string $id): ?NotificationBatch
    {
        return NotificationBatch::query()->find($id);
    }

    public function findByIdempotencyKey(string $key): ?NotificationBatch
    {
        return NotificationBatch::query()
            ->where('idempotency_key', $key)
            ->first();
    }

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): NotificationBatch
    {
        return NotificationBatch::query()->create($attributes);
    }
}
