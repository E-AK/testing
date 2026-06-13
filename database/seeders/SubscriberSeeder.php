<?php

namespace Database\Seeders;

use App\Models\Subscriber;
use Illuminate\Database\Seeder;

class SubscriberSeeder extends Seeder
{
    public function run(): void
    {
        $subscribers = [
            ['email' => 'alice@example.com', 'phone' => '+79001234567'],
            ['email' => 'bob@example.com', 'phone' => '+79007654321'],
            ['email' => 'invalid-phone@example.com', 'phone' => '+000'],
            ['email' => 'invalid@example.com', 'phone' => '+79001112233'],
            ['email' => 'charlie@example.com', 'phone' => '+79002222222'],
            ['email' => 'diana@example.com', 'phone' => '+79003333333'],
            ['email' => 'eve@example.com', 'phone' => '+79004444444'],
            ['email' => 'frank@example.com', 'phone' => '+79005555555'],
        ];

        foreach ($subscribers as $attributes) {
            Subscriber::query()->firstOrCreate(
                ['email' => $attributes['email']],
                $attributes,
            );
        }
    }
}
