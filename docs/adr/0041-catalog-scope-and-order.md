# 0041. Catalog scope and order

- Status: accepted
- Date: 2026-12-03
- Owner: delegated the five open questions ("شوف الافضل ايه", relayed by main 11:44 PM), so this agent's picks stand, under the owner's standing rule that only what the two route files register is in scope.

## Context

The catalog trace showed the legacy catalog surface is 67 routed endpoints across brands,
categories, attributes and products, and that products drag in flash sales, order products,
availability, product types, WMS placement and the Prettus repository base class. The owner's
correction the same evening was explicit: shops do not exist in the API he agreed on, and
nothing outside the two route files should be added.

## Decisions

1. **Order**: K1 brands, K2 categories, K3 attributes first. The products decision is taken
   after those three merge.
2. **Products later, stripped**: when products come, the routed methods are ported with the
   non-API parts removed (flash sale, order product, availability, product type, WMS
   placement, Prettus base class), each removal recorded as a numbered deviation with the
   legacy line it came from.
3. **Shape**: one `Modules/Catalog` owns brands, categories and attributes; products get a
   separate `Modules/Product` when they come.
4. **Import/export** is its own ticket per group, after that group's CRUD (K4 brands, K5
   categories, K7 products).
5. **Media**: reuse the installed `spatie/laravel-medialibrary` with the legacy collections.

## Consequences

- No shops module is created. Nothing in the port depends on the legacy shops layer.
- Out-of-scope routed endpoints stay owned by their modules: flash sales, reviews, google-ads,
  dashboard analytics.
- Every strip inside a routed path is a numbered deviation in that ticket's doc, so the owner
  can see exactly what parity gave up and why.
