<?php

declare(strict_types=1);

namespace App\Actions\Notification;

use App\Contracts\Repositories\NotificationBatchRepositoryInterface;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Contracts\Repositories\SubscriberRepositoryInterface;
use App\DTOs\BulkSendResult;
use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Jobs\SendNotificationJob;
use App\Models\NotificationBatch;
use App\Services\Notification\SubscriberContactValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CreateBulkNotificationsAction
{
    public function __construct(
        private NotificationBatchRepositoryInterface $batchRepository,
        private NotificationRepositoryInterface $notificationRepository,
        private SubscriberRepositoryInterface $subscriberRepository,
        private SubscriberContactValidator $contactValidator,
    ) {
    }

    /**
     * @param list<string> $recipientIds
     */
    public function execute(
        NotificationChannel $channel,
        NotificationPriority $priority,
        string $message,
        array $recipientIds,
        string $idempotencyKey,
        string $requestHash,
    ): BulkSendResult {
        $subscribers = $this->subscriberRepository->findMany($recipientIds);

        if ($subscribers->count() !== count(array_unique($recipientIds))) {
            throw ValidationException::withMessages([
                'recipient_ids' => ['One or more recipient IDs do not exist.'],
            ]);
        }

        return DB::transaction(function () use ($channel, $priority, $message, $idempotencyKey, $requestHash, $subscribers): BulkSendResult {
            $batch = $this->batchRepository->create([
                'channel' => $channel,
                'priority' => $priority,
                'message' => $message,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
            ]);

            $queuedCount = 0;
            $skippedCount = 0;

            foreach ($subscribers as $subscriber) {
                if (! $this->contactValidator->canReceive($subscriber, $channel)) {
                    ++$skippedCount;

                    continue;
                }

                $notification = $this->notificationRepository->create([
                    'batch_id' => $batch->id,
                    'subscriber_id' => $subscriber->id,
                    'channel' => $channel,
                    'priority' => $priority,
                    'message' => $message,
                    'status' => NotificationStatus::Queued,
                ]);

                dispatch(new SendNotificationJob(
                    notificationId: $notification->id,
                    channel: $channel,
                    notificationPriority: $priority,
                ))
                    ->afterCommit()
                    ->onQueue($priority->queueName());

                ++$queuedCount;
            }

            $batch->update(['skipped_count' => $skippedCount]);

            return new BulkSendResult(
                batch: $batch->refresh(),
                queuedCount: $queuedCount,
                skippedCount: $skippedCount,
                wasCreated: true,
            );
        });
    }

    public function resultFromExistingBatch(NotificationBatch $batch): BulkSendResult
    {
        return new BulkSendResult(
            batch: $batch,
            queuedCount: $this->notificationRepository->countByBatch($batch->id),
            skippedCount: $batch->skipped_count,
            wasCreated: false,
        );
    }
}
