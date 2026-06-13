<?php

declare(strict_types=1);

namespace Database\Factories;

use Override;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subscriber> */
final class SubscriberFactory extends Factory
{
    #[Override]
    protected $model = Subscriber::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+7'.fake()->unique()->numerify('9#########'),
        ];
    }

    public function invalidPhone(): static
    {
        return $this->state(fn (): array => [
            'phone' => '+000',
        ]);
    }

    public function invalidEmail(): static
    {
        return $this->state(fn (): array => [
            'email' => 'invalid@example.com',
        ]);
    }

    public function smsOnly(): static
    {
        return $this->state(fn (): array => [
            'email' => null,
        ]);
    }

    public function emailOnly(): static
    {
        return $this->state(fn (): array => [
            'phone' => null,
        ]);
    }
}
