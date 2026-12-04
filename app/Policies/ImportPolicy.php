<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Import;
use Modules\Users\Models\User;

// Parity port of App\Policies\ImportPolicy
// (legacy app/Policies/ImportPolicy.php lines 1-56): a super admin sees every
// operation, everyone else only their own. view, cancel, retry and download all
// share the same rule.
class ImportPolicy
{
    public function view(User $user, Import $import): bool
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        return (int) $import->created_by === (int) $user->id;
    }

    public function cancel(User $user, Import $import): bool
    {
        return $this->view($user, $import);
    }

    public function retry(User $user, Import $import): bool
    {
        return $this->view($user, $import);
    }

    public function download(User $user, Import $import): bool
    {
        return $this->view($user, $import);
    }
}
