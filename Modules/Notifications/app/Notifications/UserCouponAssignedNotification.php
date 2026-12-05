<?php

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Marketing\Services\Coupon\CouponClaimRequirement;

// Parity port of legacy App\Notifications\UserCouponAssignedNotification (all lines).
// Email is out of scope for coupon notifications in legacy (via() has no `mail`); toMail stays dormant.
class UserCouponAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public $assignment,
    ) {
        $this->onQueue(config('queue.queues.high'));
    }

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['database', 'fcm', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase($notifiable): array
    {
        $coupon = $this->assignment->coupon;

        return [
            'title' => [
                'en' => __('notifications.coupon.assigned.title', [], 'en'),
                'ar' => __('notifications.coupon.assigned.title', [], 'ar'),
            ],
            'message' => [
                'en' => __('notifications.coupon.assigned.body', ['coupon_code' => $coupon?->code], 'en'),
                'ar' => __('notifications.coupon.assigned.body', ['coupon_code' => $coupon?->code], 'ar'),
            ],
            'icon' => 'tag',
            'resource_type' => 'coupon',
            'resource_id' => $coupon?->id,
            'action_url' => "/coupons/{$coupon?->id}",
            'coupon_assignment_id' => $this->assignment->id,
            'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code,
            'requires_claim' => CouponClaimRequirement::forCoupon($coupon),
            'max_uses' => $this->assignment->max_uses ?? null,
            'expires_at' => $this->assignment->expires_at?->toIso8601String(),
        ];
    }

    public function toBroadcast($notifiable): BroadcastMessage
    {
        return (new BroadcastMessage($this->toDatabase($notifiable)))->onQueue(config('queue.queues.high'));
    }

    public function toMail($notifiable): MailMessage
    {
        $locale = app()->getLocale();
        $data = $this->toDatabase($notifiable);
        $code = $data['coupon_code'] ?? '';

        return (new MailMessage)
            ->subject(__('notifications.coupon.assigned.title', [], $locale))
            ->line(__('notifications.coupon.assigned.body', ['coupon_code' => $code], $locale))
            ->action(__('notifications.coupon.assigned.title', [], $locale), url($data['action_url'] ?? '/coupons'));
    }

    public function broadcastType(): string
    {
        return 'coupon.assigned';
    }

    public function broadcastAs(): string
    {
        return $this->broadcastType();
    }

    public function databaseType($notifiable): string
    {
        return $this->broadcastType();
    }
}
