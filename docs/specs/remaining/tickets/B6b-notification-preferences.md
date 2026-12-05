# B6b Notification preferences and devices (issue #132, part 2)

Legacy: `routes/api.php` 411-415, `NotificationPreferencesController` lines 1-105, models `UserNotificationPreference` and `UserDeviceToken`, migrations `2026_09_12_000001` and `2026_09_12_000003`.

Routes under `/api/v1/user` (api + auth:sanctum + throttle:authenticated): `GET/PUT notification-preferences`, `POST devices/register`, `DELETE devices/{deviceId}`. Route names kept.

## Deviations
1. `notifications/history` (line 416) is deferred to B8: it reads `order_notifications` and `shipment_notifications`.
2. Models lose `HasFactory` (no factory is used by any route or test).
3. Migrations drop column comments and the legacy `hasTable` skip guard (the table is created fresh in v2); redundant `user_id` index dropped (the unique index covers it).
4. `isInQuietHours` takes `?DateTimeInterface` (implicit nullable is deprecated in PHP 8.4).
5. Push delivery (`PushNotificationService`, FCM) is not wired by these routes; it comes with the order notification flow in B8.
