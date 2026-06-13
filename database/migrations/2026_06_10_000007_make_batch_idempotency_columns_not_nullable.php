<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE notification_batches ALTER COLUMN idempotency_key SET NOT NULL');
        DB::statement('ALTER TABLE notification_batches ALTER COLUMN request_hash SET NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE notification_batches ALTER COLUMN idempotency_key DROP NOT NULL');
        DB::statement('ALTER TABLE notification_batches ALTER COLUMN request_hash DROP NOT NULL');
    }
};
