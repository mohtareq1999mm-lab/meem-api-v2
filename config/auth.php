<?php

use Modules\Users\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'api'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    // API-only application (ADR 0028, owner decision 2026-12-03): `api` is the only guard and the
    // default. There is no session guard. Legacy also defined `web` and `sanctum`
    // (packages/marvel/config/auth.php lines 38-52); `web` is gone on purpose.
    //
    // `api` is the guard spatie/laravel-permission resolves roles and permissions against
    // (roles.guard_name = 'api', User::$guard_name = 'api'), and the guard Role::users() uses to
    // find the user model, so it must exist with a provider.
    //
    // The `sanctum` guard name is not declared here: laravel/sanctum registers it itself at boot
    // (SanctumServiceProvider::register()), which is what the `auth:sanctum` route middleware needs.
    'guards' => [
        // Laravel merges the framework's default auth config into this file
        // (LoadConfiguration::mergeableOptions() re-merges `auth.guards`), so the framework's `web`
        // session guard comes back even when it is absent here. Declaring it as null is what removes
        // it: `Auth::guard('web')` then throws "Auth guard [web] is not defined" (ADR 0028).
        'web' => null,

        'api' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | OTP Gateway & Master OTP
    |--------------------------------------------------------------------------
    |
    | Parity port of legacy config/auth.php lines 113-133.
    | Active gateway: 'twilio', 'messagebird', or 'local'.
    | Master OTP allows static testing / bypass code without an external SMS gateway.
    |
    */

    'active_otp_gateway' => env('ACTIVE_OTP_GATEWAY', 'twilio'),

    'local_otp_enabled' => env('LOCAL_OTP_ENABLED', env('APP_ENV') !== 'production'),

    'local_otp_code' => env('LOCAL_OTP_CODE', '123456'),

    // ADR 0003: master_otp is a value-only override and must default to
    // null — an unset value must stay distinguishable from an explicitly
    // configured one. Production never consults it (hard-gated in the controller).
    'master_otp' => env('MASTER_OTP'),

];
