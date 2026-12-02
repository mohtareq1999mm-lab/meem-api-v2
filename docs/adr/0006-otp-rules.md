# 0006: OTP rules

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option B, plus his own choice on the test code).

Decision:
- 6-digit numeric code, expiry 5 minutes (legacy was 2), one active code per user.
- 5 wrong attempts lock that phone or email for 15 minutes.
- Send and verify use a fail-closed limiter: if the limiter store fails, the request is denied.
- "Send OTP" always answers success, so nobody can learn which phones are registered.
- OTP login token lasts 7 days.
- The static test code stays enabled in every environment except `production` (owner's explicit choice, over the recommendation to limit it to local and testing).

Consequences and risk (recorded on purpose):
- Staging and any other non-production environment accept the static code for any account. Anyone who can reach such an environment and knows the code can log in as any user there. Staging must therefore never hold real customer data or real phone numbers, and must not be publicly reachable with production-like data.
- The code value comes from an environment variable and is never committed. The app refuses to boot if `APP_ENV=production` and the static code is enabled.
Alternatives rejected: static code off unless explicitly enabled; 2-minute expiry.
