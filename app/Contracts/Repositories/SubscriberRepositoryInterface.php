<?php

declare(strict_types=1);

namespace App\Contracts\Repositories;

use App\Models\Subscriber;
use Illuminate\Support\Collection;

interface SubscriberRepositoryInterface
{
    public function find(string $id): ?Subscriber;

    /** @param list<string> $ids
     * @return Collection<int, Subscriber>
     */
    public function findMany(array $ids): Collection;
}
