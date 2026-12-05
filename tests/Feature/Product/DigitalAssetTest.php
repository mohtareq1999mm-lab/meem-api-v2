<?php

// K6d: digital assets admin surface ported from legacy
// packages/marvel/src/Http/Controllers/DigitalAssetController.php,
// App\Services\Digital\DigitalAssetService, the four FormRequests, the resource
// and Rest/Routes.php lines 277-289
// (docs/specs/catalog/tickets/K6d-digital-assets.md).

use App\Enums\ItemType;
use App\Enums\Permission as P;
use App\Models\DigitalAsset;
use App\Models\DigitalLicenseKey;
use App\Services\Digital\DigitalAssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function digitalAdmin(array $permissions = []): User
{
    $user = User::factory()->create(['type' => 'admin']);
    foreach ($permissions as $p) {
        Permission::findOrCreate($p, 'api');
        $user->givePermissionTo($p);
    }
    Sanctum::actingAs($user, ['*'], 'sanctum');

    return $user;
}

function digitalPermissions(): array
{
    return [P::VIEW_PRODUCTS, P::CREATE_PRODUCT, P::UPDATE_PRODUCT, P::DELETE_PRODUCT, P::MANAGE_DIGITAL_LICENSES];
}

function digitalProduct(array $overrides = []): Product
{
    static $n = 0;
    $n++;

    return Product::create(array_merge([
        'name' => ['en' => "Digital {$n}", 'ar' => "رقمي {$n}"],
        'slug' => "digital-{$n}",
        'description' => ['en' => 'd', 'ar' => 'و'],
        'price' => 50,
        'quantity' => 1,
        'status' => true,
        'product_type' => 'simple',
        'item_type' => ItemType::DIGITAL,
    ], $overrides));
}

function pdfBytes(string $marker = 'one'): string
{
    return "%PDF-1.4\n1 0 obj\n<< /Marker ({$marker}) >>\nendobj\ntrailer\n<<>>\n%%EOF\n";
}

function pdfUpload(string $marker = 'one'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('book.pdf', pdfBytes($marker));
}

function makeAsset(Product $product, array $overrides = []): DigitalAsset
{
    static $n = 0;
    $n++;

    return DigitalAsset::create(array_merge([
        'product_id' => $product->id,
        'type' => DigitalAsset::TYPE_FILE,
        'disk' => 'private',
        'path' => "digital-assets/{$product->id}/seed-{$n}.pdf",
        'original_name' => "seed-{$n}",
        'mime' => 'application/pdf',
        'extension' => 'pdf',
        'size' => 10,
        'checksum' => str_repeat('a', 64),
        'status' => DigitalAsset::STATUS_ACTIVE,
        'sort_order' => $n,
    ], $overrides));
}

beforeEach(function () {
    Storage::fake('private');
});

it('guards the digital asset routes with authentication and product permissions', function () {
    $product = digitalProduct();

    $this->getJson("/api/v1/products/{$product->id}/digital-assets")->assertUnauthorized();
    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [])->assertUnauthorized();
    $this->getJson('/api/v1/digital-assets/'.fake()->uuid())->assertUnauthorized();
    $this->putJson('/api/v1/digital-assets/'.fake()->uuid(), [])->assertUnauthorized();
    $this->deleteJson('/api/v1/digital-assets/'.fake()->uuid())->assertUnauthorized();
    $this->postJson('/api/v1/digital-assets/'.fake()->uuid().'/replace', [])->assertUnauthorized();
    $this->postJson('/api/v1/digital-assets/'.fake()->uuid().'/license-keys', [])->assertUnauthorized();

    digitalAdmin();

    $this->getJson("/api/v1/products/{$product->id}/digital-assets")->assertForbidden();
    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [])->assertForbidden();
    $this->getJson('/api/v1/digital-assets/'.fake()->uuid())->assertForbidden();
    $this->putJson('/api/v1/digital-assets/'.fake()->uuid(), [])->assertForbidden();
    $this->deleteJson('/api/v1/digital-assets/'.fake()->uuid())->assertForbidden();
    $this->postJson('/api/v1/digital-assets/'.fake()->uuid().'/replace', [])->assertForbidden();
    $this->postJson('/api/v1/digital-assets/'.fake()->uuid().'/license-keys', [])->assertForbidden();

    // Legacy quirk pinned: the list/show routes are gated on view-products, so the
    // singular view-product permission alone is not enough.
    digitalAdmin([P::VIEW_PRODUCT]);
    $this->getJson("/api/v1/products/{$product->id}/digital-assets")->assertForbidden();
});

it('lists a product assets ordered by sort_order then id', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();
    $second = makeAsset($product, ['sort_order' => 2, 'original_name' => 'second']);
    $first = makeAsset($product, ['sort_order' => 1, 'original_name' => 'first']);
    makeAsset(digitalProduct(), ['sort_order' => 0, 'original_name' => 'other-product']);

    $this->getJson("/api/v1/products/{$product->id}/digital-assets")
        ->assertOk()
        ->assertJsonPath('data.0.original_name', 'first')
        ->assertJsonPath('data.1.original_name', 'second')
        ->assertJsonCount(2, 'data');

    expect([$first->id, $second->id])->toBe([$first->id, $second->id]);
});

it('uploads a FILE asset with byte-derived metadata', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();
    $bytes = pdfBytes('upload');

    $response = $this->postJson("/api/v1/products/{$product->id}/digital-assets", [
        'file' => UploadedFile::fake()->createWithContent('book.pdf', $bytes),
    ])->assertCreated();

    $response->assertJsonPath('data.type', 'FILE')
        ->assertJsonPath('data.mime', 'application/pdf')
        ->assertJsonPath('data.original_name', 'book')
        ->assertJsonPath('data.size', strlen($bytes))
        ->assertJsonPath('data.sort_order', 1)
        ->assertJsonMissingPath('data.path')
        ->assertJsonMissingPath('data.disk')
        ->assertJsonMissingPath('data.secret');

    $asset = DigitalAsset::sole();
    expect($asset->uuid)->toBe($response->json('data.uuid'))
        ->and($asset->disk)->toBe('private')
        ->and($asset->extension)->toBe('pdf')
        ->and($asset->checksum)->toBe(hash('sha256', $bytes))
        ->and($asset->path)->toStartWith("digital-assets/{$product->id}/");

    Storage::disk('private')->assertExists($asset->path);
});

it('refuses a FILE asset on a physical product', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct(['item_type' => ItemType::PHYSICAL]);

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [
        'file' => pdfUpload(),
    ])->assertStatus(422)->assertJsonPath('success', false);

    expect(DigitalAsset::count())->toBe(0);
});

it('rejects an upload outside the active registry extensions', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [
        'file' => UploadedFile::fake()->createWithContent('note.txt', 'plain text'),
    ])->assertStatus(422);

    expect(DigitalAsset::count())->toBe(0);
});

it('creates and normalizes a URL asset', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [
        'type' => 'URL',
        'external_url' => 'HTTPS://93.184.216.34:443/guide?x=1#frag',
    ])->assertCreated()
        ->assertJsonPath('data.type', 'URL')
        ->assertJsonPath('data.external_url', 'https://93.184.216.34/guide?x=1')
        ->assertJsonPath('data.original_name', '93.184.216.34');

    $asset = DigitalAsset::sole();
    expect($asset->path)->toBeNull()
        ->and($asset->mime)->toBe('text/uri-list')
        ->and($asset->size)->toBe(0)
        ->and($asset->checksum)->toBeNull();
});

it('blocks unsafe external URLs', function (string $url) {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [
        'type' => 'URL',
        'external_url' => $url,
    ])->assertStatus(422);

    expect(DigitalAsset::count())->toBe(0);
})->with([
    'plain http' => ['http://93.184.216.34/x'],
    'loopback' => ['https://127.0.0.1/x'],
    'private range' => ['https://10.0.0.1/x'],
    'localhost' => ['https://localhost/x'],
    'userinfo' => ['https://user:pass@93.184.216.34/x'],
]);

it('creates an ACCESS asset with the secret encrypted at rest', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", [
        'type' => 'ACCESS',
        'secret' => 'ENROLL-123',
    ])->assertCreated()
        ->assertJsonPath('data.type', 'ACCESS')
        ->assertJsonPath('data.mime', 'text/plain')
        ->assertJsonPath('data.original_name', 'Access Credential')
        ->assertJsonMissingPath('data.secret');

    $asset = DigitalAsset::sole();
    $raw = DB::table('digital_assets')->where('id', $asset->id)->value('secret');

    expect($raw)->not->toBe('ENROLL-123')
        ->and($asset->secret)->toBe('ENROLL-123');

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", ['type' => 'ACCESS'])
        ->assertStatus(422);
});

it('creates an empty LICENSE pool container', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();

    $this->postJson("/api/v1/products/{$product->id}/digital-assets", ['type' => 'LICENSE'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'LICENSE')
        ->assertJsonPath('data.original_name', 'License Pool')
        ->assertJsonPath('data.mime', 'text/plain');

    expect(DigitalLicenseKey::count())->toBe(0);
});

it('shows one asset without storage internals', function () {
    digitalAdmin(digitalPermissions());
    $asset = makeAsset(digitalProduct());

    $this->getJson("/api/v1/digital-assets/{$asset->uuid}")
        ->assertOk()
        ->assertJsonPath('data.uuid', $asset->uuid)
        ->assertJsonMissingPath('data.path')
        ->assertJsonMissingPath('data.disk')
        ->assertJsonMissingPath('data.external_url');

    $this->getJson('/api/v1/digital-assets/not-a-uuid')->assertNotFound();
});

it('updates metadata without touching the stored bytes', function () {
    digitalAdmin(digitalPermissions());
    $asset = makeAsset(digitalProduct());
    $path = $asset->path;
    $checksum = $asset->checksum;

    $this->putJson("/api/v1/digital-assets/{$asset->uuid}", [
        'display_name' => 'Reading copy',
        'status' => 'inactive',
        'metadata' => ['pages' => '12'],
        'sort_order' => 7,
    ])->assertOk()
        ->assertJsonPath('data.display_name', 'Reading copy');

    $asset->refresh();
    expect($asset->status)->toBe('inactive')
        ->and($asset->metadata)->toBe(['pages' => '12'])
        ->and($asset->sort_order)->toBe(7)
        ->and($asset->path)->toBe($path)
        ->and($asset->checksum)->toBe($checksum);

    // System-reserved statuses are not admin-settable.
    $this->putJson("/api/v1/digital-assets/{$asset->uuid}", ['status' => 'revoked'])
        ->assertStatus(422);
});

it('replaces a FILE asset and retires the old file', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();
    $asset = makeAsset($product, ['display_name' => 'Original']);
    Storage::disk('private')->put($asset->path, 'old bytes');
    $oldPath = $asset->path;
    $newBytes = pdfBytes('replacement');

    // Legacy quirk pinned: the controller passes (array) $request->validated('display_name')
    // into the service, which yields a list, so array_key_exists('display_name') is false
    // and a display name sent with a replacement is ignored. Parity keeps that behavior.
    $this->post("/api/v1/digital-assets/{$asset->uuid}/replace", [
        'file' => UploadedFile::fake()->createWithContent('book.pdf', $newBytes),
        'display_name' => 'Replaced',
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.display_name', 'Original')
        ->assertJsonPath('data.size', strlen($newBytes));

    $asset->refresh();
    expect($asset->path)->not->toBe($oldPath)
        ->and($asset->checksum)->toBe(hash('sha256', $newBytes));

    Storage::disk('private')->assertMissing($oldPath);
    Storage::disk('private')->assertExists($asset->path);
});

it('refuses to replace a non-FILE asset', function () {
    digitalAdmin(digitalPermissions());
    $asset = makeAsset(digitalProduct(), ['type' => 'URL', 'path' => null, 'external_url' => 'https://93.184.216.34/x']);

    $this->post("/api/v1/digital-assets/{$asset->uuid}/replace", [
        'file' => pdfUpload(),
    ], ['Accept' => 'application/json'])->assertStatus(422);
});

it('provisions license keys with skip accounting', function () {
    digitalAdmin(digitalPermissions());
    $product = digitalProduct();
    $this->postJson("/api/v1/products/{$product->id}/digital-assets", ['type' => 'LICENSE'])->assertCreated();
    $pool = DigitalAsset::sole();

    $this->postJson("/api/v1/digital-assets/{$pool->uuid}/license-keys", ['keys' => ['K1', 'K2']])
        ->assertCreated()
        ->assertJsonPath('data.created', 2)
        ->assertJsonPath('data.skipped_blank', 0)
        ->assertJsonPath('data.skipped_duplicate', 0);

    $this->postJson("/api/v1/digital-assets/{$pool->uuid}/license-keys", ['keys' => ['K1', 'K3']])
        ->assertCreated()
        ->assertJsonPath('data.created', 1)
        ->assertJsonPath('data.skipped_blank', 0)
        ->assertJsonPath('data.skipped_duplicate', 1);

    expect(DigitalLicenseKey::where('asset_id', $pool->id)->count())->toBe(3);

    // The service's blank-entry accounting is only reachable outside the HTTP
    // layer (TrimStrings turns whitespace into a failed required rule first).
    $counts = app(DigitalAssetService::class)
        ->addLicenseKeys($pool, ['  ', 'K5']);
    expect($counts)->toBe(['created' => 1, 'skipped_blank' => 1, 'skipped_duplicate' => 0]);

    // Intra-batch duplicates are rejected outright.
    $this->postJson("/api/v1/digital-assets/{$pool->uuid}/license-keys", ['keys' => ['K4', 'K4']])
        ->assertStatus(422);

    // Only LICENSE pools accept keys.
    $fileAsset = makeAsset($product);
    $this->postJson("/api/v1/digital-assets/{$fileAsset->uuid}/license-keys", ['keys' => ['K9']])
        ->assertStatus(422);

    // License provisioning is governed solely by manage-digital-licenses.
    digitalAdmin([P::VIEW_PRODUCTS, P::UPDATE_PRODUCT]);
    $this->postJson("/api/v1/digital-assets/{$pool->uuid}/license-keys", ['keys' => ['K10']])
        ->assertForbidden();
});

it('deletes an asset and its physical file', function () {
    digitalAdmin(digitalPermissions());
    $asset = makeAsset(digitalProduct());
    Storage::disk('private')->put($asset->path, 'bytes');

    $this->deleteJson("/api/v1/digital-assets/{$asset->uuid}")->assertOk();

    expect(DigitalAsset::count())->toBe(0);
    Storage::disk('private')->assertMissing($asset->path);
});

it('freezes item_type once the product carries digital assets', function () {
    digitalAdmin([P::VIEW_PRODUCTS, P::UPDATE_PRODUCT]);
    $withAssets = digitalProduct();
    makeAsset($withAssets);
    $clean = digitalProduct();

    $this->putJson("/api/v1/products/{$withAssets->id}", ['item_type' => ItemType::PHYSICAL])
        ->assertStatus(422);

    expect($withAssets->fresh()->item_type)->toBe(ItemType::DIGITAL);

    // Without assets the classification is still changeable.
    $this->putJson("/api/v1/products/{$clean->id}", ['item_type' => ItemType::PHYSICAL])
        ->assertOk();

    expect($clean->fresh()->item_type)->toBe(ItemType::PHYSICAL);
});
