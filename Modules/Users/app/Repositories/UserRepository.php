<?php

namespace Modules\Users\Repositories;

use App\Exceptions\MarvelException;
use App\Repositories\Repository;
use App\Traits\MediaManager;
use Illuminate\Validation\ValidationException;
use Modules\Users\Models\Address;
use Modules\Users\Models\User;

// Parity port of Marvel\Database\Repositories\UserRepository (legacy lines 20-54 header, 76-100 updateUser, 127-136 checkIfApplicationIsValid).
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
}
