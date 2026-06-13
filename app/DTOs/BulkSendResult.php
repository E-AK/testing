<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Models\NotificationBatch;
use Spatie\LaravelData\Data;

final class BulkSendResult extends Data
{
    public function __construct(
        public NotificationBatch $batch,
        public int $queuedCount,
        public int $skippedCount,
        public bool $wasCreated,
    ) {
    }
}
