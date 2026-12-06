<?php

namespace Modules\Users\Models;

// DISABLED: Email verification not needed
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserType;
use App\Events\UserRolesUpdated;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
// DISABLED: Notifiable trait causes SMTP connection attempts
// use Illuminate\Notifications\Notifiable;
use Modules\Order\Models\Cart;
use Modules\Order\Models\Order;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasMedia, MustVerifyEmail
{
    use HasApiTokens;
    use HasFactory;
    use HasOneTimePasswords;

    // DISABLED: use Notifiable;
    use HasRoles {
        assignRole as protected assignRoleViaTrait;
        syncRoles as protected syncRolesViaTrait;
        removeRole as protected removeRoleViaTrait;
    }
    use InteractsWithMedia;
    use Notifiable;
    use SoftDeletes;

    protected $guard_name = 'api';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'type',
        // Allow setting verification timestamp explicitly on creation/update
        'email_verified_at',
        'phone_number',
        'remember_token',
        // Phase 13: home warehouse for staff scoping (nullable).
        'warehouse_id',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    protected $appends = ['email_verified'];

    protected static function newFactory()
    {
        return UserFactory::new();
    }

    protected static function boot()
    {
        parent::boot();
        // Order by updated_at desc. Table-qualified: users queries join the
        // pivot/warehouse tables that also carry updated_at (e.g. the
        // warehouse_users BelongsToMany), and an unqualified column is
        // ambiguous there (SQLSTATE 1052).
        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy($builder->getModel()->getTable().'.updated_at', 'desc');
        });
    }

    public function assignRole(...$roles)
    {
        $oldRoles = $this->roles->pluck('name')->toArray();
        $result = $this->assignRoleViaTrait(...$roles);
        $this->unsetRelation('roles');
        $newRoles = $this->roles->pluck('name')->toArray();
        if ($oldRoles !== $newRoles) {
            event(new UserRolesUpdated($this, $oldRoles, $newRoles));
        }

        return $result;
    }

    public function syncRoles(...$roles)
    {
        $oldRoles = $this->roles->pluck('name')->toArray();
        $result = $this->syncRolesViaTrait(...$roles);
        $this->unsetRelation('roles');
        $newRoles = $this->roles->pluck('name')->toArray();
        if ($oldRoles !== $newRoles) {
            event(new UserRolesUpdated($this, $oldRoles, $newRoles));
        }

        return $result;
    }

    public function removeRole($role)
    {
        $oldRoles = $this->roles->pluck('name')->toArray();
        $result = $this->removeRoleViaTrait($role);
        $this->unsetRelation('roles');
        $newRoles = $this->roles->pluck('name')->toArray();
        if ($oldRoles !== $newRoles) {
            event(new UserRolesUpdated($this, $oldRoles, $newRoles));
        }

        return $result;
    }

    public function getEmailVerifiedAttribute(): bool
    {
        return $this->hasVerifiedEmail();
    }

    public function sendEmailVerificationNotification()
    {
        $this->notify(new VerifyEmailNotification);
    }

    /**
     * Parity port of the legacy User::profile() relation (legacy User model lines 184-187).
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'customer_id');
    }

    /**
     * Parity port of the legacy User::providers() relation (legacy User model lines 232-235).
     */
    public function providers(): HasMany
    {
        return $this->hasMany(Provider::class, 'user_id', 'id');
    }

    public function address(): HasMany
    {
        return $this->hasMany(Address::class, 'customer_id');
    }

    /**
     * Parity port of the legacy User::cart() relation (legacy User model lines 160-163).
     * The cart kernel lives in the Order module (B8a).
     *
     * @return HasOne<Cart, $this>
     */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    /**
     * Legacy User::orders() (packages/marvel/src/Database/Models/User.php lines 176-179). The dashboard
     * customer analytics count and filter customers by their completed orders through this relation.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    /**
     * @return HasOne
     */
    /**
     * Backward-compatible method for verifying one-time passwords.
     * Delegates to the Spatie one-time-passwords consumer and returns
     * a boolean indicating whether the password was valid.
     */
    public function verifyOneTimePassword(string $password): bool
    {
        $result = $this->consumeOneTimePassword($password);

        return method_exists($result, 'isOk') ? $result->isOk() : false;
    }

    public function receivesBroadcastNotificationsOn($notification = null): string
    {
        if ($this->type === UserType::ADMIN->value) {
            return 'admin.notifications';
        }

        return 'users.'.$this->id;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('user-image')->useDisk('users');
    }
}
