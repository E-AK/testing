<?php

declare(strict_types=1);

use App\Http\Controllers\BulkSendNotificationController;
use App\Http\Controllers\SubscriberNotificationsController;
use Illuminate\Support\Facades\Route;

Route::post('/notifications/bulk', BulkSendNotificationController::class);
Route::get('/subscribers/{subscriberId}/notifications', SubscriberNotificationsController::class);
