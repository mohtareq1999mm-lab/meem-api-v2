<?php

namespace Modules\Notifications\Http\Controllers;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Notifications\Models\UserDeviceToken;
use Modules\Notifications\Models\UserNotificationPreference;

// Parity port of App\Http\Controllers\Api\User\NotificationPreferencesController
// (legacy file, lines 1-105). notificationHistory is B8 (it reads order and shipment notification tables).
class NotificationPreferencesController extends CoreController
{
    use ApiResponse;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $preferences = UserNotificationPreference::forUser($request->user()->id);

        return $this->apiResponse(__('message.MESSAGE.NOTIF_PREFS_RETRIEVED'), 200, true, $preferences);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email_enabled' => 'sometimes|boolean',
            'sms_enabled' => 'sometimes|boolean',
            'push_enabled' => 'sometimes|boolean',
            'websocket_enabled' => 'sometimes|boolean',
            'event_preferences' => 'sometimes|array',
            'quiet_hours_start' => 'sometimes|nullable|date_format:H:i',
            'quiet_hours_end' => 'sometimes|nullable|date_format:H:i',
            'respect_quiet_hours' => 'sometimes|boolean',
            'notification_language' => 'sometimes|in:en,ar',
        ]);

        $preferences = UserNotificationPreference::forUser($request->user()->id);
        $preferences->update($validated);

        return $this->apiResponse(__('message.MESSAGE.NOTIF_PREFS_UPDATED'), 200, true, $preferences->fresh());
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string|max:500',
            'platform' => 'required|in:ios,android,web',
            'device_name' => 'nullable|string|max:255',
            'device_id' => 'nullable|string|max:255',
            'app_version' => 'nullable|string|max:50',
            'os_version' => 'nullable|string|max:50',
        ]);

        $device = UserDeviceToken::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'token' => $validated['token'],
                'platform' => $validated['platform'],
            ],
            [
                'device_name' => $validated['device_name'] ?? null,
                'device_id' => $validated['device_id'] ?? null,
                'app_version' => $validated['app_version'] ?? null,
                'os_version' => $validated['os_version'] ?? null,
                'is_active' => true,
                'last_used_at' => now(),
            ]
        );

        return $this->apiResponse(__('message.MESSAGE.DEVICE_REGISTERED'), 200, true, $device);
    }

    public function unregisterDevice(Request $request, int $deviceId): JsonResponse
    {
        $device = UserDeviceToken::where('user_id', $request->user()->id)
            ->where('id', $deviceId)
            ->first();

        if (! $device) {
            return $this->apiResponse(__('message.ERROR.DEVICE_NOT_FOUND'), 404, false);
        }

        $device->deactivate();

        return $this->apiResponse(__('message.MESSAGE.DEVICE_UNREGISTERED'), 200, true);
    }
}
