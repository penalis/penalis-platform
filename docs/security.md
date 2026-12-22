# Security Model & Authorization

This document describes the threat model, trust boundaries, and server-side
security controls enforced by Penalis Platform.

---

## 1. Reporting a Vulnerability

Report security issues privately to the repository maintainer or the
[Penalis](https://penalis.com) site administrator. Do not open a public issue
for an unpatched vulnerability.

---

## 2. Trust Boundaries

| Boundary | Trusted? | Enforcement |
| --- | --- | --- |
| WordPress core cookie authentication | Yes | Standard WordPress session cookies + `wp_rest` nonce |
| WordPress capability system | Yes, with explicit status layer | Filtered by `user_has_cap` and `map_meta_cap` |
| Browser client / React SPA | **No** | Every capability, status, and ownership rule is enforced server-side |
| Client-supplied `author` ID | **No** | Always derived from the authenticated session (`get_current_user_id()`) |
| Client-supplied `post_status` | **No** | Restricted to `draft` for writers; `publish` is blocked |
| Client-supplied file uploads | **No** | Validated by MIME allowlist and `getimagesize()` content inspection |
| Email link query parameters | **No** | Validated for format, SHA-256 hash match, TTL expiry, and account state |
| Reverse-proxy IP headers | **No** by default | `X-Forwarded-For` is ignored unless `penalis_trust_proxy_headers` is enabled |

---

## 3. Authentication & Session Controls

- **Cookie + Nonce Authentication:** Authenticated REST requests use WordPress
  login cookies and the `wp_rest` nonce sent in `X-WP-Nonce`. No JWTs, API keys,
  or tokens are stored in `localStorage` or `sessionStorage`.
- **Login Gate (`Penalis_Access_Control::block_login` on `authenticate`):**

The native WordPress login and `wp-admin` screens are open to the
`administrator`, `editor`, and `author` roles. An `author` with a standard WordPress
account can publish their own posts in the native editor. The Penalis curation
console continues to require `edit_others_posts`. Penalis-managed accounts are
also subject to the account-state checks below.

An `author` without `edit_others_posts` is redirected to `wp-admin` after
successful dashboard login and when opening the dashboard while signed in.
Password reset links still open the dashboard reset form. Dashboard logout is
processed before the author redirect.

| Account State | Allowed to Sign In? | Allowed to Write? |
| --- | --- | --- |
| Administrator | Yes | Yes (unrestricted) |
| `pending_verification` | Yes (status view only) | No |
| `active` with `_penalis_access_enabled = 1` | Yes | Yes |
| `active` with `_penalis_access_enabled = 0` | No | No |
| `suspended` | No | No |
| Dormant legacy contributor (no status meta) | No | No |
| Legacy contributor with explicit `_penalis_access_enabled = 1` | Yes (Penalis dashboard login) | No |
| `penalis_writer` role with missing status metadata | No | No |

Login failure messages are normalized to a single generic error so attackers
cannot enumerate account existence or status.

- **Immediate Full Session Destruction:** Transitioning an account to
  `suspended` or completing a logged-out password reset
  (`Penalis_Password_Reset`) immediately destroys all active
  `WP_Session_Tokens` for that user.
- **Session Rotation on Signed-In Credential Changes (`Penalis_Account_Status::rotate_sessions_keep_current()`):**
  Signed-in changes to **username**, **email**, or **password** terminate every
  other device while keeping the active browser signed in:
  - **Verified email change (`$reissue_cookie = false`):** Calls
    `WP_Session_Tokens::destroy_others( wp_get_session_token() )`.
  - **Username and password change (`$reissue_cookie = true`):** Reads the
    current session's remember-me duration (`> 3 days`), destroys all old tokens
    (`destroy_all()`), and — when executed inside the account owner's own
    authenticated session — flushes user caches, re-issues a fresh WordPress
    auth cookie (`wp_set_auth_cookie()`), synchronizes
    `$_COOKIE[ LOGGED_IN_COOKIE ]` via a temporary `set_logged_in_cookie` hook
    so same-request nonces bind to the new token, and returns fresh `nonce` and
    `logoutUrl` values to the dashboard SPA (`syncSessionCredentials()`).
- **Password Reset Hardening:**
  - `POST /penalis/v1/password/forgot` accepts an **email address only**
    (`user_email`). Because usernames are public on `/author/<username>/`
    archives, usernames are never accepted as a reset handle.
  - `allow_password_reset` and `POST /penalis/v1/password/forgot` / `reset` share
    `Penalis_Account_Status::is_password_reset_allowed()` (delegating to
    `Penalis_Policy::can_reset_password()` / `can_login()`), so dormant legacy
    contributors and `suspended` accounts cannot reset passwords to regain access.

---

## 4. Layered Authorization Enforcement

Penalis Platform enforces authorization across eight independent layers so a bug
or misconfiguration in one layer cannot expose private content or grant
unauthorized publishing:

1. **Least-Privilege Role Definition (`Penalis_Roles`):** The `penalis_writer`
   role holds only `read`, `upload_files`, `edit_posts`, and `delete_posts` in
   `wp_user_roles`; `publish_posts`, `edit_published_posts`, and
   `delete_published_posts` are explicitly `false` at rest so writers cannot
   publish or delete published content even if the runtime hooks are inactive.
2. **Account Status Check (`Penalis_Account_Status::can_write()`):** Requires
   both `_penalis_account_status === 'active'` and `_penalis_access_enabled === '1'`.
3. **Dynamic Capability Filter (`user_has_cap`):** Strips write capabilities
   from any restricted account that does not satisfy `can_write()`, and ensures
   active non-staff writers never receive `publish_posts`,
   `edit_published_posts`, or `delete_published_posts`.
4. **Meta Capability Mapping (`map_meta_cap`):** Adds `do_not_allow` to:
   - `publish_post` for all writers (writers can never publish directly);
   - `edit_post` when the post is not owned by the writer, is already published,
     or is locked by its editorial state (`pending_review` or `rejected`);
   - `delete_post` when the post or attachment is not owned by the writer, when
     the post is a published article (`publish` status or editorial state
     `published`), or when an attachment is still referenced by any active post
     (`publish`, `pending`, `draft`, `future`, `private` — featured image or
     inline HTML) or avatar (`Penalis_Media_Usage`). For unreferenced own
     attachments whose `post_parent` is a published article, `map_meta_cap`
     remaps `delete_published_posts` to `delete_posts` so writers can still
     clean up unused media; reviewer takedowns are audited and recoverable from
     **Penalis → Karya Terhapus**.
5. **REST Dispatch Guard (`rest_pre_dispatch`):**
   - Blocks restricted users from administrative core routes (`/wp/v2/users`,
     `/wp/v2/settings`, `/wp/v2/plugins`, `/wp/v2/themes`, `/wp/v2/pages`,
     `/wp/v2/templates`, `/wp/v2/menus`, `/wp/v2/widgets`, etc.), allowing only
     `GET /wp/v2/users/me` and `GET /wp/v2/block-types`.
   - Blocks cross-writer reads of single posts and media items by ID (`404`).
   - Refuses `DELETE /wp/v2/posts/<id>` on a published article with
     `penalis_published_delete_denied` (403) instead of a generic capability
     error, so the writer knows to contact a reviewer.
   - Blocks non-allowlisted write routes and verifies media parent ownership
     before upload processing begins. For `#KalimatHariIni`, active writers are
     allowlisted exclusively for `POST /penalis/v1/quotes` and
     `POST`/`PUT`/`PATCH`/`DELETE /penalis/v1/quotes/me`;
     `DELETE /penalis/v1/quotes/{user_id}` is refused for writers at
     `rest_pre_dispatch` (`penalis_rest_forbidden`) as well as by
     `require_reviewer()`.
5. **REST Post & Media Insert Filters (`rest_pre_insert_post`, `rest_pre_insert_attachment`):**
   - Forces `post_author` to the authenticated session user.
   - Refuses `status: publish` (`403 penalis_publish_forbidden`).
   - Refuses edits to articles where `Penalis_Editorial_Workflow::can_writer_edit()`
     is false.
   - Rejects privileged post fields (`sticky`, `password`, `meta`, `template`).
   - Verifies that `featured_media` belongs to the authenticated writer.
6. **Core Insert Data Guard (`wp_insert_post_data`):** Last-line defense that
   downgrades any non-draft status (`publish`, `future`, `private`) to `draft`
   if triggered by a writer outside the administrator approval workflow.
7. **List Query Forcing (`rest_post_query`, `rest_attachment_query`):** Forces
   `author = get_current_user_id()` on post and media collection queries for
   restricted users.
8. **Upload Content Validation (`wp_handle_upload_prefilter`):** Restricts
   writer uploads to `image/jpeg`, `image/png`, `image/gif`, and `image/webp`,
   and inspects file headers via `getimagesize()` to block renamed scripts or
   SVG payloads.

---

## 5. Editorial Workflow Security Invariants

- **Publication is Reviewer-Only:** Only `Penalis_Editorial_Workflow::apply()`
  with action `approve` by a user satisfying `Penalis_Editorial_Policy::can_review()`
  (`edit_others_posts`, held by administrators and editors) can transition a
  writer submission to `publish`. Writers never hold that capability.
- **Account Management is Administrator-Only:** The **Penulis Penalis** screen is
  read-only for editors. `Penalis_Admin::handle_account_action()` and
  `Penalis_Admin::save_default_avatar()` require `list_users` and
  `manage_options` respectively and answer `403` otherwise, so a forged request
  from an editor is refused even though the screen itself is reachable.
- **Published Articles are Immutable to Writers:** `Penalis_Editorial_Policy::effective_state()`
  reconciles stored `_penalis_editorial_state` against WordPress `post_status`.
  Any post with `post_status === 'publish'` is treated as `published` regardless
  of post meta, preventing writers from editing live articles.
- **Per-Post Advisory Lock for Review Decisions:** `Penalis_Editorial_Workflow::apply()`
  acquires a MySQL advisory lock (`GET_LOCK`, 5-second timeout) per post via
  `Penalis_Account_Status::with_advisory_lock()`, re-reads the post and
  `_penalis_review_cycle` inside the lock, and rejects stale or concurrent
  decisions (`penalis_editorial_denied` or `penalis_editorial_busy`).
- **Serialized Notification Writes:** `_penalis_notifications` is one serialized
  user-meta array, so `Penalis_Editorial_Notifications::record_for_user()` and
  `mark_read()` run their read-modify-write cycle inside a per-recipient MySQL
  advisory lock and re-read the list after the lock is granted. Without it, two
  concurrent submissions for the same reviewer (or a read receipt racing an
  incoming notification) would write back a stale snapshot and silently drop an
  entry whose email had already been sent.
- **IDOR & Information Disclosure Prevention:**
  - `GET /penalis/v1/articles/{id}` and `GET /penalis/v1/articles/{id}/review`
    return `404 penalis_not_found` (never `403`) when accessed by another
    writer, avoiding existence leaks.
  - Editorial notifications (`_penalis_notifications`) and transactional emails
    are strictly recipient-scoped (`can_receive_notification()`) and never
    include private `post_content`.
- **`#KalimatHariIni` Safeguards (`Penalis_Daily_Quotes`):**
  - **Plain-Text & Length Enforcement:** Server-side `Penalis_Policy::normalize_daily_quote()`
    strips all HTML tags, collapses horizontal whitespace, removes blank lines,
    and rejects submissions exceeding `200` UTF-8 characters or `3` lines.
  - **Per-User Advisory Lock & Rolling Quota:** Publish, update (edit), and
    delete operations acquire `GET_LOCK('penalis_daily_quote_' . $user_id)` so
    concurrent requests cannot bypass the single-active-quote check or the
    rolling 3 publishes/edits per 24 hours limit (`_penalis_daily_quote_publishes`).
    Editing preserves original `created_at` and `expires_at` (preventing timer
    extensions or public feed bumping), and deleting an active quote never
    restores used quota slots.
  - **Immediate Suspension & Role Separation:** Active quotes are only returned
    while `Penalis_Account_Status::can_write()` holds, so suspending a writer
    hides their quote immediately. Staff moderation (`DELETE /penalis/v1/quotes/{user_id}`
    and `admin-post.php?action=penalis_delete_quote_action`) requires
    `edit_others_posts`, nonce verification, and a sanitized plain-text removal
    reason (1–300 characters); deleting records a dashboard-only `quote_removed`
    notification (never emailing quote text or bypassing privacy boundaries). The
    public `/kalimat-hari-ini/` page never exposes a moderation nonce or delete
    control.
- **Public Share Card Payloads (`Penalis_Article_Share`, `Penalis_Author_Archive`):**
  - Embedded `<script type="application/json">` payloads for published articles
    and author profiles are encoded with `JSON_HEX_TAG | JSON_HEX_AMP` to prevent
    script-tag breakout, and `Penalis_Article_Share` strictly refuses non-`post`
    or non-`publish` records so drafts, pending reviews, and private posts can
    never be serialized into public markup. Reader-highlighted quote text from
    `src/share-card/selectionShare.ts` is rendered strictly through Canvas 2D
    `fillText()` and `textContent`/clipboard (never injected into `innerHTML`).
    Bundled brand fallback assets (`brandLogoUrl`, `brandIconUrl`) are
    normalized to same-origin URLs via `Penalis_Dashboard::ensure_same_origin_url()`,
    while Media Library assets (featured covers, custom brand attachments, and
    avatars) preserve their configured media origin (such as CORS-enabled R2)
    and are loaded with `crossOrigin = 'anonymous'` so Canvas 2D export never
    taints or leaks cross-origin credentials.
- **Post Reactions & Views Abuse Controls (`Penalis_Reactions`, `Penalis_Views`):**
  - Public endpoints (`POST /penalis/v1/posts/{id}/reaction` and
    `POST /penalis/v1/posts/{id}/view`) strictly require a published `post`
    record (`404 penalis_not_found` for drafts, pending reviews, or other post
    types) and enforce proxy-aware per-IP rate limits (`post_reaction_ip`,
    `post_view_ip`).
  - Reaction mutations run inside a per-post MySQL advisory lock so concurrent
    toggles cannot drift counts below zero. View beacons reject empty/bot User
    Agents and browser prefetch/prerender probes (`Sec-Purpose`, `Purpose`,
    `X-Purpose`, `X-Moz`) and optionally exclude logged-in staff visits.
  - Manual count overrides (REST `PUT/PATCH`, Block Editor sidebar, Classic
    Editor meta box, and `/wp-admin/edit.php` Quick Edit) require
    `manage_options` (administrators only) plus nonce verification.
- **Table of Contents (`Penalis_Toc`):**
  - All extracted heading labels and generated lowercase anchor IDs are escaped
    with `esc_html()` / `esc_attr()` when rendered, and the per-post
    `_penalis_toc_disabled` meta key is registered with an `edit_post`
    `auth_callback` and strict `'1'`/`'0'`/`''` sanitization.

---

## 6. Verification Codes & Credential Changes

### 6.1 Purpose-Bound Email Codes (`Penalis_Otp`)
Used for email verification, legacy contributor activation, and email address
changes:
- **Entropy & Format:** Six digits from `random_int()`, including leading zeros.
  The code space is only one million values, so it is never treated as a bearer
  secret.
- **Storage:** Only an HMAC-SHA-256 digest is stored in user meta. The digest
  binds the challenge ID, purpose, user ID, destination address, source address,
  expiry, and code, and is keyed with `wp_salt( 'auth' )` so a database leak
  cannot be brute-forced offline.
- **Opaque Locator:** The `challenge_id` is a 43-character random string. It is
  an index, not a secret: the code is the proof.
- **Expiry & Attempts:** 10-minute TTL, maximum 5 attempts per challenge, single
  use. A new challenge invalidates the previous one.
- **Purpose Binding:** A registration code cannot confirm an email change, and
  an email-change code cannot activate an account.
- **Concurrency:** Issuance, attempt counting, and consumption run inside a
  MySQL advisory lock (`GET_LOCK` via `Penalis_Account_Status::with_advisory_lock()`),
  so parallel requests cannot exceed the attempt budget or consume a code twice.
  The lock is scoped per account (`Penalis_Otp::lock_key()`), because failure
  counters and issue budgets are shared across purposes; unresolved requests
  fall back to a purpose-scoped anonymous lock. Unrelated writers no longer
  wait behind one another.
- **Issuance Budgets:** 60-second resend cooldown plus 5 issues/hour and 10
  issues/day per account and per address, and 20 issues/hour per IP. Budgets
  survive replacement challenges, so resending cannot reset the limit.
- **Cumulative Failure Lock:** After 30 failed codes for an account (across all
  purposes) the account is locked: no code is accepted and no new code is
  issued until an administrator resends from **Penulis Penalis**, which clears
  the counter. The counter is also cleared by a successful verification.
- **Busy Server:** If the serialization lock cannot be acquired within the
  timeout the endpoint answers `503 penalis_busy` rather than "invalid code", so
  a busy server is never mistaken for a wrong code.
- **Owner Binding Before Counting:** Email-change challenges accept an expected
  owner ID and reject a mismatch before the attempt counter is touched, so a
  foreign session cannot burn another account's attempt budget.
- **State Clearing:** Any account status transition clears pending challenges,
  so a code issued before a suspension cannot be replayed afterwards.
- **No Bearer Links:** Verification emails contain only the code. There is no
  confirmation URL, so mail scanners cannot consume anything.

### 6.2 Verified Email Address Change
- Requires current password re-authentication (`POST /penalis/v1/account/email`).
- Stores candidate email in `_penalis_email_change_new_email` and sends the
  six-digit code exclusively to the **new** email address.
- Confirmation is signed-in only and bound to the requesting account, so a
  stolen code cannot move another account.
- Re-checks email uniqueness upon confirmation (`POST /penalis/v1/account/email/confirm`),
  updates `user_email`, terminates sessions on other devices while keeping the
  active browser signed in
  (`Penalis_Account_Status::rotate_sessions_keep_current( $user_id, false )`),
  and sends a security alert to the **previous** email address.
- Direct edits to `user_email` via profile updates are reverted by
  `Penalis_Access_Control::prevent_direct_email_change()`.

### 6.3 Re-Authenticated Username Change
- Requires current password re-authentication (`POST /penalis/v1/account/username`).
- Validates strict username format (`3–50` lowercase ASCII alphanumeric, `_`,
  or `-`; no dots; never silently normalized).
- Executes inside a MySQL advisory lock
  (`GET_LOCK('penalis_login_' . md5($wpdb->users))` via
  `Penalis_Account_Status::with_advisory_lock()`) to prevent race conditions on
  `user_login` and `user_nicename`.
- Records the old slug in `_penalis_author_history` (serving a 301 redirect for
  old author archive URLs) and `_penalis_author_history_reserved` (blocking
  other users from claiming the old username).
- Clears user caches, rotates sessions via
  `Penalis_Account_Status::rotate_sessions_keep_current( $user_id, true )`
  (destroying all other sessions and re-issuing a fresh auth cookie plus
  session-bound `nonce`/`logoutUrl` when performed from the owner's active
  browser), and emails a security notice.

### 6.4 Registration Collisions & Duplicate Handling
- **Public Identifiers vs. Private Handles:** Usernames are public identifiers
  (author archives, public profiles) and are validated for availability
  immediately. Conflicting or reserved usernames return `400 penalis_registration_invalid`
  with a direct field error (`user_login`), avoiding dead-end registration states.
- **Email Anti-Enumeration:** Candidate email addresses enforce anti-enumeration:
  an attempt to register with an already-registered email returns the exact same
  generic challenge response shape as a new registration.
- **Account-Aware Dispatched Notices:**
  - Active / Standard accounts: Dispatches `duplicate_notice` to the stored
    email address advising the owner to sign in or reset their password.
  - Legacy contributor accounts: Dispatches `legacy_register_notice` advising the
    owner that their literary works are safely linked to their pre-existing
    contributor profile, providing a direct link to the self-service activation
    flow (`?penalis_activate=1`).
- **Abuse Throttling:** Outgoing duplicate and legacy notices are throttled per
  user to at most one per hour (`penalis_dup_notice_<id>`) so high-volume
  registration attempts cannot turn the site into an email spam vector.

---

## 7. Rate Limits & Abuse Controls

Hybrid atomic rate limits (`Penalis_Rate_Limiter` — object cache `wp_cache_add()`/`wp_cache_incr()` with Redis in production; MySQL `GET_LOCK()` fixed-window transient fallback locally):

| Operation | Scope | Limit |
| --- | --- | --- |
| Registration | Per IP | 5 / hour |
| Duplicate / legacy notice | Per target user | 1 / hour |
| Verification code confirm | Per IP | 20 / hour |
| Verification code issue | Per account / Per address / Per IP | 5 / hour, 10 / day, 5 / hour, 20 / hour, with a 60-second cooldown |
| Verification code failures | Per account (cumulative) | Locked after 30 failed codes until administrator unlock |
| Legacy activation request | Per IP / Per email | 5 / hour per IP, 3 / hour per email |
| Legacy activation confirm | Per IP | 10 / hour |
| Password forgot request | Per IP / Per account | 5 / hour per IP, 3 / hour per account |
| Password reset submit | Per IP | 10 / hour |
| Password change (Settings) | Per user | 5 / hour |
| Email change request | Per IP / Per user | 5 / hour per IP, 3 / hour per user |
| Email change confirm | Per IP | 10 / hour |
| Username change | Per IP / Per user | 5 / hour per IP, 3 / hour per user |
| Tag creation | Per user | 30 / hour |
| Media deletion | Per user | 60 / hour |
| Post reactions (Like / Dislike) | Per IP | 60 / hour |
| Post view beacon | Per IP | 120 / hour |

Every value above is a **default**. An administrator can change the attempts and
the window per action at **Pengaturan → Batas Percobaan**
(`Penalis_Rate_Limiter::actions()`). A value outside the accepted range falls
back to the default instead of being clamped: a mistyped `0` must not silently
become "one attempt per hour", and a mistyped `99999` must not disable the
limiter. Call sites never pass numbers — they call `guard()` / `register()`, so
a new limit applies everywhere at once.

Because a wrong number here can lock writers out, the screen carries a warning
banner and a **Kembalikan ke Default** action. The reset deletes the option
rather than rewriting the numbers, so there is no second copy to keep in sync,
and it deliberately leaves the trusted proxy list alone — that list describes
the network the site runs on, not a tuning value.

Every change is attributed: `penalis_rate_limits_audit` stores the acting user,
the time, and **only the values that moved** (`5 → 8 percobaan`), because after
a lockout the question is "who raised this and to what", not a copy of the
eleven rows that stayed the same. Saving without changes writes no entry, and a
reset records the values that were replaced.

#### Client IP resolution behind a proxy

Limits key on the client address, so the address has to be right.

- **`REMOTE_ADDR` is the only value a client cannot forge.** It is the default
  answer and the fallback for every other case.
- **The proxy list is the permission slip.** Proxy headers are read only when
  the immediate peer is in `penalis_trusted_proxies` (addresses or CIDR). Without
  that check, anyone could send `X-Forwarded-For: 1.2.3.4` and choose their own
  rate-limit bucket — or pin someone else's.
- **`X-Forwarded-For` is read right to left.** The rightmost entries are the hops
  your own infrastructure appended; everything further left is client-supplied.
  The walk returns the first address that is not itself a trusted proxy.
- **`CF-Connecting-IP` wins when the peer is trusted**, because Cloudflare states
  the client address directly and there is nothing to parse.
- **An unusable address becomes `unknown`**, which means every such request
  shares one bucket. The settings screen prints the detected address next to the
  proxy list, so a misconfiguration is visible instead of silent.
- **Legacy escape hatch:** `penalis_trust_proxy_headers` still forces header
  reading when no list is configured. It is only safe on a host that strips
  inbound `X-Forwarded-For`; prefer the list.


### 7.1 Email Template Security & Secret Preservation
- **Capability Isolation:** Viewing and saving email templates requires
  `manage_options` (`Penalis_Email_Settings::can_manage()`). Editors and writers
  receive a `403` response.
- **CSRF Protection:** All template mutation requests are guarded by WordPress
  nonces (`check_admin_referer( 'penalis_save_email_settings' )`).
- **Mandatory Placeholder Safety Net:** Critical tokens (`{kode_otp}`,
  `{link_reset_password}`, `{link_review_admin}`, `{link_editor}`,
  `{link_aktivasi}`) cannot be omitted. If removed by an administrator, they
  are automatically appended during save and verified again during message
  rendering before dispatch.
- **Link & HTML Sanitization:** Content in `Penalis_Email_Template` is escaped
  before rendering. Markdown links (`[text](url)`) strictly reject unsafe
  schemes (e.g. `javascript:`, `data:`) and only permit `http`, `https`, or
  `mailto` URLs.

### 7.2 Cloudflare Turnstile Integration (`Penalis_Turnstile`)

Penalis Platform integrates optionally with the third-party **Simple Cloudflare
Turnstile** plugin so administrators can enable CAPTCHA protection on
`/dashboard/` auth screens from the existing Turnstile settings page without
duplicating API keys:

- During dashboard form authentication, the `penalis_dashboard_login_in_progress`
  filter returns true so Penalis Login can record the entry point independently
  of the browser referrer or the account role.
- **Option Mapping:** `cfturnstile_login` controls dashboard login (`LoginForm`);
  `cfturnstile_register` controls writer registration (`RegistrationForm`) and
  legacy activation (`ActivateForm`); `cfturnstile_reset` controls forgot/reset
  password (`ForgotForm` and `ResetPasswordPage`). Sites can override per-form
  behavior with the `penalis_turnstile_enabled` filter.
- **Single-Use Token Safety on Login:** `Penalis_Dashboard::handle_login_post()`
  validates `$_POST['cf-turnstile-response']` via `Penalis_Turnstile::verify()`
  before calling `wp_signon()`, and unconditionally enables the
  `cfturnstile_wp_login_checks` bypass filter during `wp_signon()` so Simple
  Cloudflare Turnstile's `authenticate` hook does not re-verify an already
  consumed token. The bypass must stay unconditional: that `authenticate` hook
  runs on every `wp_signon()` call, so tying it to the dashboard CAPTCHA switch
  would block dashboard logins whenever the switch is off.
- **Dashboard-Only Kill Switch:** `Penalis → Pengaturan → Keamanan` stores
  `penalis_dashboard_captcha_enabled` (`1`/`0`). When it is `0`,
  `Penalis_Turnstile::is_enabled_for()` returns `false` for every dashboard
  context, so the widget, the script enqueue, and server-side verification are
  all skipped together. Penalis never writes `cfturnstile_login`,
  `cfturnstile_register`, or `cfturnstile_reset`, so `wp-login.php`, native
  registration, and native password reset keep their protection. Every switch
  change records the actor and timestamp in
  `penalis_dashboard_captcha_audit`, and a non-dismissible warning stays on the
  settings screen while the switch is off.
- **REST Endpoints:** `POST /penalis/v1/registration`,
  `POST /penalis/v1/legacy/activate`, `POST /penalis/v1/password/forgot`, and
  `POST /penalis/v1/password/reset` accept and verify `cf_turnstile_response`
  before executing account or email operations.
- **Graceful Degradation:** All calls to `cfturnstile_*` helpers are guarded by
  `function_exists()`. When Simple Cloudflare Turnstile is inactive, missing
  keys, marked `cfturnstile_tested === 'no'`, whitelisted via
  `cfturnstile_whitelisted()`, or in `allow` failover mode, `Penalis_Turnstile`
  disables the widget and falls back to Penalis's built-in rate limiter and
  honeypot.

---

## 8. Production Operational Recommendations

1. **HTTPS Everywhere:** Serve the entire site and `/dashboard/` over HTTPS so
   WordPress authentication cookies and REST nonces are encrypted in transit.
2. **SMTP Delivery:** Configure a reliable transactional SMTP provider and
   monitor `_penalis_last_email_failed_at` badges in **Penalis → Penulis Penalis**.
3. **Cache Exclusions:** Exclude `/dashboard/*` and `/wp-json/penalis/*` from
   CDN and full-page caches. The plugin sends `Cache-Control: private, no-store`
   and `X-Robots-Tag: noindex`, which reverse proxies must honor.
4. **WAF / Edge Rate Limiting:** `Penalis_Rate_Limiter` counters operate per
   WordPress instance/object-cache store; pair them with Cloudflare or Nginx rate
   limiting on public authentication endpoints in production.

