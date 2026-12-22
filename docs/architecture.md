# Architecture & Data Model

Penalis Platform is a self-contained WordPress plugin that powers the writer
account lifecycle, editorial submission and review pipeline, and frontend React
writing dashboard (`/dashboard/`) for the [Penalis](https://penalis.com)
literary community.

---

## 1. System Overview

```text
WordPress (PHP)                               Browser (React SPA)
  penalis-platform.php                          /dashboard/ page
  roles, account & editorial state    <---->    AuthGate, Overview, Articles,
  REST: penalis/v1 (workflow)                   Editor (TipTap), Media, Profile,
  core wp/v2 (content CRUD)                     Settings
  wp-admin curation console (Penalis)
  emails, rate limits, access guards
```

- **No separate backend server and no parallel authentication store.**
  Authentication relies on standard WordPress cookies and the `wp_rest` nonce
  passed in `X-WP-Nonce`. All workflow, account, editorial, reaction, and TOC
  state lives in native WordPress metadata and options. The
  [post views table](#60-custom-table-prefixpenalis_post_views) supports indexed
  `Most Viewed` queries and Atlas theme compatibility.
- **Articles are native WordPress `post` records.** `post_content` stores plain
  HTML produced by TipTap, featured images use standard post thumbnails (with an
  optional site-wide fallback via `Penalis_Default_Thumbnail`), and
  categories/tags use native taxonomies. The active WordPress theme renders
  published articles, while public author archives (`/author/<username>/`) are
  rendered through the bundled `templates/author-archive.php` template
  (`Penalis_Author_Archive`) inside the active theme's header and footer.
- **Scoped asset loading.** The React dashboard is mounted via the
  `[penalis_dashboard]` shortcode on the `/dashboard/` page (`templates/dashboard.php`),
  the public authors directory via `[penalis_authors]` (`templates/authors.php`),
  the public `#KalimatHariIni` showcase via `[penalis_kalimat_hari_ini]` on the
  auto-created `/kalimat-hari-ini/` page (`templates/daily-quotes.php`),
  author archives via `templates/author-archive.php`, and published single-post
  engagement/reading utilities via `Penalis_Article_Share` + `Penalis_Reactions`
  (unified Like/Dislike + Share bar, `[penalis_share_article]`), `Penalis_Views`
  (lightweight JS view beacon), and `Penalis_Toc` (enqueued only on posts that
  render a Table of Contents). Each surface enqueues its scripts and styles only
  on its matching requests, never site-wide.

---

## 2. Repository Structure

```text
penalis-platform/
├── penalis-platform.php                  Plugin bootstrap, constants, autoloader registration, hooks
├── uninstall.php                         Non-destructive-by-default uninstall handler
├── includes/
│   ├── autoload.php                     Static class map shared by the plugin and PHP test runner
│   ├── account/                         Account access, registration, verification, recovery, and identity changes
│   │   ├── class-access-control.php        Login gate, capability filters, REST guards, upload validation
│   │   ├── class-account-status.php        Account status persistence, transitions, eligibility, session rotation & advisory lock helpers, audit log
│   │   ├── class-registration.php          Self-service writer registration and email verification
│   │   ├── class-legacy-activation.php     Legacy contributor self-service and admin activation
│   │   ├── class-otp.php                   Purpose-bound six-digit verification challenges
│   │   ├── class-password-reset.php        Dashboard forgot/reset password flow
│   │   ├── class-turnstile.php             Optional Cloudflare Turnstile adapter via Simple Cloudflare Turnstile
│   │   ├── class-email-change.php          Verified email address change flow
│   │   ├── class-username-change.php       Re-authenticated login rename with advisory lock
│   │   └── class-author-history.php        Historical author slug reservation and 301 redirects
│   ├── admin/                           WordPress admin menus, dashboard widget, curation screens, and analytics
│   │   ├── class-admin.php              Penalis top-level menu, capability checks, shared modal/pagination/asset helpers, and screen facade
│   │   ├── class-admin-dashboard-widget.php Penalis Platform — Ringkasan Editorial widget for `/wp-admin/index.php`
│   │   ├── class-admin-overview.php     Penalis → Ringkasan overview screen
│   │   ├── class-admin-writers.php      Penalis → Penulis Penalis screen, Users status column, and account actions
│   │   ├── class-editorial-admin.php    Penalis → Review Karya Tulis and Karya Terhapus admin screens
│   │   ├── class-daily-quotes-admin.php Penalis → Kalimat Hari Ini wp-admin moderation console
│   │   └── class-analytics.php          Eight-week submission/review trend metrics for the Ringkasan screen
│   ├── blog-utils/                      Views, PVC compatibility, reactions, TOC, avatars, and featured image fallback
│   │   ├── class-views.php                 Built-in post views counter (`{prefix}penalis_post_views`, JS beacon, PVC migration, Atlas `posts_clauses`, admin overrides)
│   │   ├── pvc-compat-class.php            Minimal `Post_Views_Counter` class shim for Atlas theme `class_exists()` checks when PVC is absent
│   │   ├── pvc-compat.php                  Pluggable `pvc_get_post_views()` compatibility bridge for Atlas theme when PVC is absent
│   │   ├── class-reactions.php             Built-in post Like/Dislike reactions (REST, cookies, legacy PLD fallback, admin overrides)
│   │   ├── class-toc.php                   Built-in collapsible Table of Contents (`H2`–`H4`, lowercase `#judul-bagian` anchors, `[penalis_toc]`, Rank Math SEO filter, editor override)
│   │   ├── class-avatar.php                Standalone avatar storage (`penalis-avatars/`), built-in provider, and One User Avatar legacy backup
│   │   └── class-default-thumbnail.php     Built-in site-wide default featured image fallback for published posts
│   ├── community/                       Writer dashboard, author pages, daily quotes, writer guide, and article sharing
│   │   ├── class-dashboard.php          Dashboard page, shortcode, template, shared Vite manifest/module loader & SPA mount helper
│   │   ├── class-authors.php            Public authors directory ([penalis_authors]), verified & Senator badges, and post badge integration
│   │   ├── class-author-archive.php     Public author archive template routing, profile data, and scoped assets
│   │   ├── class-daily-quotes.php       #KalimatHariIni 24-hour writer quotes storage, rolling 3x/24h quota, public showcase ([penalis_kalimat_hari_ini])
│   │   ├── class-writer-guide.php       Public writer guide page (/panduan/) setup, shortcode & scoped assets
│   │   └── class-article-share.php      Published-article reactions + share bar, [penalis_share_article] shortcode, clean_excerpt(), and embedded JSON payloads
│   ├── core/                            Plugin lifecycle, configuration, policies, roles, dates, and rate limiting
│   │   ├── class-plugin.php                Singleton container, upgrade runner, admin notices
│   │   ├── class-activator.php             Role registration, dashboard page setup, legacy slug rename
│   │   ├── class-deactivator.php           Transient cleanup on deactivation
│   │   ├── class-config.php                Centralized security, editorial, and URL configuration defaults & getters
│   │   ├── class-datetime.php              Site timezone-aware date/time formatting and Indonesian month-year helpers
│   │   ├── class-policy.php                Pure account lifecycle, validation, and challenge rules
│   │   ├── class-roles.php                 penalis_writer role definition and promotion/demotion
│   │   └── class-rate-limiter.php          Hybrid atomic per-IP and per-account rate limiting (`wp_cache_add`/`incr` + `GET_LOCK` transient fallback), configurable limits, proxy-aware client IP
│   ├── editorial/                       Editorial workflow, notifications, article takedowns, revisions, and media usage
│   │   ├── class-editorial-policy.php         Pure editorial state machine, review cycle, notification rules
│   │   ├── class-editorial-workflow.php       Serialized editorial transitions, shared state query/count helpers, and post meta persistence
│   │   ├── class-editorial-links.php          Shared editorial URL helpers and wp-admin/dashboard deep links
│   │   ├── class-editorial-notifications.php  Bounded dashboard notifications and editorial email dispatch
│   │   ├── class-article-takedown.php         Published-article deletion guard, trash audit, reviewer report & restore helpers
│   │   ├── class-revisions.php                Revision limit for drafts so autosave cannot grow the history without bound
│   │   └── class-media-usage.php              Strict media usage inspection protecting referenced attachments from writer deletion
│   ├── email/                           Transactional email delivery, templates, settings, and logs
│   │   ├── class-emails.php             Centralized template-driven transactional email dispatcher and failure tracking
│   │   ├── class-email-template.php     Branded responsive HTML email layout and Markdown renderer
│   │   ├── class-email-settings.php     Penalis → Pengaturan Email customizable transactional email registry & admin console
│   │   ├── class-email-log.php          Capped delivery log for transactional email; never stores one-time secrets
│   │   └── class-email-log-admin.php    Penalis → Log Email screen: test send, template preview, resend
│   ├── rest/                            REST API facade, controllers, and serializers
│   │   ├── class-rest-api.php                penalis/v1 REST router, permission guards, cache headers, and delegator facade
│   │   ├── class-rest-serializers.php        Shared REST article/media payload builders and ownership lookups
│   │   ├── class-rest-auth-controller.php    Public registration, OTP verification, legacy activation, and password reset endpoints
│   │   ├── class-rest-account-controller.php Signed-in account, profile, username, email change, avatar, and password endpoints
│   │   ├── class-rest-articles-controller.php Writer articles, review queue, submission, and reviewer decision endpoints
│   │   ├── class-rest-media-controller.php   Writer media library listing/deletion and tag creation endpoints
│   │   └── class-rest-community-controller.php Notifications, public authors directory, and #KalimatHariIni endpoints
│   └── settings/                        Site settings shell, panels, and save handlers
│       ├── class-settings.php                 Penalis → Pengaturan shell, tab registry, shared helpers, and handler facade
│       ├── class-settings-panels.php          Secondary settings tab renderers and save/reset/cache-purge handlers
│       ├── class-settings-account.php         Penalis → Pengaturan → Akun & Pendaftaran (registration switch & legacy avatar migration)
│       ├── class-settings-article-display.php Penalis → Pengaturan → Tampilan Artikel (TOC, Views, and default thumbnail settings)
│       ├── class-settings-security.php        Penalis → Pengaturan → Keamanan & Batas (dashboard Turnstile CAPTCHA & rate limits)
│       └── class-settings-data.php            Penalis → Pengaturan → Data, Cache & Log (uninstall data removal opt-in)
├── assets/
│   ├── css/admin.css                     WordPress admin stylesheet (Ringkasan, Review Karya Tulis, Penulis Penalis, Pengaturan Email, Pengaturan)
│   ├── css/author-archive.css            Public author archive stylesheet (.penalis-author-archive-root)
│   ├── css/article-share.css             Public single-post reactions + share bar & [penalis_share_article] stylesheet
│   ├── css/toc.css                       Public single-post Table of Contents stylesheet (.penalis-toc)
│   ├── images/                           Official brand assets (logo.png, icon.png) embedded in Canvas share cards
│   ├── js/admin-review.js                Shared modal controller (createModalController) and inline validation for wp-admin actions
│   ├── js/admin-reactions-editor.js      Administrator Block Editor sidebar panel for Like/Dislike count overrides
│   ├── js/admin-reactions-quick-edit.js  Administrator Posts Quick Edit hydration for Like/Dislike overrides
│   ├── js/admin-views-editor.js          Administrator Block Editor sidebar panel for Views count override
│   ├── js/admin-views-quick-edit.js      Administrator Posts Quick Edit hydration for Views override
│   ├── js/editor-toc.js                  Block Editor sidebar toggle for per-post Table of Contents disable override
│   ├── js/author-archive.js              Profile URL copy-to-clipboard, bio collapse toggle, and stale quote expiry guard for author archives
│   ├── js/post-reactions.js              Public single-post Like/Dislike interaction controller
│   ├── js/post-views.js                  Cache-safe public single-post view beacon
│   └── js/toc.js                         Public single-post Table of Contents collapse toggle & smooth scroll
├── templates/
│   ├── dashboard.php                     Minimal theme-compatible wrapper for [penalis_dashboard]
│   ├── authors.php                       Minimal theme-compatible wrapper for [penalis_authors]
│   ├── daily-quotes.php                  Minimal theme-compatible wrapper for [penalis_kalimat_hari_ini]
│   └── author-archive.php                Server-rendered public author profile and works archive template
├── src/
│   ├── app/                              React entry point (index.tsx) and root router (App.tsx)
│   ├── authors/                          Separate public React entry point for [penalis_authors] directory (authors.css)
│   ├── quotes/                           Separate public React entry point for [penalis_kalimat_hari_ini] showcase (quotes.css)
│   ├── share-card/                       Lightweight vanilla-TS share-card modal entry (author-archive.ts) for author archives and single posts
│   ├── components/                       Shared UI primitives (ui.tsx), RoleChip, Dialog, ConfirmDialog, ShareCardModal, MediaSelection/MediaPickerDialog, OtpForm, PasswordInput, PasswordMatchHint, PasswordPairFields, PasswordStrengthMeter, Toast, Toggle, TurnstileWidget
│   ├── features/                         Feature views: auth, overview, articles, editor (`Editor.tsx`, `editorHelpers.ts`, `useEditorShortcuts.ts`, `EditorHeaderBanners.tsx`, `EditorMetaGrid.tsx`, `EditorReviewSidebar.tsx`, `EditorDialogs.tsx`, `EditorShortcutsDialog.tsx`, `RichTextEditor.tsx`, `editorLoader.ts`), media, profile, settings, review, notifications, quotes
│   ├── lib/                              Typed API client, validation, shareCard (barrel) & share-card/ (modular Canvas 2D generator: types, text, canvas, renderQuote, renderProfile, renderArticle, export), dailyQuote helpers, OTP challenge helpers, deeplinks, HTML/profile/crop helpers, permissions.ts (role model + view access table), navigation.ts (role-specific nav groups)
│   └── styles/                           Dashboard CSS: tokens.css, main.css (@import index), section files (incl. share-card.css)
├── build/                                Generated production Vite bundle and manifest (gitignored)
├── tests/
│   ├── run-tests.php                     Zero-dependency PHP test runner executing ordered domain suites
│   ├── suites/                           Classmap guard and domain test suites (ordered by the runner)
│   └── wp-stubs.php                      Minimal WordPress stubs for isolated PHP testing
└── docs/                                 Developer documentation
```

### Autoloading & Boot Order

Classes prefixed with `Penalis_` autoload through the static map in
`includes/autoload.php`. For example, `Penalis_Rest_Api` maps to
`includes/rest/class-rest-api.php`. Update the map when adding or moving a
class. The PHP test runner registers the same loader. Production deployments
need no Composer autoloader.

The plugin entry file loads the activator and deactivator from
`includes/core/` before registering the lifecycle hooks.

On `plugins_loaded`, `Penalis_Plugin::run()` initializes components in order:
1. `Penalis_Plugin::maybe_upgrade()`
2. `Penalis_Access_Control::init()`
3. `Penalis_Editorial_Notifications::init()`
4. `Penalis_Article_Takedown::init()`
5. `Penalis_Revisions::init()`
6. `Penalis_Rest_Api::init()`
7. `Penalis_Dashboard::init()`
8. `Penalis_Authors::init()`
9. `Penalis_Daily_Quotes::init()`
10. `Penalis_Reactions::init()`
11. `Penalis_Views::init()`
12. `Penalis_Toc::init()`
13. `Penalis_Article_Share::init()`
14. `Penalis_Author_Archive::init()`
15. `Penalis_Author_History::init()`
16. `Penalis_Avatar::register_provider()` (plus `Penalis_Avatar::maybe_migrate_legacy` on `init` priority 15)
17. `Penalis_Default_Thumbnail::init()`
18. `Penalis_Admin::init()`, `Penalis_Editorial_Admin::init()`, `Penalis_Daily_Quotes_Admin::init()`, `Penalis_Email_Settings::init()`, `Penalis_Email_Log_Admin::init()`, and `Penalis_Settings::init()` (when `is_admin()`)

### Optional Third-Party Integrations

- **Simple Cloudflare Turnstile (`Penalis_Turnstile`):** When the third-party
  *Simple Cloudflare Turnstile* plugin is active and configured (`cfturnstile_key`
  and `cfturnstile_secret`), `Penalis_Turnstile` exposes its widget settings to
  `window.penalisDashboard.turnstile` and validates tokens on `AuthGate`
  (`LoginForm`, `RegistrationForm`, `ActivateForm`, `ForgotForm`) and
  `ResetPasswordPage` (`Reset`). All calls are guarded with `function_exists()`
  so Penalis Platform degrades gracefully when the plugin is absent or inactive.
- **Rank Math SEO (`Penalis_Toc`):** Registers `Penalis Platform` on the
  `rank_math/researches/toc_plugins` filter whenever built-in Table of Contents
  is enabled so Rank Math's "Table of Contents" SEO check remains satisfied
  without LuckyWP Table of Contents.
- **Atlas Theme Compatibility (`Penalis_Views`):** Loads
  `includes/blog-utils/pvc-compat-class.php` and `includes/blog-utils/pvc-compat.php` (guarded by
  `class_exists()` / `function_exists()`) and filters `posts_clauses` for
  `orderby=post_views` so the Atlas theme's view badges and `Most Viewed`
  queries work seamlessly after Post Views Counter is deactivated or deleted.

---

## 3. Account Lifecycle Model

Account status is managed by `Penalis_Account_Status` and validated by
`Penalis_Policy`.

### 3.1 Statuses

| Status | Meaning | Dashboard UI Label |
| --- | --- | --- |
| `pending_verification` | Registered, email not yet confirmed | Menunggu verifikasi email |
| `active` | Verified active writer with dashboard write access | Penulis aktif |
| `suspended` | Writer account whose access was revoked by an administrator | Akun ditangguhkan |

Reviewers (administrators and editors) are created in `wp-admin` and have no
Penalis status metadata. The dashboard API admits them through
`edit_others_posts`, reports `isReviewer: true`, and keeps
`canWrite: false`, so `/dashboard/` opens in curation mode instead of showing
"Akun tidak tersedia".

### 3.1.1 Dashboard roles

`Penalis_Policy::dashboard_role()` is the single place the server decides which
experience `/dashboard/` renders. The role is published on `GET /account` and in
`window.penalisDashboard.role`.

| Role | Who | Dashboard |
| --- | --- | --- |
| `administrator` | `manage_options` | Curation mode, title **Dashboard Senator**, chip "Senator · Administrator" |
| `editor` | `edit_others_posts` without `manage_options` | Curation mode, chip "Senator · Editor" |
| `writer` | `Penalis_Account_Status::can_write()` | Writing mode, title **Dashboard Penulis**, chip "Penulis" |
| `pending` | `pending_verification` (or no write access yet) | Status screens only |
| `suspended` | `suspended` | Status screens only |

Staff is resolved **before** writer on purpose. Penalis policy is that an
administrator or editor never writes with the staff account, so an account that
somehow carries both the reviewer capability and writer access is still treated
as staff; the writer UI never opens for it. A staff member who wants to publish
logs out and signs in with their own writer account.

Curation mode is not read-only: the queue is worked in the dashboard (§7.16).
A staff account sees a different overview — hero copy that names their role, an
"Antrean review" panel with the pending count and a CTA, notifications, and a
note that writing happens with the writer account. The writer panels (article
counts, "Karya terbaru") and the writer navigation entries (Daftar Karya,
editor, Media, Profil) are not rendered at all rather than shown disabled.

```text
pending_verification ──► active ◄──► suspended
         │                              ▲
         └──────────────────────────────┘
```

Allowed transitions (`Penalis_Policy::can_transition()`):

| From | Allowed Target(s) |
| --- | --- |
| `pending_verification` | `active`, `suspended` |
| `active` | `suspended` |
| `suspended` | `active` |

Every transition updates `_penalis_account_status`, appends an entry to the
bounded audit log (`_penalis_status_log`, max 20 entries), and fires
`penalis_account_status_changed`.

### 3.2 Capabilities & Role Management

- New registrations are created with the WordPress `subscriber` role,
  `_penalis_account_status = pending_verification`, and
  `_penalis_access_enabled = 0`.
- Verifying the email address (or reactivating a suspended account) transitions
  the account to `active`, sets `_penalis_access_enabled = 1`, and promotes the
  user to `penalis_writer` (`Penalis_Roles::assign_writer()`).
- Suspending an account (`active -> suspended` or `pending_verification -> suspended`)
  sets `_penalis_access_enabled = 0`, clears any pending verification challenge,
  demotes `penalis_writer` back to `subscriber`
  (`Penalis_Roles::revoke_writer()`), and destroys all active WordPress session
  tokens for that user.
- Higher roles (`author`, `editor`, `administrator`) are never promoted or
  demoted automatically; attempting to promote such an account returns
  `penalis_role_conflict`.

### 3.3 Legacy Contributor Accounts

Before Penalis Platform existed, administrators manually created `contributor`
accounts without passwords to attribute community submissions. These accounts
have no `_penalis_account_status` metadata (`Penalis_Account_Status::is_legacy_account()`).

- Dormant legacy accounts cannot sign in, cannot reset passwords, and have no
  write capabilities.
- Legacy accounts can only enter the active workflow through conversion
  (`Penalis_Account_Status::convert_legacy()`), which preserves the user ID,
  authored posts, and author archive URL:
  - **Self-service activation:** The writer requests an activation code, proves
    control of their email address, sets a first password, and immediately
    becomes `active` (`penalis_writer` role, `_penalis_access_enabled = 1`).
  - **Administrator vouch ("Aktifkan langsung"):** An administrator converts the
    account directly to `active` (`penalis_writer` role,
    `_penalis_access_enabled = 1`), sets `_penalis_needs_password = 1`, and
    triggers a password reset email so the writer can set a password.
- **Registration collision handling:** If a visitor attempts to register with an
  email address belonging to a dormant legacy contributor, the registration
  endpoint preserves anti-enumeration by returning a generic success challenge,
  while sending a dedicated guidance notice (`legacy_register_notice`) to the
  contributor's email address with a direct deep-link to the activation form
  (`/dashboard/?penalis_activate=1`). Usernames are checked explicitly for
  availability; conflicting usernames return an immediate field error.

---

## 4. Editorial Workflow Model

Writers never publish directly and cannot edit published articles. All writer
submissions pass through editorial review (`Penalis_Editorial_Policy` and
`Penalis_Editorial_Workflow`). Reviewing requires `edit_others_posts`, which
administrators and editors both hold.

### 4.1 Editorial States & Post Status Mapping

| Editorial State (`_penalis_editorial_state`) | WordPress `post_status` | Writer Can Edit? | UI Label |
| --- | --- | --- | --- |
| `draft` | `draft` | Yes | Draft |
| `pending_review` | `pending` | No | Menunggu review |
| `changes_requested` | `draft` | Yes | Perlu revisi |
| `rejected` | `draft` | No | Ditolak |
| `published` | `publish` | No | Terbit |

```text
draft ──(submit)──► pending_review ──(approve)──► published
                          │
                          ├──(request_changes)──► changes_requested ──(resubmit)──► pending_review
                          │
                          └──(reject)───────────► rejected ──(reopen)────────────► changes_requested
```

### 4.2 Transition Rules & Invariants

| Action | Actor | From State | To State | Feedback |
| --- | --- | --- | --- | --- |
| `submit` | Article owner (active writer) | `draft` | `pending_review` | Optional writer note (max 1,000 chars) |
| `resubmit` | Article owner (active writer) | `changes_requested` | `pending_review` | Optional writer note (max 1,000 chars); clears active reviewer feedback |
| `approve` | Reviewer (administrator or editor) | `pending_review` | `published` | Optional |
| `request_changes` | Reviewer (administrator or editor) | `pending_review` | `changes_requested` | **Required** |
| `reject` | Reviewer (administrator or editor) | `pending_review` | `rejected` | **Required** |
| `reopen` | Reviewer (administrator or editor) | `rejected` | `changes_requested` | Optional |

Key invariants:
- **Reconciliation against `post_status`:** `Penalis_Editorial_Policy::effective_state()`
  always reconciles stored metadata with the underlying WordPress `post_status`.
  Any post with `post_status = publish` (including articles published before the
  plugin was installed) resolves to `published` and is read-only to writers.
- **Review cycles & serialized decisions:** Each `submit` or `resubmit`
  increments `_penalis_review_cycle`. Reviewer decisions (`approve`,
  `request_changes`, `reject`) acquire a per-post MySQL advisory lock
  (`GET_LOCK`, 5-second timeout), re-read the post inside the lock, and verify
  `expected_cycle` so two reviewers cannot apply conflicting decisions to the
  same submission round.
- **Notifications:** Every transition fires `penalis_editorial_action` exactly
  once. That hook is the only dispatch path: `Penalis_Editorial_Notifications`
  registers the default listener during plugin bootstrap, and the workflow
  service never calls the listener directly, so removing or re-registering the
  callback cannot silently duplicate or suppress notifications. Both channels
  are opt-out per action: `_penalis_notification_prefs` stores a `dashboard`
  and an `email` matrix edited from **Pengaturan → Preferensi Notifikasi**, and
  `wants()` is checked before a notification row is written or a decision mail
  is sent. Omitted actions stay enabled, and the takedown report to reviewers
  stays unconditional because it is an audit message, not a workflow notice.
  `Penalis_Editorial_Notifications` records a bounded in-dashboard notification
  (`_penalis_notifications`, max 50 per user) and dispatches a branded HTML
  email via `Penalis_Emails`. Mail failures are recorded on the author's account
  without rolling back the editorial transition. Because the list is one
  serialized user-meta array, `record_for_user()` and `mark_read()` perform
  their read-modify-write cycle inside a per-recipient MySQL advisory lock
  (`GET_LOCK`, 5-second timeout) and re-read the list inside it, so two
  concurrent submissions for the same reviewer cannot drop each other's entry.
  `mark_read()` is fail-closed: when the lock is busy the stored list is left
  untouched while the endpoint still answers `200`, so the dashboard replaces
  its optimistic read receipt with the authoritative response instead of
  assuming the write landed.
  In addition to editorial actions, Senator `#KalimatHariIni` takedowns record a
  dashboard-only `Penalis_Editorial_Policy::NOTIFICATION_QUOTE_REMOVED`
  (`quote_removed`, `articleId: 0`, `targetView: 'overview'`, carrying the
  mandatory removal reason) that never sends email and is exempt from article
  notification opt-out preferences.
- **Notification surfaces:** The dashboard shares the list through
  `useNotifications()` and the `openNotificationArticle()` handler in `App.tsx`
  (which automatically marks
  unread notifications as read upon opening without blocking navigation) so the
  unread badge can never disagree with the feed: the header bell
  (`NotificationBell.tsx`, a compact clickable-row dropdown matching the
  overview preview), the **Notifikasi** view
  (`features/notifications/Notifications.tsx`, full feed with an all/unread
  filter, per-row **Tandai dibaca** for info-only items, bulk read receipt, and
  optional per-article grouping), and the overview panel. The list refreshes on
  `focus`/`visibilitychange` rather than on a timer, because `count_unread()`
  re-checks every stored entry against its current post. A notification with
  revision notes deep-links to the editor's feedback panel through
  `penalis_focus=feedback`. Every row's action opens the article the
  notification is about: a writer lands in the editor on their own draft, a
  Senator lands in the reviewer reader on that submission
  (`?view=review&id=<post_id>`), which is the workspace **Baca karya** opens.
  A row never drops a Senator on the bare queue and leaves them to find the
  article by hand.

---

## 5. WordPress Admin Console

All curation surfaces live under a single top-level menu, **Penalis Platform**
(`admin.php?page=penalis-platform`, position `26`, icon `dashicons-edit`, with a
compact top-level pending-review dot indicator and full numeric counts on
submenus). `Penalis_Admin` also registers the **Penalis Platform — Ringkasan
Editorial** WP Dashboard widget on `/wp-admin/index.php` (`wp_dashboard_setup`)
displaying editorial KPIs and the latest 5 pending submissions. The menu
requires `edit_others_posts`, so
both administrators and editors see it; writers never do. Account actions stay
administrator-only (`list_users`), and every site-wide setting lives behind
`manage_options` on **Pengaturan**, which makes **Penulis Penalis** read-only for
editors.

1. **Penalis → Ringkasan** (`?page=penalis-platform`, `Penalis_Admin::render_overview_page()`)
   - Summary metric cards for pending article reviews, revisions, published
     works, active writers, unverified registrations, suspended accounts, and
     legacy accounts, plus quick-action panels for the latest pending article
     submissions and newly registered writers.
2. **Penalis → Review Karya Tulis** (`?page=penalis-review`, `Penalis_Editorial_Admin::render_page()`)
   - Filter tabs by editorial state (`Menunggu review`, `Perlu revisi`,
     `Ditolak`, `Terbit`) and a filter toolbar for search (title/body), author,
     category, submitted-date range, review cycle, sort field, and sort
     direction. Active filters are preserved across tabs, pagination, the
     detail screen, and the post-decision redirect; tab counts stay global.
   - A 2-column detail review workspace with the rendered article preview,
     metadata header, unified decision form with an accessible confirmation
     modal, link to the native WordPress editor for pre-publication corrections,
     and a vertical review history timeline.
3. **Penalis → Karya Terhapus** (`?page=penalis-trashed`, `Penalis_Editorial_Admin::render_trashed_page()`)
   - Recovery console for published articles that entered the WordPress trash.
     Each entry records the takedown time, acting user, and original editorial
     state; a reviewer can restore it through `wp_untrash_post()` with an
     explicit confirmation. Untrashing from the native Posts screen clears the
     same record, so the console never shows an already-live article.
4. **Penalis → Kalimat Hari Ini** (`?page=penalis-quotes`, `Penalis_Daily_Quotes_Admin::render_page()`)
   - Moderation table of currently active 24-hour `#KalimatHariIni` entries
     accessible to administrators and editors (`edit_others_posts`), with
     search, newest/oldest sorting, pagination (20 per page), and
     reason-required confirmation removal (max 300 characters, with quick-reason
     presets via `admin-post.php?action=penalis_delete_quote_action`), which
     notifies the writer inside `/dashboard/` without sending email.
5. **Penalis → Penulis Penalis** (`?page=penalis-writers`, `Penalis_Admin::render_page()`)
   - Account management table with status tabs (`Semua yang dikelola`, `Aktif`,
     `Menunggu verifikasi`, `Ditangguhkan`, `Akun lama`), search toolbar,
     Instagram handle column (`@username`), collapsible audit history, and
     confirmation modals for all account actions (`Tangguhkan`,
     `Aktifkan kembali`, `Kirim ulang verifikasi`, `Kirim link aktivasi`,
     `Aktifkan langsung`). Site-wide settings moved to **Pengaturan**; the screen
     only links there.
6. **Penalis → Log Email** (`?page=penalis-email-log`, `Penalis_Email_Log_Admin::render_page()`)
   - Administrator-only (`manage_options`). See the
     [transactional email reference](#75-customizable-transactional-emails--markdown-support)
     for delivery history, previews, and test sends.
7. **Penalis → Pengaturan** (`?page=penalis-settings`, `Penalis_Settings::render_page()`)
   - Administrator-only (`manage_options`). For the tab registry, legacy
     aliases, and save flow, see [One Settings Screen](#79-one-settings-screen).
   - See the [data storage reference](#63-options--transients) for setting keys,
     the [email customization contract](#75-customizable-transactional-emails--markdown-support)
     for templates and previews, and the [TOC defaults](#722-built-in-table-of-contents-penalis_toc)
     for heading and placement options.

---

## 6. Data Storage Reference

All workflow, account, editorial, reaction, and TOC data uses native WordPress
metadata and options. One lightweight custom table is created for lifetime post
views so `Most Viewed` queries remain indexed.

### 6.0 Custom Table (`{prefix}penalis_post_views`)

Created and migrated lazily by `Penalis_Views::ensure_table()` (and on
activation). Removed only on opt-in destructive uninstall (`uninstall.php`).

| Column | Type | Purpose |
| --- | --- | --- |
| `post_id` | `BIGINT(20) UNSIGNED PRIMARY KEY` | WordPress `post` ID |
| `views` | `BIGINT(20) UNSIGNED NOT NULL DEFAULT 0` | Lifetime total view count (indexed via `KEY views_post (views, post_id)`) |

### 6.1 User Meta

| Meta Key | Purpose |
| --- | --- |
| `_penalis_account_status` | Current account lifecycle status |
| `_penalis_access_enabled` | Explicit access gate (`1` or `0`) |
| `_penalis_email_verified` | Email verification flag (`1` or `0`) |
| `_penalis_registered_at` | Unix timestamp of registration |
| `_penalis_approved_at` | Unix timestamp of administrator approval |
| `_penalis_approved_by` | User ID of the approving administrator |
| `_penalis_status_log` | Bounded array of status transitions (max 20) |
| `_penalis_otp_registration` | Pending registration verification challenge (opaque ID, HMAC digest, expiry, attempts) |
| `_penalis_otp_legacy` | Pending legacy activation challenge |
| `_penalis_otp_email_change` | Pending email-change challenge |
| `_penalis_email_change_new_email` | Candidate email address awaiting confirmation |
| `_penalis_email_change_expires` | Unix timestamp (default 1 hour TTL) after which an unconfirmed pending email change auto-expires |
| `_penalis_display_name_mode` | Public name mode (`auto`, `first`, `last`, `username`, `custom`) |
| `_penalis_instagram` | Normalized optional Instagram handle (without leading `@`, max 30 chars) for internal admin use |
| `_penalis_onboarding_dismissed` | Flag (`1`) indicating the writer permanently dismissed the dashboard onboarding checklist |
| `_penalis_author_history` | Historical author slugs for 301 redirects |
| `_penalis_author_history_reserved` | Indexed reservation rows preventing slug reuse |
| `_penalis_needs_password` | Flag (`1`) for admin-vouched legacy accounts without a password |
| `_penalis_last_email_failed_at` | Timestamp of most recent outgoing mail failure |
| `_penalis_last_email_failed_context` | Context identifier of most recent mail failure |
| `_penalis_notifications` | Bounded array of editorial notifications (max 50) |
| `_penalis_avatar_file` | Standalone cropped profile photo basename inside `uploads/penalis-avatars/` (`u{id}-{12-hex}.jpg`) |
| `_penalis_legacy_avatar_id` | Penalis-owned protected backup of legacy `{prefix}user_avatar` attachment ID so uninstalling One User Avatar never loses profile photos |
| `{prefix}user_avatar` | Legacy profile photo attachment ID (read-only fallback for existing accounts) |
| `_penalis_daily_quote` | Active `#KalimatHariIni` record (`text`, `created_at`, `expires_at`) — no quote history is stored |
| `_penalis_daily_quote_expires` | Unix timestamp (`expires_at`) indexed for active-quote `WP_User_Query` / `get_users()` lookups |
| `_penalis_daily_quote_publishes` | Bounded rolling 24-hour array of publish timestamps (max 3) enforcing the 3x/24h quota across deletes |

### 6.2 Post Meta

| Meta Key | Purpose |
| --- | --- |
| `_penalis_editorial_state` | Editorial state (`draft`, `pending_review`, `changes_requested`, `rejected`, `published`) |
| `_penalis_review_feedback` | Active reviewer feedback note for the writer |
| `_penalis_writer_note` | Active optional message from the writer to Senators on the latest submission (cleared on reviewer decision; archived in `_penalis_review_history`) |
| `_penalis_submitted_at` | Timestamp of latest writer submission/resubmission |
| `_penalis_submitted_by` | User ID of submitting writer |
| `_penalis_reviewed_at` | Timestamp of latest reviewer decision |
| `_penalis_reviewed_by` | User ID of the reviewer (administrator or editor) |
| `_penalis_review_cycle` | Integer counter incremented on each submission round |
| `_penalis_review_history` | Bounded array of submission and review events (max 50) |
| `_penalis_like_count` | Built-in post Like count (`Penalis_Reactions`); falls back read-only to legacy `pld_like_count` when unset |
| `_penalis_dislike_count` | Built-in post Dislike count (`Penalis_Reactions`); falls back read-only to legacy `pld_dislike_count` when unset |
| `_penalis_toc_disabled` | Per-post Table of Contents override (`'1'` disabled, `'0'` enabled); falls back read-only to legacy `_lwptoc_settings['enabled'] === false` when unset |

### 6.3 Options & Transients

| Key | Kind | Purpose |
| --- | --- | --- |
| `penalis_platform_version` | Option | Installed plugin version for `maybe_upgrade()` |
| `penalis_registration_enabled` | Option | Public writer registration switch (`1`/`0`, default `1`), managed on **Pengaturan → Pendaftaran** |
| `penalis_registration_audit` | Option | Last registration switch change: `state`, `user_id`, `user_login`, `time` |
| `penalis_email_templates` | Option | Serialized associative array containing custom subjects, bodies, and footers for transactional emails |
| `penalis_dashboard_page_id` | Option | Page ID of the `/dashboard/` page |
| `penalis_dashboard_page_created_by_plugin` | Option | Guard ensuring uninstall only removes a plugin-created page |
| `penalis_daily_quotes_page_id` | Option | Page ID of the auto-created `/kalimat-hari-ini/` page |
| `penalis_daily_quotes_page_created_by_plugin` | Option | Guard ensuring uninstall only removes a plugin-created `/kalimat-hari-ini/` page |
| `penalis_remove_data_on_uninstall` | Option | Opt-in flag (`1`/`0`, default `0`) for destructive uninstall, managed on **Pengaturan → Data** |
| `penalis_remove_data_audit` | Option | Last uninstall opt-in change: `state`, `user_id`, `user_login`, `time` |
| `penalis_dashboard_captcha_enabled` | Option | Dashboard-only CAPTCHA switch (`1`/`0`, default `1`). Never mirrors `cfturnstile_login`/`_register`/`_reset` |
| `penalis_dashboard_captcha_audit` | Option | Last CAPTCHA switch change: `state`, `user_id`, `user_login`, `time` |
| `penalis_rate_limits` | Option | Custom per-action rate-limit overrides configured on **Pengaturan → Batas Percobaan** |
| `penalis_trusted_proxies` | Option | Trusted reverse-proxy IPs/CIDRs for proxy-aware client IP resolution |
| `penalis_rate_limits_audit` | Option | Last rate-limit change with actor, timestamp, and only the changed values |
| `penalis_default_avatar_id` | Option | Penalis-owned site-wide default profile photo attachment ID (protected against One User Avatar uninstall) |
| `penalis_legacy_avatar_migrated` | Option | One-time migration flag (`1`) confirming legacy One User Avatar backup completed |
| `avatar_default_wp_user_avatar` | Option | Legacy mirrored default profile photo attachment ID (kept in sync when saved on **Pengaturan → Foto Profil**) |
| `penalis_default_featured_image_id` | Option | Site-wide default featured image attachment ID for published posts (`Penalis_Default_Thumbnail`) |
| `penalis_default_featured_image_audit` | Option | Last default thumbnail change (`state`, `user_id`, `user_login`, `time`) |
| `penalis_views_schema_version` | Option | Installed schema version for `{prefix}penalis_post_views` |
| `penalis_views_pvc_migrated` | Option | Flag (`1`) confirming initial non-destructive Post Views Counter migration completed |
| `penalis_views_dedup_minutes` | Option | Cookie deduplication window for view beacons (`0–1440` min, default `30`) |
| `penalis_views_exclude_staff` | Option | Exclude logged-in Administrator/Editor visits from view counts (`1`/`0`, default `1`) |
| `penalis_views_audit` | Option | Last views settings change (`state`, `user_id`, `user_login`, `time`) |
| `penalis_toc_settings` | Option | Serialized Table of Contents settings (`enabled`, `title`, `min_headings`, `levels`, `position`, `default_collapsed`, `smooth_scroll`) |
| `penalis_toc_audit` | Option | Last Table of Contents settings change (`state`, `user_id`, `user_login`, `time`) |
| `penalis_pending_review_count` | Transient | Cached count of `pending_review` article submissions |
| `penalis_daily_quotes_v1` | Transient | Short-lived (120s) cached list of active `#KalimatHariIni` entries, filtered by `expiresAt > now` on every read |
| `penalis_activation_notice` | Transient | Short-lived post-activation admin notice flag |
| `penalis_dup_notice_<id>` | Transient | One-hour throttle for duplicate registration and legacy notices |
| `penalis_rl_<md5>` | Cache / Transient | Rate-limiter bucket counters (`penalis_rl` object cache group in prod; `GET_LOCK`-serialized transients locally) |

---

## 7. Key Technical Decisions

### 7.1 Vite Instead of `@wordpress/scripts`
The writer dashboard (`/dashboard/`), the public authors directory
(`[penalis_authors]`), and the public `#KalimatHariIni` showcase
(`[penalis_kalimat_hari_ini]`) are standalone React SPAs, not Gutenberg plugins
inside `wp-admin`. [Vite's entry configuration](../vite.config.ts) also
includes a standalone share-card build for public author archives and single
posts. Vite splits the TipTap editor into a lazy-loaded chunk and outputs
`build/manifest.json`. All entry points share the manifest/asset helpers on
`Penalis_Dashboard` (`enqueue_vite_entry()`, `ensure_same_origin_url()`,
`format_module_script_tag()`, `resolve_bundled_template()`,
`render_spa_mount()`, and `brand_assets()`).

`ensure_same_origin_url()` compares full origins (`scheme://host[:port]`), not
bare hosts, and rebuilds from the complete `home_url()` origin, so an off-site
CDN URL (`cdn.penalis.com`), a non-standard port, or an `http`/`https` mismatch
is normalised to the site origin instead of being left cross-origin. Cross-origin
ES modules are blocked without `Access-Control-Allow-Origin`, and an `http`
module on an `https` page is blocked as mixed content; either case leaves the
dashboard and authors directory root empty with no visible error.

### 7.2 TipTap Instead of Gutenberg
Running Gutenberg outside `wp-admin` requires the `@wordpress/*` block registry
and `unfiltered_html` for several blocks. TipTap is headless, MIT-licensed,
lazy-loaded (`React.lazy`), and serializes directly to standard HTML in
`post_content`, with a raw HTML toggle so existing markup is never silently
rewritten. Server-side `wp_kses` remains the sole authority on allowed HTML.

For mobile-first writing ergonomics, `EnterHardBreak`
(`src/features/editor/enterHardBreak.ts`) overrides `Enter` inside non-empty
paragraphs (outside lists) so a single `Enter` inserts a `<br>` line break and
a double `Enter` splits into a new `<p>` paragraph, while headings, lists, and
empty paragraphs keep default TipTap behavior.

### 7.3 Standalone Avatar Storage
Cropped profile photos uploaded from `/dashboard/?view=profile` are re-encoded
server-side as opaque square JPEGs (`256×256`, quality 85, transparent sources
flattened onto white) and stored directly inside
`wp-content/uploads/penalis-avatars/u{user_id}-{12-hex}.jpg` instead of creating
WordPress Media Library attachments. The stored basename is kept in user meta
`_penalis_avatar_file`, and `Penalis_Avatar` registers `pre_get_avatar_data` as
the built-in provider. Replacing or removing an avatar immediately removes the
superseded derived file inside `penalis-avatars/` so storage stays at one file
per user. Because the third-party *One User Avatar* plugin deletes
`{prefix}user_avatar` and resets `avatar_default` in its `uninstall.php`,
`Penalis_Avatar::maybe_migrate_legacy()` automatically copies existing
`{prefix}user_avatar` attachment IDs into `_penalis_legacy_avatar_id` and
`avatar_default_wp_user_avatar` into `penalis_default_avatar_id` (also exposed
with a status check and manual re-sync button on **Pengaturan → Foto Profil**).
Resolution checks `_penalis_avatar_file` → `_penalis_legacy_avatar_id` →
`{prefix}user_avatar` → `penalis_default_avatar_id`, and legacy Media Library
attachments are never deleted when a writer replaces or removes their photo.

### 7.4 Hardcoded Indonesian UI Copy
Penalis is an Indonesian literary community. User-facing copy in the dashboard,
admin screens, and transactional emails is written in natural Indonesian without
a `gettext` translation layer, while code, comments, and developer documentation
are written in English.

Common technical terms and web/publishing concepts are intentionally retained in
English where Indonesian literal translations feel unnatural or awkward to
writers (e.g., *login*, *logout*, *dashboard*, *password*, *link*,
*featured image*, *publish*, *draft*, *review*, *submit*, *read-only*,
*upload*, *download*, *views*, etc.).

### 7.5 Customizable Transactional Emails & Markdown Support
Transactional emails can be adjusted by non-technical administrators via
`Penalis_Email_Settings` without modifying PHP code.
- [`Penalis_Email_Settings::get_registry()`](../includes/email/class-email-settings.php)
  defines template defaults, metadata, allowed variables (`{tag}`), and required
  tags. The administrator-only Email tab offers a template picker, sample-data
  previews, and reset actions for an individual template or all templates.
- **Markdown & CTA Buttons:** Body copy supports inline links
  (`[WhatsApp Group](url)`), bold text (`**bold**`), and standalone links
  rendered as branded table CTA buttons.
- **Safety Net:** Required secret placeholders (`{kode_otp}`,
  `{link_reset_password}`, `{link_review_admin}`, `{link_editor}`) cannot be
  accidentally removed; if absent from a customized body, they are automatically
  appended during save and before dispatch.
- **Recipient Isolation:** Reviewer notifications are dispatched individually in
  a loop rather than pooled via CC/BCC, ensuring private delivery across
  administrators, editors, and the site notification address.
- **Delivery log (Penalis → Log Email):** every attempt that passes through
  `Penalis_Emails::send_mail()` is recorded with its recipient, template,
  subject, status, and — when `wp_mail()` failed — the reason published by the
  `wp_mail_failed` action. The boolean `wp_mail()` returns cannot tell a broken
  mail transport from a mistyped address; the reason can.
- **The log is capped, not archived:** it lives in one option
  (`penalis_email_log`), newest first, capped at 100 entries, and two sends
  finishing in the same instant can drop one entry. That is the trade for having
  no schema and no migration; clearing it is one `delete_option()`. It is also
  removed by the opt-in uninstall, because it stores recipients' addresses.
- **Secrets are never stored:** `{kode_otp}`, `{link_reset_password}`, and
  `{link_aktivasi}` are one-time credentials until they expire or are used. An
  entry carrying any of them stores no payload at all and is not resendable,
  because the message it produced cannot be reproduced.
- **Preview and test send use sample data:** `sample_variables()` fills every
  tag the registry declares with a readable stand-in, so an administrator can
  check the branded layout without minting a working code. Resending re-renders
  the stored payload, which is why only non-secret, non-test entries offer it.
- **Email log navigation.** *Riwayat pengiriman* opens first. It answers
  the question an administrator actually has — and *Kirim percobaan* holds the
  test form and preview. With a full 100-entry history, one page pushed the form
  below the fold; every action now redirects to the history tab so the entry
  that proves what happened is on screen.
- **Both options are removed on the opt-in uninstall:** `penalis_email_templates`
  (site content) and `penalis_email_log` (recipients' addresses) live in
  `uninstall.php`, so "remove data" means all of it.

### 7.6 Built-in Post Views Counter (`Penalis_Views`) & Atlas Compatibility
Penalis Platform replaces the external *Post Views Counter* (PVC) plugin
natively with `Penalis_Views` (`includes/blog-utils/class-views.php`), serving lifetime
view statistics across `/dashboard/` (`Overview.tsx`, `Articles.tsx`,
`Editor.tsx`), `[penalis_authors]` (`AuthorsDirectory.tsx`), `/author/<username>/`
(`Penalis_Author_Archive`), and the Atlas WordPress theme.
- **Dedicated Indexed Table:** Lifetime totals live in
  `{prefix}penalis_post_views` (`post_id BIGINT UNSIGNED PRIMARY KEY`,
  `views BIGINT UNSIGNED NOT NULL DEFAULT 0`, `KEY views_post (views, post_id)`).
  Unpublished articles always report `0` on public/writer surfaces so admin
  previews never leak into writer stats.
- **Non-Destructive Migration from PVC:** On activation/upgrade (and on demand
  from **Penalis → Pengaturan → Views**), `Penalis_Views::migrate_from_pvc()`
  copies lifetime totals (`type = 4 AND period = 'total'`) from
  `{prefix}post_views` using `GREATEST(views, VALUES(views))` so existing counts
  are never lowered and PVC's table is never modified. While PVC is still
  active, `Penalis_Views` defers live counting so views are never double-counted.
- **Cache-Safe Beacon & Bot Filtering:** `assets/js/post-views.js` sends a
  lightweight `POST /penalis/v1/posts/{id}/view` beacon on published single
  posts so counts stay accurate behind full-page caches. The server filters
  known bots/crawlers and browser prefetch/prerender probes (`Sec-Purpose`,
  `Purpose`, `X-Purpose`, `X-Moz`), optionally excludes logged-in staff
  (`penalis_views_exclude_staff`, default `1`), enforces a configurable
  per-post cookie deduplication window (`penalis_views_dedup_minutes`, default
  `30`, range `0–1440`), and rate-limits per IP (`post_view_ip`).
- **Atlas Theme Compatibility Bridge:** When PVC is inactive/deleted,
  `includes/blog-utils/pvc-compat-class.php` provides a minimal `Post_Views_Counter` class
  stub and `includes/blog-utils/pvc-compat.php` provides the pluggable
  `pvc_get_post_views( $post_id )` function (accepting an int or `int[]`), while
  `Penalis_Views::filter_posts_clauses()` translates `WP_Query`
  `orderby => 'post_views'` into a `LEFT JOIN` against
  `{prefix}penalis_post_views` so Atlas theme view labels and `Most Viewed`
  widgets continue working untouched.
- **Administrator Overrides:** Administrators (`manage_options`) can manually
  adjust any post's view count in the Block Editor (`PluginPostStatusInfo`,
  `assets/js/admin-views-editor.js`), Classic Editor meta box, or `/wp-admin/edit.php`
  Quick Edit + sortable `Views` column (`assets/js/admin-views-quick-edit.js`).

### 7.7 Frontend CSS Architecture
The dashboard and authors directory use plain CSS with shared custom
properties; there is no preprocessor, utility framework, or CSS-in-JS layer.
- **One token source:** `src/styles/tokens.css` declares brand, state, radius,
  and shadow tokens on `.penalis-dashboard-root`, `.penalis-authors-root`, and
  `.penalis-quotes-root`. Each root overrides neutral values (border, text,
  muted, shadow) in its own entry stylesheet; the public directories use a
  lighter frame because they render inside a public theme. A shared value must
  keep the same custom-property name across roots.
- [`src/styles/main.css`](../src/styles/main.css) is the source for CSS
  import order, which defines the cascade. Check selectors that rely on source
  order before moving an import.
- **Vite inlines CSS imports:** Vite merges CSS `@import` statements into one
  stylesheet per entry, so `build/manifest.json` still lists one CSS file each
  for `src/app/index.tsx`, `src/authors/index.tsx`, and `src/quotes/index.tsx`
  (with `src/quotes/quotes.css` also `@import`ing `../styles/share-card.css`).
  Importing a shared CSS file from a TSX entry instead makes Vite emit a
  separate CSS chunk that is not listed in the entry's `css` array.
  `Penalis_Dashboard::enqueue_vite_entry()` enqueues only that array, so such a
  stylesheet would never load in WordPress. Use CSS `@import` inside the entry
  stylesheet for shared CSS.
- **Standalone plugin CSS (`assets/css/`):** `assets/css/admin.css` is loaded
  directly by `Penalis_Admin` on `wp-admin` screens,
  `assets/css/author-archive.css` is loaded directly by `Penalis_Author_Archive`
  on author archive requests (matching the light neutral scale of
  `.penalis-authors-root`), `assets/css/writer-guide.css` is loaded directly by
  `Penalis_Writer_Guide` on `/panduan/`, `assets/css/article-share.css` is
  loaded directly by `Penalis_Article_Share` (and `Penalis_Reactions`) on single
  posts and wherever `[penalis_share_article]` renders, and `assets/css/toc.css`
  is loaded directly by `Penalis_Toc` only on posts that render a Table of
  Contents. None of them is part of the Vite build; do not inline those rules in
  PHP.
- **Dual Light/Dark Mode (`html[data-theme="dark"]`):** `src/styles/tokens.css`,
  the SPA entry stylesheets (`src/authors/authors.css`, `src/quotes/quotes.css`),
  and the public standalone stylesheets (`author-archive.css`,
  `writer-guide.css`, `article-share.css`, `toc.css`) declare dark-mode token
  and surface overrides keyed on `html[data-theme="dark"]`. Solid primary/senator/danger
  button hover states use dedicated tokens (`--penalis-accent-hover`,
  `--penalis-senator-hover`, `--penalis-danger-solid*`) so luminous dark-mode
  text tokens (`--penalis-accent-strong`, `--penalis-senator-strong`) never wash
  out white button labels.
- **Fixed brand glyph:** the verified badge SVG uses a literal Twitter blue
  (`#1d9bf0`) in `base.css` rather than a token, because it is a fixed brand
  mark that must not be recoloured by a theme override.

### 7.8 Dashboard CAPTCHA Switch vs. Site-Wide Turnstile
`Penalis_Turnstile` adapts the Simple Cloudflare Turnstile plugin instead of
reimplementing verification. That plugin's options (`cfturnstile_login`,
`cfturnstile_register`, `cfturnstile_reset`) describe the *whole site*, not just
`/dashboard/`, so switching one of them off from Penalis would strip protection
from `wp-login.php` as well — the exact problem the dashboard switch exists to
avoid.
- **One Penalis-owned flag:** `penalis_dashboard_captcha_enabled` is applied
  inside `Penalis_Turnstile::is_enabled_for()`, after the third-party toggles
  are read. Rendering (`frontend_config()`, `enqueue_scripts()`) and server
  verification (`verify()`) both pass through that method, so a single flag
  silences widget, token, and verification together — no React change is
  needed, and the SPA simply receives `{ enabled: false }`.
- **`is_available()` is never gated:** it reports whether the third-party plugin
  is present and usable, so the settings screen can still explain the site-wide
  state while the dashboard is silenced.
- **Availability carries a reason:** `is_available()` is a thin wrapper around
  `availability()`, which returns `{ available, reason }` with one of
  `plugin_missing`, `keys_missing`, `untested`, `whitelisted`, `filtered`,
  `failover`, or `available`. The configuration problems are `plugin_missing`,
  `keys_missing`, and `untested`. Whitelist rules, the outage failover, and the
  `cfturnstile_widget_disable`
  filter bypass Turnstile for a single request on a site that is otherwise fully
  protected. Never collapse them back into one boolean: the status card used to
  report a healthy site as "not configured" purely because the administrator
  reading the screen matched a whitelist rule.
- **Status card splits configuration from runtime:** `Penalis_Settings::turnstile_status_rows()`
  renders the status rows (`Plugin`, `Configuration`, `Site key`,
  `Secret key`, `Protected WordPress forms`, `Current status`). The
  `Configuration` row ignores bypasses; the `Current status` row names them. The
  copy is English on purpose (see the language convention in `AGENTS.md`) while
  the rest of the tab stays Indonesian.
- **The login bypass is unconditional:** Simple Cloudflare Turnstile hooks
  `authenticate` whenever `cfturnstile_login` is on, and that check runs for
  every `wp_signon()` call, including the dashboard form. Penalis verifies the
  single-use token itself, so it always bypasses the third-party check around
  `wp_signon()`. Making that bypass conditional on the dashboard switch would
  break every dashboard login while the switch is off.

### 7.9 One Settings Screen
Site-wide settings used to live wherever the related feature did — email
templates on their own submenu, the default profile photo on **Penulis
Penalis**. Each new option therefore needed a new decision about placement, and
the curation screens slowly mixed account work with configuration.
- [`Penalis_Settings::tabs()`](../includes/settings/class-settings.php) defines
  the sidebar groups, ordering, and renderer callbacks. Routine configuration
  appears under **Pengaturan Utama**. Security and data settings appear under
  **Sensitif & Sistem**, with warnings and reset actions. The sidebar and
  panel occupy separate columns on wide screens. Use `tab_aliases()`
  in the same class for retired tab slugs.
- Feature handlers keep their own `admin_post_*` actions and redirect back
  with `penalis_message` or `penalis_error`. The settings shell renders the
  notice through `message_for()` or `error_for()`.
- **Every switch is audited:** the CAPTCHA switch, the registration switch, and
  the uninstall opt-in each write their own `*_audit` option (`state`,
  `user_id`, `user_login`, `time`) through one `record_audit()` helper. When a
  feature silently stops working, "who changed this and when" is the first
  question, and it should not need a separate log table.
- **Destructive settings need a typed confirmation:** enabling data removal
  requires typing `HAPUS`, and only on the off → on transition.
  `Penalis_Settings::is_data_confirmation_valid()` holds that rule so it is unit
  tested instead of living only inside the POST handler.
- **Registration is gated twice:** the server rejects signups when the switch is
  closed (`penalis_registration_closed`, 403), and the SPA hides the entry point
  *and* falls back to login for a stale `?penalis_register=1` deep link
  (`resolveEntryMode()` in `src/features/auth/authNav.ts`). Legacy activation,
  login, and password reset are deliberately untouched by the switch.
- **Server-rendered tabs:** `&tab=<slug>` survives reloads, can be bookmarked,
  and lets a redirect land on the right group. JavaScript tab switching is only
  used *inside* the Email tab, for the template groups.
- **Retired URLs redirect:** `?page=penalis-email-settings` forwards to
  `?page=penalis-settings&tab=email` on `admin_init` rather than being deleted,
  because bookmarks and old admin notices still point at it.

### 7.10 Autosave Without Browser Storage
A writer who loses a manuscript stops trusting the platform. The obvious fix —
mirroring the draft into `localStorage` — was rejected: the privacy policy
promises the dashboard never stores draft content on the device, and that
promise matters most on a shared computer or a borrowed phone.
- **Drafts live on the server:** autosave writes through the same
  `POST /wp/v2/posts` endpoint as the button, so no manuscript ever exists in
  `localStorage`, `sessionStorage`, or IndexedDB. The draft also follows the
  writer to another device, which device storage could never do.
- **Timing is a pure function:** `src/lib/autosave.ts` decides the delay —
  four seconds after the writer pauses, at most one write every 20 seconds, at
  most 60 seconds of unsaved work while typing continues, and 30 seconds of
  backoff after a failure. Keeping it out of the component is what makes the
  schedule testable.
- **The 60-second cap is WordPress's own default:** `AUTOSAVE_INTERVAL` is
  defined as `MINUTE_IN_SECONDS` in `wp-includes/default-constants.php`, so the
  dashboard matches the number an administrator already knows instead of
  inventing a second one.
- **The minimum gap is what makes that number true:** an interval is a maximum
  age, not a minimum spacing, so without the 20-second floor a writer who types
  in bursts would still save every few seconds and the interval would describe
  nothing.
- **Why 60 seconds is safe here but would not be without the other layers:**
  core's editor can afford the same interval because it mirrors the draft into
  `sessionStorage` between saves (`wp-includes/js/dist/editor.js`). Penalis
  keeps no local copy by design, so the hidden-tab flush and the recovery
  banner carry the weight that local autosave carries in Gutenberg.
- **A new article is created only when there is something to keep:** a title of
  three characters or roughly 40 visible characters of body text. Merely
  opening the editor still creates nothing.
- **The nonce is refreshed in place, never by reloading:** `refreshNonce()`
  calls core's `admin-ajax.php?action=rest-nonce`, which doubles as a session
  probe — a nonce means the session is alive, `0` means it is gone. Writes
  retry once with the new nonce, so a stale tab heals itself. Reloading is the
  one recovery path that would destroy the very text it is meant to save.
- **Failures surface where the writer is looking:** the sticky action bar
  carries `Gagal menyimpan — sesi berakhir`, and the recovery banner keeps the
  text in the tab behind three actions: retry, sign in from a new tab, or copy
  the manuscript. Raw WordPress messages ("Cookie check failed") are never shown
  for an authentication failure.
- **Background refreshes must not remount the editor:** `loadAccount({ silent:
  true })` skips the full-screen loading gate, because that gate replaces the
  whole shell and would discard everything held in memory.
- **Revisions are the cost, so drafts are capped at 20:** every autosave creates
  a WordPress revision. `Penalis_Revisions` caps `wp_revisions_to_keep` for
  `post` drafts, and a stricter site setting still wins — including `0`, which
  keeps revisions disabled. Twenty is derived from the autosave cadence: one to
  two writes a minute means ten to twenty minutes of recoverable history, and
  an 8 KB article is capped at about 160 KB. Sites can change the depth with
  the `penalis_draft_revisions` filter; returning `0` opts out of the cap.

### 7.11 Password Strength Meter Is Advisory Only
The server enforces one password rule: `PASSWORD_MIN_LENGTH` characters. The
meter in `src/components/PasswordStrengthMeter.tsx` deliberately does not add a
second, stricter one.
- **A client-only meter cannot lock anyone out:** if the browser rejected a
  password the server would have accepted, a writer on another browser (or with
  JavaScript disabled) would have no way to know which rule applied. Guidance
  that is always satisfiable is worth more than a gate that disagrees with the
  authority.
- **Scoring is a rubric, not an entropy estimate:** `src/lib/passwordStrength.ts`
  awards points for reaching 12 characters (2), 16 characters (1), mixed case
  (1), a digit (1), a symbol (1), and variety (1), then maps 0–7 points onto
  strength labels. Every point corresponds to something the writer can act on.
- **Weak shapes are capped, not docked:** a single repeated character, digits
  only, or a dictionary word with decoration (`P@ssword2024`) is limited to
  "Lemah" no matter how the rubric scores it. Dictionary matching is by prefix
  after undoing the usual substitutions, because appending digits to a known
  word is the most common weak pattern and an exact match would miss it.
- **The meter is part of the field's description:** it renders inside
  `PasswordPairFields` (registration, legacy activation, password reset) and in
  **Pengaturan → Ganti Password**, carries the `id` referenced by the input's
  `aria-describedby`, and announces changes through `role="status"`. Its visual
  segments are `aria-hidden` decoration — the label carries the message, so the
  score is never communicated by colour alone.
- **Nothing is rendered before the first keystroke:** a meter pinned at "Sangat
  lemah" for an untouched field is noise, and the persistent hint already states
  the minimum length.

### 7.12 Confirmation Feedback Waits for Certainty
`passwordMatchStatus()` in `src/lib/validation.ts` decides what the confirmation
field says while the writer is still typing. It exists because the obvious
implementation — compare on every keystroke — is unusable: a confirmation being
typed is always shorter than the password and therefore always "different", so
the field would turn red on the first character and stay red until the last.
- **Two triggers, one rule:** a mismatch is reported once the field has been
  blurred at least once, or as soon as the confirmation is at least as long as
  the password. The second trigger is safe because at that length the values can
  no longer become equal without deleting something.
- **Equality is never premature:** a match is reported the moment both fields
  hold the same value, with no wait for blur. Positive feedback costs nothing.
- **One sentence, two moments:** the submit-time validator and the live hint
  share `PASSWORD_MISMATCH_MESSAGE`, so the writer does not read "Password tidak
  cocok." from one and a reworded variant from the other.
- **The hint and the submit error never stack:** when a submit error is present
  the live hint steps aside, and a matched pair hides a stale error from the
  previous submit instead of leaving it on screen until the next one.
- **Still not enforcement:** the browser reports; the server decides. A writer
  who submits a mismatched pair gets the same rejection as before, and no
  JavaScript at all only loses the early warning.

### 7.13 Editor Keyboard Shortcuts
`src/lib/shortcuts.ts` maps `Ctrl/Cmd+S` to save, `Ctrl/Cmd+Enter` to the submit
confirmation, and `?` to the shortcut reference. Both decisions — which chord is
which shortcut, and whether a keystroke belongs to a text field — are pure
functions, which is why they can be tested without a DOM.
- **`Ctrl+S` must be intercepted:** in a browser it opens "save page", which is
  never what a writer wants mid-sentence. `Ctrl+Shift+S` is deliberately left
  alone so the browser keeps its "save as" meaning instead of silently becoming
  a second save.
- **`Ctrl+Enter` opens the confirmation, never submits:** submitting locks the
  article until an administrator decides, so the keyboard takes the writer to
  the same dialog as the button rather than skipping the explanation.
- **`?` is a printable character:** the handler skips it whenever the event
  target is a form control or a `contenteditable` element, or sits inside one.
  Without that check the first question mark in a manuscript would open a dialog
  instead of appearing on the page. `Ctrl+S` and `Ctrl+Enter` still work there —
  that is where a writer actually is when reaching for them.
- **The listener captures:** the rich text editor handles keydown on its own
  element and may stop propagation, which would hide `Ctrl+S` from a bubbling
  listener. Capturing is safe because no printable character is intercepted.
- **Shortcuts are inert while a dialog is open,** but `preventDefault()` still
  runs: leaving `Ctrl+S` to the browser would stack the "save page" prompt on
  top of the editor's own dialog.
- **The trigger is hidden on touch screens:** the `?` button advertises
  something a phone cannot do and costs a slot in an action bar that already
  wraps. The test is `@media (pointer: coarse)`, not viewport width — a narrow
  desktop window still has a keyboard, a tablet at 1024px does not. The
  keyboard handler itself stays active everywhere, so a tablet with a physical
  keyboard keeps working shortcuts and only loses the reminder.
- **`window.confirm` is gone:** leaving the editor with unsaved work now uses
  `ConfirmDialog`, which can name the article and focuses "Tetap di sini" first.
  `beforeunload` stays as-is — closing a tab is the one prompt the browser owns,
  and it cannot be replaced by page UI.

### 7.14 Toasts and View-Change Focus
Place confirmations near the action and announce dashboard view changes.
- **Toasts are for one-line confirmations only.** "Karya tulis dihapus",
  "Foto profil diperbarui", and all `/dashboard/?view=settings` save/credential
  confirmations (username, email, password, notification preferences) are
  reported by a fixed stack at the bottom-right, because an inline banner at
  the top of the screen reports an action the writer took further down — and
  inserting it pushes the list they were looking at. Anything that needs
  explaining (a save failure with a retry, a multi-line warning) stays an
  inline banner: a message that expires cannot carry a button the writer still
  needs.
- **Loading Toast presentation (`Toast.tsx`, `src/lib/toasts.ts`):** Supports
  tones (`success`, `info`, `warning`, `danger`) with localized Indonesian
  headings (`Berhasil`, `Informasi`, `Perhatian`, `Gagal`), tone-matched
  borders and circular icon badges, and a circular SVG countdown ring around
  the close button for timed toasts (`6000ms`) that pauses both the JS timer
  and ring animation while hovered or keyboard-focused.
- **The live region is always mounted.** Assistive technology only announces
  changes inside a region that already exists, so a container rendered together
  with its first toast would be silent. `Toast.tsx` renders the empty region on
  every page and appends into it.
- **Errors do not expire.** `toastLifetime()` returns `0` for `danger` (no
  countdown ring): a message that disappears after six seconds is a message a
  writer may never read, and the action that failed is usually the one they
  were waiting for. `success`, `info`, and `warning` leave on their own once
  seen. The stack caps at three, dropping the oldest — the newest describes
  what just happened.
- **Which notices stay banners:** anything that instructs the next step,
  carries a button, or represents persistent state. That covers the
  terminal success screens in the auth gate (a notice, an explanation, and a
  button — the screen's content, not a confirmation), persistent editor/account
  status notices (published read-only, pending review, revision requested,
  session-expired recovery), and inline validation/error banners. Signed-in
  username and password changes keep the current browser signed in and report
  completion via toast, while the signed-in email-change OTP step shows its
  direct instructions inside `OtpForm` (with an inline *Ubah email* action and
  direct resend confirmation).
- **A view change moves focus to the new heading.** The shell is persistent, so
  without this a keyboard user's next Tab continues from the nav they just left
  and a screen-reader user is told nothing. Focusing the heading *is* the
  announcement — the heading is read as it takes focus — so there is no second
  live region repeating it. The effect also resets the scroll position, which
  otherwise stays wherever the previous view left it.
- **A ref guards the first render.** `previousViewRef` starts at the current
  view, so opening the dashboard on a deep link does not move focus away from
  the browser's own navigation.
- **Async views fall back to `<main>`:** a view that renders a spinner first has
  no heading yet, and the landmark still takes focus away from the nav strip.

### 7.15 Overview Trend Metrics
The Ringkasan screen shows an eight-week trend (`Penalis_Analytics`) computed
entirely from the editorial metadata the review workflow already writes. There is
no second source of truth and no extra table.
- **Submissions per week** counts articles whose *latest* `_penalis_submitted_at`
  falls in that week. The meta is overwritten on every resubmission, so this is
  "articles submitted that week", not "every submit event in history".
- **Time to publish** is the median from the last submission to the approving
  review. Median, not mean: one article that sat for two months must not define
  the typical turnaround.
- **Approval rate** compares published against rejected decisions in the window.
  "Changes requested" is excluded — it is not a decision yet, and counting it as
  a rejection would understate the rate.
- **Durations pick their own unit.** A community that approves in minutes would
  read "0,0 hari"; `duration()` returns minutes under an hour, hours under a day,
  days above.
- **The chart is a list, not a canvas.** Every bar carries its value and week
  label as text, so the numbers read without colour, hover, or JavaScript.
- **Weeks start on Monday in the site timezone,** and boundaries are computed
  with `modify( '+1 week' )` so a daylight-saving shift moves the boundary with
  local midnight instead of sliding the week by an hour.

### 7.16 Review Queue in the Dashboard
Reviewers work the queue at `/dashboard/?view=review` instead of switching to
wp-admin. The view is `src/features/review/ReviewQueue.tsx`.
- **Shared editorial decision service.** `POST /articles/{id}/decision` calls
  `Penalis_Editorial_Workflow::apply()`, exactly like the wp-admin handler. The
  state machine, the per-article advisory lock, the stale-cycle guard and the
  "feedback is required" rule live there, so the SPA cannot approve something
  wp-admin would refuse.
- **The reviewer does not need writer capabilities.** `require_reviewer()` checks
  `edit_others_posts` on its own; an administrator without the writer role can
  clear the queue. The nav item is hidden for writers rather than shown disabled.
- **`expected_cycle` is mandatory.** The client sends the cycle it displayed.
  The policy treats a missing cycle as stale, which is what stops a second
  reviewer from overwriting a round they never read.
- **A failed decision keeps the dialog open.** A stale cycle or a lock is
  recoverable once the reviewer reads the reason; closing would discard the
  notes they typed.
- **Queue order is oldest first.** A review queue is worked front to back, so
  `modified ASC` puts the longest wait on screen.
- **Full manuscript reading before deciding.** Clicking a submission title or
  **Baca karya** opens an in-page reader workspace powered by
  `GET /articles/{id}`, displaying the complete article content inside a
  sandboxed frame alongside word count, featured thumbnail, categories, tags,
  latest feedback, review history, and the decision actions.
- **The open submission is URL state, not component state.** The reader is keyed
  by `?view=review&id=<post_id>`, mirroring the writer editor's `id` parameter,
  so a notification can deep-link to one manuscript, a reload keeps the same
  article on screen, and Back closes the reader instead of leaving the
  dashboard. Closing the reader replaces the history entry, so Back from the
  queue returns to wherever the Senator came from.
- **A processed article is readable but not decidable.** A notification can
  outlive the round it announced (another reviewer already decided). The reader
  still renders the manuscript and its review history but withholds the decision
  buttons and explains why, instead of offering an action the stale-cycle guard
  would refuse. The gate is the article's current editorial state, not the
  presence of a decision in the history: an article returned to `draft` or
  trashed from `wp-admin` is equally not awaiting a decision.
- **The decision dialog belongs to the screen it was opened from.** Because the
  reader is URL state, Back/Forward or a notification for another article can
  swap the article underneath an open dialog. The dialog records the
  `readingId` it was opened for and is hidden in the same render when that id
  changes, so a confirmation for article A can never be submitted against
  article B.
- **Opening or closing the reader resets scroll and focus.** The shell only does
  that on a view change, and the reader is a sub-state of Review, so the queue
  does it itself: the page scrolls to the top and focus moves to the reader
  heading (or the back link while the article is still loading).

### 7.17 Role-Mode Dashboard Shell
The dashboard serves two audiences from one URL, so the shell has to say which
mode is on screen and refuse to open the other one's screens. The role model is
the mechanism; `src/lib/permissions.ts` and `src/lib/navigation.ts` hold it.
- **One resolved role per render.** `resolveDashboardRole()` reads the server's
  `role` and falls back to the capability flags only for pre-role payloads.
  Every consumer — navigation, render switch, notification rows, settings —
  takes that value instead of re-deriving the answer from `canWrite` and
  `isReviewer`. Staff is resolved before writer, which enforces the
  "no hybrid accounts" rule in the UI as well as on the server.
- **The access table is the only rule.** `VIEW_ACCESS` in `permissions.ts` maps
  each `ViewName` to the roles that may open it. `navigate()`, the deep-link
  clamp, and the render switch read the same table.
- **Nothing is rendered disabled.** `navGroupsForRole()` returns the groups a
  role can actually use. A staff account has no Daftar Karya, editor, Media, or
  Profil entry at all — a greyed-out door is still a door that never opens.
  Writing is an action (the primary button on Ringkasan and Daftar Karya), not a
  navigation destination.
- **The mode is named in the header.** The title is **Dashboard Penulis** or
  **Dashboard Senator**, with a `RoleChip` beside it ("Penulis" or
  "Senator · Administrator"/"Senator · Editor"). The chip is text, never colour
  alone. `.penalis-app--senator` re-points the accent tokens, so the nav, primary
  buttons, badges and focus ring shift to the Senator palette together.
- **Deep links clamp and say so.** A staff account opening `?view=editor` sees
  Ringkasan plus a notice explaining that the account has no editor, and the URL
  is rewritten so a reload does not re-request the view.
- **Back/Forward work.** User navigation uses `pushState`; the shell listens for
  `popstate`, so a curation round (Ringkasan → Review → read → back) stays inside
  the dashboard instead of leaving it on the first Back.
- **The two-accounts rule is stated once.** A Senator sees one note on
  Ringkasan ("Ingin menulis? Logout lalu masuk dengan akun Penulis kamu") and
  the same sentence at the foot of the account menu, rather than a standing
  banner on every screen.

### 7.18 Public Author Archive (`Penalis_Author_Archive`)
Public author archives (`/author/<username>/`) are rendered by a server-side
PHP template (`templates/author-archive.php`) inside the active theme's header
and footer rather than a React SPA or an Elementor Theme Builder template.
- **Server-rendered for SEO and native pagination:** Crawlers, social link
  previews, SEO plugins, and WordPress's native `/author/<username>/page/N/`
  main loop all receive complete HTML on initial load with zero loading flash.
  The bundled archive uses `penalis_theme_pagination()` when the theme provides
  it. Other themes use the plugin's native pagination with text labels.
- **Opt-out and theme override:** `Penalis_Author_Archive::maybe_use_template()`
  hooks `template_include` at priority `99`, respects the
  `penalis_use_author_archive_template` boolean filter, and resolves through
  `Penalis_Dashboard::resolve_bundled_template()` so a theme can still override
  it by providing `penalis-author-archive.php`.
- **Native badge rendering without JS DOM injection:** Both
  `templates/author-archive.php` and Penalis Theme's single-post author box
  render `Penalis_Authors::verified_badge_html()` and `senator_badge_html()`
  directly in PHP (no `wp_footer` DOM injection script). Both `/author/` and
  `/author/<username>/` keep a tighter gap between consecutive badges
  (`Verified` ↔ `Senator`) than between the display name and the first badge.
- **Unified sharing & minimalist action layout:** The top-right bar next to the
  avatar keeps a single **Bagikan** button (alongside **Bagikan** triggers on
  the active `#KalimatHariIni` card and each `.penalis-archive-card` footer)
  that opens the Canvas share-card modal (`src/share-card/author-archive.ts`),
  which also includes a secondary copy-to-clipboard action. `assets/js/author-archive.js`
  stays focused on direct profile URL copy, the bio collapse toggle, and stale
  quote expiry. Owner-only actions (**Edit Profil**, **Tulis Karya**, and
  **#KalimatHariIni**, gated by `can_write()`) sit below the bio.
- **Locale-independent Indonesian dates, stats strip & clean excerpts:** The
  joined date uses `Penalis_Datetime::format_indonesian_month_year_gmt()`
  (`Desember 2025`) so it stays Indonesian even when WordPress's Site Language
  is English. The profile stats strip displays **Karya Terbit**, **Total
  Views**, and **Total Likes** (switching to a stacked 3-column single-row grid
  on mobile viewports `<= 640px`), while article cards use `d/m/Y` (`31/12/2026`),
  show per-card views and likes, and use `Penalis_Article_Share::clean_excerpt()`
  so `<br>` and block breaks inside poetry render as spaces instead of gluing
  lines together.
- **Bio limit & legacy collapsible display:** `Penalis_Policy::normalize_bio()`
  collapses consecutive blank lines to a single newline and `Penalis_Policy::MAX_BIO`
  enforces a `250`-character cap on profile updates without deleting existing
  longer bios in user meta. On the public archive, bios exceeding `250`
  characters (or `>= 3` explicit newlines) render with CSS `line-clamp` (`3`
  lines on desktop, `5` on mobile) and a **Selengkapnya** / **Lebih sedikit**
  toggle (`assets/js/author-archive.js`), hidden automatically if the viewport
  does not overflow; shorter bios show no toggle.

### 7.19 Ephemeral `#KalimatHariIni` (`Penalis_Daily_Quotes`)
Active writers can publish one short sentence (plain text, up to 200 characters
and 3 lines) that stays live for 24 hours on `/author/<username>/` and on the
auto-created `/kalimat-hari-ini/` showcase (`[penalis_kalimat_hari_ini]`).
- **Ephemeral user meta, no custom table, no quote history:** Each writer holds
  at most one active record in `_penalis_daily_quote` (`text`, `created_at`,
  `expires_at`) plus `_penalis_daily_quote_expires` for active-quote queries.
  Once 24 hours pass or the quote is deleted, the text is gone.
- **In-place editing & rolling 3x/24h rate limit under a per-user lock:**
  Writers may edit their active quote in place (`Penalis_Daily_Quotes::update()`,
  `POST`/`PUT`/`PATCH /penalis/v1/quotes/me`) or delete and republish within 24
  hours, capped silently at 3 publishes/edits per rolling 24-hour window
  (`_penalis_daily_quote_publishes`). Editing preserves the original
  `created_at` and `expires_at` timestamps so it never resets the 24-hour timer
  or bumps the quote to the top of `/kalimat-hari-ini/`, and submitting
  unchanged normalized text is a no-op that consumes no quota. Deleting never
  restores used slots, and publish/update/delete all run inside
  `Penalis_Account_Status::with_advisory_lock( 'penalis_daily_quote_' . $user_id )`
  so concurrent requests cannot exceed the limit. Quota counters stay hidden
  in normal dashboard states and surface only when the rolling limit is
  exhausted.
- **Instant suspension & cache-safe expiry:** `get_active_for_user()` requires
  `Penalis_Account_Status::can_write()`, so suspending a writer immediately
  hides their quote. `query_quotes()` re-filters `expiresAt > now` even on
  transient cache hits, and `templates/author-archive.php` emits
  `data-expires-at` so `assets/js/author-archive.js` removes a stale cached card
  in the browser if full-page HTML caching lags behind the 24-hour mark.
- **Theme-safe Social Note cards:** Quote cards across `/dashboard/`,
  `/author/<username>/`, and `/kalimat-hari-ini/` use `<div>` + `<p>` instead of
  `<blockquote>` / `<footer>` so active WordPress themes cannot inject
  `blockquote::before` quotation glyphs or double dashes, and render
  `#KalimatHariIni` as clean accent-colored hashtag text (clickable to
  `/kalimat-hari-ini/` on the author archive, non-clickable on the showcase and
  dashboard). On `/kalimat-hari-ini/`, the signed-in writer's own card receives
  the `.penalis-quote-card--self` subtle highlight and shine sweep (without the
  `"You"` badge reserved for `/author/`).
- **Centralized Senator moderation with required reason:** The public
  `/kalimat-hari-ini/` page stays strictly read/share-only (no moderation nonce
  or delete button; every quote card carries a single unified **Bagikan** button
  opening the Share Card modal with an in-modal **Salin kutipan** action).
  Senators (administrators and editors) moderate active quotes from **Dashboard
  Senator** (`/dashboard/?view=quotes`, `QuotesModeration.tsx` with search,
  sort, and load-more pagination) or `wp-admin` (**Penalis → Kalimat Hari Ini**,
  `Penalis_Daily_Quotes_Admin`). Both entry points require a sanitized plain-text
  removal reason (up to 300 characters, with quick-reason presets) and
  call `Penalis_Daily_Quotes::moderate_delete()`, which records a dashboard-only
  `quote_removed` notification (`Penalis_Editorial_Notifications::notify_quote_removed()`)
  without sending email.

### 7.20 Shareable Social Cards (`Penalis_Article_Share`, `src/lib/shareCard.ts`)
Writers, readers, and Senators can generate ready-to-post PNG cards for
Instagram Story (`9:16`, 1080×1920) and Feed (`1:1`, 1080×1080) entirely in the
browser with zero server-side image processing or external services.
- **Pure Canvas 2D engine (`src/lib/shareCard.ts`):** Renders the card types
  (`profile` with `Karya Terbit`, `Total Views`, and `Total Likes` via
  `buildProfileCardStats()`, `quote`, `article` with `dd/mm/yyyy` publish
  dates, and `article_quote` for reader-highlighted excerpts with adaptive
  poetry-safe typography, `dari karya tulis “...”` attribution, author row, and
  publish date) across editorial themes (**Kertas**, **Senja**
  golden-hour editorial palette, **Malam**) with official Penalis brand assets
  (`assets/images/logo.png` and `assets/images/icon.png` served same-origin via
  `Penalis_Dashboard::brand_assets()`), Canvas-drawn Verified and Senator
  badges, CORS-safe avatar/cover image loading with monogram/typographic
  fallbacks, and dynamic font inheritance (`resolveThemeFontFamily()` inspects
  the active page's computed `font-family`, preloads weights via
  `document.fonts`, and falls back to `Plus Jakarta Sans`). Inside the modal,
  users can share the PNG directly via Web Share API Level 2
  (`navigator.canShare({ files })`), download it (`Unduh PNG`), or copy the
  underlying link/quote (**Salin tautan profil**, **Salin kutipan**, **Salin
  tautan karya**).
- **Shared renderer and surface wrappers.** React surfaces (`/dashboard/`
  and `/kalimat-hari-ini/`) render `<ShareCardModal>` (`src/components/ShareCardModal.tsx`
  + `src/styles/share-card.css`). Public PHP-rendered surfaces
  (`/author/<username>/` and single posts) load the standalone vanilla-TS Vite
  entry (`src/share-card/author-archive.ts`) so visitors never download React
  just to share a card; each trigger references an embedded
  `<script type="application/json">` payload printed once per article/profile.
- **Reader text-selection quote sharing (*Sorot Kutipan Pembaca*, `src/share-card/selectionShare.ts`):**
  On published single posts when `enable_selection_quote_share` is enabled in
  **Penalis → Pengaturan → Tampilan Artikel** (filterable via
  `penalis_enable_selection_quote_share`), `Penalis_Article_Share::mark_selection_quote_boundaries()`
  brackets `the_content` (priority `998`) with hidden start/end marker spans
  (`data-penalis-quote-start` / `data-penalis-quote-end`, avoiding wrapper
  `<div>`s that could break theme direct-child CSS selectors) and ensures the
  article JSON payload is embedded once. Highlighting 15–320 characters (up to
  8 lines, at least 2 words, excluding TOC, share bar, code, inputs, and
  buttons) reveals a single **Bagikan Kutipan** pill (floating above/below the
  selection on desktop, or docked at the bottom safe area on touch/narrow
  viewports to avoid colliding with native OS copy menus) that opens the
  vanilla Share Card modal with `kind: 'article_quote'`.
- **Single-post integration (`Penalis_Article_Share` + `Penalis_Reactions`):**
  Provides both the `[penalis_share_article]` shortcode (optional `id` and
  `label` attributes) and an automatic bottom action bar on published single
  posts (`is_singular('post')`) that combines built-in **Like / Dislike**
  controls (`Penalis_Reactions`) with the **Bagikan** trigger. When **Penalis
  Theme** (`PENALIS_THEME_VERSION`) is active, the auto-bar hooks
  `penalis_after_article_content` at priority `5` (below post tags, above the
  author box and comments); on other themes it appends late on `the_content`
  (priority `999`). If `[penalis_share_article]` is placed manually in a post or
  template, or if the `penalis_auto_append_article_share` filter returns
  `false`, the auto-bar skips automatically so it never renders twice.
- **Shared poetry-safe excerpt helper:** `Penalis_Article_Share::clean_excerpt()`
  replaces `<br>` and block-closing tags with spaces before calling
  `wp_strip_all_tags()`, preventing consecutive poetry lines from concatenating
  without spaces. It is reused across single-post payloads,
  `templates/author-archive.php`, and `Penalis_Rest_Api::prepare_article_summary()`.

### 7.21 Built-in Post Reactions (`Penalis_Reactions`)
Replaces the external *Posts Like Dislike* (PLD) plugin natively inside Penalis
Platform:
- **Cookie-based toggle & direct switching:** Visitors can click **Like** or
  **Dislike** on published posts (`POST /penalis/v1/posts/{id}/reaction`),
  supporting undo (clicking the active button again) and direct switching
  (`like` ↔ `dislike`) inside a per-post MySQL advisory lock
  (`Penalis_Account_Status::with_advisory_lock()`). Existing PLD voter cookies
  (`pld_{post_id}`) are respected seamlessly.
- **Non-destructive PLD fallback:** Counts are written to `_penalis_like_count`
  and `_penalis_dislike_count` and fall back read-only to `pld_like_count` /
  `pld_dislike_count` when unset, so deactivating or deleting PLD preserves all
  historical counts without a separate migration job.
- **Surfaced everywhere:** Per-post and author-total likes appear in
  `/dashboard/` (**Ringkasan**, **Daftar Karya**, published **Editor** header),
  `/author/<username>/` (**Total Likes** header stat and per-card `{n} likes`),
  and **Profile Share Cards**.
- **Administrator overrides:** Administrators (`manage_options`) can override
  Like/Dislike counts in the Block Editor (`assets/js/admin-reactions-editor.js`),
  Classic Editor meta box, or `/wp-admin/edit.php` Quick Edit + `Likes` column
  (`assets/js/admin-reactions-quick-edit.js`).

### 7.22 Built-in Table of Contents (`Penalis_Toc`)
Replaces the unmaintained *LuckyWP Table of Contents* plugin natively inside
Penalis Platform:
- **Targeted regex heading parser:** `Penalis_Toc::process_content()` parses
  configured heading tags (`H2`–`H4`, default `H2` & `H3`) without running
  `DOMDocument` over the whole document (preventing HTML5/Gutenberg/Elementor
  markup corruption), injects unique lowercase hyphenated anchors
  (`#judul-bagian`, preserving existing `id` attributes and adding
  `penalis-toc-heading` for sticky-header `scroll-margin-top`), and renders an
  unnumbered indented editorial list (`<ul>` with subtle depth markers so
  author-numbered headings never produce duplicate numbers). Normal clicks in
  `assets/js/toc.js` scroll to the heading without mutating the browser URL
  fragment, while keeping `<a href="#judul-bagian">` intact for SEO, right-click
  deep links, and no-JS fallback.
- **Configurable defaults & coexistence:** Defaults to title `Table of Contents`,
  minimum `4` headings, `top` insertion, collapsed state (`Tampilkan` /
  `Sembunyikan`), and smooth scroll. Administrators can also select
  `before_first_heading` as the insertion position under **Penalis → Pengaturan →
  Tampilan Artikel**. Automatically yields while LuckyWP Table of Contents is
  active so duplicate TOCs never render.
- **Shortcodes, per-post override & Rank Math:** Supports `[penalis_toc]` (plus
  `[lwptoc]` fallback when LuckyWP TOC is inactive), per-post disable toggle in
  Block Editor (`assets/js/editor-toc.js` → `_penalis_toc_disabled`) and Classic
  Editor with read-only fallback to legacy `_lwptoc_settings`, and registers on
  Rank Math's `rank_math/researches/toc_plugins` filter.

### 7.23 Built-in Default Featured Image (`Penalis_Default_Thumbnail`)
Replaces the external *Default Featured Image* plugin natively for published
`post` records: configures one site-wide fallback attachment ID
(`penalis_default_featured_image_id`) on **Penalis → Pengaturan → Thumbnail**,
filters `get_post_metadata` for `_thumbnail_id` on published posts without a
featured image (never mutating post meta or affecting drafts/pages/attachments),
and protects the chosen attachment from writer deletion in `Penalis_Media_Usage`.

### 7.24 Optional Penalis Event Bridge (`Penalis_Dashboard::open_event_announcement()`, `OpenEventBanner.tsx`)
Provides a loosely coupled integration with the separate `penalis-event` plugin
so active writers see a single **Event Penalis Selanjutnya** spotlight card on
**Ringkasan** (above `#KalimatHariIni`) whenever an offline community event
edition is open for registration:
- **Extension filter & delegation:** `Penalis_Dashboard::open_event_announcement()`
  first applies `penalis_platform_open_event` (allowing an external override or
  `false` suppression), then delegates inside `class_exists()` + `try/catch` to
  `Penalis_Event_Frontend::open_event_announcement()` (which queries
  `Penalis_Event_Repository::list_editions(['public_only' => true])` filtered by
  `effective_status === 'open'`, ignoring `coming_soon`/TBA, `scheduled`, `full`,
  and `closed` editions) and passes the payload through
  `Penalis_Dashboard::sanitize_open_event_payload()` for same-origin thumbnail
  normalization. When `penalis-event` is inactive or no edition is open, it
  returns `null` with zero errors or extra requests.
- **Bootstrap delivery & per-edition dismissal:** Injected into
  `window.penalisDashboard.openEvent` for `role === 'writer'` only (zero extra
  REST round-trips). `OpenEventBanner.tsx` displays the segment/fragment title,
  schedule & venue, remaining slot count (*"Kapasitas terbatas! Tersisa X dari Y
  slot"*), a **Daftar sekarang** link, and a dismiss button (`×`) that stores
  only the dismissed edition ID in `localStorage` scoped per account
  (`penalis_dismissed_event_id_<accountId>`) so multi-account logins in the same
  browser stay isolated and future editions automatically resurface; it also
  guards `seats <= 0` so a full edition never renders.

### 7.25 Account Settings Layout, Session Rotation & Delete-Account Guidance
`/dashboard/?view=settings` (`src/features/settings/Settings.tsx`) uses a
responsive two-column internal section layout (`SettingsSection` /
`.penalis-settings-section`) on desktop (heading and explanation on the left,
details/forms/tables on the right; single column on `<= 900px`) with a clean
single-column key–value summary for **Informasi Akun**, consistent
natural-width desktop / full-width mobile action buttons, and unified toast
confirmations:
- **Historical usernames:** See the [username release proposal](username-release-proposal.md)
  for future options for releasing reservations and handling old profile URLs.
- **Unified session rotation (`Penalis_Account_Status::rotate_sessions_keep_current()`):**
  Changing username, email, or password terminates sessions on all other
  devices while keeping the active browser signed in. For username and password
  changes, the helper preserves the prior remember-me duration (`> 3 days`),
  re-issues the WordPress auth cookie via `wp_set_auth_cookie()`, syncs
  `$_COOKIE[ LOGGED_IN_COOKIE ]` via a temporary `set_logged_in_cookie` hook so
  same-request nonces bind to the new token, and returns fresh `nonce` and
  `logoutUrl` values consumed by `syncSessionCredentials()` in
  `src/lib/bootstrap.ts` and `App.tsx` (keeping the header `AccountMenu` logout
  link and subsequent REST writes valid without a page reload).
- **No redundant Session panel & Senator-assisted Delete Account panel:**
  Because `AccountMenu` in the persistent header provides one-click logout on
  both desktop and mobile, the standalone *Sesi* panel was removed. For writers
  (`!staff`), a compact action-bar **Hapus Akun** panel directs deletion
  requests to the configurable contact page (`Penalis_Config::general()['contact_url']`,
  default `/kontak/`, editable under **Penalis → Pengaturan → Umum & Halaman →
  Tautan Legal & Kontak** and exported as `window.penalisDashboard.config.contactUrl`).

### 7.26 Writer Onboarding Checklist (`OnboardingCard.tsx`, `onboarding.ts`, `POST /account/onboarding/dismiss`)
Displays a non-blocking, server-driven progress card on **Ringkasan** (directly
below the greeting hero) for all active writers (`role === 'writer'`) whose
checklist is still incomplete and who have not permanently dismissed it. Staff
accounts (Senators), `pending_verification`, and `suspended` accounts never see
the card:
- [`src/features/overview/onboarding.ts`](../src/features/overview/onboarding.ts)
  builds the checklist from live `Account` and Overview `counts` data, without
  extra fetches. The Instagram step is optional, and the first-work step
  completes when `counts.all > 0`.
  Headlines adapt automatically between brand-new writers (`counts.all === 0`,
  *Langkah Awal*) and returning writers with incomplete profiles (*Kelengkapan
  Profil*), and the card hides automatically once all steps are complete.
- **Deep-focus navigation into `Profil` (`ProfileFocus`):** Clicking an
  incomplete profile step switches to `/dashboard/?view=profile`, smoothly
  scrolls to the matching section (`avatar`, `bio`, or `instagram`), focuses the
  target control (`Ganti foto` button, Bio `<textarea>`, or Instagram `<input>`),
  and applies a brief accent highlight (`.is-highlighted`) before clearing.
  Clicking **Buat karya pertamamu** opens the article editor directly.
- **Permanent server-side dismissal:** Clicking **Sembunyikan** calls
  `POST /penalis/v1/account/onboarding/dismiss` (`require_active_writer`),
  persisting `_penalis_onboarding_dismissed = 1` via
  `Penalis_Account_Status::set_onboarding_dismissed()` so dismissal stays in
  sync across devices and is exposed as `onboardingDismissed` on
  `GET /penalis/v1/account` (and cleaned up during opt-in uninstall).

### 7.27 Public Writer Guide (`Penalis_Writer_Guide`, `/panduan/`, `[penalis_panduan]`)
Provides a fast, SEO-friendly, cache-safe Indonesian documentation landing page
for everyday and non-technical writers without relying on a page builder:
- **Auto-created page & settings:** `Penalis_Activator::ensure_writer_guide_page()`
  creates `/panduan/` containing `[penalis_panduan]` on activation or upgrade
  (storing `penalis_guide_page_id` and `penalis_guide_page_created_by_plugin`,
  cleaned up only on opt-in uninstall). Administrators can reassign the page or
  toggle its bundled theme-wrapped template (`use_guide_template`, filterable via
  `penalis_use_guide_template`) under **Penalis → Pengaturan → Umum & Halaman**.
- **Live config synchronization (`Penalis_Writer_Guide::build_context()`):**
  Password length, bio limit, avatar dimensions/size, submission rules
  (thumbnail, category, minimum tags), OTP validity/attempts, `#KalimatHariIni`
  visibility/limits, registration open/closed state, and site links (`/dashboard/`,
  `/kontak/`, legal URLs) are read live from `Penalis_Config` so the guide never
  drifts from production settings.
- **Zero-React interactive UX (`assets/css/writer-guide.css`, `assets/js/writer-guide.js`):**
  Strictly scoped under `.penalis-guide-root` with instant client-side topic
  search, a 4-step editorial journey strip, sticky desktop Table of Contents with
  scrollspy (horizontal pills on mobile), copyable section anchor links for
  Senators to share in support chats, dashboard-matched status badges and theme
  swatches, and accessible `<details>` FAQ accordions.
- **Dashboard entry points:** Exposed as `window.penalisDashboard.guideUrl` and
  linked subtly from the signed-out `AuthGate` footer and the signed-in
  `AccountMenu` header dropdown (`target="_blank"`).

### 7.28 Penalis Wrapped (`Penalis_Writer_Recap`, `RecapView.tsx`, `GET /recap`)

A seasonal, opt-in annual publishing recap for active writers (`penalis_writer`),
toggled on/off with a configurable calendar year (`wrapped_enabled`,
`wrapped_year`) under **Penalis → Pengaturan → Umum & Halaman**
(`Penalis_Config::general()`).

- **Zero-migration read-only aggregation (`Penalis_Writer_Recap`):** Queries
  only the signed-in writer's published `post` items for the configured year and
  aggregates post count, word count, paperback page & reading-time estimates,
  12-month distribution + peak month, lifetime `views` (`Penalis_Views`) and
  `likes` (`Penalis_Reactions`) of that year's works, top read post (with a
  22-word poetry-safe excerpt via `Penalis_Article_Share::clean_excerpt()`), top
  3 tags (falling back to categories), and a literary persona (`slug`, `title`,
  `tagline`, and same-origin transparent WebP `imageUrl` from
  `assets/images/wrapped/`). Results are cached per `user_id + year` in a
  10-minute transient invalidated automatically on `transition_post_status` and
  `delete_post`.
- **Fullscreen `9:16` story viewer (`src/features/recap/RecapView.tsx`, `src/styles/recap.css`):**
  Entered from the seasonal `WrappedBanner` on Ringkasan or via
  `/dashboard/?view=recap` (`VIEW_ACCESS.recap = ['writer']`). Renders a
  fullscreen theater overlay (`z-index: 9000`, below `<Dialog>` at `100000`)
  with a centered `9:16` frame on desktop and full-bleed viewport on mobile, six
  curated dark editorial slide gradients, 7-second rAF auto-advancing progress
  bars (stopping on Slide 6 and when paused/held or while `<ShareCardModal>` is
  open), keyboard/tap/swipe navigation, background WebP preloading from Slide 1,
  and a warm empty state for writers with zero posts that year.
- **Story-only Canvas Share Card (`src/lib/share-card/renderRecap.ts`):**
  Integrates with `<ShareCardModal>` as `kind: 'recap'`, locking export to
  Instagram Story (`1080×1920`, `9:16`) across all three editorial themes
  (**Kertas**, **Senja**, **Malam**) with a centered writer identity row, hero
  persona illustration + persona pill, 2×2 stats grid (Karya Terbit, Total
  Pembaca, Apresiasi, Bulan Teraktif), top read work highlight, top 3 tags, and
  auto-generated `#PenalisWrapped{year}` caption copy.






