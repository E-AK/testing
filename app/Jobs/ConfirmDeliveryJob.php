<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Actions\Notification\ConfirmDeliveryAction;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Enums\NotificationStatus;
use App\Exceptions\TransientGatewayException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\ThrottlesExceptions;

#[Tries(5)]
#[Backoff([2, 10, 30])]
final class ConfirmDeliveryJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $notificationId,
    ) {
    }

    public function uniqueId(): string
    {
        return $this->notificationId;
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [
            new ThrottlesExceptions(3, 5 * 60)
                ->when(fn (Throwable $throwable): bool => $throwable instanceof TransientGatewayException),
        ];
    }

    public function handle(ConfirmDeliveryAction $action): void
    {
        $action->execute($this->notificationId);
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $repository = resolve(NotificationRepositoryInterface::class);
            $notification = $repository->findForUpdate($this->notificationId);

            if ($notification === null || $notification->status !== NotificationStatus::Sent) {
                return;
            }

            $repository->markDropped(
                $notification,
                $exception?->getMessage() ?? 'Delivery confirmation failed after retries.',
            );
        });
    }
}
