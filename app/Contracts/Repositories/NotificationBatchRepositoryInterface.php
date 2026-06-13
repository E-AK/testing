<?php

declare(strict_types=1);

namespace App\Contracts\Repositories;

use App\Models\NotificationBatch;

interface NotificationBatchRepositoryInterface
{
    public function find(string $id): ?NotificationBatch;

    public function findByIdempotencyKey(string $key): ?NotificationBatch;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): NotificationBatch;
}
