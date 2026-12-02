# 0004: Customer login methods

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: customers can sign in with password, SMS OTP and social login (Google and Facebook), as in the legacy API.
The static test OTP code exists only when `APP_ENV` is not `production` and is off unless explicitly enabled.
Open: the owner says Facebook login did not work in the legacy system. Whether Facebook stays in scope is being confirmed (see the Facebook finding in the grill notes). Until confirmed, the design keeps providers behind one interface so Facebook can be dropped without touching the rest.
Alternatives rejected: password + OTP only; password only.
