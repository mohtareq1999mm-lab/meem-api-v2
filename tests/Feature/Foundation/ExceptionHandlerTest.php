<?php

use App\Contracts\ApiRejection;
use App\Exceptions\MarvelException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Spatie\Permission\Exceptions\RoleAlreadyExists;
use Spatie\Permission\Exceptions\UnauthorizedException as SpatieUnauthorizedException;

// Legacy: app/Exceptions/Handler.php lines 85-247 (handleJsonResponse and its helpers).

function throwsOn(string $uri, Throwable $e): void
{
    Route::middleware('lang')->get($uri, fn () => throw $e);
}

it('wraps every error in the legacy envelope: message, status false, success false', function () {
    throwsOn('/api/_h/model', new ModelNotFoundException);

    $this->getJson('/api/_h/model', ['lang' => 'en'])
        ->assertStatus(404)
        ->assertExactJson([
            'message' => __('message.ERROR.RESOURCE_NOT_FOUND', [], 'en'),
            'status' => false,
            'success' => false,
        ]);
});

it('maps exceptions to the legacy status codes', function (string $uri, Closure $make, int $status) {
    throwsOn($uri, $make());

    $this->getJson($uri, ['lang' => 'en'])->assertStatus($status)->assertJson(['success' => false, 'status' => false]);
})->with([
    'authentication' => ['/api/_h/authn', fn () => new AuthenticationException, 401],
    'authorization' => ['/api/_h/authz', fn () => new AuthorizationException, 403],
    'sql error' => ['/api/_h/sql', fn () => new QueryException('mysql', 'select 1', [], new Exception('boom')), 409],
    'plain exception' => ['/api/_h/plain', fn () => new RuntimeException('secret detail'), 500],
    'marvel not found' => ['/api/_h/mnf', fn () => new MarvelException(NOT_FOUND), 404],
    'marvel not authorized' => ['/api/_h/mna', fn () => new MarvelException(NOT_AUTHORIZED), 403],
    'marvel other' => ['/api/_h/mother', fn () => new MarvelException(SOMETHING_WENT_WRONG), 500],
    'spatie missing permission' => ['/api/_h/sp403', fn () => SpatieUnauthorizedException::forPermissions(['view-users']), 403],
    'spatie not logged in' => ['/api/_h/sp401', fn () => SpatieUnauthorizedException::notLoggedIn(), 401],
    'permission does not exist' => ['/api/_h/pdne', fn () => PermissionDoesNotExist::create('x', 'api'), 404],
    'role already exists' => ['/api/_h/rae', fn () => RoleAlreadyExists::create('admin', 'api'), 409],
]);

it('hides the raw message of a plain exception when debug is off', function () {
    config(['app.debug' => false]);
    throwsOn('/api/_h/secret', new RuntimeException('secret detail'));

    $this->getJson('/api/_h/secret', ['lang' => 'en'])
        ->assertStatus(500)
        ->assertJsonPath('message', __('message.ERROR.INTERNAL', [], 'en'));
});

it('returns 422 with a single localized message and the field errors', function () {
    Route::middleware('lang')->post('/api/_h/validate', function () {
        request()->validate(['name' => 'required']);
    });

    $this->postJson('/api/_h/validate', [], ['lang' => 'en'])
        ->assertStatus(422)
        ->assertJsonPath('message', __('message.ERROR.INVALID_DATA', [], 'en'))
        ->assertJsonValidationErrors(['name'], 'errors')
        ->assertJsonStructure(['errors' => ['name']]);
});

it('returns 404 for an unknown route and 405 (default ar locale: routing fails before the lang middleware) for a wrong method', function () {
    $this->getJson('/api/_h/nothing-here', ['lang' => 'en'])->assertStatus(404)->assertJson(['success' => false]);

    Route::middleware('lang')->get('/api/_h/get-only', fn () => 'ok');
    $this->postJson('/api/_h/get-only', [], ['lang' => 'en'])
        ->assertStatus(405)
        ->assertJsonPath('message', __('message.ERROR.METHOD_NOT_ALLOWED', [], 'ar'));
});

it('renders a typed ApiRejection with its own status, message, errors and data', function () {
    $rejection = new class extends Exception implements ApiRejection
    {
        public function statusCode(): int
        {
            return 409;
        }

        public function message(): string
        {
            return 'Stock changed';
        }

        public function errors(): array
        {
            return ['items' => ['out of stock']];
        }

        public function data(): array
        {
            return ['id' => 7];
        }
    };
    throwsOn('/api/_h/rejection', $rejection);

    $this->getJson('/api/_h/rejection', ['lang' => 'en'])
        ->assertStatus(409)
        ->assertExactJson([
            'message' => 'Stock changed',
            'status' => false,
            'success' => false,
            'errors' => ['items' => ['out of stock']],
            'data' => ['id' => 7],
        ]);
});

it('localizes the Arabic message for a not-found model', function () {
    throwsOn('/api/_h/ar', new ModelNotFoundException);

    $this->getJson('/api/_h/ar', ['lang' => 'ar'])
        ->assertStatus(404)
        ->assertJsonPath('message', __('message.ERROR.RESOURCE_NOT_FOUND', [], 'ar'));
});

it('translates a thrown ValidationException through the same renderer', function () {
    throwsOn('/api/_h/ve', ValidationException::withMessages(['email' => ['bad']]));

    $this->getJson('/api/_h/ve', ['lang' => 'en'])->assertStatus(422)->assertJsonPath('errors.email.0', 'bad');
});

it('loads the legacy message-key constants', function () {
    expect(NOT_FOUND)->toBe('ERROR.NOT_FOUND')
        ->and(USERS_LISTED_SUCCESSFULLY)->toBe('MESSAGE.USERS_LISTED_SUCCESSFULLY');
});
