# Historical Username Release Proposal

Status: Design proposal for future consideration.

## Current behavior

[Username changes](security.md#63-re-authenticated-username-change) update
both the WordPress login (`user_login`) and the public author slug
(`user_nicename`). `Penalis_Author_History` reserves the previous identifiers
using `_penalis_author_history_reserved` and stores their history in
`_penalis_author_history`. A previous author slug serves a `301` redirect to
the writer's current profile. A separate login-only reservation applies when
the old login differs from the old author slug.

`Penalis_Author_History::release()` marks the historical entry as released
and removes its searchable reservation, which also stops the redirect. The
history entry remains. The caller must hold the username advisory lock.
There is currently no admin or writer workflow for release.

## Proposed first phase

Start with individual requests reviewed by an administrator. Limit the first
phase to historical login names with no known use as public author slugs.
Consider opening requests when reservations become a meaningful source of
username conflicts. Keep existing reservations in place by default.

1. A writer requests a specific username. The administrator verifies that it
   is eligible under the current username rules, has a historical reservation,
   and is unused as an active login or author slug. Check the available slug
   history before treating a name as login-only. If its prior use is unclear,
   keep the reservation pending review.
2. On approval, give the requester a limited claim window. Keep the name
   unavailable to everyone else during that window. If the request expires,
   leave the original reservation in place.
3. On confirmation, recheck eligibility, the request, and the reservation,
   then release and assign the name as one atomic change. Reuse the username
   advisory lock and coordinate every supported path that can claim the name,
   including registration, username changes, and native admin account changes.
   A lock only serializes cooperating callers. If assignment fails, preserve
   the previous reservation and allow a safe retry. The existing `release()`
   helper alone does not provide an atomic release-and-assignment operation.
4. Record the username, prior owner and requester IDs, approving administrator,
   reason, and timestamps. Apply the existing account verification and
   username-change safeguards when the requester claims the name.

## Later phase for public author slugs

Once reassigned, an old URL such as `/author/senja/` can open the new owner's
profile even when the link was written about the former owner. The former
owner's articles stay associated with their WordPress user ID.

- Require the prior owner's consent for public slug release and allow an
  administrator to keep a reservation when the URL has important references
  or the reuse would create a material identity risk.
- After approval, stop the old redirect while keeping the slug reserved for
  a transition period. During that period, a neutral page can link to the
  previous owner's current profile. Release and assignment happen only after
  the transition period and the final availability check.
- Purge affected caches under Penalis control. Browsers can retain previously
  cached `301` responses beyond that purge. For future aliases eligible for
  release, consider a temporary `302` redirect with an explicit cache policy.
- Consider a stable public profile URL backed by the writer's ID for links
  that should continue to identify the same author after username changes.

The request channel, claim window, transition period, and protected names
remain policy decisions for a future implementation.
