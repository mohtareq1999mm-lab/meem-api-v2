<?php

namespace Modules\Auth\Http\Controllers;

use App\Events\AdminLoggedIn;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Otp\OtpInterface;
use App\Otp\StaticBypass;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Contracts\PostAuthentication;
use Modules\Auth\Http\Requests\ChangePasswordRequest;
use Modules\Auth\Http\Requests\UpdateContactRequest;
use Modules\Auth\Http\Requests\UserAuthEmailAndPasswordRequest;
use Modules\Auth\Http\Requests\UserCreateRequest;
use Modules\Users\Models\User;
use Modules\Users\Repositories\UserRepository;

// Parity port of the authentication methods of Marvel\Http\Controllers\UserController:
// token (legacy lines 490-523), adminToken (524-553), logout (637-650), register (685-740),
// forgetPassword (809-833), verifyForgetPasswordToken (834-855), checkResetToken (857-878),
// resetPassword (881-937), changePassword (942-965) and the shared auth-verify lockout helpers (1111-1140).
// Other auth methods land with their tickets (T9 OTP, T10 social).
//
// Deviation (ADR 0029): legacy calls App\Services\Customer\PostAuthenticationService directly. v2 calls the
// PostAuthentication contract instead, because the Cart and Currency modules do not exist yet.
class AuthController extends CoreController
{
    use ApiResponse;

    public $repository;

    private bool $applicationIsValid;

    public function __construct(UserRepository $repository)
    {
        $this->repository = $repository;
        $this->applicationIsValid = $this->repository->checkIfApplicationIsValid();
    }

    public function token(UserAuthEmailAndPasswordRequest $request)
    {
        $request->validated();

        $user = User::where('type', 'user')->where(function ($query) use ($request) {
            $query->where('email', $request->email)
                ->orWhere('phone_number', $request->phone_number);
        })->where('is_active', true)->first();

        if (! $user || ! app(PostAuthentication::class)->isEligibleCustomer($user) || ! Hash::check($request->password, $user->password)) {
            return $this->apiResponse(INVALID_CREDENTIALS, 404, false);
        }

        $email_verified = $user->hasVerifiedEmail();
        $data = [
            'token' => $user->createToken('auth_token', [], now()->addWeekdays(14))->plainTextToken,
            'email_verified' => $email_verified,
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'role' => $user->roles->pluck('name'),
            'expires_at' => $user->tokens()->latest()->first()?->expires_at,
        ];

        // One post-authentication module: currency adoption + the guest cart Login Merge run exactly once,
        // after password authentication succeeded. Merge failure is non-fatal for the login itself.
        $merge = app(PostAuthentication::class)->afterAuthentication($user, $request);
        if ($merge !== null) {
            $data['guest_cart_merge'] = $merge;
        }

        return $this->apiResponse(USER_LOGGED_IN_SUCCESSFULLY, 200, true, $data);
    }

    public function adminToken(UserAuthEmailAndPasswordRequest $request)
    {
        $request->validated();

        $user = User::where('email', $request->email)->where('is_active', true)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return $this->apiResponse(INVALID_CREDENTIALS, 404, false);
        }
        if ($user->type !== 'admin') {
            return $this->apiResponse(USER_NOT_FOUND, 404, false);
        }
        $email_verified = $user->hasVerifiedEmail();
        if (! $email_verified) {
            return $this->apiResponse(USER_NOT_VERIFIED, 404, false);
        }
        $data = [
            'token' => $user->createToken('auth_token', [], now()->addWeek())->plainTextToken,
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'email_verified' => $email_verified,
            'role' => $user->roles->pluck('name'),
            'expires_at' => $user->tokens()->latest()->first()?->expires_at,
        ];
        AdminLoggedIn::dispatch($user, request()->ip(), request()->userAgent());

        return $this->apiResponse(USER_LOGGED_IN_SUCCESSFULLY, 200, true, $data);
    }

    public function logout(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return $this->apiResponse(USER_NOT_FOUND, 404, false);
        }

        $token = $user->currentAccessToken();
        if ($token) {
            $token->delete();
        }

        return $this->apiResponse(USER_LOGGED_OUT_SUCCESSFULLY, 200, true);
    }

    public function register(UserCreateRequest $request)
    {
        try {
            DB::beginTransaction();
            $request->validated();

            $user = $this->repository->create([
                'name' => $request->first_name.' '.$request->last_name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'phone_number' => $request->phone_number,
                'type' => 'user',
                'is_active' => true,
            ]);

            if ($request->hasFile('avatar')) {
                $user->addMedia($request->file('avatar'))->toMediaCollection('user-image');
            }

            DB::commit();

            if ($user->email) {
                try {
                    $user->sendOneTimePassword();
                    $data = ['otp_status' => true];

                    return $this->apiResponse(USER_REGISTERED_SUCCESSFULLY, 200, true, $data);
                } catch (\Exception $mailException) {
                    $data = [
                        'requires_resend' => true,
                        'email' => $user->email,
                        'phone_number' => $user->phone_number,
                        'otp_status' => false,
                    ];

                    return $this->apiResponse(ACCOUNT_CREATED_BUT_OTP_FAILED, 201, true, $data);
                }
            }

            // No email: registration succeeds with no email-side effect.
            // Registration does not authenticate the user (no token is issued), so the guest cart merge is
            // intentionally NOT invoked here. It runs on the first successful login.
            return $this->apiResponse(USER_REGISTERED_SUCCESSFULLY, 200, true, ['otp_status' => true]);
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function forgetPassword(Request $request)
    {
        $user = $this->repository->where('email', $request->email)->get();
        if (count($user) < 1) {
            return $this->apiResponse(CHECK_INBOX_FOR_PASSWORD_RESET_EMAIL, 200);
        }

        $plainTextToken = random_int(100000, 999999);
        DB::table('password_resets')->updateOrInsert(
            ['email' => $request->email],
            [
                'token' => Hash::make((string) $plainTextToken),
                'created_at' => Carbon::now(),
            ]
        );

        if ($this->repository->sendResetEmail($request->email, (string) $plainTextToken)) {
            return $this->apiResponse(CHECK_INBOX_FOR_PASSWORD_RESET_EMAIL, 200);
        } else {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500);
        }
    }

    public function verifyForgetPasswordToken(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string',
        ]);

        $lockoutKey = $this->authVerifyLockoutKey('pwd_verify', (string) $request->email);
        if ($this->isAuthVerifyLockedOut($lockoutKey)) {
            return $this->authVerifyLockoutResponse();
        }

        if ($this->checkResetToken($request)) {
            $this->clearAuthVerifyFailures($lockoutKey);

            return $this->apiResponse(TOKEN_IS_VALID, 200, true);
        }

        $this->recordAuthVerifyFailure($lockoutKey);

        return $this->apiResponse(INVALID_TOKEN, 400, false);
    }

    private function checkResetToken(Request $request): bool
    {
        $tokenData = DB::table('password_resets')
            ->where('email', $request->email)
            ->first();

        if (! $tokenData) {
            return false;
        }

        if (! Hash::check($request->otp, $tokenData->token)) {
            return false;
        }

        if (
            Carbon::parse($tokenData->created_at)
                ->addMinutes(config('auth.passwords.users.expire', 60))
                ->isPast()
        ) {
            return false;
        }

        return true;
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:8|max:50|confirmed',
            'password_confirmation' => ['required', 'string', 'min:8', 'max:50'],
            'email' => 'email|required',
            'otp' => 'required|string',
        ]);

        try {
            $lockoutKey = $this->authVerifyLockoutKey('pwd_reset', (string) $request->email);
            if ($this->isAuthVerifyLockedOut($lockoutKey)) {
                return $this->authVerifyLockoutResponse();
            }

            return DB::transaction(function () use ($request, $lockoutKey) {
                if (! $this->checkResetToken($request)) {
                    $this->recordAuthVerifyFailure($lockoutKey);

                    return $this->apiResponse(INVALID_TOKEN, 400, false);
                }

                $user = $this->repository->where('email', $request->email)->first();
                $user->password = Hash::make($request->password);
                $user->save();

                $user->tokens()->delete();

                DB::table('password_resets')->where('email', $user->email)->delete();

                $this->clearAuthVerifyFailures($lockoutKey);

                return $this->apiResponse(PASSWORD_RESET_SUCCESSFUL, 200, true);
            });
        } catch (\Exception $th) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        try {
            $user = $request->user();
            if (Hash::check($request->oldPassword, $user->password)) {
                $user->password = Hash::make($request->newPassword);
                $user->save();
                $user->tokens()->delete();

                return $this->apiResponse(PASSWORD_RESET_SUCCESSFUL, 200, true);
            } else {
                return $this->apiResponse(OLD_PASSWORD_INCORRECT, 400, false);
            }
        } catch (\Exception $th) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        }
    }

    public function sendUserOtp(Request $request)
    {
        $request->validate([
            'email' => 'required_without:phone_number|email',
            'phone_number' => 'required_without:email|string|max:15|min:11',
        ]);

        if ($request->email) {
            $user = User::where('email', $request->email)->where('is_active', true)->first();
        } else {
            $user = User::where('phone_number', $request->phone_number)->where('is_active', true)->first();
        }
        if (! $user) {
            // Anti-enumeration (SEC-001): identical success response for
            // unknown/inactive accounts; no OTP is created or dispatched.
            return $this->apiResponse(OTP_SENT_SUCCESSFULLY, 200, true, []);
        }
        $data = [];
        if ($request->email) {
            try {
                $oneTimePassword = $user->createOneTimePassword();
                $notificationClass = config('one-time-passwords.notification');
                $user->notify(new $notificationClass($oneTimePassword));
            } catch (\Exception $e) {
                $data = [
                    'otp_status' => false,
                    'requires_resend' => true,
                ];

                return $this->apiResponse(ACCOUNT_CREATED_BUT_OTP_FAILED, 201, true);
            }
        } else {
            $otpResponse = $this->sendOtpCode($request);
            if (is_array($otpResponse)) {
                $data['otp_id'] = $otpResponse['otp_id'] ?? null;
            }
        }

        return $this->apiResponse(OTP_SENT_SUCCESSFULLY, 200, true, $data);
    }

    public function verifyLoginOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'code' => 'required|min:4|max:6',
        ]);
        $lockoutKey = $this->authVerifyLockoutKey('otp_email', (string) $request->email);
        if ($this->isAuthVerifyLockedOut($lockoutKey)) {
            return $this->authVerifyLockoutResponse();
        }
        $user = User::where('email', $request->email)
            ->where('type', 'user')
            ->where('is_active', true)
            ->first();

        if (! $user || ! app(PostAuthentication::class)->isEligibleCustomer($user)) {
            $this->recordAuthVerifyFailure($lockoutKey);

            return $this->apiResponse(USER_NOT_FOUND, 404, false);
        }

        if ($this->isMasterOtpAccepted($request->code) || $user->verifyOneTimePassword($request->code)) {
            $user->update(['email_verified_at' => now()]);

            $data = [
                'token' => $user->createToken('auth_token', [], now()->addWeek())->plainTextToken,
            ];

            // One post-authentication module: currency adoption + the guest cart Login Merge run exactly once.
            $merge = app(PostAuthentication::class)->afterAuthentication($user, $request);
            if ($merge !== null) {
                $data['guest_cart_merge'] = $merge;
            }

            $this->clearAuthVerifyFailures($lockoutKey);

            return $this->apiResponse(USER_LOGGED_IN_SUCCESSFULLY, 200, true, $data);
        }

        $this->recordAuthVerifyFailure($lockoutKey);

        return $this->apiResponse(INVALID_OTP, 400, false);
    }

    public function otpLogin(Request $request)
    {
        try {
            if ($request->has('email')) {
                return $this->verifyLoginOtp($request);
            }
            $phone = (string) $request->input('phone_number', '');
            $lockoutKey = $this->authVerifyLockoutKey('otp_phone', $phone);
            if ($phone !== '' && $this->isAuthVerifyLockedOut($lockoutKey)) {
                return $this->authVerifyLockoutResponse();
            }
            if ($request->has('phone_number') && $this->verifyOtp($request)) {
                $user = User::where('phone_number', $request->phone_number)
                    ->where('type', 'user')
                    ->where('is_active', true)
                    ->first();
                if (! $user || ! app(PostAuthentication::class)->isEligibleCustomer($user)) {
                    $this->recordAuthVerifyFailure($lockoutKey);

                    return $this->apiResponse(REQUIRED_INFO_MISSING, 404, false);
                } else {
                    $user = User::where('id', $user->id)->first();
                }

                $token = $user->createToken('auth_token', [], now()->addWeek())->plainTextToken;
                $this->clearAuthVerifyFailures($lockoutKey);

                $data = ['token' => $token];
                $merge = app(PostAuthentication::class)->afterAuthentication($user, $request);
                if ($merge !== null) {
                    $data['guest_cart_merge'] = $merge;
                }

                return $this->apiResponse(USER_LOGGED_IN_SUCCESSFULLY, 200, true, $data);
            } else {
                if ($phone !== '') {
                    $this->recordAuthVerifyFailure($lockoutKey);
                }

                return $this->apiResponse(OTP_VERIFICATION_FAILED, 400, false);
            }
        } catch (\Throwable $e) {
            return $this->apiResponse(INVALID_GATEWAY, 422, false);
        }
    }

    protected function verifyOtp(Request $request)
    {
        $code = (string) $request->input('code', '');
        if ($this->isMasterOtpAccepted($code)) {
            return true;
        }

        $id = $request->otp_id;
        $phoneNumber = $request->phone_number;
        try {
            $otpGateway = $this->getOtpGateway();
            $verifyOtpCode = $otpGateway->checkVerification($id, $code, $phoneNumber);
            if ($verifyOtpCode->isValid()) {
                return true;
            }

            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function sendOtpCode(Request $request)
    {
        $phoneNumber = $request->phone_number;
        try {
            if (empty($phoneNumber)) {
                return ['message' => __('message.'.EMPTY_MOBILE_NUMBER), 'success' => false];
            }

            $otpGateway = $this->getOtpGateway();
            $sendOtpCode = $otpGateway->startVerification($phoneNumber);
            if (! $sendOtpCode->isValid()) {
                return ['message' => __('message.'.OTP_SEND_FAIL), 'success' => false];
            }
            $user = User::where('phone_number', $phoneNumber)->first();

            return [
                'message' => __('message.'.OTP_SEND_SUCCESSFUL),
                'success' => true,
                'provider' => config('auth.active_otp_gateway'),
                'otp_id' => $sendOtpCode->getId(),
                'phone_number' => $phoneNumber,
                'is_contact_exist' => $user ? true : false,
            ];
        } catch (MarvelException $e) {
            throw new MarvelException(INVALID_GATEWAY);
        } catch (\Throwable $e) {
            report($e);

            return ['message' => __('message.'.OTP_SEND_FAIL), 'success' => false];
        }
    }

    protected function getOtpGateway()
    {
        // Parity: legacy SmsTrait::getOtpGateway() (lines 122-128) - one resolution for every OTP consumer.
        return app(OtpInterface::class);
    }

    /**
     * Timing-safe check whether the given code matches the configured master OTP
     * or the local development test code.
     *
     * ADR 0003: the static-bypass decision lives in ONE universal check
     * beside the OTP gateway stack ({@see StaticBypass}); this thin wrapper
     * only supplies the actor identifier for the audit line.
     */
    protected function isMasterOtpAccepted($code): bool
    {
        $actor = '';
        if (app()->bound('request')) {
            $request = app()->make('request');
            $actor = (string) ($request->input('email') ?? $request->input('phone_number') ?? '');
        }

        return app(StaticBypass::class)->accepts($code, $actor);
    }

    public function updateContact(UpdateContactRequest $request)
    {
        $phoneNumber = $request->phone_number;
        // SEC-002 self-only: the authenticated caller is authoritative. Any
        // client-supplied `user_id` is ignored (still accepted as nullable by
        // UpdateContactRequest for backward compatibility).
        $user_id = auth()->id();

        try {
            if ($this->verifyOtp($request)) {
                $user = User::findOrFail($user_id);
                $user->profile()->updateOrCreate(
                    ['customer_id' => $user_id],
                    [
                        'contact' => $phoneNumber,
                    ]
                );

                return [
                    'message' => CONTACT_UPDATE_SUCCESSFUL,
                    'success' => true,
                ];
            }

            return $this->apiResponse(CONTACT_UPDATE_FAILED, 400, false);
        } catch (ModelNotFoundException $e) {
            // Authenticated id vanished mid-request: 404, not a gateway error.
            throw new MarvelException(NOT_FOUND);
        } catch (\Exception $e) {
            return $this->apiResponse(INVALID_GATEWAY, 422, false);
        }
    }

    /**
     * Per-identity failed-attempt counter for the token/OTP verification flows
     * (legacy lines 1105-1140). This complements (never replaces) the
     * IP-based `throttle:otp` / `throttle:sensitive` route middleware.
     */
    private const AUTH_VERIFY_MAX_ATTEMPTS = 5;

    private const AUTH_VERIFY_LOCKOUT_MINUTES = 15;

    private function authVerifyLockoutKey(string $kind, string $value): string
    {
        return 'auth_verify_fail_'.$kind.'_'.sha1(strtolower(trim($value)));
    }

    private function isAuthVerifyLockedOut(string $key): bool
    {
        return (int) Cache::get($key, 0) >= self::AUTH_VERIFY_MAX_ATTEMPTS;
    }

    private function recordAuthVerifyFailure(string $key): void
    {
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->addMinutes(self::AUTH_VERIFY_LOCKOUT_MINUTES));
    }

    private function clearAuthVerifyFailures(string $key): void
    {
        Cache::forget($key);
    }

    private function authVerifyLockoutResponse()
    {
        // Follows the ApiResponse envelope (status included) so strict
        // clients keep working; message key matches the route rate-limiters.
        return response()->json([
            'status' => 429,
            'success' => false,
            'message' => __('message.too_many_requests'),
            'data' => null,
        ], 429);
    }
}
