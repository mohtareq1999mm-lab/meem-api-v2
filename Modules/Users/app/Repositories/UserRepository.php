<?php

namespace Modules\Users\Repositories;

use App\Exceptions\MarvelException;
use App\Jobs\SendPasswordResetEmailJob;
use App\Repositories\Repository;
use App\Traits\MediaManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Users\Models\Address;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Role;

// Parity port of Marvel\Database\Repositories\UserRepository (legacy lines 20-54 header, 76-100 updateUser, 102-110 sendResetEmail, 127-136 checkIfApplicationIsValid).
// addUserWithRole: legacy 138-160 (the prettus ValidatorException catch is dropped, the thin repository never throws it).
// ADR 0024: prettus base replaced by the thin Repository; boot()/RequestCriteria/$fieldSearchable dropped (the controller applies search itself).
class UserRepository extends Repository
{
    use MediaManager;

    protected $dataArray = [
        'name',
        'email',
    ];

    public function model(): string
    {
        return User::class;
    }

    public function updateUser($request, $user)
    {
        try {
            if (isset($request['address']) && count($request['address'])) {
                foreach ($request['address'] as $address) {
                    if (isset($address['id'])) {
                        Address::findOrFail($address['id'])->update($address);
                    } else {
                        $address['customer_id'] = $user->id;
                        Address::create($address);
                    }
                }
            }

            if ($request->hasFile('image')) {
                $this->updateSingleImage($request, 'image', $user, 'user-image', 'users');
            }
            $user->update($request->only($this->dataArray));
            $user->load(['address']);

            return $user;
        } catch (ValidationException $e) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        }
    }

    public function checkIfApplicationIsValid(): bool
    {
        // DISABLED: License check - always return true
        // Original code:
        // $settings = Settings::getData();
        // $useMustVerifyLicense = isset($settings->options['app_settings']['trust']) ? $settings->options['app_settings']['trust'] : false;
        // return $useMustVerifyLicense;

        return true;
    }

    public function addUserWithRole($request)
    {
        $user = $this->create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'email_verified_at' => now(),
            'type' => 'admin',
            'phone_number' => $request->phone_number,
            'is_active' => isset($request->is_active) ? $request->is_active : 0,
        ]);
        if ($request->hasFile('image')) {
            $this->uploadSingleImage($request, 'image', $user, 'user-image', 'users');
        }
        $role = Role::whereIn('id', $request->roles)->get();
        if ($role->count() > 0) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function sendResetEmail(string $email, string $token): bool
    {
        try {
            SendPasswordResetEmailJob::dispatch($email, $token);

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
