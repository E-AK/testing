<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Override;
use App\DTOs\BulkSendResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BulkSendResult */
final class BatchSendResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'batch_id' => $this->batch->id,
            'queued_count' => $this->queuedCount,
            'skipped_count' => $this->skippedCount,
        ];
    }
}
