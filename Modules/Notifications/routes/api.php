<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NotificationController;
use Modules\Notifications\Http\Controllers\NotificationPreferencesController;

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

/*
 * B6b notification preferences and devices: legacy routes/api.php lines 411-416 (names kept).
 * `notifications/history` (line 416) reads order and shipment notification tables and is ported with B8.
 */
Route::prefix('v1/user')->middleware(['api', 'auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::get('notification-preferences', [NotificationPreferencesController::class, 'index'])->name('api.user.notification-preferences.index');
    Route::put('notification-preferences', [NotificationPreferencesController::class, 'update'])->name('api.user.notification-preferences.update');
    Route::post('devices/register', [NotificationPreferencesController::class, 'registerDevice'])->name('api.user.devices.register');
    Route::delete('devices/{deviceId}', [NotificationPreferencesController::class, 'unregisterDevice'])->whereNumber('deviceId')->name('api.user.devices.unregister');
});
