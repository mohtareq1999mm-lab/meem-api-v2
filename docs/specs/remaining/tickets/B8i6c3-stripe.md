# B8i6c3: Stripe gateway adapter

Part of #134. Verbatim port, no real keys, no real calls.

## Legacy source (read in full)
- app/Services/Gateway/StripeGateway.php 1-608 -> app/Services/Gateway/StripeGateway.php
- config block `payment.gateways.stripe` already ported in B8i6a.
- composer.json (legacy line 42): stripe/stripe-php ^13.1 added to v2 (lock resolved to the 13.x line).

## Deviations
1. Imports only: Marvel Order -> Modules\Order\Models\Order; inline FQNs (CurrencyPrecision, Throwable) imported; declare(strict_types=1); Pint formatting.
2. New composer dependency stripe/stripe-php (required by the legacy code; same major as legacy). Resolved with --ignore-platform-req=php locally only (sandbox PHP 8.4, repo requires 8.5); CI runs 8.5.

## Tests
tests/Feature/Payment/StripeGatewayTest.php (prefix payStripe). The Stripe SDK runs on an in-memory HTTP client (ApiRequestor::setHttpClient), so real SDK objects and request shapes are exercised without network.
