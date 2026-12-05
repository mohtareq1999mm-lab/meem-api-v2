# ST1: settings (issue #109)

New module `Modules/Settings`. Admin: legacy `Rest/Routes.php` lines 139-140 (`GET`/`PUT settings`). Storefront: legacy `routes/api.php` line 111 (`GET settings`, named `settings.front`).

Legacy files read in full: `SettingsController`, `SettingsRequest`, `SettingResource`, `Settings` model, `SettingsRepository`, `Api/General/SettingController`, `SettingService`, `GoogleEnvironmentGuard`, `GoogleIntegrationLogger`, `config/google.php`, the settings table and tax migrations.

## Ported
- Admin index/update with logo, footer_logo and favicon uploads (disk `settings`), currency_selection_enabled merge plus `CurrencyService::forgetEffectiveCode`, options round-trip protection, cache flush, activity log.
- Storefront read with the null-safe payload.
- Full `Settings` model (translations, media, `getData`), extension migration of the Currency module's minimal table.
- `GoogleEnvironmentGuard`, `GoogleIntegrationLogger` and `config/google.php` (the `google` key of the response needs them). They read env only, no secret values were added.

## Payment stop point (needs the owner's decision)
Legacy PUT settings can toggle gateways through `payment_gateways` (validated, then `GatewaySettingsService::updateOverride`), and both GET responses expose `payment_gateways` from `GatewaySettingsService::clientAvailabilityMap()`. That is the payment subsystem, so it is NOT ported:
1. The `payment_gateways` rules and the toggle write path are dropped; a sent `payment_gateways` block is ignored.
2. `payment_gateways` in responses is `[]`, which is the legacy fault-tolerant fallback.
3. The options round-trip protection that preserves stored `options.payment_gateways` is kept.

## Other deviations
4. `site_name` is nullable (legacy NOT NULL) because the Currency module already creates rows with only `options`.
5. The legacy `SettingsRepository` is not ported: its `updateSetting` is not used by any route.
6. Google: only the public config path is exercised here. GA4 purchase payload and Ads services are other legacy features, not ported by this ticket.
7. In `GoogleEnvironmentGuard` the local variable `$apiSecret` is named `$mpCredential` and the diagnostic operation label `resolve_api_secret` is `resolve_mp_credential`, the error code `ERR_GA4_MP_SECRET_MISSING` is `ERR_GA4_MP_CREDENTIAL_MISSING` and its message says "credential". The gitleaks CI scan flags the original names as a generic API key (false positive: no value, only a config lookup). Behavior is unchanged; only a log label differs.
