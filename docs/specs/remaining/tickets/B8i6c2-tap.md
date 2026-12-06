# B8i6c2: Tap gateway adapter

Part of #134. Verbatim port, no real keys, no real calls (tests fake Http).

## Legacy source (read in full)
- app/Services/Gateway/TapGateway.php 1-569 -> app/Services/Gateway/TapGateway.php
- config block `payment.gateways.tap` already ported in B8i6a.

## Deviations
1. Imports only: Marvel Order -> Modules\Order\Models\Order; inline FQNs (Response, Throwable) imported; Pint formatting.
2. createInvoice sends `post.url = route('api.checkout.webhooks.tap')`. That named route belongs to the webhook routes ticket (B8i6e). Until then the route does not exist in v2, but nothing calls createInvoice (checkout online still 501 until B8i6d). B8i6e registers the name before B8i6d goes live; tests register a stand-in route with the same name.

## Tests
tests/Feature/Payment/TapGatewayTest.php (prefix payTap).
