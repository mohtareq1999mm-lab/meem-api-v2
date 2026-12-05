# B1 Flash sale (issue #127)

Parity port in `Modules/Marketing`. Shops excluded.

## Legacy sources (read in full)
- `packages/marvel/src/Http/Controllers/FlashSaleController.php` (all)
- `packages/marvel/src/Database/Repositories/FlashSaleRepository.php` (all)
- `packages/marvel/src/Database/Models/FlashSale.php` (all)
- `packages/marvel/src/Http/Requests/{Create,Update}FlashSaleRequest.php`
- `packages/marvel/src/Http/Resources/FlashSaleResource.php`
- `app/Http/Controllers/Api/General/FlashSaleController.php`, `app/Services/General/FlashSaleService.php`
- `app/Http/Requests/FlashSaleIndexRequest.php`, `app/Http/Resources/FlashSale/FlashSaleResource.php`
- migrations `2023_08_14_173253_create_flash_sales_table`, `2026_08_13_000003_add_ending_soon_notified_at_to_flash_sales_table`
- `Services/Pricing/ProductPricingService.php` lines 223-245, 286-400 (flash parts); `Database/Models/Product.php` flash relation/helpers/scope
- routes: `Rest/Routes.php` 298-302, `routes/api.php` 104-109

## Routes
Admin (auth:sanctum, throttle:admin, lang): `PUT flash-sale/reorder`, `apiResource flash-sale`, `GET product-flash-sale-info`.
Storefront (`/v1/general`): `flash-sales`, `flash-sales/{slug}`, `flash-sale-products`, `flash-sale-products-ending-this-week`, `flash-sale-products-ending-today`.

## Also restored
`ProductPricingService::resolveActiveFlashSale`, `calculateFlashSalePrice` and its helpers (the K6a S16 stubs), `Product::flash_sales()`, `getActiveFlashSale`, `isFlashSaleValid`, `disableInvalidFlashSales`, `scopeFlashSaleWithinOneWeek`; the `flashSales` media disk.

## Deviations
1. Prettus repository dropped for a plain class (ADR 0024).
2. `flashSaleRequests` relation, `FlashSaleProcessed` event and `FlashSaleProductProcess` listener (only used by the vendor request flow) are excluded under the no-shops rule.
3. `getProductsByFlashSale`/`fetchProductsByFlashSale` have no legacy route; not ported.
4. The reviews average on storefront products is left out until B4 adds the reviews relation.
5. Admin `show` and `destroy` answer 404 through the controller for an unknown id (legacy relied on the exception handler for destroy).
6. The S16 flash filters in `ProductService`/`ProductFilter` (strategy types, `flash_sale` filter) stay stripped; they are product-list features outside the flash-sale routes.
