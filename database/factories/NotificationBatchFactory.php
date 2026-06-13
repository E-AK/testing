<?php

namespace Database\Factories;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Models\NotificationBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<NotificationBatch> */
class NotificationBatchFactory extends Factory
{
    protected $model = NotificationBatch::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'channel' => NotificationChannel::Sms,
            'priority' => NotificationPriority::Transactional,
            'message' => fake()->sentence(),
            'idempotency_key' => fake()->uuid(),
            'request_hash' => hash('sha256', fake()->uuid()),
            'skipped_count' => 0,
        ];
    }
}
