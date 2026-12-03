# 0032: OTP gateway stack (Twilio Verify, legacy resolution rules)

Date: 2026-12-03. Decided for ticket T9. The owner delegated the T7/T9/T10 package and structure choices to the
legacy source on 2026-12-03 ("always look at the original project's files and choose the best"), so the legacy
files decide and this ADR records what they show.

Decision: port the legacy OTP stack as-is.
- `twilio/sdk` 7.12.0 (legacy's own pin) is installed, and `TwilioGateway` (Twilio Verify V2) is ported line for
  line: `startVerification`, `checkVerification`, `sendSms`, with provider failures returned as
  `Result::providerError` so callers can tell an outage from a rejected code.
- `LocalGateway` (credential-free dev/test fake, inert in production, accepts only `auth.local_otp_code`) and
  `FailingGateway` (production fail-loud placeholder) are ported as-is, with `Result` and `StaticBypass`.
- One container binding resolves `OtpInterface` from `auth.active_otp_gateway`: a missing or broken gateway
  reports, then falls back to `LocalGateway` outside production and to `FailingGateway` in production. Throwing at
  call time keeps the failure inside the endpoint's handling.
- `MessagebirdGateway` is ported as-is even though legacy never installs the MessageBird SDK (it is in no legacy
  composer.json). In legacy that class therefore cannot be constructed and the same fallback applies, so this is
  parity, not a gap; the PHPStan ignore on that file says so.

Config: `config/auth.php` gains the legacy OTP block (`active_otp_gateway`, `local_otp_enabled`,
`local_otp_code`, `master_otp`), and `config/services.php` gains the legacy Twilio and MessageBird credential keys
from `packages/marvel/config/services.php`.

Consequences: with the committed default (`twilio` and no credentials) the container falls back to
`LocalGateway` outside production, exactly as legacy does; production with missing credentials answers the
translated failure instead of silently arming a static bypass.

Alternatives rejected: implementing only the contract and a failing gateway (not parity, SMS would never send);
MessageBird over raw HTTP (legacy has no working MessageBird path to copy).
