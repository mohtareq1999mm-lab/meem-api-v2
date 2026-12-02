# 0017: Guests, guest cart and guest order attachment

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A, confirmed with "yes").

Decision:
- Guest checkout stays and needs no OTP at checkout (as in the legacy API). A guest is identified by the HttpOnly guest cookie.
- At the first login after registering, guest orders placed with the same OTP-verified phone attach to the account automatically.
- The guest cart merges into the account cart at login (as in the legacy API: it uses the guest cookie only, locks both carts, re-validates stock and prices, deletes the guest cart only after commit).
Source of truth in the legacy code: guest cart merge worked at login. Guest order attachment existed as an OTP-gated claim design but was DISABLED (`GUEST_ORDER_CLAIM_ENABLED=false`) and its phone verifier always answered "not verified", so no guest order could be attached in practice. Automatic attachment is therefore NEW behavior, not a port.
Risk accepted: if a guest typed another person's phone at checkout, that person's account will later show that order (name, address, items). Mitigations to design in the Orders module: show only orders that are not yet delivered or are within a recent window, and never expose payment details.
Alternatives rejected: phone match plus same browser; customer confirms each matching order (claim step); OTP at guest checkout.
Open for the Cart and Orders modules: guest tracking and cancellation links keep the legacy rules (tracking link valid for the order lifetime plus 30 days; single-use cancellation link of 24 hours plus OTP).
