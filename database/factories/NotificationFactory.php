<?php

declare(strict_types=1);

namespace Database\Factories;

use Override;
use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use App\Models\NotificationBatch;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Notification> */
final class NotificationFactory extends Factory
{
    #[Override]
    protected $model = Notification::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'batch_id' => NotificationBatch::factory(),
            'subscriber_id' => Subscriber::factory(),
            'channel' => NotificationChannel::Sms,
            'priority' => NotificationPriority::Transactional,
            'message' => fake()->sentence(),
            'status' => NotificationStatus::Queued,
        ];
    }
}
