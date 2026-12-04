# 0045: Product module and its root support layer

Status: accepted (2026-12-04). Owner rule: pick the option closest to legacy parity and record it.

## Decisions

1. **Module.** `Modules/Product` holds the Product, ProductVariant, Tag and AttributeProduct models, the products
   repository, requests, resources and the admin controller (K6a). K6b-K6e add to it.
2. **Enums stay constant classes.** Legacy `ProductType`, `ItemType` and `DiscountType` extend BenSampo `Enum`.
   BenSampo is not installed in v2 and only `getValues()` is called, so the trait
   `App\Enums\Concerns\ConstantValues` supplies it. No new package.
3. **Channel layer** (`Channel`, `ChannelContext`, `ChannelMiddleware`, `config/channel.php`, `HasChannelFilter`,
   `FastShippingScope`) is copied from legacy because `ProductResource` and the product scopes call it. The
   middleware joins the `api` group as in legacy.
4. **`products` filesystem disk** added to `config/filesystems.php` (legacy lines 92-97). Media uploads need it.
5. **`batch_uuid` on `activity_log`.** `ActivityAuditService::recordBatch` writes it and the v2 audit table lacked
   it. Additive migration, same as legacy `2026_07_05_080104`.
6. **PHPStan.** The ported product models, pricing and tax services read columns through magic properties and keep
   redundant guards. They get path-scoped `ignoreErrors` entries in `phpstan.neon`, the same approach as the
   currency and shipping ports. Behaviour is pinned by `tests/Feature/Product`.
7. **One consolidated migration** creates products, variants, pivots, tags, barcodes and cross-sells, folding in the
   deferred pivots from K1 (S2), K2 (S5) and K3 (S7).
