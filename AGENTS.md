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
- Active writers receive the `penalis_writer` role and use `/dashboard/` for
  overview (including a dismissible **Langkah Awal** / **Kelengkapan Profil**
  onboarding checklist card with deep-focus links into `Profil` and the editor,
  persisted via `_penalis_onboarding_dismissed`, the 24-hour **#KalimatHariIni**
  social-note composer, and an optional dismissible **Event Penalis
  Selanjutnya** announcement banner bridged from `penalis-event` when an edition
  is open), notifications, own articles, editor, media, profile, and settings.
- Active writers may also publish one short **#KalimatHariIni** sentence (max
  200 characters, 3 lines, no history, 24-hour TTL) and edit it in place
  without resetting its 24-hour expiry or bumping its `/kalimat-hari-ini/` feed
  order, bounded silently by a rolling limit of 3 publishes/edits per 24 hours.
  Active quotes render as social-note cards on `/author/<username>/` and in the
  public `/kalimat-hari-ini/` showcase (`[penalis_kalimat_hari_ini]`,
  auto-created on activation/upgrade). When a Senator deletes an active quote,
  a deletion reason (max 300 characters, with quick-reason presets) is required
  and the writer receives a dashboard-only `quote_removed` notification (no
  email).
- Visitors, writers, and Senators can generate client-side Canvas 2D
  **Shareable Social Cards** (Instagram Story `9:16` and Feed `1:1` PNGs in
  three themes — **Kertas**, **Senja**, **Malam** — plus in-modal link/quote
  copy) from unified **Bagikan** triggers for writer profiles (with
  `Karya Terbit`, `Total Views`, and `Total Likes`), active `#KalimatHariIni`
  quotes, published articles (`dd/mm/yyyy` date format; via the single-post
  auto-bar, `[penalis_share_article]` shortcode, author archive work cards, and
  Dashboard **Daftar Karya**), and reader-highlighted article excerpts
  (`article_quote` via **Sorot Kutipan Pembaca**, 15–320 chars / max 8 lines on
  single posts, toggleable in **Penalis → Pengaturan → Tampilan Artikel**).
- Built-in article engagement and reading utilities replace five external
  plugins natively inside `penalis-platform`:
  - **Post Reactions (`Penalis_Reactions`)** replaces *Posts Like Dislike* with
    cookie-based Like/Dislike buttons integrated into the single-post bar,
    non-destructive fallback to `pld_like_count` / `pld_dislike_count`, like
    counts across `/dashboard/`, `/author/<username>/`, and Profile Share Cards,
    and administrator-only manual overrides in Block Editor, Classic Editor, and
    Quick Edit.
  - **Post Views Counter (`Penalis_Views`)** replaces *Post Views Counter* with
    a lightweight `{prefix}penalis_post_views` table, non-destructive `GREATEST`
    migration from `{prefix}post_views`, cache-safe JS beacon with bot/prefetch
    filtering, configurable cookie deduplication (`0–1440` min, default `30`),
    optional staff exclusion, administrator overrides in Block Editor / Classic
    Editor / Quick Edit, and an Atlas theme compatibility bridge
    (`includes/pvc-compat.php`, `includes/pvc-compat-class.php`, and
    `orderby=post_views` `posts_clauses`).
  - **Table of Contents (`Penalis_Toc`)** replaces *LuckyWP Table of Contents*
    with an auto-inserted collapsible editorial TOC on long posts (default
    title `Table of Contents`, default collapsed, lowercase `#judul-bagian`
    anchors, `H2`–`H4` levels, per-post editor override preserving legacy
    `_lwptoc_settings`, `[penalis_toc]` / `[lwptoc]` shortcode support, and
    Rank Math SEO TOC registration).
  - **Default Featured Image (`Penalis_Default_Thumbnail`)** replaces *Default
    Featured Image* for published `post` records, and **Legacy Avatar Backup
    (`Penalis_Avatar`)** automatically copies `{prefix}user_avatar` and
    `avatar_default_wp_user_avatar` into Penalis-owned storage so removing *One
    User Avatar* never loses profile photos.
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

Full details and storage tables live in
[`docs/architecture.md`](docs/architecture.md).

### 4.1 Account statuses (`Penalis_Account_Status`, `Penalis_Policy`)

| Status | Meaning | Can Sign In? | Can Write? |
| --- | --- | --- | --- |
| `pending_verification` | Registered, email unconfirmed | Yes (status view) | No |
| `active` (+ access flag `1`) | Verified active writer (`penalis_writer`) | Yes | Yes |
| `suspended` | Access revoked by administrator | No (sessions destroyed) | No |
| Legacy (no status meta) | Pre-plugin contributor without password | No (unless access flag `1`) | No |

Allowed transitions:
- `pending_verification` -> `active`, `suspended`
- `active` -> `suspended`
- `suspended` -> `active`
- Legacy conversion (`convert_legacy()`) -> `pending_verification` or `active` (self-service email activation and administrator `legacy_vouch` convert directly to `active`).

### 4.2 Editorial workflow (`Penalis_Editorial_Policy`, `Penalis_Editorial_Workflow`)

WordPress post statuses stay `draft`, `pending`, and `publish`. The Penalis
editorial state lives in `_penalis_editorial_state` and is reconciled against
`post_status` via `Penalis_Editorial_Policy::effective_state()`:

| Action | Actor | Transition | Feedback |
| --- | --- | --- | --- |
| `submit` | Article owner (`active` writer) | `draft` -> `pending_review` (`pending`) | Optional writer note (max 1,000 chars) |
| `resubmit` | Article owner (`active` writer) | `changes_requested` -> `pending_review` (`pending`) | Optional writer note (max 1,000 chars); clears active reviewer feedback |
| `approve` | Reviewer (administrator or editor) | `pending_review` -> `published` (`publish`) | Optional |
| `request_changes` | Reviewer (administrator or editor) | `pending_review` -> `changes_requested` (`draft`) | **Required** |
| `reject` | Reviewer (administrator or editor) | `pending_review` -> `rejected` (`draft`) | **Required** |
| `reopen` | Reviewer (administrator or editor) | `rejected` -> `changes_requested` (`draft`) | Optional |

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
penalis-platform.php        Plugin header, constants, Penalis_ autoloader, activation hooks
uninstall.php               Opt-in cleanup only
includes/                   PHP classes (Penalis_ prefix, one concern per file: modular REST controllers `class-rest-*-controller.php` + `class-rest-serializers.php` behind `class-rest-api.php`, hybrid atomic `class-rate-limiter.php`, PVC compat shims `pvc-compat.php` & `pvc-compat-class.php`)
assets/css/admin.css          Shared wp-admin stylesheet (Ringkasan, Review Karya Tulis, Penulis Penalis, Pengaturan Email, Pengaturan)
assets/css/author-archive.css Public author archive stylesheet (.penalis-author-archive-root)
assets/css/writer-guide.css   Public writer guide stylesheet (.penalis-guide-root)
assets/css/article-share.css  Public single-post reactions + share bar & [penalis_share_article] stylesheet
assets/css/toc.css            Public single-post Table of Contents stylesheet (.penalis-toc)
assets/images/                Official brand assets (logo.png, icon.png) embedded in Canvas share cards
assets/js/admin-review.js     Confirmation modals (createModalController) and inline validation for wp-admin actions
assets/js/admin-reactions-*.js Administrator Block Editor & Quick Edit Like/Dislike override scripts
assets/js/admin-views-*.js    Administrator Block Editor & Quick Edit Views override scripts
assets/js/editor-toc.js       Block Editor sidebar per-post Table of Contents disable toggle
assets/js/author-archive.js   Profile URL copy-to-clipboard, bio collapse toggle, and stale quote expiry guard for author archives
assets/js/writer-guide.js     Instant topic search, sticky TOC scrollspy, anchor copy, and FAQ hash opener for /panduan/
assets/js/post-reactions.js   Public single-post Like/Dislike interaction controller
assets/js/post-views.js       Cache-safe public single-post view beacon
assets/js/toc.js              Public single-post Table of Contents collapse toggle & smooth scroll
templates/dashboard.php       Minimal theme wrapper for [penalis_dashboard]
templates/authors.php         Minimal theme wrapper for [penalis_authors]
templates/daily-quotes.php    Minimal theme wrapper for [penalis_kalimat_hari_ini]
templates/writer-guide.php    Minimal theme wrapper for [penalis_panduan]
templates/writer-guide-content.php Server-rendered writer guide body with live Penalis_Config values
templates/author-archive.php  Server-rendered profile & works archive template (penalis-author-archive.php override)
src/                        React SPAs & share-card module (app/, authors/, quotes/, share-card/, components/, features/ [incl. modularized editor/], lib/ [incl. modularized share-card/ behind shareCard.ts barrel], styles/)
                            styles/: tokens.css, main.css (@import index), section files (incl. share-card.css)
build/                      Generated Vite output and manifest.json (gitignored)
tests/                      Plain-PHP unit/workflow tests (run-tests.php) and WP stubs (wp-stubs.php)
docs/                       Developer documentation (architecture, rest-api, security, development)
readme.txt                  WordPress plugin readme and changelog
```

- **Admin screens (`wp-admin`):** Top-level menu **Penalis**
  (`admin.php?page=penalis-platform`) with submenus **Ringkasan**
  (`penalis-platform`), **Review Karya Tulis** (`penalis-review`), **Karya
  Terhapus** (`penalis-trashed`), **Kalimat Hari Ini** (`penalis-quotes`),
  **Penulis Penalis** (`penalis-writers`), **Log Email** (`penalis-email-log`),
  and **Pengaturan** (`penalis-settings`, administrators only). **Pengaturan**
  uses a 2-column vertical sidebar divided into two groups — **Pengaturan
  Utama** (`Umum & Halaman`, `Akun & Pendaftaran`, `Editorial & Komunitas`,
  `Tampilan Artikel`, `Email`) and **Sensitif & Sistem** (`Keamanan & Batas`,
  `Data, Cache & Log`, each carrying a sensitive-settings warning banner and
  reset-to-default actions), with backward-compatible tab aliases (`captcha`,
  `rate-limit`, `avatar`, `thumbnail`, `views`, `toc`) and centralized storage
  in `Penalis_Config` (`includes/class-config.php`) and
  `Penalis_Settings_Panels` (`includes/class-settings-panels.php`). Every new
  site-wide setting belongs there as a panel in `Penalis_Settings::tabs()`,
  never bolted onto a curation screen. All admin styles live in
  `assets/css/admin.css` and confirmation dialog logic in
  `assets/js/admin-review.js` (`createModalController()`) — do not inline large
  CSS or JS blocks inside PHP classes. Use
  `Penalis_Admin::render_confirm_modal()`, `format_menu_label()`, and
  `resolve_asset_meta()` for shared admin UI patterns.
- **Frontend styling:** `src/styles/tokens.css` is the single source of design
  tokens. `main.css` is only an `@import` index that loads the section files
  (`base`, `layout`, `components`, `forms`, `articles`, `editor`, `media`,
  `overlays`, `responsive`, `features`, `notifications`, `share-card`) in
  cascade order; `src/authors/authors.css` and `src/quotes/quotes.css` are the
  separate public-directory stylesheets and import the same tokens (and
  `quotes.css` also `@import`s `../styles/share-card.css`). Vite inlines those
  CSS `@import`s into **one**
  stylesheet per entry. Never import a shared CSS file from a TSX entry: Vite
  then emits a separate CSS chunk that `enqueue_vite_entry()` cannot enqueue
  because it only reads each entry's `css` array from `build/manifest.json`.
  `src/share-card/author-archive.ts` is a lightweight vanilla-TS Vite entry
  (zero React) that reuses `src/lib/shareCard.ts` on public author archives and
  single posts. `assets/css/admin.css` stays a standalone wp-admin stylesheet
  with its own shared pill/avatar primitives, `assets/css/author-archive.css` +
  `assets/js/author-archive.js` are enqueued directly by `Penalis_Author_Archive`,
  `assets/css/article-share.css` is enqueued directly by `Penalis_Article_Share`
  (and `Penalis_Reactions`), `assets/css/writer-guide.css` is enqueued by
  `Penalis_Writer_Guide`, and `assets/css/toc.css` + `assets/js/toc.js` are
  enqueued by `Penalis_Toc` only on articles that render a Table of Contents.
  All frontend surfaces support dual Light/Dark mode via `html[data-theme="dark"]`
  overrides (separating solid button hover tokens `--penalis-accent-hover`,
  `--penalis-senator-hover`, and `--penalis-danger-solid*` from light-on-dark
  text accents `--penalis-accent-strong` and `--penalis-senator-strong`).
- **Shared PHP helpers (reuse instead of duplicating):**
  - **Vite & SPA mounting (`Penalis_Dashboard`):** `enqueue_vite_entry()`,
    `ensure_same_origin_url()`, `format_module_script_tag()`,
    `resolve_bundled_template()`, `render_spa_mount()`, and `brand_assets()` are
    shared by `Penalis_Dashboard`, `Penalis_Authors`, `Penalis_Daily_Quotes`,
    `Penalis_Author_Archive`, and `Penalis_Article_Share`.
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
    4-tone Loading Toast with circular countdown ring) for one-line dashboard
    confirmations.
  - Use `<MediaPickerDialog>` in `src/components/MediaSelection.tsx` for media
    upload/selection modals, `<ShareCardModal>` in
    `src/components/ShareCardModal.tsx` (backed by `src/lib/shareCard.ts`) for
    all React share triggers (`profile`, `quote`, `article`, `article_quote`), `<HoneypotField>`
    and `<VerifiedWriterBadge>` in `src/components/ui.tsx`,
    `validatePasswordPair()` in `src/lib/validation.ts`, `toActiveChallenge()`
    in `src/lib/otp.ts`, and `isStaleEditorialError()` in `src/lib/api.ts`.
  - Use the single `useNotifications()` controller
    (`src/features/notifications/useNotifications.ts`) and shared
    `openNotificationArticle()` handler in `App.tsx` (auto-marking unread items
    as read on open) for every notification surface — the compact header bell
    (`src/components/NotificationBell.tsx`), the **Notifikasi** view, and the
    overview panel — and render rows with `<NotificationList>`
    (`src/features/notifications/NotificationList.tsx`) so the unread badge can
    never disagree with the feed. Never fetch `/notifications` directly from a
    component.
- **Two token worlds (never mix them):**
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
- Keep all eight authorization layers intact (`can_write()`, `user_has_cap`,
  `map_meta_cap`, `rest_pre_dispatch`, `rest_pre_insert_post`,
  `wp_insert_post_data`, query forcing, and upload validation).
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

When bumping the plugin version, update all four places together:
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
