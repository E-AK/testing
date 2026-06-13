<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\NotificationBatch;
use App\Actions\Notification\CreateBulkNotificationsAction;
use App\Contracts\Repositories\NotificationBatchRepositoryInterface;
use App\DTOs\BulkSendResult;
use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Exceptions\IdempotencyPayloadMismatchException;
use Illuminate\Database\QueryException;

final readonly class BulkNotificationService
{
    public function __construct(
        private NotificationBatchRepositoryInterface $batchRepository,
        private CreateBulkNotificationsAction $createBulkNotificationsAction,
    ) {
    }

    /**
     * @param list<string> $recipientIds
     */
    public function sendBulk(
        NotificationChannel $channel,
        NotificationPriority $priority,
        string $message,
        array $recipientIds,
        string $idempotencyKey,
    ): BulkSendResult {
        $requestHash = BulkRequestHasher::hash($channel, $priority, $message, $recipientIds);
        $existingResult = $this->resolveExistingBatch(
            $this->batchRepository->findByIdempotencyKey($idempotencyKey),
            $requestHash,
        );

        if ($existingResult instanceof BulkSendResult) {
            return $existingResult;
        }

        try {
            return $this->createBulkNotificationsAction->execute(
                channel: $channel,
                priority: $priority,
                message: $message,
                recipientIds: $recipientIds,
                idempotencyKey: $idempotencyKey,
                requestHash: $requestHash,
            );
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                $existingResult = $this->resolveExistingBatch(
                    $this->batchRepository->findByIdempotencyKey($idempotencyKey),
                    $requestHash,
                );

                if ($existingResult instanceof BulkSendResult) {
                    return $existingResult;
                }
            }

            throw $exception;
        }
    }

    private function resolveExistingBatch(?NotificationBatch $batch, string $requestHash): ?BulkSendResult
    {
        if (! $batch instanceof NotificationBatch) {
            return null;
        }

        if ($batch->request_hash !== $requestHash) {
            throw new IdempotencyPayloadMismatchException();
        }

        return $this->createBulkNotificationsAction->resultFromExistingBatch($batch);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;

        return in_array($sqlState, ['23000', '23505', '1062', '19'], true);
    }
}
