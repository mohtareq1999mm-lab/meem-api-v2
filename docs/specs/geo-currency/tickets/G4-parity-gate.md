# G4: parity gate (33/33 routes)

Final proof for the Geo + Currency layer: the v2 route surface equals the legacy one, and the route table is checked against the code so the doc cannot drift.

## What shipped

- `tests/Feature/Parity/GeoCurrencyRouteParityTest.php` — three tests:
  1. the registered Geo + Currency routes are exactly the 33 legacy routes (verb set, URI, owning module), no additions, no omissions;
  2. the per-module split is Geo 20 / Currency 13;
  3. every row of `docs/specs/geo-currency/routes.md` matches the fixture (method + URL), so the doc is part of the gate.
- `docs/specs/geo-currency/routes.md` — the route table: 33 rows, each with method, URL, controller action and the legacy `packages/marvel/src/Rest/Routes.php` line it came from, plus the legacy permission list.

## Legacy sources

| Legacy source (`/tmp/catch`) | Lines | v2 target |
| --- | --- | --- |
| `packages/marvel/src/Rest/Routes.php` | 222-224 (countries), 227-230 (governorates), 232 (cities), 251-254 (currencies), 257 (currency rates) | `Modules/Geo/routes/api.php`, `Modules/Currency/routes/api.php` |
| `packages/marvel/src/Rest/Routes.php` | 137 (admin group: `auth:sanctum`, `throttle:admin`, `lang`) | both module route files |

## Coverage

| Module | Routes | Ticket |
| --- | --- | --- |
| Geo: countries | 7 | G1 |
| Geo: governorates | 8 | G2 |
| Geo: cities | 5 | G3 |
| Currency: currencies | 8 | C1 |
| Currency: currency rates | 5 | C2 |
| **total** | **33** | G4 |

## Notes

- The Accounts parity gate (`tests/Feature/Parity/RouteParityTest.php`) still owns the 45 Accounts routes and excludes the `Geo` and `Currency` modules, so the two gates do not overlap.
- The fixture lists `PATCH|PUT` as one route where Laravel registers one route for both verbs, and `GET` / `POST` separately where `apiResource` registers two, which is what the legacy file produces too.
- No deviations: the gate itself changes no runtime behaviour.

## What is left in this spec

Nothing. The next module in the legacy dependency order is the shipping/pricing layer (shipping prices are keyed by governorate), then catalog.
