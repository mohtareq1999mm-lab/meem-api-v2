<?php

use Nwidart\Modules\Facades\Module;

// ADR 0018: accounts split into Users, Auth, Access, Audit.

it('registers and enables the four modules', function () {
    foreach (['Users', 'Auth', 'Access', 'Audit'] as $name) {
        expect(Module::has($name))->toBeTrue()
            ->and(Module::find($name)->isEnabled())->toBeTrue();
    }
});
