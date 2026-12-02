# Glossary

Context: the meem-api-v2 accounts area (who can sign in, what they may do).

## Language

**User**:
A person with a row in the users table, either a **Customer** or an **Admin**. The `type` column says which.
_Avoid_: account, member

**Customer**:
A **User** of type `user` who shops and has **Addresses**.
_Avoid_: client, buyer

**Admin**:
A **User** of type `admin` who signs in through the admin login and acts through **Roles**.
_Avoid_: staff member, operator

**Role**:
A named set of **Permissions** assigned to a **User**.
_Avoid_: group, level

**Permission**:
A single named capability checked on a route, such as `view-activity-log`.
_Avoid_: right, privilege

**Address**:
A saved delivery location belonging to one **Customer**.
_Avoid_: location (reserved for the map point inside an address)

**Guest**:
A shopper without a **User** row who can add to a cart and check out.
_Avoid_: anonymous user

**Activity log**:
The record of who did what, read by **Admins** with the matching **Permission**.
_Avoid_: audit trail, history

**Parity port**:
Moving legacy behavior into the new modules unchanged; improvements wait for Phase 2.
_Avoid_: migration, rewrite
