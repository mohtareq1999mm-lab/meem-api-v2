# B6c Review and coupon-assigned notifications (closes issue #132)

Legacy: `UserReviewApprovedNotification`, `UserReviewRejectedNotification`, `UserCouponAssignedNotification`, their `SendUser*Notification` listeners, `CouponClaimRequirement`, `EventServiceProvider` lines 213-214 and 245-249, `resources/lang/{en,ar}/notifications.php` (coupon.assigned, review.*).

Wires the B4 `ReviewApproved`/`ReviewRejected` events and the B2b `CouponAssigned` event to queued listeners that notify customers (type `user`) over `database`, `fcm`, `broadcast`.

## Deviations
1. The `fcm` channel stays the v2 no-op driver (owner decision T7). Real push needs Firebase credentials (a secret), so it stays out until the owner provides them; `PushNotificationService`, `FcmService`, `SendFcmNotificationJob` are not ported.
2. Listeners are registered explicitly in the module `EventServiceProvider` (module code is outside Laravel auto-discovery).
3. `CouponClaimRequirement` lives in `Modules\Marketing\Services\Coupon`.
4. Not ported here (no live route and no v2 trigger yet): flash-sale, promotion, price-drop, back-in-stock, discount-changed, coupon available/used/eligible and all order/payment notifications. They return with the services that raise their events (B8, B2c, B9). The wishlist-driven price-drop and back-in-stock notifications are in that group.
