# 0010: Registration and verification

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision:
- Required: first name, last name, phone number (unique), password, terms accepted. Optional: email (valid and unique if given), avatar.
- The phone must be verified with an SMS OTP before the first login. The account exists after register but cannot sign in until the code is confirmed. If the SMS fails to send, the account is kept and the client is told to resend.
- Email, if given, is verified later and is not needed to log in.
Why: the phone is the real identity (OTP login, order contact) and this avoids fake numbers.
Alternatives rejected: login right after register with later phone verification; email required instead of phone.
Legacy for comparison: phone required, email optional, OTP sent by email after register, admin login required a verified email.
