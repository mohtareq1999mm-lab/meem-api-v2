# 0043. Catalog attributes: keep cviebrock/eloquent-sluggable, split the bulk-delete trio

- Status: accepted
- Date: 2026-12-04
- Owner: answered "see what is best and most correct against the legacy" at 1:40 PM to both K3
  questions (relayed by main), so both picks stand.

## Context

1. The legacy `Attribute` and `AttributeValue` models use `cviebrock/eloquent-sluggable`; the
   attribute slug comes from the English name and the value slug from the English value, with the
   package's `-1`, `-2` duplicate suffixes. v2 did not install it. The value slugs are load
   bearing: `updateAttribute` matches incoming values to existing rows by `Str::slug()` of the
   English value and deletes the rest.
2. The categories bulk-delete trio (legacy `CategoryController` 223-314) needs a file-operation
   layer v2 does not have: an `imports` table and `Import` model, `FileOperationType` and
   `ImportStatus`, `OperationHeartbeat` (JSON signal files under `storage/app/imports`),
   `BulkDeleteCategoriesJob`, and `FileOperationEvent` + `BroadcastsFileOperationProgress`. Every
   import/export ticket ahead (K4 brands, K5 categories, K7 products) needs the same layer.

## Decisions

1. **Install `cviebrock/eloquent-sluggable`** (v2 resolves `^13.0`; legacy pinned `10.0.0` for
   its older Laravel). Both models keep their legacy `sluggable()` definitions, so slug
   generation and duplicate handling are the legacy behaviour.
2. **Split the bulk-delete trio into K2b**, built on one file-operation foundation that K4, K5 and
   K7 reuse. K2 stays at its 6 routes.

## Consequences

- One new runtime dependency in v2, used by the two catalog attribute models.
- Three routed category endpoints stay unregistered until K2b lands, and the spec's ticket table
  shows that explicitly.
- The imports/heartbeat/job/broadcast layer is built once, with its own tests, instead of being
  assembled inside a CRUD ticket and then extended by three import/export tickets.
