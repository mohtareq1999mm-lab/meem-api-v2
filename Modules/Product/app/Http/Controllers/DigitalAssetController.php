<?php

namespace Modules\Product\Http\Controllers;

use App\Enums\DigitalAssetType;
use App\Enums\ItemType;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Models\DigitalAsset;
use App\Services\Digital\DigitalAssetService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Product\Http\Requests\DigitalAssetCreateRequest;
use Modules\Product\Http\Requests\DigitalAssetUpdateRequest;
use Modules\Product\Http\Requests\ReplaceDigitalAssetRequest;
use Modules\Product\Http\Requests\StoreLicenseKeysRequest;
use Modules\Product\Http\Resources\DigitalAssetResource;
use Modules\Product\Models\Product;

// Parity port of Marvel\Http\Controllers\DigitalAssetController
// (legacy packages/marvel/src/Http/Controllers/DigitalAssetController.php lines 1-134).
// Constructor permission middleware is kept exactly as legacy (the routes carry the same
// gates; see docs/specs/catalog/tickets/K6d-digital-assets.md).
class DigitalAssetController extends CoreController
{
    use ApiResponse;

    private DigitalAssetService $digitalAssetService;

    public function __construct(DigitalAssetService $digitalAssetService)
    {
        $this->digitalAssetService = $digitalAssetService;
        $this->middleware('permission:'.Permission::VIEW_PRODUCTS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_PRODUCT, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_PRODUCT, ['only' => ['update', 'replace']]);
        $this->middleware('permission:'.Permission::DELETE_PRODUCT, ['only' => ['destroy']]);
        $this->middleware('permission:'.Permission::MANAGE_DIGITAL_LICENSES, ['only' => ['storeLicenseKeys']]);
    }

    /**
     * W6 — single-asset SHOW. Same public contract as the collection
     * entries; storage internals and secrets stay hidden at model level.
     */
    public function show(string $uuid): JsonResponse
    {
        $asset = DigitalAsset::query()->where('uuid', $uuid)->firstOrFail();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, new DigitalAssetResource($asset));
    }

    public function index(Request $request, int $product): JsonResponse
    {
        $assets = DigitalAsset::query()
            ->where('product_id', $product)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, DigitalAssetResource::collection($assets));
    }

    public function store(DigitalAssetCreateRequest $request, int $product): JsonResponse
    {
        try {
            $productModel = Product::findOrFail($product);

            if ($productModel->item_type !== ItemType::DIGITAL) {
                return $this->apiResponse(__('message.ERROR.DIGITAL_ASSET_INVALID_FILE'), 422, false);
            }

            // W5 — dispatch on the registry-validated delivery type. All
            // branches live in the app-layer service; the module stays CRUD.
            $validated = $request->validated();
            $type = $validated['type'] ?? DigitalAssetType::FILE->value;

            $asset = match ($type) {
                DigitalAssetType::URL->value => $this->digitalAssetService->createUrl($productModel, $validated),
                DigitalAssetType::LICENSE->value => $this->digitalAssetService->createLicense($productModel, $validated),
                DigitalAssetType::ACCESS->value => $this->digitalAssetService->createAccess($productModel, $validated),
                default => $this->digitalAssetService->store($productModel, $request->file('file'), $validated),
            };

            return $this->apiResponse(CREATE_DATA_SUCCESSFULLY, 201, true, new DigitalAssetResource($asset));
        } catch (MarvelException $e) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        }
    }

    /**
     * W5 — bulk-provision encrypted keys into a LICENSE pool. Response
     * carries counts only; plaintext never returns.
     */
    public function storeLicenseKeys(StoreLicenseKeysRequest $request, string $uuid): JsonResponse
    {
        $asset = DigitalAsset::query()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $result = $this->digitalAssetService->addLicenseKeys($asset, $request->validated('keys'));

        return $this->apiResponse(CREATE_DATA_SUCCESSFULLY, 201, true, [
            'asset_uuid' => $asset->uuid,
            'created' => $result['created'],
            'skipped_blank' => $result['skipped_blank'],
            'skipped_duplicate' => $result['skipped_duplicate'],
        ]);
    }

    public function update(DigitalAssetUpdateRequest $request, string $uuid): JsonResponse
    {
        $asset = DigitalAsset::where('uuid', $uuid)->firstOrFail();

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, new DigitalAssetResource(
            $this->digitalAssetService->update($asset, $request->validated())
        ));
    }

    /**
     * W6 — explicit FILE replacement. Bytes/mime/extension/size/checksum
     * are refreshed through the W4 byte-truth pipeline; uuid and metadata
     * survive. Old physical file is removed only after the new state is
     * durably committed.
     */
    public function replace(ReplaceDigitalAssetRequest $request, string $uuid): JsonResponse
    {
        $asset = DigitalAsset::query()->where('uuid', $uuid)->firstOrFail();

        $replaced = $this->digitalAssetService->replace($asset, $request->file('file'), (array) $request->validated('display_name'));

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, new DigitalAssetResource($replaced));
    }

    public function destroy(string $uuid): JsonResponse
    {
        $asset = DigitalAsset::where('uuid', $uuid)->firstOrFail();
        $this->digitalAssetService->delete($asset);

        return $this->apiResponse(DELETE_DATA_SUCCESSFULLY, 200, true);
    }
}
