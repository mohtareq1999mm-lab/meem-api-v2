# 0009: Devices and logout

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: a user can be signed in on many devices at once. Each login creates its own named Sanctum token (for example "iPhone", "web").
Endpoints: logout this device, logout all devices, list my active devices. An admin with the right permission can force-logout a user (revokes all that user's tokens).
Why: people use phone and laptop together; the owner gets a way to cut off a lost device.
Alternatives rejected: one session per user (a new login ends the old one); many devices without a device list.
Kept from legacy: password change or reset revokes all tokens.
