<?php

declare(strict_types=1);

namespace App\Jobs;

use Throwable;
use App\Actions\Notification\SendNotificationAction;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Exceptions\InvalidContactException;
use App\Exceptions\TransientGatewayException;
use App\Services\Notification\NotificationChannelResolver;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\RateLimitedWithRedis;
use Illuminate\Queue\Middleware\ThrottlesExceptions;
use Illuminate\Support\Facades\DB;

#[Tries(5)]
#[Backoff([1, 5, 15])]
final class SendNotificationJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $notificationId,
        /** Carried in payload so rate-limit middleware avoids an extra DB read. */
        public readonly NotificationChannel $channel,
        public readonly NotificationPriority $notificationPriority,
    ) {
    }

    public function uniqueId(): string
    {
        return $this->notificationId;
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        $middleware = [
            new ThrottlesExceptions(3, 5 * 60)
                ->when(fn (Throwable $throwable): bool => $throwable instanceof TransientGatewayException)
                ->deleteWhen(InvalidContactException::class),
        ];

        if ($this->notificationPriority === NotificationPriority::Marketing) {
            $limiter = resolve(NotificationChannelResolver::class)->rateLimiterName($this->channel);

            $rateLimitMiddleware = app()->environment('testing')
                ? new RateLimited($limiter)
                : new RateLimitedWithRedis($limiter);

            array_unshift($middleware, $rateLimitMiddleware);
        }

        return $middleware;
    }

    public function handle(SendNotificationAction $action): void
    {
        $action->execute($this->notificationId);
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $repository = resolve(NotificationRepositoryInterface::class);
            $notification = $repository->findForUpdate($this->notificationId);

            if ($notification === null || $notification->status !== NotificationStatus::Queued) {
                return;
            }

            $repository->markDropped(
                $notification,
                $exception?->getMessage() ?? 'Notification send failed after retries.',
            );
        });
    }
}
