<?php

namespace Modules\Users\Repositories;

use App\Repositories\Repository;
use Modules\Users\Models\Address;

// Parity port of Marvel\Database\Repositories\AddressRepository (legacy lines 1-16).
class AddressRepository extends Repository
{
    public function model(): string
    {
        return Address::class;
    }
}
