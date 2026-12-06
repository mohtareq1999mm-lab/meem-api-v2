# B8i6c1: MyFatoorah gateway adapter

Part of #134. Verbatim port, no real keys, no real calls (tests fake Http).

## Legacy sources (read in full)
- app/Services/Gateway/MyFatoorahGateway.php 1-353 -> app/Services/Gateway/MyFatoorahGateway.php
- app/Services/General/MyfatoraService.php 1-80 -> app/Services/General/MyfatoraService.php
- config/services.php 33-36 (myfatoorah block) -> config/services.php

## Deviations
1. Namespace/imports only: Marvel Order -> Modules\Order\Models\Order; inline FQNs of the two resolvers imported; declare(strict_types=1) added; Pint formatting.
2. Behaviour, strings, allowlist and fail-closed refund rules unchanged.

## Notes for B8i6c-e
The gateway is already registered in config/payment.php (B8i6a) so GatewaySettingsService/Registry now resolve it. Checkout online still returns 501 until B8i6d wires handleOnlinePayment.

## Tests
tests/Feature/Payment/MyFatoorahGatewayTest.php (prefix payMf).
