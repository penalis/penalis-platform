# AGENTS.md — Penalis Platform

Orientation for any AI agent working on **Penalis Platform**. Read this file
first; it explains what the product is, why it exists, how the code is
organised, and which rules must not be broken. Deeper reference documentation
lives in [`docs/architecture.md`](docs/architecture.md),
[`docs/rest-api.md`](docs/rest-api.md), [`docs/security.md`](docs/security.md),
and [`docs/development.md`](docs/development.md).

Language convention: **code, comments, documentation, commit messages, and this
file are English. User-facing copy in the dashboard, admin screens, and emails
is Indonesian, hardcoded** (except for familiar technical terms and digital
publishing phrases that are retained in English, such as *login*, *logout*,
*dashboard*, *password*, *link*, *featured image*, *publish*, *draft*,
*review*, *submit*, *read-only*, *upload*, *download*, *views*, *likes*,
*Like/Dislike*, *Table of Contents*, etc.). Penalis is an
Indonesian community; the writers read Indonesian, the developers read English.
The one deliberate exception is the **Simple Cloudflare Turnstile plugin status**
card on **Penalis → Pengaturan → Keamanan** (heading, description, row labels,
values, and the link to the third-party settings page): it reports third-party
plugin state, so it is written in English inside an otherwise Indonesian screen.
Do not translate it back.

---

## 1. What Penalis is

Penalis (Penalis Komunitas Seni) is an Indonesian community for *karya seni
tulis* — literary writing: essays, short prose, poetry, reflections. The
community publishes member-submitted work on its blog, **penalis.com**.

The product is not "a generic WordPress site". It is a **curated publishing
pipeline for a literary community**: people who write want to be read, and the
site's job is to get their work from draft to published without friction while
keeping writer accounts verified and article submissions curated by human
administrators.

Everything in this repository exists to serve that pipeline. When a change makes
writing or reviewing slower, less pleasant, or less trustworthy, it is wrong
even if it is technically correct.

---

## 2. The problem this plugin solves

### 2.1 How contributions worked before this plugin

1. A visitor filled in an Elementor form on `/submit-karya-tulis` with their
   name, username, email, bio, profile photo, article title, category, tags, and
   article body.
2. The form emailed everything to the administrator.
3. The administrator manually created a `contributor` account in `wp-admin`
   with no password, then manually re-typed the article and set the post author
   so it appeared under `/author/<username>/`.

### 2.2 How it works with Penalis Platform

The plugin replaces manual account and post entry with a self-service writer
dashboard (**`/dashboard/`**, a React SPA — deliberately *not* `wp-admin`) paired
with a centralized curation console in `wp-admin` (**Penalis**), accessible to
administrators and editors:

```text
register -> verify email -> active writer -> write draft in /dashboard/ -> submit for review -> admin approves & publishes
```

- Anyone can register while **Penalis → Pengaturan → Pendaftaran** is open
  (`penalis_registration_enabled`, default `1`). Closing it never touches
  existing accounts, and the legacy activation, login, and password reset flows
  keep working.
- Once the writer verifies their email address, their account immediately
  becomes `active` (`penalis_writer` role, `_penalis_access_enabled = 1`) —
  no administrator account approval is required.
- Registration and `/dashboard/?view=profile` include an optional **Username
  Instagram** field (`_penalis_instagram`, normalized bare handle) for internal
  Senator visibility in `wp-admin` and Dashboard Senator review screens.
- Administrators manage writer accounts (including suspending/reactivating and
  viewing Instagram handles) under **Penalis → Penulis Penalis** and review
  submitted articles under **Penalis → Review Karya Tulis** (with a unified
  overview at **Penalis → Ringkasan**).
- Active writers use `penalis_writer` accounts for writing and account tasks in
  `/dashboard/`. The dashboard also offers the
  [onboarding checklist](docs/architecture.md#726-writer-onboarding-checklist-onboardingcardtsx-onboardingts-post-accountonboardingdismiss)
  and the [optional event announcement](docs/architecture.md#724-optional-penalis-event-bridge-penalis_dashboardopen_event_announcement-openeventbannertsx).
- [#KalimatHariIni](docs/architecture.md#719-ephemeral-kalimathariini-penalis_daily_quotes)
  gives active writers an expiring social note and Senators a moderation flow.
- [Shareable Social Cards](docs/architecture.md#720-shareable-social-cards-penalis_article_share-srclibsharecardts)
  serve profiles, quotes, articles, reader-selected excerpts, and Story-only
  [Penalis Wrapped](docs/architecture.md#728-penalis-wrapped-penalis_writer_recap-recapviewtsx-get-recap)
  annual publishing recap cards.
- The built-in reading and engagement utilities cover
  [views](docs/architecture.md#76-built-in-post-views-counter-penalis_views--atlas-compatibility),
  [reactions](docs/architecture.md#721-built-in-post-reactions-penalis_reactions),
  [table of contents](docs/architecture.md#722-built-in-table-of-contents-penalis_toc),
  [featured image fallback](docs/architecture.md#723-built-in-default-featured-image-penalis_default_thumbnail),
  and [avatar storage and legacy migration](docs/architecture.md#73-standalone-avatar-storage).
- Staff — administrators and editors, called **Senator** in user-facing copy —
  may also open `/dashboard/` in a curation mode: the REST account guard accepts
  `edit_others_posts`, the shell renders **Dashboard Senator** with a role chip,
  the navigation is the curation set (Ringkasan, Review Karya, Kalimat Hari Ini,
  Notifikasi, Pengaturan), and both the review queue and `#KalimatHariIni`
  moderation are worked in place. They never gain writer capabilities
  (`canWrite` stays `false`), and the writer views (Daftar Karya, editor, Media,
  Profil) are not rendered at all rather than shown disabled.
- **No hybrid accounts.** Penalis policy is that a staff account never writes.
  A staff member who wants to publish logs out and signs in with their own
  writer account. `Penalis_Policy::dashboard_role()` resolves staff before
  writer, so an account that somehow carries both capabilities is still treated
  as staff, and the SPA mirrors that rule in `resolveDashboardRole()`.
- Pre-plugin contributors use **"Aktifkan akun penulis lama"** to verify their
  stored email, set a first password, and immediately become `active` while
  keeping their existing user ID, authored posts, and author archive URL.

---

## 3. Product principles

1. **Writing and reviewing experience first.** Layout, typography, confirmation
   dialogs, keyboard behaviour, and loading states matter as much as
   correctness.
2. **The server is the authority.** Anything the browser sends is untrusted:
   author, status, ownership, capabilities, markup. Client validation exists for
   fast feedback only.
3. **Non-destructive by default.** Activation, upgrade, and uninstall never
   delete users, posts, media, or taxonomy terms. Data removal on uninstall is
   strictly opt-in.
4. **No silent data loss.** Never rewrite a writer's content behind their back.
   When markup cannot be represented by the toolbar, preserve it via raw HTML
   mode.
5. **One job per screen, obvious next action.** Both pending writers in
   `/dashboard/` and administrators in `wp-admin` must always see the current
   state and available actions clearly.
6. **Boring, legible technology.** WordPress core APIs, React 19, Vite, TipTap,
   plain CSS with shared design tokens, and externalized admin CSS/JS
   (`assets/`). No exotic dependencies (no Tailwind, CSS Modules, or
   CSS-in-JS).
7. **Accessibility is part of UX.** Real `<label>` elements, `aria-describedby`
   on errors, visible focus, focus trapped in dialogs (`Dialog.tsx`,
   `ConfirmDialog.tsx`, and `assets/js/admin-review.js`), and inline SVG icons
   instead of emoji.

---

## 4. Domain model summary

### 4.1 Account statuses (`Penalis_Account_Status`, `Penalis_Policy`)

Use the [account lifecycle model](docs/architecture.md#3-account-lifecycle-model)
for status transitions, sign-in eligibility, and legacy conversion.

### 4.2 Editorial workflow (`Penalis_Editorial_Policy`, `Penalis_Editorial_Workflow`)

Use the [editorial state mapping](docs/architecture.md#41-editorial-states--post-status-mapping)
and [transition table](docs/architecture.md#42-transition-rules--invariants).
`Penalis_Editorial_Policy::effective_state()` reconciles editorial state with
the WordPress post status.

Invariants that must never be broken:
- Only a reviewer `approve` action (`edit_others_posts`, held by administrators
  and editors) may publish a writer submission.
- Writers cannot edit published articles (`post_status = publish`), under-review
  articles (`pending_review`), or rejected articles (`rejected`).
- Administrators may edit posts directly in `wp-admin` at any time.
- Normalize outbound links only on submit, resubmit, and approval of a recorded
  writer submission. Direct WordPress publication and posts without a recorded
  writer submission stay outside this rule.
- Reviewer decisions acquire a per-post MySQL advisory lock (`GET_LOCK`) and
  verify `expected_cycle` so concurrent admin decisions cannot collide.
- Drafts, pending submissions, review feedback, review history, and
  notifications are visible only to the article owner and reviewer
  administrators (`404 penalis_not_found` to other writers).

---

## 5. Architecture & file map

```text
penalis-platform.php        Plugin header, constants, autoloader registration, activation hooks
uninstall.php               Opt-in cleanup only
includes/                   PHP classes (Penalis_ prefix, one concern per file) and compatibility shims
includes/autoload.php       Static class map shared by the plugin and PHP test runner
includes/account/           Account access, registration, verification, recovery, and identity changes
includes/admin/             WordPress admin menus, dashboard widget, curation screens, and analytics
includes/blog-utils/        Views, PVC compatibility, reactions, TOC, avatars, and featured image fallback
includes/community/         Writer dashboard, author pages, daily quotes, writer guide, and article sharing
includes/core/              Plugin lifecycle, configuration, policies, roles, dates, and rate limiting
includes/editorial/         Editorial workflow, notifications, article takedowns, revisions, and media usage
includes/email/             Transactional email delivery, templates, settings, and logs
includes/rest/              REST API facade, route controllers, and serializers
includes/settings/          Site settings shell, panels, and save handlers
assets/                     Standalone WordPress assets
templates/                  WordPress wrappers and server-rendered pages
src/                        React entry points, shared modules, and share-card entry point
build/                      Generated Vite assets and manifest (gitignored)
tests/                      Plain-PHP suites, runner, and WordPress stubs
docs/                       Developer documentation
readme.txt                  WordPress plugin readme and changelog
```

See the [repository structure](docs/architecture.md#2-repository-structure)
for the asset, template, and source file map.

- **Admin screens:** Use the [wp-admin screen reference](docs/architecture.md#5-wordpress-admin-console)
  for menu slugs and capabilities. Add site-wide settings through
  [`Penalis_Settings::tabs()`](includes/settings/class-settings.php) and use
  [`Penalis_Config`](includes/core/class-config.php) for shared configuration.
  Keep admin styles in `assets/css/admin.css` and confirmation logic in
  `assets/js/admin-review.js` (`createModalController()`). Use
  `Penalis_Admin::render_confirm_modal()`, `format_menu_label()`, and
  `resolve_asset_meta()` for shared admin UI.
- **Frontend styling:** Follow the
  [frontend CSS architecture](docs/architecture.md#77-frontend-css-architecture).
  Use CSS `@import` inside the entry stylesheet for shared CSS. WordPress
  enqueues the CSS listed for each entry in the Vite manifest.
- **Shared PHP helpers (reuse instead of duplicating):**
  - **Vite & SPA mounting:** Reuse the
    [manifest and asset helpers](docs/architecture.md#71-vite-instead-of-wordpressscripts)
    on `Penalis_Dashboard`.
  - **Clean article excerpts (`Penalis_Article_Share`):** Use
    `Penalis_Article_Share::clean_excerpt()` whenever producing plain-text post
    excerpts (single-post share payloads, author archive cards, and REST article
    summaries) so `<br>` and block boundaries become spaces instead of gluing
    poetry lines together.
  - **MySQL advisory locks (`Penalis_Account_Status`):** Use
    `Penalis_Account_Status::with_advisory_lock()` (used by `Penalis_Otp`,
    `Penalis_Username_Change`, `Penalis_Editorial_Workflow`,
    `Penalis_Editorial_Notifications`, `Penalis_Daily_Quotes`, and
    `Penalis_Reactions`) so `GET_LOCK` and `RELEASE_LOCK` stay paired in a
    `try / finally` block.
  - **Editorial queries & counts (`Penalis_Editorial_Workflow`):** Use
    `state_query_clauses()` and `count_matching_posts()` in both REST and
    `wp-admin` list/count queries.
  - **Account eligibility & session rotation (`Penalis_Account_Status`):** Use
    `can_change_email()`, `can_change_username()`, `is_password_reset_allowed()`,
    and `rotate_sessions_keep_current()` (for signed-in credential changes so
    other devices sign out while the active browser receives a synchronized
    auth cookie, REST `nonce`, and `logoutUrl`).
  - **Transactional emails (`Penalis_Emails`, `Penalis_Email_Settings`):** Use
    `Penalis_Emails::send_template()` for template resolution, user-meta failure
    tracking, and `wp_mail()` dispatch, and `Penalis_Email_Settings::otp_definition()`
    for OTP email template definitions.
  - **Editorial notification dispatch:** `Penalis_Editorial_Workflow::apply()`
    fires `penalis_editorial_action` once; the default listener is registered by
    `Penalis_Editorial_Notifications::init()`. Never add a direct listener call
    beside the hook — that made delivery depend on third-party hook state.
  - **OTP serialization:** All OTP issue/consume operations take
    `Penalis_Otp::lock_key()`, scoped per account because failure counters and
    budgets are shared across purposes. Do not reintroduce one site-wide key.
  - **Dashboard role (`Penalis_Policy::dashboard_role()`):** The one place the
    server decides `administrator` / `editor` / `writer` / `pending` /
    `suspended`. `GET /account` and the SPA bootstrap both publish it as `role`.
    Never re-derive the role from capability flags in a template or REST handler.
- **Shared React primitives (reuse instead of duplicating):**
  - Resolve the dashboard role once per render with `resolveDashboardRole()` in
    `src/lib/permissions.ts`; gate every view through `canAccessView()` and pick
    navigation with `navGroupsForRole()` in `src/lib/navigation.ts`. Never write
    a new `account.canWrite && …` / `canReview(account)` condition in a
    component — the access table is the only place that rule lives.
  - Always use `src/components/PasswordInput.tsx` for password fields so the
    accessible show/hide toggle stays consistent.
  - Use `syncSessionCredentials()` in `src/lib/bootstrap.ts` whenever an
    authenticated endpoint rotates session cookies and returns fresh `nonce` /
    `logoutUrl` values, and use `useToast()` (`src/components/Toast.tsx`,
    Loading Toast with countdown ring) for one-line dashboard
    confirmations.
  - Use `<MediaPickerDialog>` in `src/components/MediaSelection.tsx` for media
    upload/selection modals, `<ShareCardModal>` in
    `src/components/ShareCardModal.tsx` (backed by `src/lib/shareCard.ts`) for
    all React share triggers (`profile`, `quote`, `article`, `article_quote`, `recap`), `<HoneypotField>`
    and `<VerifiedWriterBadge>` in `src/components/ui.tsx`,
    `validatePasswordPair()` in `src/lib/validation.ts`, `toActiveChallenge()`
    in `src/lib/otp.ts`, and `isStaleEditorialError()` in `src/lib/api.ts`.
  - Use the shared `useNotifications()` controller, `openNotificationArticle()`
    handler, and `<NotificationList>` rows on
    [notification surfaces](docs/architecture.md#42-transition-rules--invariants).
    Never fetch `/notifications` directly from a component.
- **Credential formats and validation:**
  - Email verification codes (`Penalis_Otp`): six digits from `random_int()`,
    bound to a purpose (`registration`, `legacy`, `email_change`) and an opaque
    43-char challenge ID. Only an HMAC-SHA-256 digest keyed with
    `wp_salt( 'auth' )` is stored in user meta. Codes expire after 10 minutes,
    allow 5 attempts, and are single use.
  - WordPress core password reset keys: 20-char alphanumeric from
    `get_password_reset_key()`. Never pass a reset key through `isTokenShaped()`.
  - `isTokenShaped()` in `src/lib/deeplink.ts` only describes the opaque
    challenge ID shape; it must never be used to validate a six-digit code.

---

## 6. Security invariants

See [`docs/security.md`](docs/security.md) for the complete security model.
Summary of rules that must always hold:

- Never trust client input for `author`, `status`, `role`, ownership, or HTML.
- Keep the [authorization layers](docs/security.md#4-layered-authorization-enforcement)
  intact across account eligibility, capabilities, REST, queries, and uploads.
- A writer may delete their own draft, but never a `published` article. The
  `delete_post` exemption in `Penalis_Access_Control::map_meta_cap()` applies
  only when `Penalis_Article_Takedown::is_protected_post()` is false. Reviewer
  takedowns are recorded and recoverable through `Penalis → Karya Terhapus`.
- Every public endpoint must enforce hybrid atomic rate limits (`Penalis_Rate_Limiter`: `wp_cache_add()` + `wp_cache_incr()` with external object cache / Redis; MySQL `GET_LOCK()` fixed-window transient fallback in local dev), check the `penalis_website`
  honeypot where applicable, verify Cloudflare Turnstile via `Penalis_Turnstile`
  when *Simple Cloudflare Turnstile* is active and enabled, and return generic
  messages that do not leak account existence (candidate emails on registration
  enforce anti-enumeration; candidate usernames report taken status directly to
  avoid registration dead-ends).
- In `Penalis_Dashboard::handle_login_post()`, verify the Turnstile token before
  `wp_signon()` and always bypass `cfturnstile_wp_login_checks` during
  `wp_signon()` so the single-use Turnstile token is never verified twice. The
  bypass must never be conditional on the dashboard CAPTCHA switch: the
  third-party `authenticate` check runs on every `wp_signon()` call, so a
  conditional bypass breaks dashboard login whenever the switch is off.
- The dashboard CAPTCHA switch (`penalis_dashboard_captcha_enabled`) is applied
  inside `Penalis_Turnstile::is_enabled_for()`. Never write the
  `cfturnstile_login` / `cfturnstile_register` / `cfturnstile_reset` options from
  Penalis code — they also drive the native WordPress forms.
- Password reset requests (`POST /penalis/v1/password/forgot`) accept an **email
  address only**, never a username.
- Verification codes are consumed only through an explicit `POST` with the
  opaque `challenge_id` and the six-digit `code`. Never accept a code without
  its challenge ID, and never accept a challenge ID under a different purpose.
- Password reset keys in email links must only be consumed on an explicit
  `POST` action after the user submits a new password in the UI.

---

## 7. Working agreements & conventions

### 7.1 How to approach a task

1. Read this file and the relevant guide in `docs/`, then inspect the code
   before proposing changes.
2. For non-trivial changes, state the design, trade-offs, and recommendation
   before implementing if requirements are open to interpretation.
3. **Do not commit or push unless explicitly asked** by the user.
4. Verify every change by running the automated quality gates and reporting the
   exact command output.

### 7.2 Version synchronization

When bumping the plugin version, update these locations together.

1. `penalis-platform.php` header `Version:`
2. `PENALIS_PLATFORM_VERSION` in `penalis-platform.php`
3. `readme.txt` `Stable tag:` and `== Changelog ==`
4. `package.json` and `package-lock.json` `"version"`

### 7.3 Code conventions

- **PHP:** WordPress Coding Standards (`phpcs.xml.dist`), tabs for indentation,
  PHP 8.2+ syntax compatibility, Yoda conditions, full docblocks, `penalis_` /
  `Penalis_` / `PENALIS_` prefixes, sanitize on input, escape on output. Keep
  pure business rules in `Penalis_Policy` and `Penalis_Editorial_Policy`.
- **TypeScript / React:** `strict` mode (`noUncheckedIndexedAccess`,
  `noUnusedLocals`, `noUnusedParameters`, no `any`), 2-space indentation, single
  quotes, function components with hooks, no auth or draft data in
  `localStorage` or `sessionStorage`.
- **CSS:** Plain CSS, BEM-style `penalis-*` class names, and custom properties
  from `src/styles/tokens.css`. Both roots declare the same token names; a root
  may override neutral values locally (the authors directory uses a lighter
  frame), but must not introduce a private alias for a shared value. Include a
  shared stylesheet with CSS `@import`, not a TSX `import`. The verified badge
  keeps its literal Twitter blue on purpose: that SVG is a fixed brand glyph,
  not a themable surface.

---

## 8. Verification Gates & Release Checklist

```bash
# Setup
composer install
npm ci

# PHP gates
composer lint             # PHPCS (WordPress Coding Standards)
composer test             # php tests/run-tests.php
composer check            # lint + test
bash -n scripts/deploy-release.sh

# Frontend gates
npm run lint              # ESLint (--max-warnings=0)
npm run typecheck         # tsc --noEmit
npm test                  # Vitest unit tests
npm run build             # tsc --noEmit && vite build -> build/
npm run check             # lint + typecheck + test + build
```

All checks in `composer check` and `npm run check` must pass with zero errors
and zero warnings before a task is complete.
