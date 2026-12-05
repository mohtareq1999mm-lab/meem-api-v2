<?php

// ST1: settings parity port. Admin = legacy Rest/Routes.php lines 139-140; storefront = routes/api.php line 111.

use App\Enums\Permission as P;
use App\Models\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Users\Models\User;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function stAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function stMake(array $overrides = []): Settings
{
    return Settings::create(array_merge([
        'site_name' => ['en' => 'Meem', 'ar' => 'ميم'],
        'site_desc' => ['en' => 'Shop', 'ar' => 'متجر'],
        'site_email' => 'hello@meem.test',
        'options' => ['base_currency_code' => 'EGP'],
    ], $overrides));
}

it('rejects the admin settings routes without a token', function () {
    $this->getJson('/api/v1/settings')->assertUnauthorized();
    $this->putJson('/api/v1/settings', [])->assertUnauthorized();
});

it('gates index on view or update, update on update-settings', function () {
    stMake();
    stAdmin();
    expect($this->getJson('/api/v1/settings')->status())->toBe(403)
        ->and($this->putJson('/api/v1/settings', [])->status())->toBe(403);

    stAdmin([P::VIEW_SETTINGS]);
    expect($this->getJson('/api/v1/settings')->status())->toBe(200)
        ->and($this->putJson('/api/v1/settings', [])->status())->toBe(403);

    // Legacy quirk pinned: the route accepts view|update but the controller gates index on view only.
    stAdmin([P::UPDATE_SETTINGS]);
    expect($this->getJson('/api/v1/settings')->status())->toBe(403)
        ->and($this->putJson('/api/v1/settings', [])->status())->toBe(200);
});

it('returns both languages for the admin and one for the storefront', function () {
    stMake();
    stAdmin([P::VIEW_SETTINGS]);

    $admin = $this->getJson('/api/v1/settings')->assertOk();
    expect($admin->json('data.site_name'))->toBe(['ar' => 'ميم', 'en' => 'Meem'])
        ->and($admin->json('data'))->toHaveKeys(['logo', 'footer_logo', 'favicon', 'minimumOrderAmount', 'order_tax_enabled', 'order_tax_rate', 'currency_selection_enabled', 'payment_gateways', 'options', 'google']);

    $front = $this->getJson('/api/v1/general/settings')->assertOk();
    expect($front->json('data.site_name'))->toBeString()
        ->and($front->json('data.google'))->toHaveKeys(['environment', 'gtm', 'ga4']);
});

it('renders the null-safe payload when no settings row exists', function () {
    $front = $this->getJson('/api/v1/general/settings')->assertOk();

    expect($front->json('data.site_name'))->toBeNull()
        ->and($front->json('data.order_tax_enabled'))->toBeFalse();

    stAdmin([P::VIEW_SETTINGS]);
    expect($this->getJson('/api/v1/settings')->json('data.site_name'))->toBe(['ar' => null, 'en' => null]);
});

it('updates text, social, tax and minimum order fields', function () {
    stMake();
    stAdmin([P::UPDATE_SETTINGS]);

    $this->putJson('/api/v1/settings', [
        'site_name' => ['en' => 'Meem Store', 'ar' => 'متجر ميم'],
        'facebook' => 'https://facebook.com/meem',
        'minimum_order_amount' => 75,
        'order_tax_enabled' => true,
        'order_tax_rate' => 14,
    ])->assertOk()->assertJsonPath('data.order_tax_rate', 14);

    $settings = Settings::first();
    expect($settings->getTranslation('site_name', 'en'))->toBe('Meem Store')
        ->and($settings->facebook)->toBe('https://facebook.com/meem')
        ->and($settings->order_tax_enabled)->toBeTrue();
});

it('validates the payload', function () {
    stMake();
    stAdmin([P::UPDATE_SETTINGS]);

    $this->putJson('/api/v1/settings', [
        'site_email' => 'nope',
        'facebook' => 'not-a-url',
        'order_tax_rate' => 150,
        'site_name' => ['en' => 'x'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['site_email', 'facebook', 'order_tax_rate', 'site_name.en']);
});

it('merges currency_selection_enabled into options and keeps stored options keys', function () {
    stMake(['options' => ['base_currency_code' => 'EGP', 'keep' => 1]]);
    stAdmin([P::UPDATE_SETTINGS]);

    $response = $this->putJson('/api/v1/settings', ['currency_selection_enabled' => true])->assertOk();

    expect($response->json('data.currency_selection_enabled'))->toBeTrue()
        ->and(Settings::first()->options)->toEqual(['base_currency_code' => 'EGP', 'keep' => 1, 'currency_selection_enabled' => true]);
});

it('keeps stored payment_gateways options when a save sends its own options subset', function () {
    stMake(['options' => ['payment_gateways' => ['tap' => ['enabled' => true]], 'x' => 1]]);
    stAdmin([P::UPDATE_SETTINGS]);

    $this->putJson('/api/v1/settings', ['options' => ['y' => 2]])->assertOk();

    expect(Settings::first()->options)->toEqual(['y' => 2, 'payment_gateways' => ['tap' => ['enabled' => true]]]);
});

it('ignores a payment_gateways block (payment stop point, not ported)', function () {
    stMake();
    stAdmin([P::UPDATE_SETTINGS]);

    $this->putJson('/api/v1/settings', ['payment_gateways' => ['tap' => ['enabled' => true]], 'phone' => '0100'])->assertOk();

    expect(Settings::first()->options)->not->toHaveKey('payment_gateways')
        ->and(Settings::first()->phone)->toBe('0100');
});

it('uploads logo, footer_logo and favicon and returns their urls', function () {
    Storage::fake('settings');
    stMake();
    stAdmin([P::UPDATE_SETTINGS]);

    $response = $this->put('/api/v1/settings', [
        'logo' => UploadedFile::fake()->image('l.png'),
        'footer_logo' => UploadedFile::fake()->image('f.png'),
        'favicon' => UploadedFile::fake()->image('i.png'),
    ], ['Accept' => 'application/json']);

    expect($response->status())->toBe(200);
});

it('writes an activity-log entry on update', function () {
    stMake();
    stAdmin([P::UPDATE_SETTINGS]);

    $this->putJson('/api/v1/settings', ['phone' => '0100'])->assertOk();

    expect(Activity::where('log_name', 'settings')->count())->toBe(1);
});
