# 0005: One SMS gateway interface, Twilio Verify only

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: OTP messages go through one `OtpGateway` interface. Twilio Verify is the only real provider. A fake gateway is bound in tests. The legacy MessageBird and "local" gateways are not ported.
Why: least code to secure and test. The other providers were configuration options in the legacy API.
Alternatives rejected: Twilio + MessageBird; a regional provider (can be added later behind the same interface).
Consequence: invalid gateway configuration fails loudly at boot or first use, never silently falls back to a static code.
