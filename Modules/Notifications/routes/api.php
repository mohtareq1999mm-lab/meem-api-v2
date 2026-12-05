<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NotificationController;

/*
 * B6a notifications: legacy packages/marvel/src/Rest/Routes.php lines 456-476 (verbatim URLs and gates).
 * The admin group sits under the `admin` prefix and the per-user group has no prefix; both are on the v1 base.
 */
Route::prefix('v1')->group(function () {
    Route::prefix('admin')->group(function () {
        Route::middleware(['auth:sanctum', 'permission:view-notifications', 'lang'])->group(function () {
            Route::get('notifications', [NotificationController::class, 'index']);
            Route::get('notifications/unread', [NotificationController::class, 'unread']);
        });
        Route::middleware(['auth:sanctum', 'permission:manage-notifications', 'lang'])->group(function () {
            Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead']);
            Route::patch('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
            Route::delete('notifications/{id}', [NotificationController::class, 'destroy']);
            Route::delete('notifications', [NotificationController::class, 'destroyAll']);
        });
    });

    Route::middleware(['auth:sanctum', 'lang'])->group(function () {
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread', [NotificationController::class, 'unread']);
        Route::get('notifications/{id}', [NotificationController::class, 'show']);
        Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::delete('notifications/{id}', [NotificationController::class, 'destroy']);
    });
});
