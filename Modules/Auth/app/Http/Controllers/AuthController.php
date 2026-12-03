<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Contracts\PostAuthentication;
use Modules\Auth\Http\Requests\UserAuthEmailAndPasswordRequest;
use Modules\Auth\Http\Requests\UserCreateRequest;
use Modules\Users\Models\User;
use Modules\Users\Repositories\UserRepository;

// Parity port of the authentication methods of Marvel\Http\Controllers\UserController:
// token (legacy lines 490-523), logout (637-650), register (685-740).
// Other auth methods land with their tickets (T7 admin login, T8 password reset, T9 OTP, T10 social).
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
}
