<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\BulkSendNotificationRequest;
use App\Http\Resources\BatchSendResource;
use App\Services\Notification\BulkNotificationService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

#[Group('Notifications')]
final readonly class BulkSendNotificationController extends Controller
{
    public function __construct(
        private BulkNotificationService $bulkNotificationService,
    ) {
    }

    #[HeaderParameter('Idempotency-Key', description: 'Required idempotency key for duplicate request protection.', required: true, type: 'string')]
    #[Response(202, 'Batch accepted for processing.', type: BatchSendResource::class)]
    #[Response(200, 'Idempotent replay of an existing batch.', type: BatchSendResource::class)]
    #[Response(409, 'Idempotency-Key reused with a different request payload.')]
    public function __invoke(BulkSendNotificationRequest $request): JsonResponse
    {
        $result = $this->bulkNotificationService->sendBulk(
            channel: $request->channel(),
            priority: $request->priority(),
            message: $request->string('message')->toString(),
            recipientIds: $request->recipientIds(),
            idempotencyKey: $request->idempotencyKey(),
        );

        return BatchSendResource::make($result)
            ->response()
            ->setStatusCode($result->wasCreated ? 202 : 200);
    }
}
