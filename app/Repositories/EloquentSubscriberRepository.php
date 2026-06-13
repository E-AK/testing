<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Contracts\Repositories\SubscriberRepositoryInterface;
use App\Models\Subscriber;
use Illuminate\Support\Collection;

final class EloquentSubscriberRepository implements SubscriberRepositoryInterface
{
    public function find(string $id): ?Subscriber
    {
        return Subscriber::query()->find($id);
    }

    public function findMany(array $ids): Collection
    {
        return Subscriber::query()
            ->whereIn('id', $ids)
            ->get();
    }
}
