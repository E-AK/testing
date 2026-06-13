<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;

final class BulkRequestHasher
{
    /**
     * @param list<string> $recipientIds
     */
    public static function hash(
        NotificationChannel $channel,
        NotificationPriority $priority,
        string $message,
        array $recipientIds,
    ): string {
        $ids = $recipientIds;
        sort($ids);

        return hash('sha256', json_encode([
            'channel' => $channel->value,
            'priority' => $priority->value,
            'message' => $message,
            'recipient_ids' => $ids,
        ], JSON_THROW_ON_ERROR));
    }
}
