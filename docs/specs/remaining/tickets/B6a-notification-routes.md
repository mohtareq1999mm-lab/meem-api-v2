# B6a Database notification routes (issue #132, part 1)

Legacy: `packages/marvel/src/Rest/Routes.php` 456-476, `NotificationController` (all 151 lines).

New module `Notifications` (Modules/Notifications) with the controller and routes.
- Admin (`/api/v1/admin/notifications`): index and unread need `view-notifications`; read, read-all, destroy, destroyAll need `manage-notifications`.
- Per user (`/api/v1/notifications`): index, unread, show, read, read-all (POST), destroy. Auth only.

## Deviations
1. Controller extends CoreController (v2 base class that supports `$this->middleware`).
2. `fresh()` null fallback for PHPStan.
3. Admin and user groups point at the same controller and act on the caller's own notifications, as in legacy.

## Not in this ticket
- `v1/user/notification-preferences`, `devices/*` (UserNotificationPreference, UserDeviceToken, push) are B6b.
- `v1/user/notifications/history` reads order and shipment notification tables, so it follows B8.
- Review, coupon and wishlist notification classes and listeners are B6c.
