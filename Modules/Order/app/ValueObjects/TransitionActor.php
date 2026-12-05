<?php

declare(strict_types=1);

namespace Modules\Order\ValueObjects;

use App\Enums\Permission;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * The explicit caller intent for every OrderTransitionService intent — parity port of legacy
 * app/ValueObjects/TransitionActor.php (all lines).
 *
 * ADR 0004 made the executor the single transition writer; this VO is the actor-identity half of that
 * contract: instead of reading ambient `auth()` inside the executor, callers pass who moved the order (or
 * nobody — system, gateway, guest). Authority and audit fields derive from the value, so the executor can
 * reason without consulting session state.
 *
 * History rows keep the legacy values for existing flows: an authenticated user is recorded as `admin`
 * (carries payments.mark_paid or update-order-status) or `user`; every other kind records `system` with a
 * null actor id.
 */
final class TransitionActor
{
    public const KIND_GUEST = 'guest';

    public const KIND_USER = 'user';

    public const KIND_ADMIN = 'admin';

    public const KIND_SYSTEM = 'system';

    public const KIND_GATEWAY = 'gateway';

    private function __construct(
        public readonly string $kind,
        public readonly ?Authenticatable $user = null,
    ) {}

    /** Nobody is responsible for the transition: workers, reapers, callbacks. */
    public static function system(): self
    {
        return new self(self::KIND_SYSTEM);
    }

    /** An anonymous caller on a guest flow: no session identity. */
    public static function guest(): self
    {
        return new self(self::KIND_GUEST);
    }

    /** A payment-provider callback: authority was established by verification. */
    public static function gateway(): self
    {
        return new self(self::KIND_GATEWAY);
    }

    /**
     * An actor whose authority was established at an admin-only boundary (route permission + object
     * scope), not by the legacy order-status permission heuristic used by user(). Use when the caller
     * already proved override authority, so history rows do not record an admin as a user.
     */
    public static function admin(?Authenticatable $user = null): self
    {
        if ($user === null) {
            return self::system();
        }

        return new self(self::KIND_ADMIN, $user);
    }

    /**
     * The authenticated/anonymous user actor. Anonymous resolves to the system actor, preserving the
     * legacy "no user session" history row; authenticated users resolve to `admin` when they hold
     * payments.mark_paid or update-order-status, else `user`.
     */
    public static function user(?Authenticatable $user = null): self
    {
        if ($user === null) {
            return self::system();
        }

        return new self(self::userKind($user), $user);
    }

    /**
     * `admin` when the user holds payments.mark_paid or update-order-status (the legacy history rule),
     * `user` otherwise — the same classification the legacy executor derived from the authenticated user.
     */
    private static function userKind(Authenticatable $user): string
    {
        if (self::userHasAnyPermission($user, [Permission::PAYMENTS_MARK_PAID, Permission::UPDATE_ORDER_STATUS])) {
            return self::KIND_ADMIN;
        }

        return self::KIND_USER;
    }

    /**
     * F-1 authority: an authenticated payer needs payments.mark_paid, exactly as the legacy executor
     * required it. Gateway and system carry authority by construction (provider verification / background
     * path); user and admin need payments.mark_paid; a guest has none.
     */
    public function hasPaymentAuthority(): bool
    {
        return match ($this->kind) {
            self::KIND_GATEWAY, self::KIND_SYSTEM => true,
            self::KIND_USER, self::KIND_ADMIN => self::userHasAnyPermission($this->user, [Permission::PAYMENTS_MARK_PAID]),
            self::KIND_GUEST => false,
            // Defensive: $kind is a plain string, so an unknown kind must deny authority rather than
            // throw UnhandledMatchError inside a payment guard (see ticket doc, deviation 2).
            default => false,
        };
    }

    /**
     * The force-deliver escape hatch needs the legacy update-order-status permission, exactly as the
     * legacy executor required it.
     */
    public function canForceDeliver(): bool
    {
        return self::userHasAnyPermission($this->user, [Permission::UPDATE_ORDER_STATUS]);
    }

    public function historyActorId(): ?int
    {
        $id = $this->user?->getAuthIdentifier();

        return $id === null ? null : (int) $id;
    }

    public function historyActorType(): string
    {
        if ($this->user === null) {
            return 'system';
        }

        return match ($this->kind) {
            self::KIND_ADMIN => 'admin',
            default => 'user',
        };
    }

    /**
     * Best-effort permission check on the user model. The legacy executor probed
     * method_exists + hasAnyPermission/hasPermissionTo/can and treated failures as "no permission"; the
     * actor preserves that contract.
     *
     * @param  array<int, string>  $permissions
     */
    private static function userHasAnyPermission(?Authenticatable $user, array $permissions): bool
    {
        if ($user === null) {
            return false;
        }

        try {
            if (method_exists($user, 'hasAnyPermission')) {
                return (bool) $user->hasAnyPermission($permissions);
            }

            if (method_exists($user, 'hasPermissionTo')) {
                return array_reduce(
                    $permissions,
                    fn (bool $acc, string $permission): bool => $acc || (bool) $user->hasPermissionTo($permission),
                    false,
                );
            }

            if (method_exists($user, 'can')) {
                return array_reduce(
                    $permissions,
                    fn (bool $acc, string $permission): bool => $acc || (bool) $user->can($permission),
                    false,
                );
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }
}
