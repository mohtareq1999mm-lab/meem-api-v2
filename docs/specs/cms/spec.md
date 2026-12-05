# CMS module

Status: in progress. Spec written 2026-12-05. Scope fixed by the owner: finish the whole project,
everything the two route files register is in scope (owner, 2026-12-05: "روح ياباشا وخلص كل المشروع
بالملي", plus main's relay that every previously documented out-of-scope item is in). The only
exclusions are the owner's own: shops anywhere (including `shop_id` relations) and HomeService
(ADR 0039).

## Scope rule

Same rule as every module before: port only the routes registered in `routes/api.php` (public
storefront) and `packages/marvel/src/Rest/Routes.php` (admin). Every place a routed controller
needs something the route files do not provide is a numbered deviation in the ticket that
touches it.

## Module shape (agent pick under the pick-best grant)

One `Modules/Cms` owns the site-content families: banners, sliders, heroes, faqs, content pages,
sections + section types, static pages, site reviews and the contact-us inbox. Adjacent families
go to the module that already owns their domain, as their own tickets:

| Family | Module | Ticket |
| --- | --- | --- |
| Tags | `Modules/Catalog` (product taxonomy, next to brands/categories) | K8 |
| Promotions | `Modules/Marketing` (promotions now, flash sales and coupons follow) | MK1 |
| Pickup locations | `Modules/Shipping` (delivery points, next to shipping prices) | S3 |
| Site settings | `Modules/Settings` (the `settings` row, logos, tax; model already in `app/Models`) | ST1 |
| `product-type` enum closure | `Modules/Product` (product catalog vocabulary) | K9 |
| `enum-types` closure + `nav-data` | `Modules/Cms` | M12 |

Alternatives considered: one big Cms module for everything (rejected: he asked for finer module
splitting, and tags/promotions/pickup/settings each have a natural existing home); a separate
module per family (rejected: eleven one-controller modules is sprawl, not separation; the
precedent is one module per domain - Catalog holds brands+categories+attributes).

## Routed surface

### Admin (`packages/marvel/src/Rest/Routes.php`, group middleware `auth:sanctum` + `throttle:admin` + `lang`)

| Group | Routes | Legacy lines |
| --- | --- | --- |
| Sliders: change-status, reorder, apiResource | 7 | 174-176 |
| Heroes: change-status, toggle-active, apiResource `hero` | 7 | 179-181 |
| Banners: change-status, reorder, apiResource | 7 | 219-221 |
| FAQs: reorder, apiResource | 6 | 304-305 |
| Tags: apiResource (Catalog K8) | 5 | 347 |
| Promotions: apiResource (Marketing MK1) | 5 | 344 |
| Content pages: attach-sections, toggle-active, apiResource | 7 | 365-367 |
| Sections: reorder, types, toggle-active, apiResource | 8 | 368-371 |
| Section types: apiResource index/show, settings read + write | 4 | 372-374 |
| Static pages: index, show, update, sections store/reorder/update/destroy | 7 | 377-384 |
| Site reviews: index, show, approve, reject | 4 | 245-248 |
| Contacts: reply, delete-all, delete-all-read, apiResource except update/store | 6 | 131-134 |
| Settings: index, update (Settings ST1) | 2 | 139-140 |
| Pickup locations: apiResource (Shipping S3) | 5 | 200 |

### Public (`routes/api.php`, prefix `v1/general`, middleware `api` + `throttle:public-api`)

| Group | Routes | Legacy lines |
| --- | --- | --- |
| nav-data | 1 | 67 |
| Banners read | 2 | 76-77 |
| Sliders read | 2 | 79-80 |
| Hero read | 1 | 82 |
| Tags read (Catalog K8) | 2 | 84-85 |
| Promotions read (Marketing MK1) | 2 | 87-88 |
| Content pages read | 2 | 92-95 |
| Static pages read | 2 | 97-100 |
| Settings read (Settings ST1) | 1 | 111 |
| FAQs read | 1 | 113 |
| Pickup locations read (Shipping S3) | 2 | 124-125 |
| Site reviews read | 1 | 129 |

### Authenticated (`routes/api.php`, `v1/general` group, `auth:sanctum` + `throttle:authenticated`)

| Group | Routes | Legacy lines |
| --- | --- | --- |
| Site reviews store | 1 | 331 |

### Unauthenticated sensitive (`Rest/Routes.php`, `throttle:sensitive` + `lang`)

| Group | Routes | Legacy lines |
| --- | --- | --- |
| contact-us inbox + `contacts` alias | 2 | 125-128 |

### Closures

| Route | Legacy | Ticket |
| --- | --- | --- |
| `GET /api/v1/product-type` (closure, inside the admin group) | Rest 395-409 | K9 |
| `GET /api/v1/enum-types` (closure, no middleware) | Rest 626-640 | M12 |

**CMS spec total: 78 routes** (M1-M12: 55 in `Modules/Cms`, K8 tags 7, MK1 promotions 7, S3
pickup locations 7, ST1 settings 3, K9 product-type 1).

## Tickets

| Ticket | Scope | Routes |
| --- | --- | --- |
| M1 | Banners admin + storefront | 9 |
| M2 | Sliders admin + storefront | 9 |
| M3 | Heroes admin + storefront | 8 |
| M4 | FAQs admin + storefront | 7 |
| M5 | Content pages admin + storefront | 9 |
| M6 | Sections + section types admin | 12 |
| M7 | Static pages admin + storefront | 9 |
| M8 | Site reviews admin + storefront + authed store | 6 |
| M9 | Contact inbox (public 2 + admin 6) | 8 |
| M10 | nav-data + enum-types closure | 2 |
| K8 | Tags admin + storefront (Catalog) | 7 |
| K9 | product-type closure (Product) | 1 |
| MK1 | Promotions admin + storefront (Marketing) | 7 |
| S3 | Pickup locations admin + storefront (Shipping) | 7 |
| ST1 | Settings admin + storefront (Settings) | 3 |

## What the routed controllers need

| Group | Tables and models | Notes |
| --- | --- | --- |
| Banners | `banners`, `banner_product`, media library | product relation rides on `Modules/Product` |
| Sliders | `sliders`, `slider_product` | sliders table is in the 2020 marvel migration |
| Heroes | `heroes` | table from 2026_11_08 |
| FAQs | `faqs` | self-contained |
| Content pages + sections | `content_pages`, `sections`, `section_types`, `section_type_settings` | sections attach to pages |
| Static pages | `static_pages`, `static_sections` | slug-routed |
| Site reviews | `site_reviews` | moderation flow |
| Contact | `contacts` | inbox + reply by mail |
| Settings | `settings` (exists in v2), media library | gateway toggles inside PUT settings are payment configuration: stripped as a deviation until the owner decides payments |
| Tags | `tags`, `product_tag` | product relation rides on `Modules/Product` |
| Promotions | `promotions`, `promotion_product` | marketing module foundation |
| Pickup locations | `pickup_locations` | order snapshot column arrives with Orders |

Payment stop (owner decision pending): the `payment_gateways` write path inside PUT settings
(ST1 records it as a deviation). Everything else in this spec is port-on-sight.
