<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ListSubscriberNotificationsRequest;
use App\Http\Resources\NotificationCollection;
use App\Services\Notification\SubscriberNotificationQueryService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Notifications')]
final readonly class SubscriberNotificationsController extends Controller
{
    public function __construct(
        private SubscriberNotificationQueryService $queryService,
    ) {
    }

    public function __invoke(ListSubscriberNotificationsRequest $request, string $subscriberId): JsonResponse
    {
        $notifications = $this->queryService->listForSubscriber(
            subscriberId: $subscriberId,
            status: $request->statusFilter(),
            perPage: $request->perPage(),
        );

        return NotificationCollection::make($notifications)->response();
    }
}
