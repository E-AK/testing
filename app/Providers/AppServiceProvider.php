<?php

declare(strict_types=1);

namespace App\Providers;

use Override;
use App\Contracts\Repositories\NotificationBatchRepositoryInterface;
use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Contracts\Repositories\SubscriberRepositoryInterface;
use App\Repositories\EloquentNotificationBatchRepository;
use App\Repositories\EloquentNotificationRepository;
use App\Repositories\EloquentSubscriberRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Octane\Events\WorkerStarting;

final class AppServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->bind(NotificationRepositoryInterface::class, EloquentNotificationRepository::class);
        $this->app->bind(NotificationBatchRepositoryInterface::class, EloquentNotificationBatchRepository::class);
        $this->app->bind(SubscriberRepositoryInterface::class, EloquentSubscriberRepository::class);
    }

    public function boot(): void
    {
        Gate::define('viewApiDocs', fn (): bool => (bool) config('scramble.docs_enabled', false));

        RateLimiter::for('sms-gateway', function (): Limit {
            $limit = config('notifications.sms_rate_limit', 60);

            return Limit::perMinute(is_numeric($limit) ? (int) $limit : 60);
        });

        RateLimiter::for('email-gateway', function (): Limit {
            $limit = config('notifications.email_rate_limit', 120);

            return Limit::perMinute(is_numeric($limit) ? (int) $limit : 120);
        });

        if (class_exists(WorkerStarting::class)) {
            Event::listen(WorkerStarting::class, function (): void {
                $connection = config('queue.default', 'sync');

                if (is_string($connection)) {
                    Queue::connection($connection);
                }
            });
        }
    }
}
