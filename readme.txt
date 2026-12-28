=== Penalis Platform ===
Contributors: penalis
Tags: writing, dashboard, editorial, publishing, community
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 2.22.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Curated publishing workflow and React writing dashboard for the Penalis literary community on WordPress.

== Description ==

Penalis Platform adds a self-service writer account lifecycle, an editorial
submission and review workflow, and a frontend React writing dashboard
(`/dashboard/`) to WordPress. It is built for the Penalis literary community
(penalis.com), where member-submitted essays, prose, and poetry are curated by
reviewers (administrators and editors) before publication.

Key features:

* **Self-service writer account workflow.** Visitors register through
  `/dashboard/` (with an optional Instagram username for internal admin
  curation) and confirm their email address with a six-digit code to
  immediately become active writers (`penalis_writer` role). Administrators can
  manage accounts, resend verification codes, or suspend/reactivate accounts
  under **Penalis → Penulis Penalis**. Suspension immediately revokes access and
  ends active sessions. Every transition is recorded in a bounded audit log.
* **Legacy contributor activation.** Pre-plugin contributor accounts (created
  without passwords for past submissions) stay protected from unauthorized login
  or password resets until activated through self-service email verification or
  administrator vouching, which immediately activates the account while
  preserving existing user IDs, authored posts, and author archives.
* **Editorial submission and review workflow.** Writers save drafts and submit
  them for review (`Submit Review` / `Submit Ulang`). Writers cannot publish
  directly and cannot edit published articles. Reviewers (administrators and
  editors) review submissions in a 2-column workspace under **Penalis → Review
  Karya Tulis**, where they can approve and publish, request revisions with
  required feedback, reject with required feedback, or reopen a rejected
  submission.
* **Email and in-dashboard notifications.** Submissions and review decisions
  dispatch branded responsive HTML emails and record bounded in-dashboard
  notifications on the **Ringkasan** screen.
* **React writing dashboard (`/dashboard/`).** Includes an overview with
  editorial status counters and notifications, a filterable article list, a
  lazy-loaded TipTap WYSIWYG editor with raw HTML mode, a media library, a
  writer profile with standalone cropped profile photos, and account
  settings (password change, verified email change, and re-authenticated
  username change with 301 author-archive redirects).
* **Senator curation mode in the same dashboard.** Administrators and editors
  (called **Senator** in the interface) open `/dashboard/` in a separate mode:
  the title reads **Dashboard Senator**, a role chip names the active role, the
  navigation is the curation set (Ringkasan, Review Karya, Notifikasi,
  Pengaturan), and the review queue is worked in place. Writer screens are not
  rendered at all, and a staff account never gains writer capabilities.
* **Unified WordPress admin console (`Penalis`).** Groups **Ringkasan**,
  **Review Karya Tulis**, **Penulis Penalis**, and **Pengaturan Email** under
  one top-level menu with pending notification badges, customizable
  transactional email templates, and confirmation dialogs on all administrative
  actions.

== Installation ==

1. Upload the `penalis-platform` plugin folder (including the compiled `build/`
   and `assets/` directories) to `wp-content/plugins/penalis-platform/`, or
   install the release ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate **Penalis Platform** in **Plugins**.
3. Visit **Settings → Permalinks** and save once so the `/dashboard/` page and
   REST routes resolve cleanly.
4. Open **Penalis → Ringkasan** in `wp-admin` to access the admin overview,
   article review queue, and writer curation screen.

Activation is non-destructive: it registers the `penalis_writer` role, records
the plugin version, and creates the `/dashboard/` page if needed. It never
deletes or modifies existing users, posts, media, comments, or taxonomy terms.

Recommended site configuration:

* Configure reliable outgoing email delivery (SMTP plugin) so verification,
  password reset, and editorial notification emails are delivered.
* Exclude `/dashboard/*` and `/wp-json/penalis/*` from full-page and CDN caches.

== Frequently Asked Questions ==

= Where do writers publish articles? =

Penalis writers use the frontend dashboard at `/dashboard/` to submit articles
for review. Users with the native WordPress `author` role can publish their
own articles in `wp-admin`. Authors without curation access are sent there when
they sign in through `/dashboard/` or open it while signed in. Senators
(administrators and editors) also use `/dashboard/` for curation — the review
queue lives there — and use `wp-admin` (under the **Penalis** menu) for account
management and site-wide settings: administrators and editors can both curate
articles, while only administrators can manage writer accounts and site-wide
settings.

= Can a Senator write articles with their staff account? =

No. Penalis policy is that a staff account never writes. A Senator who wants to
publish logs out and signs in with their own writer account; the dashboard says
so on Ringkasan and in the account menu.

= Can a writer publish an article directly or edit an already published article? =

No. Writers can only save drafts and submit or resubmit them for review. Only a
reviewer approval action (administrator or editor) under **Penalis → Review Karya
Tulis** can publish an article, and published articles are strictly read-only for
writers both in the dashboard UI and at the REST API level.

= Are existing contributor accounts and posts affected on activation? =

No. Existing posts, author archives, and contributor accounts remain untouched.
Dormant legacy contributor accounts cannot sign in or reset passwords until they
complete the legacy activation flow to verify their email and set a password.

= What happens when a writer changes their username? =

The writer must re-authenticate with their current password. Their user ID is
preserved, their author archive moves to the new slug, and their previous author
slug is reserved and 301-redirected so existing public links keep working.

= What file types can writers upload? =

Writers may upload JPEG, PNG, GIF, and WebP images. Uploads are validated both
by MIME type and by inspecting the image header (`getimagesize()`), so SVG and
renamed executable files are rejected.

== Changelog ==

= 2.22.0 =
* Feature: Add WP-CLI `wp penalis avatar prune-legacy-media --manifest=<path> [--dry-run] [--limit=<n>]` command to permanently remove migrated legacy avatar attachments from WordPress Media Library (and Cloudflare R2 via Penalis Media), guarded by `Penalis_Media_Usage::inspect()` and site branding asset checks (`site_icon`, `custom_logo`, Share Card brand assets, email header logo).

= 2.21.0 =
* Feature: Store the site-wide default profile photo as a standalone `256×256` JPEG inside `wp-content/uploads/penalis-avatars/default-{12-hex}.jpg` (`penalis_default_avatar_file`) with direct file upload and live preview under **Penalis → Pengaturan → Akun & Pendaftaran**, keeping read-only fallback to `penalis_default_avatar_id` until migrated.
* Feature: Add WP-CLI commands `wp penalis avatar status` and `wp penalis avatar migrate-legacy` (`--dry-run`, `--user-id`, `--limit`, `--include-default`, `--manifest`) for non-destructive migration of legacy Media Library / Cloudflare R2 avatars into `wp-content/uploads/penalis-avatars/`.
* Cleanup: Remove the obsolete *Foto Profil Lama (One User Avatar)* settings panel, automatic OUA sync hook, and `wpec_user_avatar` / `avatar_default_wp_user_avatar` fallback references.

= 2.20.1 =
* Fix: Wrap Penalis Wrapped (`RecapView`) loading, error, and empty (0 published posts) states inside `.penalis-wrapped-story-wrap` so the desktop view consistently uses the centered 9:16 portrait Story frame instead of stretching full-width.

= 2.20.0 =
* Feature: Add cache-safe standalone interactive `#KalimatHariIni` reaction controls (`Penalis_Daily_Quote_Reactions::render_controls()`, `assets/js/quote-reactions.js`, `assets/css/quote-reactions.css`) for server-rendered surfaces including the author profile archive (`/author/<username>/`) and `penalis-theme`'s homepage strip.
* Feature: Render active `#KalimatHariIni` reaction pills as crisp 1080px Canvas 2D vector icons on quote Share Cards (Story `9:16` and Feed `1:1` across `Kertas`, `Senja`, and `Malam`) with a live **Tampilkan reaksi** toggle in both the React and author-archive Share Card modals.

= 2.19.0 =
* Feature: Add ephemeral Facebook-style reactions (`Like`, `Love`, `Haha`, `Wow`, `Sad`, `Angry`) to `#KalimatHariIni` on `/kalimat-hari-ini/` with a hybrid UI (active 1-tap reaction pills plus a compact floating 6-SVG picker), optimistic updates, and cache-safe guest + logged-in support via quote-scoped cookies, per-IP atomic rate limiting (`quote_reaction_ip`), and per-author MySQL advisory locks.
* Feature: Add **Terpopuler** (`popular`) sort mode to `/kalimat-hari-ini/` (ordering active quotes by total reactions descending) and display a read-only reaction summary on the writer's active `#KalimatHariIni` card in `/dashboard/`.
* API: Add `POST /penalis/v1/quotes/{user_id}/reaction` (`no-store, private`) and expose per-quote `reactions` and visitor `userReaction` in `GET /penalis/v1/quotes` (`no-store, private`).

= 2.18.1 =
* Fix: Preserve offloaded cross-origin media URLs (such as Cloudflare R2 via Penalis Media) for share card featured images, avatars, dashboard article summaries, open-event banner thumbnails, and custom brand attachments instead of rewriting them to the site origin, while keeping same-origin normalization for bundled plugin assets.
* Maintenance: Upgrade TipTap (`3.35.3`), ESLint (`10.17.0`), `typescript-eslint` (`8.76.0`, `#19`), Vite (`8.4.4`, `#17`), and `@types/react` (`19.3.4`, `#16`).

= 2.18.0 =
* Feature: Add seasonal Penalis Wrapped (`/dashboard/?view=recap`) — a personal annual publishing recap for active writers with a fullscreen 9:16 Instagram-Story-style viewer, auto-advancing progress bars with pause/play controls, 12-month publishing rhythm chart, top read work spotlight, writing persona with bundled transparent WebP character illustrations, and a Ringkasan highlight banner.
* Feature: Add Story-only (`1080x1920`, `9:16`) Canvas share card export for Penalis Wrapped inside the unified Share Card modal across all three editorial themes (`Kertas`, `Senja`, `Malam`) with automatic `#PenalisWrapped` caption copy.
* Admin & API: Add seasonal Penalis Wrapped toggle and configurable calendar year under Penalis → Pengaturan → Umum & Halaman, backed by read-only `Penalis_Writer_Recap` aggregation (no custom tables, transient-cached) and `GET /penalis/v1/recap`.

= 2.17.1 =
* Route all frontend logout URLs and non-staff profile edit URLs through `/dashboard/` with validated `redirect_to` support so the custom staff login slug and `/wp-admin/profile.php` are never exposed on public pages.
* Reorganize PHP autoloading and class inclusion structure for clearer module boundaries.

= 2.17.0 =
* Add customizable password change emails for account holders and notify the site administrator when privileged staff change or reset their password.
* Improve Log Email with a confirmation dialog before resending and clearer delivery history for resent emails.
* Clarify writer guide instructions for login, profiles, draft submission, and media.
* Split the WordPress admin screens and settings tabs into focused modules behind their existing interfaces.

= 2.16.0 =
* Feature: Display clickable writer Instagram links (when set) on the wp-admin Review Karya Tulis list and detail screens as well as the Dashboard Senator Review Karya queue and reader detail screens.
* API: Expose reviewer-only `authorInstagram` and `authorInstagramUrl` fields in `GET /penalis/v1/review/queue` and `GET /penalis/v1/articles/{id}`, backed by a shared `Penalis_Account_Status::instagram_url()` helper.
* Improvement: Separate author identity and submission cycle/date into distinct lines in the Dashboard Senator review reader header.

= 2.15.0 =
* Security: Enforce least-privilege writer capabilities and upgrade rate limiting to an atomic hybrid limiter (persistent object cache with MySQL GET_LOCK fallback).
* Architecture: Split REST API into a router facade and domain controllers, modularize Editor and ShareCard frontend components, split PHP tests into domain suites, and delegate open event announcements to Penalis Event.
* Maintenance: Update WordPress 7.2 compatibility headers, migrate production deployment to scripts/deploy-release.sh, and align documentation.

= 2.14.0 =
* Allow WordPress authors to use wp-admin and publish their own posts. Redirect authors without curation access from the Penalis dashboard to wp-admin. The Penalis curation console remains restricted to administrators and editors.
* Update TipTap, Vite, and TypeScript ESLint dependencies and point GitHub links to the Penalis organization.

= 2.13.1 =
* Fix: Match author archive pagination to Penalis Theme when its pagination helper is available. Keep the plugin's text-label pagination for other themes.

= 2.13.0 =
* Feature: Set `target="_blank"` and merge `ugc nofollow noopener` into external links on submit, resubmit, and approval of writer submissions. Posts published directly in WordPress keep their link attributes.
* Improvement: Let the editorial workflow apply outbound-link attributes so the writing toolbar no longer assigns them to every new link.

= 2.12.0 =
* Writers can include an optional note when submitting or resubmitting an article. Review history now shows a conversation timeline and activity count.
* Article previews and review documents follow the dashboard's light or dark theme.
* Writers can edit image alt text and default captions in the media library and editor picker, then customize captions directly in each article.
* Media cards now use 3:2 thumbnails, group usage details with the upload date, and keep actions on one row.

= 2.11.1 =
* Identify sign-ins from the Penalis Dashboard form so activity loggers can record the login source for successful and failed authentication.

= 2.11.0 =
* Feature: Add the **Penalis Platform — Ringkasan Editorial** WP Dashboard widget on `/wp-admin/index.php` (`Penalis_Admin::register_dashboard_widget()`) for administrators and editors, showing 4 editorial KPIs (**Menunggu Review**, **Perlu Revisi**, **Penulis Aktif**, **#KalimatHariIni**), the latest 5 pending review submissions with 1-click **Review** links, and quick console links.
* Improvement: Rename the top-level admin menu to **Penalis Platform**, move its menu position from `58` to `26` (grouped directly above **Penalis Event** and **Penalis Email**), switch its icon to `dashicons-edit` (auto-mapped to WP 7.2's modern outline `core-admin/pencil`), and replace the top-level numeric badge with a single-line color-scheme-aware notification dot (`format_menu_dot_label()`) while keeping exact counts on submenus.

= 2.10.1 =
* Polish: Align public plugin container max-width (`calc(var(--pn-site-width, 1280px) - (var(--pn-gutter, 24px) * 2))`), outer vertical/horizontal padding, and subtle card borders (`var(--pn-border, var(--penalis-border))`) across `/author/`, `/author/<username>/`, `/kalimat-hari-ini/`, and `/panduan/` with the Penalis Theme floating header, and remove the duplicate `.penalis-quotes-root` wrapper in `QuotesDirectory.tsx`.
* Cleanup: Remove legacy Atlas/Elementor `wp_footer` badge injection (`Penalis_Authors::render_profile_verified_badge()`) and the unused `th90_article_elements_below` hook in `Penalis_Article_Share` now that Penalis Theme renders badges and article share bars natively.
* Maintenance: Upgrade TipTap (`3.35.1`), `@vitejs/plugin-react` (`6.3.1`), ESLint (`10.16.0`), `globals` (`17.15.0`), Vite (`8.4.1`) (`#13`), and TypeScript (`6.0.3`) (`#12`).

= 2.10.0 =
* Feature: Add dual Light/Dark mode support (`html[data-theme="dark"]`) across all frontend SPA stylesheets (`/dashboard/`, `/author/`, `/kalimat-hari-ini/`) and standalone public stylesheets (`author-archive.css`, `writer-guide.css`, `article-share.css`, `toc.css`), separating solid button hover tokens (`--penalis-accent-hover`, `--penalis-senator-hover`, `--penalis-danger-solid*`) from luminous dark-mode accent text tokens (`--penalis-accent-strong`, `--penalis-senator-strong`).
* Feature: Register the `penalis_after_article_content` hook in `Penalis_Article_Share` so the integrated reactions + share bar renders natively inside **Penalis Theme** (deferring the `the_content` fallback whenever `PENALIS_THEME_VERSION` is defined while preserving full Atlas `th90_article_elements_below` coexistence).
* Fix: Add explicit `type="text"` to the **Username Baru** input in `/dashboard/?view=settings` (`Settings.tsx`) and safeguard untyped inputs (`input:not([type])`) in `src/styles/forms.css`.

= 2.9.0 =
* Feature: Add a non-blocking **Langkah Awal** / **Kelengkapan Profil** onboarding checklist card (`OnboardingCard.tsx`, `src/features/overview/onboarding.ts`) on the writer dashboard **Ringkasan** (for all active writers whose checklist is still incomplete). Live progress tracks four server-derived steps (**Pasang foto profil**, **Tulis bio singkat**, **Tambahkan username Instagram** badged *Opsional*, and **Buat karya pertamamu**), clicking a profile step navigates to `/dashboard/?view=profile` with smooth scroll, keyboard focus, and a brief accent highlight (`ProfileFocus`), and permanent server-side dismissal is persisted via `POST /penalis/v1/account/onboarding/dismiss` (`_penalis_onboarding_dismissed`).
* Feature: Add a lightweight, cache-safe public **Panduan Penulis** documentation landing page (`/panduan/`, shortcode `[penalis_panduan]`, `Penalis_Writer_Guide`, `templates/writer-guide*.php`, `assets/css/writer-guide.css`, `assets/js/writer-guide.js`) auto-created on activation/upgrade and configurable under **Penalis → Pengaturan → Umum & Halaman** (including the `use_guide_template` toggle). Live limits and links sync automatically from `Penalis_Config`, featuring instant client-side topic search, a 4-step writer journey strip, sticky desktop TOC with scrollspy, copyable section anchors, dashboard-matched status badges, and FAQ accordions (including CAPTCHA troubleshooting), plus subtle **Panduan Penulis** entry links in `AuthGate` and the header `AccountMenu`.
* Feature: Add explicit pending email-change cancellation (`DELETE /penalis/v1/account/email`, `Penalis_Email_Change::cancel()`, `Penalis_Otp::clear_purpose()`) and an automatic 1-hour pending TTL (`_penalis_email_change_expires`, with automatic cleanup for expired and legacy pre-TTL abandoned records). In `/dashboard/?view=settings`, active OTP verification now pairs **Konfirmasi email baru** with a **Batalkan** button, and returning to Settings while a change is still pending shows a **Kirim ulang kode** / **Batalkan** notice banner.
* Fix: Order mixed-status writer article lists (`GET /penalis/v1/articles?status=all`) using site-local `post_date` (for published posts) and `post_modified` (for unpublished posts) instead of `post_modified_gmt`, and fall back to `get_gmt_from_date()` in `prepare_article_summary()` when `_gmt` columns are zeroed. Brand-new drafts (whose `post_modified_gmt` starts at `0000-00-00 00:00:00` in WordPress core) now appear at the top of **Semua** with accurate timestamps while older published posts remain strictly anchored to their publish date.
* Improvement: Scope the **Event Penalis Selanjutnya** banner dismissal key in `localStorage` per writer account (`penalis_dismissed_event_id_<accountId>`) so dismissing an event banner in one account does not hide it for another account signed into the same browser.

= 2.8.1 =
* Fix: Remove automatic hierarchical numbering from the built-in Table of Contents (`Penalis_Toc`, `assets/css/toc.css`) and switch to an unnumbered editorial `<ul>` list with subtle depth markers (dot, hollow ring, and dash) and indentation, preventing duplicate or mismatched numbers on author-numbered and hybrid headings.
* Improvement: Switch Table of Contents click navigation (`assets/js/toc.js`) to hashless anchor scrolling so normal clicks jump smoothly to headings while keeping the browser address bar URL clean (no `#fragment`), while preserving `<a href="#judul-bagian">` markup, modifier-click behavior, accessible focus handoff (`preventScroll`), SEO sitelinks, and right-click deep-link copying.

= 2.8.0 =
* Feature: Unify signed-in session management across username, verified email, and password changes via `Penalis_Account_Status::rotate_sessions_keep_current()`. Other devices are signed out immediately while the active browser stays logged in (preserving prior remember-me duration, re-issuing the WordPress auth cookie with `set_logged_in_cookie` synchronization, and returning fresh `nonce` and `logoutUrl` values consumed by `syncSessionCredentials()` in the dashboard SPA without forced login redirects).
* Feature: Add a writer-only (`!staff`) **Hapus Akun** guidance panel in `/dashboard/?view=settings` linking to a new configurable **URL Halaman Kontak** (`contact_url`, default `/kontak/`) under **Penalis → Pengaturan → Umum & Halaman → Tautan Legal & Kontak** (`Penalis_Config::general()` / `frontend_config()['contactUrl']`).
* Improvement: Redesign `/dashboard/?view=settings` with a responsive two-column internal `SettingsSection` layout on desktop (single column at `<= 900px`), a clean single-column key–value list for **Informasi Akun**, consistent natural-width desktop / full-width mobile action buttons, cleaner credential copy, and removal of the redundant standalone **Sesi** panel (logout remains one click away in the header **AccountMenu**).
* Improvement: Streamline the signed-in email-change OTP step (`OtpForm`) with an inline **Ubah email** action (`onEditEmail`), customizable `resendNoticeText`, left-aligned settings layout, and removal of the redundant anti-enumeration banner; unify all Account Settings success confirmations onto `showToast()`.
* Polish: Upgrade the dashboard `Toast` component (`Toast.tsx`, `src/lib/toasts.ts`, `overlays.css`) into a 4-tone (`success`, `info`, `warning`, `danger`) **Loading Toast** with localized headings (`Berhasil`, `Informasi`, `Perhatian`, `Gagal`), circular icon badges, tone borders, and an animated SVG countdown ring around the close button that pauses on hover and keyboard focus (`danger` toasts remain sticky).

= 2.7.0 =
* Feature: Add **Sorot Kutipan Pembaca** (reader text-selection quote sharing) on published single posts (`src/share-card/selectionShare.ts`, `Penalis_Article_Share::mark_selection_quote_boundaries()`, `ArticleQuoteShareCardPayload`). Highlighting 15–320 characters (up to 8 lines, preserving poetry line breaks and excluding TOC, share bar, code, inputs, and buttons) reveals a single **Bagikan Kutipan** pill (floating above/below on desktop, bottom-docked above safe area on mobile) that opens the Canvas 2D Share Card modal with an editorial opening quote mark, `dari karya tulis “...”` attribution, author row, and publish date. Includes an **Enable Selection Quote Share** toggle (`enable_selection_quote_share`) under **Penalis → Pengaturan → Tampilan Artikel** and the `penalis_enable_selection_quote_share` filter.
* Feature: Add in-place editing for active **#KalimatHariIni** quotes (`Penalis_Daily_Quotes::update()`, `POST`/`PUT`/`PATCH /penalis/v1/quotes/me`, `DailyQuotePanel.tsx`) so writers can fix typos or revise their live sentence without deleting and retyping. Editing preserves the original `created_at` and `expires_at` timestamps (no 24-hour timer reset or public feed bumping), treats unchanged normalized text as a no-op, shares the silent rolling 3x/24h publish/edit rate limit, removes confusing normal-state quota badges/counters from the UI, and moves the `Sedang tayang` badge inside the quote card footer so the panel header stays single-line on mobile.
* Feature: Add an optional, loosely coupled **Event Penalis Selanjutnya** spotlight banner (`Penalis_Dashboard::open_event_announcement()`, `penalis_platform_open_event` filter, `OpenEventBanner.tsx`) on the writer dashboard **Ringkasan** (above `#KalimatHariIni`) when the `penalis-event` plugin has an edition with `effective_status === 'open'`. Displays the event title, schedule/venue, remaining slot count (*"Kapasitas terbatas! Tersisa X dari Y slot"*), a **Daftar sekarang** link, per-edition dismissal in `localStorage`, and automatic hiding once full or closed.
* Improvement: Unify dashboard notification click behavior (`App.tsx`, `Overview.tsx`, `NotificationBell.tsx`) so opening a notification from **Ringkasan**, the header bell dropdown, or `/dashboard/?view=notifications` consistently marks it as read and focuses revision feedback when present, and switch the header bell dropdown to the compact clickable-row layout.
* Polish: Standardize dashboard button sizing (`src/styles/components.css`, `features.css`, `articles.css`) to a unified **38px** desktop / **42px** mobile default scale across Quick Actions, Event banner, `#KalimatHariIni`, Editor, Senator Review, Profile, and Settings, paired with a **32px** compact scale for header links and **Daftar Karya** card actions, and refine `#KalimatHariIni` takedown confirmation copy.
* Maintenance: Update Vite to `8.4.0` and Vitest to `5.1.2` (`#7`), and refresh `README.md`, `AGENTS.md`, and `docs/` for v2.7.0.

= 2.6.1 =
* Fix: Prevent browser auto-translation DOM mutations (e.g. Google Translate in Chrome and mobile in-app browsers) from crashing React reconciliation (`Failed to execute 'removeChild' on 'Node'`) by emitting `<meta name="google" content="notranslate">` on `/dashboard/` and adding `translate="no"` + `notranslate` to all frontend SPA mount containers (`Penalis_Dashboard::render_spa_mount()`).
* Improvement: Detect external DOM mutation errors (`removeChild` / `insertBefore`) in `AppErrorBoundary` and display an actionable Indonesian recovery hint instructing users to disable browser auto-translate or conflicting extensions before refreshing.

= 2.6.0 =
* Feature: Redesign **Penalis → Pengaturan** (`Penalis_Settings`, `Penalis_Settings_Panels`, `assets/js/admin-settings.js`, `assets/css/admin.css`) into a 2-column vertical sidebar organized into 7 categories across **Pengaturan Utama** (`Umum & Halaman`, `Akun & Pendaftaran`, `Editorial & Komunitas`, `Tampilan Artikel`, `Email`) and **Sensitif & Sistem** (`Keamanan & Batas`, `Data, Cache & Log`), complete with sensitive-settings warning banners, reset-to-default controls, manual cache purge, and backward-compatible tab aliases (`captcha`, `rate-limit`, `avatar`, `thumbnail`, `views`, `toc`).
* Feature: Introduce centralized site-wide configuration management (`Penalis_Config`) with safe defaults and server-enforced clamping across pages & brand assets, email branding (logo, contact email, footer, button/link colors), editorial & `#KalimatHariIni` rules (limits, TTL, moderation presets, allowed upload types), article display (share bar copy, reactions, views, TOC, default thumbnail), account policies (bio/password limits, avatars), security (per-form Turnstile toggles, OTP expiry/attempts), and cache/log retention, plus opt-in cleanup in `uninstall.php`.
* Feature: Propagate dynamic `Penalis_Config` values to the React dashboard (`Penalis_Config::frontend_config()`) so registration legal links, password/bio validation, `#KalimatHariIni` character/line/quota limits, and Senator moderation presets automatically reflect admin settings.
* Polish: Streamline the **Email** settings tab (`Penalis_Email_Settings`) into a grouped template picker with default/custom badges, a focused single-template editor, and an example-data preview.
* Fix: Scope the `... karya tulis menunggu review.` admin notice (`Penalis_Editorial_Admin::should_show_pending_notice()`) to the WordPress **Dashboard** (`dashboard`) and **Posts** (`edit-post`) screens with `is-dismissible`, preventing notice clutter on unrelated plugin and settings screens.

= 2.5.2 =
* Fix: Anchor the **Terbit** (`state=published`) tab on **Penalis → Review Karya Tulis** (`Penalis_Editorial_Admin`) to publish date (`date DESC`) by default, add a **Tanggal terbit** sort option (while keeping **Terakhir diubah** available on demand), display a **Diterbitkan** column using `$post->post_date` instead of falling back to `$post->post_modified`, and show `Diterbitkan:` in the review detail metadata bar so routine `wp-admin` taxonomy or SEO edits never bump older published articles to the top or show edit timestamps under **Di-submit**.
* Polish: Only render the `Review Cycle #N` badge on **Penalis → Review Karya Tulis** list rows and detail headers when a post actually has a recorded review cycle (`> 0`), keeping legacy pre-plugin published articles clean.

= 2.5.1 =
* Fix: Anchor published articles in the writer dashboard (`GET /penalis/v1/articles`, **Daftar Karya**, and **Ringkasan → Karya terbaru**) to their publish date (`post_date_gmt`) instead of `post_modified_gmt`, so routine `wp-admin` taxonomy, tag, or SEO edits on older published posts no longer bump them to the top of the writer's list. Unpublished tabs (`Draft`, `Menunggu review`, `Perlu revisi`, `Ditolak`) remain ordered by last-modified time, while the mixed `Semua` view sorts published posts by publish date and unpublished works by last-modified time via a scoped `posts_orderby` filter.
* Polish: Replace the generic `Diubah …` timestamp across **Daftar Karya** and **Ringkasan → Karya terbaru** with contextual status-aware labels (`formatArticleDateLabel()`): `Terbit <date>` for published articles, `Di-submit <date>` for pending submissions, `Diulas <date>` for rejected submissions, and `Diubah <date>` for drafts and revision requests.
* Maintenance: Upgrade React and ReactDOM to v19 (`react` 19.3.1, `react-dom` 19.3.1, `@types/react` 19.3.2, `@types/react-dom` 19.3.0), upgrade ESLint to v10 (`eslint` 10.15.0, `@eslint/js` 10.0.1, `eslint-plugin-react-hooks` 7.1.1, `eslint-plugin-react-refresh` 0.5.8, `globals` 17.14.0) with strict `react-hooks/refs` and `preserve-caught-error` fixes, and update GitHub Actions dependencies.

= 2.5.0 =
* Feature: Add built-in **Post Reactions** (`Penalis_Reactions`, replacing *Posts Like Dislike*) with cookie-based **Like / Dislike** buttons (supporting undo and direct switching under per-post advisory locks) integrated into the single-post bar alongside **Bagikan**, non-destructive read-only fallback to `pld_like_count` / `pld_dislike_count` and legacy `pld_{id}` voter cookies, rate limiting (`post_reaction_ip`), like counts surfaced across `/dashboard/` (**Ringkasan**, **Daftar Karya**, published **Editor**), `/author/<username>/` (**Total Likes** and per-card likes), and administrator-only (`manage_options`) manual count overrides in Block Editor, Classic Editor, and `/wp-admin/edit.php` Quick Edit.
* Feature: Add built-in **Post Views Counter** (`Penalis_Views`, replacing *Post Views Counter*) backed by a lightweight `{prefix}penalis_post_views` table, automatic non-destructive `GREATEST` migration from `{prefix}post_views` (plus manual sync and status panel in **Penalis → Pengaturan → Views**), cache-safe JS view beacon (`assets/js/post-views.js`) with bot and browser prefetch/prerender filtering, configurable cookie deduplication (`0–1440` minutes, default `30`), optional logged-in staff exclusion, administrator overrides in Block Editor, Classic Editor, and Quick Edit (with sortable `Views` column), and an Atlas theme compatibility bridge (`includes/pvc-compat.php`, `includes/pvc-compat-class.php`, and `orderby=post_views` `posts_clauses`).
* Feature: Add built-in **Table of Contents** (`Penalis_Toc`, replacing *LuckyWP Table of Contents*) that auto-inserts a collapsible editorial TOC card (`assets/css/toc.css`, `assets/js/toc.js`) on long posts (default title `Table of Contents`, default collapsed, `4+` `H2`/`H3` headings, lowercase `#judul-bagian` anchors, hierarchical decimal numbering, smooth scroll), with a **Penalis → Pengaturan → Table of Contents** tab, `[penalis_toc]` / `[lwptoc]` shortcode support, per-post disable toggle in Block Editor (`assets/js/editor-toc.js`) and Classic Editor preserving legacy `_lwptoc_settings`, automatic coexistence while LuckyWP TOC is active, and Rank Math SEO TOC registration.
* Feature: Add built-in **Default Featured Image** fallback (`Penalis_Default_Thumbnail`, replacing *Default Featured Image*) for published `post` records, configurable under **Penalis → Pengaturan → Thumbnail** and protected against writer deletion in `Penalis_Media_Usage`.
* Feature: Add automatic non-destructive backup of legacy *One User Avatar* metadata (`{prefix}user_avatar` → `_penalis_legacy_avatar_id`, `avatar_default_wp_user_avatar` → `penalis_default_avatar_id`) in `Penalis_Avatar` with migration status and manual re-sync under **Penalis → Pengaturan → Foto Profil**, protecting existing writer profile photos when uninstalling One User Avatar.
* Feature: Include **Total Likes** alongside **Karya Terbit** and **Total Views** on generated **Profile Share Cards** (`buildProfileCardStats()`), format **Article Share Card** dates as `dd/mm/yyyy` (`formatNumericDate()`), refine the **Senja** Share Card theme to a warmer golden-hour palette, and boost Penalis watermark visibility on light themes (**Kertas** and **Senja**).
* Polish: Switch the public author archive stats strip (`.penalis-profile-stats`) to a compact single-row 3-column grid on mobile viewports (`<= 640px`).
* Maintenance: Upgrade frontend toolchain to Vite 8.3.8, `@vitejs/plugin-react` 6.3.0, Vitest 5.1.1, TipTap 3.35.0, `@types/react` 18.3.32, and `typescript-eslint` 8.74.0 (zero `npm audit` vulnerabilities), pin `.nvmrc` to Node 24 LTS (`engines.node >= 22.12.0`), add `.github/dependabot.yml`, add an automated atomic VPS production deploy job to `.github/workflows/release.yml`, and refresh developer documentation (`AGENTS.md`, `README.md`, `docs/`).

= 2.4.1 =
* Fix: Prevent the Share Card modal (`ShareCardModal`) from overflowing behind mobile browser address bars and toolbars on iOS Safari and Brave by switching height constraints from `100vh` to dynamic viewport height (`100dvh`) with `safe-area-inset` padding and proper flex scroll containment (`flex-shrink: 0` on header, `flex: 1 1 auto; min-height: 0` on scrollable body).
* Polish: Render the Share Card modal as a compact mobile bottom sheet (`<= 720px`) across `/dashboard/`, `/kalimat-hari-ini/`, `/author/<username>/`, and single posts with viewport-adaptive preview sizing and a two-column secondary actions row (**Unduh PNG** and **Salin**) below **Bagikan Gambar**.

= 2.4.0 =
* Feature: Add a client-side Canvas 2D **Shareable Social Card** generator (`src/lib/shareCard.ts`, `ShareCardModal.tsx`, and a zero-React vanilla-TS bundle `src/share-card/author-archive.ts` for public pages) supporting **Profile**, **#KalimatHariIni**, and **Published Article** cards in Instagram Story (`9:16`, 1080×1920) and Feed (`1:1`, 1080×1080) formats across three editorial themes (**Kertas**, **Senja**, **Malam**) with dynamic theme font inheritance (`Plus Jakarta Sans` fallback), official Penalis brand assets (`assets/images/logo.png`, `icon.png` via `Penalis_Dashboard::brand_assets()`), Web Share API file sharing, PNG download, and in-modal link/quote copy.
* Feature: Add **Published Article** sharing (`Penalis_Article_Share`, `assets/css/article-share.css`) with an automatic share callout bar on published single posts (rendered below like/dislike controls and `.single-tags` via `th90_article_elements_below` on Atlas or late on `the_content` on generic themes, with `penalis_auto_append_article_share` opt-out), the `[penalis_share_article]` shortcode (with automatic deduplication), per-card **Bagikan** buttons on `/author/<username>/` (`.penalis-archive-card`) and Dashboard **Daftar Karya**, and a shared poetry-safe excerpt formatter (`Penalis_Article_Share::clean_excerpt()`) that preserves spaces across `<br>` and block boundaries.
* Feature: Unify sharing across `/author/<username>/`, `/kalimat-hari-ini/`, and `/dashboard/` under a single **Bagikan** trigger, consolidating profile, quote, and article copy-to-clipboard actions inside the Share Card modal.
* Feature: Require a deletion reason (up to 300 characters, with 4 quick-reason presets) when a Senator removes an active **#KalimatHariIni** from **Dashboard Senator** (`DELETE /penalis/v1/quotes/{user_id}`) or `wp-admin` (**Penalis → Kalimat Hari Ini**), delivering a dashboard-only `quote_removed` notification to the writer (no email, exempt from article opt-out preferences).
* Feature: Add a **Senator** filter tab with live count to **Penalis → Penulis Penalis**, and add direct clickable links to public author archives (`authorUrl`) across **Penulis Penalis**, **Review Karya Tulis**, and the Dashboard Senator **Review Karya** manuscript reader.
* Fix: Prevent `Dialog.tsx` from re-running its mount focus-trap effect on parent re-renders (`onCloseRef`), eliminating focus stealing while typing inside modal forms.

= 2.3.0 =
* Feature: Add **#KalimatHariIni** (`Penalis_Daily_Quotes`, `Penalis_Daily_Quotes_Admin`) — ephemeral 24-hour writer sentences (plain text, up to 200 characters and 3 lines, no stored quote history, rolling quota of 3 publishes per 24 hours serialized via per-user MySQL advisory locks). Includes a social-note composer on the writer dashboard **Ringkasan** (`GET/DELETE /penalis/v1/quotes/me`, `POST /penalis/v1/quotes`), an active social-note card below the profile card on `/author/<username>/` (with client-side `data-expires-at` cache expiry guard and copy-quote action), and an auto-created `/kalimat-hari-ini/` showcase (`[penalis_kalimat_hari_ini]`, `GET /penalis/v1/quotes`, separate Vite bundle) with search, sorting, pagination, copy-quote, and a subtle shine highlight on the signed-in writer's own card.
* Feature: Add centralized Senator moderation for **#KalimatHariIni** in **Dashboard Senator** (`/dashboard/?view=quotes`, `DELETE /penalis/v1/quotes/{user_id}`, with search, sort, load-more pagination, and confirmation dialogs) and in `wp-admin` (**Penalis → Kalimat Hari Ini**, `?page=penalis-quotes`), keeping the public `/kalimat-hari-ini/` page read-only.
* Feature: Upgrade dashboard **Media** management with direct image uploads, pagination, per-user rate-limited deletion of unused writer-owned images (`DELETE /penalis/v1/media/{id}`), and strict usage tracking (`Penalis_Media_Usage`) that blocks deleting any image still referenced as a featured image, inline article image, or avatar (`409 penalis_media_in_use`).
* Feature: Store cropped writer profile photos as standalone opaque `256×256` JPEGs (quality 85, PNG transparency flattened onto white) under `wp-content/uploads/penalis-avatars/` (`_penalis_avatar_file`, `Penalis_Avatar`) via rate-limited `POST /penalis/v1/account/avatar` instead of creating Media Library attachments, automatically deleting superseded files while keeping read-only fallback for legacy `{prefix}user_avatar` attachments and opt-in uninstall cleanup.
* Feature: Redesign the writer dashboard **Daftar Karya** screen (`Articles.tsx`) with a responsive card layout and per-status article counts.

= 2.2.0 =
* Feature: Add a bundled, server-rendered public author archive template (`Penalis_Author_Archive`, `templates/author-archive.php`, `assets/css/author-archive.css`, `assets/js/author-archive.js`) for `/author/<username>/` with opt-out filter (`penalis_use_author_archive_template`) and theme override (`penalis-author-archive.php`) support. Includes a social-style profile header (avatar, verified and Senator badges, `@username`, copyable profile URL, locale-independent Indonesian joined date via `Penalis_Datetime::format_indonesian_month_year_gmt()`, published post & view totals, native Web Share API with clipboard fallback, and owner-only **Edit Profil** / **Tulis Karya** actions below the bio) plus a 3-column works grid with `dd/m/Y` dates and WordPress pagination.
* Feature: Enforce a normalized 250-character bio limit (`Penalis_Policy::MAX_BIO`) and collapse consecutive blank lines to a single newline (`Penalis_Policy::normalize_bio()`, `normalizeBio()`, `collapseBioNewlines()`) without deleting existing longer bios. In **Profil** (`/dashboard/?view=profile`), writers with legacy bios longer than 250 characters see a clear over-limit counter/hint and can edit freely to shorten before saving; on public author archives, bios exceeding 250 characters (or 3+ newlines) render with CSS `line-clamp` (3 lines desktop, 5 lines mobile) and a **Selengkapnya** / **Lebih sedikit** toggle.
* Feature: Add **Semua Kontributor** link (`window.penalisDashboard.authorsUrl`) directly below **Lihat profil publik** in the writer account menu.
* Polish: Tighten consecutive badge spacing (`Name` <-> `Verified` <-> `Senator`) across `AuthorsDirectory`, `templates/author-archive.php`, and inline post badges, and skip `wp_footer` DOM badge injection on bundled author archives.

= 2.1.0 =
* Feature: Allow administrators to mark active `penalis_writer` accounts and unactivated legacy `contributor` accounts as **Senator Penalis** (`_penalis_is_senator`) from **Penalis → Penulis Penalis** with confirmation dialogs, status flags, and preserved filter/search pagination state, without granting staff capabilities to personal writer accounts.
* Feature: Display an amber star Senator badge across the public authors directory (`[penalis_authors]`), single-post author boxes, author archive headings, and the `[penalis_senator_badge]` shortcode, backed by `Penalis_Policy::is_senator_author()`, `Penalis_Authors::is_user_senator()`, and automatic cache invalidation (`penalis_public_authors_v4`).
* Feature: Add a **Senator** filter chip (`?senator=1`) and `totalSenator` counter to `GET /penalis/v1/authors` and `AuthorsDirectory`, plus a compact inline SVG badge legend below the shortened directory subtitle.
* Feature: Highlight the currently signed-in author's own card in `AuthorsDirectory` (`penalisAuthors.currentUserId`) with a subtle accent tint, avatar ring, periodic shine animation (respecting `prefers-reduced-motion`), and `You` badge while keeping `GET /penalis/v1/authors` publicly cacheable.
* Fix: Parse `wp_localize_script()` boot integers (`currentUserId`, `perPage`) with `parsePositiveInt()` so strict ID matching works reliably when WordPress serializes scalars as strings.

= 2.0.0 =
* Feature: Split `/dashboard/` into explicit writer (**Dashboard Penulis**) and staff (**Dashboard Senator**) modes. `Penalis_Policy::dashboard_role()` resolves one role (`administrator`, `editor`, `writer`, `pending`, `suspended`) and publishes it on `GET /account` and the SPA bootstrap, rendering a role chip, Senator teal accent palette, role-specific navigation groups, and no disabled writer entries for staff.
* Feature: Enforce the no-hybrid-account rule in the dashboard UI. Staff accounts that also carry writer access still resolve to staff, and deep links to writer views clamp to Ringkasan with an explanatory notice and rewritten URL.
* Feature: Add an in-dashboard **Review Karya** queue and full manuscript reader for Senators (`GET /penalis/v1/review/queue` and `POST /penalis/v1/articles/{id}/decision`), supporting approve, request-changes, and reject actions with cycle locking, deep-linked submissions (`?view=review&id=<post_id>`), and Back/Forward browser history (`pushState` + `popstate`).
* Feature: Add submission trends and editorial review metrics analytics (`Penalis_Analytics`) to **Penalis → Ringkasan**.
* Feature: Add published-article takedown auditing and recovery (`Penalis_Article_Takedown`) with a **Penalis → Karya Terhapus** screen, protecting published posts from writer deletion and notifying Senators when a published post is trashed.
* Feature: Add transactional email delivery logging (`Penalis_Email_Log`) with a **Penalis → Log Email** admin screen for inspecting, filtering, and clearing log entries.
* Feature: Add configurable rate limiting and trusted proxy IP detection (`Penalis_Rate_Limiter`) with an audit trail under **Penalis → Pengaturan**.
* Feature: Add per-channel (dashboard and email) editorial notification preferences (`GET/POST /penalis/v1/notifications/preferences`) in Settings and read/unread filtering on the Notifications screen.
* Feature: Add editor keyboard shortcuts (`EditorShortcutsDialog`), action confirmation dialogs, refined autosave thresholds, draft revision limits (`Penalis_Revisions`), and automatic `wp_rest` nonce refresh on session expiration.
* Feature: Add global toast notifications (`ToastProvider`), a password strength meter with live match feedback, and a time-based Indonesian greeting on Overview.
* Feature: Add a registration switch (`penalis_registration_enabled`), opt-in uninstall data removal settings, and expanded Simple Cloudflare Turnstile plugin status reporting under **Penalis → Pengaturan → Keamanan**.
* Security: Scope OTP advisory locks per account (`Penalis_Otp::lock_key()`) and standardize editorial notification dispatch through the `penalis_editorial_action` hook.
* Refactor: Enhance **Penalis → Review Karya Tulis** filter/query handling (`Penalis_Editorial_Admin`) and unify user-facing staff terminology around **Senator** across admin screens, emails, and the dashboard.

= 1.8.0 =
* Feature: Add a centralized **Penalis → Pengaturan** screen for administrators with `Keamanan`, `Foto Profil`, and `Email` tabs, replacing the standalone **Pengaturan Email** submenu; the retired URL redirects to the Email tab so bookmarks and old notices keep working.
* Feature: Add a dashboard-only CAPTCHA switch (`penalis_dashboard_captcha_enabled`) that silences the Turnstile widget, script, and server-side verification for `/dashboard/` forms without touching site-wide `wp-login.php` protection, with an audit trail of every change and a persistent warning while disabled.
* Feature: Restrict editorial notifications to writers and reviewers through a shared capability predicate, so pending and suspended accounts no longer see an always-empty bell or notification view.
* Feature: Add shared dashboard building blocks: password/confirmation fields, a hover-and-click disclosure controller, a Turnstile gate hook, and a reusable email request form.
* Refactor: Adopt the shared components across authentication, notification bell, account menu, and settings screens for consistent popover behavior and improved keyboard and screen-reader support.
* Fix: Bypass the Simple Cloudflare Turnstile `authenticate` check unconditionally around `wp_signon()` so dashboard login keeps working when the dashboard CAPTCHA switch is off.

= 1.7.0 =
* Feature: Add a dashboard notification center with a header bell, a full `Notifikasi` feed with all/unread filtering, bulk read receipt, optional per-article grouping, and a compact list mode, all driven by one shared controller.
* Feature: Deep-link notifications carrying revision notes to the editor feedback panel via `penalis_focus=feedback`.
* Feature: Allow reviewers (administrators and editors) without writer status to open article detail and review routes in `/dashboard/`.
* Feature: Add a change-address affordance to the OTP form and back-navigation logic in the authentication flow.
* Feature: Preserve plain-text pastes as hard line breaks in the TipTap editor with the `PasteHardBreak` extension.
* Security: Guard notification writes and read receipts with per-recipient MySQL advisory locks so concurrent submissions cannot drop an entry.
* Fix: Normalize dashboard asset URLs to the site origin, including off-site CDN URLs, non-standard ports, and http/https mismatches.
* Refactor: Split dashboard and authors CSS into shared design tokens and section stylesheets, with responsive navigation hints and media grid styling.

= 1.6.0 =
* Feature: Change TipTap editor `Enter` behavior so a single `Enter` inserts a line break (`<br>`) and a double `Enter` starts a new paragraph (`<p>`), removing the redundant line-break toolbar button for faster mobile writing.

= 1.5.0 =
* Feature: Integrate Cloudflare Turnstile protection across authentication and account request forms.
* Feature: Require thumbnail (featured image), non-uncategorized category, and at least one tag before submitting or resubmitting an article for review, while hiding Uncategorized from the editor category list.
* Feature: Add `Perlu revisi` stat card to the writer dashboard overview.
* Feature: Improve the dashboard account popover with email display, `Edit profil` and `Pengaturan akun` shortcuts, grouped dividers, and theme-safe styling.
* Refactor: Remove redundant input placeholders and refine form field hints across authentication and profile views, plus compact thumbnail action controls in the editor.

= 1.4.0 =
* Feature: Integrate Post Views Counter for articles and display view counts across the dashboard UI.
* Feature: Enhance the public authors directory (`[penalis_authors]`) with author views tracking and views-based sorting options.
* Feature: Enhance OTP input handling with new UI and improved verification UX.
* Refactor: Streamline OTP handling and validation logic.

= 1.3.0 =
* Feature: Add public authors directory shortcode (`[penalis_authors]`) with separate Vite bundle, search, status filter (`Semua` / `Verified`), sorting, URL query sync, and server-side pagination (`GET /penalis/v1/authors`, default 100 per page).
* Feature: Introduce verified active writer badge for active `penalis_writer` accounts across the public authors directory, dashboard overview & account menu, post author boxes, Elementor author profile headings, and `[penalis_verified_badge]` shortcode.
* Feature: Add Terms of Service and Privacy Policy links to the registration form.

= 1.2.0 =
* Feature: Implement timezone-aware date and time formatting via the new Penalis_Datetime class in PHP and enhanced frontend format utilities with site timezone context.
* Feature: Update dashboard shell account menu to display user avatar, full name, email, and handle/role.
* Feature: Redesign dashboard pagination component using icon buttons.
* Feature: Improve registration collision handling and send email notifications for existing accounts and legacy contributor activations.
* Refactor: Raise minimum PHP requirement from 7.4 to 8.2 across codebase, CI workflows, and runtime version guards.
* Refactor: Remove standalone resend verification code form and related deeplink handling from authentication flow.
* Maintenance: Upgrade TipTap editor dependencies to v3.33.1.

= 1.1.0 =
* Security: Restrict non-staff accounts (writers, contributors, subscribers) from accessing wp-admin and wp-login.php, automatically redirecting them to the frontend dashboard (/dashboard/).
* Fix: Prevent CORS blocking for dashboard ES modules by enforcing same-origin asset URLs and adding crossorigin attribute to module scripts and preloads.
* Performance: Implement code-splitting and lazy-loading with automated retry and preloading for the TipTap editor chunk, accelerating initial dashboard load time.
* Refactor: Rename password reset login parameter to penalis_user while maintaining backwards compatibility with legacy penalis_login URLs.

= 1.0.0 =
* Initial production release of Penalis Platform.
* Self-service writer account lifecycle: registration with optional Instagram
  username, six-digit email verification codes that immediately activate the
  writer account, administrator suspension/reactivation, legacy contributor
  activation, and bounded audit logging.
* Editorial submission and review workflow: draft submission, resubmission,
  serialized reviewer decisions (`Setujui dan terbitkan`, `Minta revisi`,
  `Tolak`, `Buka kembali`), review cycle locking, and read-only protection for
  published articles.
* Branded HTML transactional emails and compact, bounded in-dashboard editorial
  notifications.
* React writing dashboard (`/dashboard/`) with lazy-loaded TipTap WYSIWYG
  editor, raw HTML mode, media library, profile & avatar management, verified
  email change, and re-authenticated username change with 301 author redirects.
* Unified **Penalis** WordPress admin console (**Ringkasan**, **Review Karya Tulis**,
  and **Penulis Penalis**) with externalized admin assets (`assets/css/admin.css`,
  `assets/js/admin-review.js`) and confirmation dialogs for all reviewer and
  account actions.
