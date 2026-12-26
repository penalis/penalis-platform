# Development, Testing, Release & QA Guide

This guide covers setting up the development environment, running quality gates,
building production assets, creating releases, and executing manual QA checks.

---

## 1. Requirements

| Tool | Version | Purpose |
| --- | --- | --- |
| PHP | 8.2+ | Plugin runtime and unit test runner |
| WordPress | 6.0+ | Target CMS runtime |
| Node.js | 22.12+ (`.nvmrc` pins `24`) | Frontend build & Vitest (build-time only) |
| npm | 10+ | Frontend package management |
| Composer | 2.x | PHP_CodeSniffer / WPCS (dev-time only) |

Neither Node.js nor Composer is required on the production WordPress server.

---

## 2. Repository Setup & Commands

### Initial Setup

```bash
# Install frontend dependencies from package-lock.json
npm ci

# Install PHP_CodeSniffer and WordPress Coding Standards
composer install
```

### Frontend Commands (`package.json`)

```bash
npm run dev        # Start Vite dev server for standalone UI iteration
npm run lint       # Run ESLint with --max-warnings=0
npm run typecheck  # Run TypeScript compiler check (tsc --noEmit)
npm test           # Run Vitest unit test suite
npm run build      # Type-check and build production bundle into build/
npm run check      # Run lint + typecheck + test + build
```

The production build generates:
- `build/manifest.json`
- `build/assets/dashboard-<hash>.js` and `build/assets/dashboard-<hash>.css` (writer & Senator dashboard shell)
- `build/assets/authors-<hash>.js` and `build/assets/authors-<hash>.css` (public `[penalis_authors]` directory)
- `build/assets/quotes-<hash>.js` and `build/assets/quotes-<hash>.css` (public `[penalis_kalimat_hari_ini]` showcase)
- `build/assets/shareCard-<hash>.js` (lightweight vanilla-TS share-card modal bundle for public author archives and single posts — zero React)
- `build/assets/RichTextEditor-<hash>.js` (lazy-loaded TipTap editor chunk)
- `build/assets/icons-<hash>.js`, `build/assets/dailyQuote-<hash>.js`, and `build/assets/ShareCardModal-<hash>.js` / `build/assets/shareCard-*.js` (shared SVG icon, daily-quote, and Canvas share-card chunks)

Dashboard CSS sources live in `src/styles/`: `tokens.css` (shared design
tokens), `main.css` (an `@import` index), and section files in cascade order
(`base`, `layout`, `components`, `forms`, `articles`, `editor`, `media`,
`overlays`, `responsive`, `features`, `notifications`, `share-card`). The public
directories have their own `src/authors/authors.css` and `src/quotes/quotes.css`
and import the same tokens (and `quotes.css` also `@import`s
`../styles/share-card.css`). Vite inlines
these CSS `@import`s, so each entry still produces exactly one CSS file. Do not
import a shared CSS file from a TSX entry: Vite then emits a separate CSS chunk
that is absent from the manifest entry's `css` array, and
`Penalis_Dashboard::enqueue_vite_entry()` will not enqueue it.

> **Important:** `build/` is gitignored. After modifying any file under `src/`,
> run `npm run build` so WordPress loads the updated bundle from
> `build/manifest.json`.

### PHP Commands (`composer.json`)

```bash
php tests/run-tests.php  # Run the isolated PHP unit and workflow test suite
composer lint            # Run PHPCS (WordPress Coding Standards)
composer lint:fix        # Run PHPCBF auto-fixer
composer check           # Run composer lint + php tests/run-tests.php
```

---

## 3. Automated Testing Architecture

### 3.1 PHP Test Suite (`tests/run-tests.php`)
- Runs in plain PHP (< 0.1s) with zero database or WordPress installation
  dependencies.
- Uses lightweight deterministic stubs in `tests/wp-stubs.php` for users, user
  meta, posts, post meta, transients, mail capture, and MySQL advisory locks
  (`Penalis_Test_WPDB`).
- Covers account policy, status transitions, legacy conversions, editorial
  policy and state machine, serialized workflow transitions, REST route
  permissions, IDOR guards, post-insert filters, username/email changes,
  author slug redirects, avatar fallback, bounded notifications, public author
  directory/archive policies (`Penalis_Authors`, `Penalis_Author_Archive`),
  `#KalimatHariIni` validation, 24-hour expiry, in-place editing (preserving
  `createdAt`/`expiresAt` and feed order), rolling 3x/24h publish/edit limit,
  `rest_pre_dispatch` allowlisting, required takedown reasons, dashboard-only
  `quote_removed` notifications, and wp-admin moderation (`Penalis_Daily_Quotes`,
  `Penalis_Daily_Quotes_Admin`), shareable article cards and reader-selection
  quote boundaries (`Penalis_Article_Share`: `clean_excerpt()`, payload
  serialization, `[penalis_share_article]` shortcode, single-post auto-bar
  deduplication, `mark_selection_quote_boundaries()`, `enable_selection_quote_share`
  toggle, and `penalis_auto_append_article_share` opt-out filter),
  `Penalis_Dashboard::brand_assets()`, `Penalis_Dashboard::open_event_announcement()`
  (`penalis_platform_open_event` bridge & payload sanitization), writer
  onboarding dismissal persistence and REST guard (`Penalis_Account_Status`,
  `POST /account/onboarding/dismiss`), public writer guide config sync,
  shortcode rendering, and idempotent page setup (`Penalis_Writer_Guide`,
  `Penalis_Activator::ensure_writer_guide_page()`), built-in default
  featured image (`Penalis_Default_Thumbnail`), standalone default avatar &
  fallback resolution (`Penalis_Avatar`), built-in post reactions & admin
  overrides (`Penalis_Reactions`), built-in post views counter, PVC migration,
  Atlas `pvc_get_post_views()` / `posts_clauses` bridge, and admin overrides
  (`Penalis_Views`), built-in Table of Contents parsing, lowercase slug anchors,
  unnumbered indented list rendering, shortcode, legacy `_lwptoc_settings` fallback, and
  Rank Math registration (`Penalis_Toc`), and timezone-aware / Indonesian date
  formatting (`Penalis_Datetime` with IANA and fixed-offset site timezones,
  including Jakarta and year rollover).

### 3.2 Frontend Unit Tests (`src/lib/*.test.ts`, `src/authors/*.test.ts`, `src/quotes/*.test.ts`, `src/share-card/*.test.ts`, `src/features/**/*.test.ts`)
- Runs via Vitest in the `node` environment.
- Tests pure logic across `src/lib/`, `src/authors/`, `src/quotes/`,
  `src/share-card/`, and `src/features/`: validation rules
  including `validatePasswordPair()` (`validation.test.ts`), deeplink parsing and
  token shape checks (`deeplink.test.ts`), verification code normalization,
  countdown formatting, and `toActiveChallenge()` (`otp.test.ts`), HTML
  normalization (`html.test.ts`), formatting including `formatNumericDate()`
  (`format.test.ts`), public display name derivation (`profile.test.ts`), image
  crop math (`crop.test.ts`), Canvas share-card formats, themes, dynamic font
  resolution, `buildProfileCardStats()`, `pickArticleQuoteFontSize()`, text
  wrapping, filenames, and copy-to-clipboard metadata (`shareCard.test.ts`),
  reader text-selection quote normalization, length/line bounds, and popover
  positioning (`src/share-card/selectionShare.test.ts`), open-event announcement
  per-account dismissal and meta formatting (`src/features/overview/openEvent.test.ts`),
  writer onboarding checklist progress and visibility rules
  (`src/features/overview/onboarding.test.ts`),
  lazy-chunk retry/preload helpers (`lazyWithRetry.test.ts`), public authors
  URL query state (`src/authors/query.test.ts`), public `#KalimatHariIni` URL
  query state and client-side quote normalization/time formatting
  (`src/quotes/query.test.ts`), notification feed
  filtering/grouping including `quote_removed` (`src/features/notifications/query.test.ts`),
  and the dashboard role model (`permissions.test.ts`, `navigation.test.ts`).
- `permissions.test.ts` pins the rule that matters most: a staff account that
  also carries writer access still resolves to `administrator`/`editor`, so the
  writer UI never opens for it. `navigation.test.ts` pins the per-role nav sets,
  including the absence of a "Buat Karya" destination.
- Date/time tests pass an explicit `timeZone` option (`Asia/Jakarta`, `UTC`) so
  assertions are deterministic regardless of the machine running the suite.

---

### 3.3 Timezone Policy

Penalis stores and displays time in two deliberately different ways. Mixing
them is the most common source of "off by seven hours" bugs, so the rules are
enforced by helpers rather than by ad-hoc `date()` calls.

### PHP (`wp-admin`)

- **Never call `date_i18n()`, `mysql2date()`, `date()`, or `strtotime()` on a
  stored timestamp.** They use the server's default timezone, which is not the
  site timezone.
- Use `Penalis_Datetime` (`includes/core/class-datetime.php`):
  - `Penalis_Datetime::format( $timestamp, $format )` — Unix timestamps
    (`_penalis_submitted_at`, `_penalis_reviewed_at`, review history
    `created_at`, account status log `time`). Formats with `wp_date()` in the
    site timezone.
  - `Penalis_Datetime::format_gmt( $mysql_gmt, $format )` — GMT columns such as
    `user_registered`, `post_date_gmt`, and `post_modified_gmt`. Parses the
    value explicitly as UTC, then formats it in the site timezone.
  - `Penalis_Datetime::format_indonesian_month_year_gmt( $mysql_gmt )` —
    formats a GMT timestamp as an Indonesian month and year (`Desember 2025`),
    independent of WordPress's Site Language setting (used on the public author
    archive joined line).
  - `Penalis_Datetime::format_local( $mysql_local, $format )` — local columns
    such as `post_modified`. Parses and formats in the site timezone without
    converting, preserving the stored calendar day.
  - `Penalis_Datetime::date_format()` / `time_format()` — the site's
    `date_format` / `time_format` options with safe defaults.
- The site timezone comes from `wp_timezone()`, which honours both
  `timezone_string` (IANA) and `gmt_offset` (fixed offset, including half-hour
  offsets such as `+05:30`).
- `Penalis_Datetime::site_timezone_payload()` is exposed to the dashboard as
  `penalisDashboard.siteTimezone` (`string`, `offsetSeconds`, `label`). It is
  informational only.

### React (`/dashboard/`)

- Timestamps are displayed in the **reader's browser timezone**, never forced
  to the site timezone. A writer travelling abroad reads times on their own
  clock; the bootstrap `siteTimezone` payload only explains which timezone the
  site uses.
- Use the helpers in `src/lib/format.ts`:
  - `parseDateValue()` — accepts epoch seconds, epoch milliseconds, `Date`,
    ISO strings with `Z`/numeric offsets, and offset-less WordPress GMT strings
    (treated as UTC). Explicit offsets are preserved.
  - `formatDate()` — calendar day only (`13 Nov 2025`).
  - `formatNumericDate()` — compact numeric calendar day (`22/10/2026`), matching
    public author archive cards and Article Share Cards.
  - `formatDateTime()` — calendar day, hours, minutes, and a short timezone
    label (`13 Nov 2025, 03.30 WIB`). Use this for editorial timestamps
    (submission, review, review history) and notifications.
  - `formatTime()` — clock time and a short timezone label (`03.30 WIB`). Use
    this for the editor's save indicator, where the calendar day is noise.
- All helpers use the `id-ID` locale and accept an optional `{ timeZone }`
  override for deterministic tests. Production call sites must not pass it.

---

## 4. Versioning & Release Workflow

### 4.1 Version Synchronization
Whenever bumping the plugin version, update all four locations together:
1. `penalis-platform.php` — plugin header `* Version:`
2. `penalis-platform.php` — `define( 'PENALIS_PLATFORM_VERSION', '...' );`
3. `readme.txt` — `Stable tag:` and `== Changelog ==`
4. `package.json` and `package-lock.json` — `"version"`

`Penalis_Plugin::maybe_upgrade()` compares the stored `penalis_platform_version`
option against `PENALIS_PLATFORM_VERSION` to run non-destructive upgrades.

### 4.2 GitHub Actions CI & Release
- **`.github/workflows/ci.yml`** runs on every push and pull request targeting `main`:
  - PHP 8.2 coding standards (`composer lint`) and unit tests (`composer test`).
  - PHP 8.2 syntax lint (`php -l`) across every tracked `.php` file.
  - Frontend quality gate (`npm run check`) and `build/manifest.json` verification.
- **`.github/workflows/release.yml`** runs automatically when a `v*` tag (for
  example `v1.0.0`) is pushed:
  1. Verifies that the git tag matches the plugin header and constant in
     `penalis-platform.php`, the stable tag in `readme.txt`, and `package.json`.
  2. Runs `composer lint`, `composer test`, and `npm run check`.
  3. Packages only production runtime files (`penalis-platform.php`,
     `uninstall.php`, `readme.txt`, `license.txt`, `assets/`, `includes/`,
     `templates/`, `build/`) into `penalis-platform-<version>.zip`.
  4. Validates that `build/manifest.json` is present and that no development
     directories (`src/`, `tests/`, `docs/`, `vendor/`, `node_modules/`,
     `.github/`) leaked into the archive.
  5. Publishes a GitHub Release with the `.zip` asset attached.
  6. Runs the `deploy` job (`environment: production`) to upload the validated
     ZIP to the production VPS using the isolated SSH account and secret server
     paths (`REMOTE_BASE`, `POST_DEPLOY_CMD`), extract it under
     `<REMOTE_BASE>/releases/penalis-platform/<version>/`, atomically swap the
     `current` symlink, run `POST_DEPLOY_CMD` (PHP-FPM reload + WordPress cache
     flush), verify HTTP `200` on `/` and `/dashboard/` (with automatic
     rollback on failure), and prune releases beyond the 5 newest.
- **`.github/dependabot.yml`** monitors `npm` (weekly, grouped by `@tiptap/*`,
  build/test, lint/types, and minor/patch), `composer` (monthly), and
  `github-actions` (monthly), opening pull requests against `main` so
  `ci.yml` verifies every dependency update automatically.

---

## 5. Manual QA Checklist

Use this checklist to verify a deployment on a staging or local WordPress site:

1. **Activation & Admin Console**
   - Activate **Penalis Platform**, save **Settings → Permalinks**, and verify
     that `/dashboard/` and `/kalimat-hari-ini/` load and the top-level
     **Penalis** menu appears in `wp-admin` with submenus **Ringkasan**,
     **Review Karya Tulis**, **Karya Terhapus**, **Kalimat Hari Ini**,
     **Penulis Penalis**, **Log Email**, and **Pengaturan** (administrators
     only).
   - Open **Penalis → Pengaturan** and confirm all seven tabs render in order.
     **Pengaturan Utama** contains `Umum & Halaman`, `Akun & Pendaftaran`,
     `Editorial & Komunitas`, `Tampilan Artikel`, and `Email`.
     **Sensitif & Sistem** contains `Keamanan & Batas` and `Data, Cache & Log`.
     The retired `?page=penalis-email-settings` URL must redirect to the Email
     tab.
   - Open **Penalis → Pengaturan → Keamanan & Batas**, switch the dashboard CAPTCHA to
     `Nonaktif sementara`, then confirm: the `/dashboard/` auth forms render no
     Turnstile widget and still submit; `wp-login.php` still shows the widget
     when Simple Cloudflare Turnstile protects it; the warning notice stays
     visible until the switch is turned back on.
2. **Registration & Email Verification**
   - Register a new account from `/dashboard/?penalis_register=1` (including an
     optional **Username Instagram**).
   - Confirm that the account is created as `subscriber` with status
     `pending_verification` and cannot create articles via the UI or REST API.
   - Confirm that attempting to register with an already taken username immediately
     displays an inline field error and does not proceed to verification.
   - Confirm that attempting to register with an already registered email returns
     a generic challenge (anti-enumeration) and delivers `duplicate_notice` or
     `legacy_register_notice` to the stored email address.
   - Confirm the dashboard immediately shows the **Masukkan Kode Verifikasi**
     screen, and that the email contains a six-digit code and no link.
   - Enter the code and verify the account immediately becomes `active` with the
     `penalis_writer` role and receives the active writer welcome email.
   - Confirm a wrong code is rejected, that five wrong codes invalidate the
     challenge, and that **Kirim ulang kode** is throttled by a countdown.
3. **Administrator Account Management**
   - In **Penalis → Penulis Penalis**, verify the writer's **Instagram** handle
     is displayed and linked, and test the confirmation modal for account
     actions (`Tangguhkan` and `Aktifkan kembali`).
4. **Draft Creation & Editorial Submission**
   - Sign in as the approved writer, create a draft with title, content,
     category, tag, and featured image, and click **Simpan Draft**.
   - Click **Submit Review** and confirm. Verify the article state changes to
     **Menunggu review**, the editor switches to read-only mode, the
     reviewers (administrators and editors) receive a submission email, and the
     **Penalis** admin menu shows a pending badge.
5. **Editorial Review: Request Changes & Resubmission**
   - As a Senator (administrator or editor), open **Penalis → Review Karya
     Tulis**, select the submission, enter feedback, click **Minta revisi**, and
     confirm in the dialog.
   - Verify the writer receives an email and a compact unread notification on
     the dashboard **Ringkasan** screen, can edit the article again, and can
     click **Submit Ulang**.
   - In `/dashboard/`, verify the Senator experience: the title reads
     **Dashboard Senator** with a role chip, the navigation is Ringkasan /
     Review Karya / Kalimat Hari Ini / Notifikasi / Pengaturan only, and a deep
     link to `?view=editor` lands on Ringkasan with an explanatory notice.
6. **Editorial Review: Approval & Read-Only Published State**
   - As a Senator (administrator or editor), click **Setujui dan terbitkan**
     and confirm.
   - Verify the article is published on the public site, the writer receives a
     publication notification, and the article remains read-only to the writer
     in the dashboard (and refuses direct `POST /wp/v2/posts/{id}` edits from
     the writer).
7. **Cross-Writer Isolation & Direct REST Hardening**
   - With two writer accounts (Writer A and Writer B), verify that Writer A gets
     `404` when requesting `GET /wp-json/penalis/v1/articles/<B_draft_id>` or
     `/review`, and `403` (`penalis_publish_forbidden`) when attempting to send
     `"status": "publish"` to `POST /wp-json/wp/v2/posts`.
8. **Profile, Avatar & Credential Changes**
   - Upload a profile photo (JPEG/PNG/GIF/WebP >= 100x100px) and test public
     name display modes.
   - Sign in with the same writer account across two browser contexts (normal
     window + incognito) and test verified email change (including the inline
     *Ubah email* link and resend flow in `OtpForm`), username change
     (confirming the old `/author/<old-slug>/` URL 301-redirects to the new
     author archive), and password change: confirm the active browser stays
     signed in, displays the **Loading Toast** with circular countdown ring
     (pausing on hover), can immediately perform another write or header
     logout without nonce errors, and that the incognito session is terminated
     on refresh.
   - As a writer (`!staff`), confirm the **Hapus Akun** panel opens the
     configured **URL Halaman Kontak** (default `/kontak/`, editable in
     **Penalis → Pengaturan → Umum & Halaman → Tautan Legal & Kontak**).
9. **Account Suspension**
   - Suspend an active writer from **Penalis → Penulis Penalis**. Confirm their
     active browser session is logged out immediately while their previously
     published articles remain live on the public site.
10. **Public Contributors Directory & Author Archive**
    - Open `/author/` (logged out and logged in) and confirm the **Verified**
      and **Senator** badges, inline badge legend, `Senator (N)` filter chip,
      and subtle accent highlight + `You` pill on the signed-in author's own
      card.
    - Open `/author/<username>/` (with any Elementor author archive display
      condition removed) and confirm the profile card, unified **Bagikan**
      trigger (opening the Share Card modal), copyable profile URL,
      `Bergabung <Bulan> <Tahun>` in Indonesian, 3-stat strip (**Karya Terbit**,
      **Total Views**, **Total Likes** — single row on mobile `<= 640px`),
      owner-only `Edit Profil` / `Tulis Karya` / `#KalimatHariIni` buttons below
      the bio, 3-column works grid with `dd/mm/yyyy` dates, view and like counts,
      spaced poetry excerpts, per-card **Bagikan** trigger, and WordPress
      pagination on desktop and mobile viewports.
11. **`#KalimatHariIni` (Writer, Public Showcase & Senator Moderation)**
    - Confirm activation/upgrade creates `/kalimat-hari-ini/` containing
      `[penalis_kalimat_hari_ini]`.
    - As an active writer on `/dashboard/` (**Ringkasan**), publish a
      `#KalimatHariIni` (verify the 200-character and 3-line limits), confirm
      the social-note card appears below the profile card on
      `/author/<username>/` (with clickable `#KalimatHariIni` hashtag and
      unified **Bagikan** button) and on `/kalimat-hari-ini/` (with the subtle
      self-card highlight/shine, unified **Bagikan** button, and no `"You"` pill).
    - Edit the active quote in place via **Edit kalimat** and confirm its
      24-hour remaining time and `/kalimat-hari-ini/` feed position do not
      reset. Delete and republish within 24 hours and confirm the 4th combined
      publish/edit attempt is blocked (`429`) until the rolling 24-hour window
      opens.
    - As a Senator (administrator or editor), verify `/kalimat-hari-ini/` shows
      no inline delete button and that active quotes can be searched, paginated,
      and removed with a mandatory reason (testing quick-reason chips and empty
      validation) from both `/dashboard/?view=quotes` (**Kalimat Hari Ini**) and
      `wp-admin` (**Penalis → Kalimat Hari Ini**). Confirm the writer receives a
      dashboard-only `#KalimatHariIni dihapus` notification containing the
      reason, and that no email is sent.
12. **Shareable Social Cards (Profile, `#KalimatHariIni`, and Published Articles)**
    - Trigger **Bagikan** on `/author/<username>/` (profile header, active
      `#KalimatHariIni`, and `.penalis-archive-card`), `/kalimat-hari-ini/`,
      `/dashboard/` (Profile, active `#KalimatHariIni`, and published works in
      **Daftar Karya**), and a published single post.
    - Verify Story (`9:16`, 1080×1920) and Feed (`1:1`, 1080×1080) format
      switches, all three themes (**Kertas**, **Senja**, **Malam**), visible
      Penalis corner watermark across all themes, theme font inheritance,
      **Total Likes** on Profile cards, `dd/mm/yyyy` dates on Article cards, PNG
      download (**Unduh PNG**), Web Share API file sharing where supported, and
      the in-modal copy button (**Salin tautan profil**, **Salin kutipan**,
      **Salin tautan karya**).
    - On a published single post, confirm the auto-appended bottom bar renders
      the built-in **Like / Dislike** controls alongside **Bagikan** below post
      tags. Place `[penalis_share_article]` manually inside a post and verify
      the auto-bar does not render a duplicate.
    - Highlight 15–320 characters (prose or multi-line poetry, up to 8 lines)
      inside a published single post body and confirm **Bagikan Kutipan**
      appears as a floating pill on desktop and a bottom dock on mobile, opens
      the `article_quote` Share Card modal with `dari karya tulis “...”` and
      publish date, and stays hidden when highlighting inside TOC, headings
      outside content, or code blocks.
13. **Built-in Post Reactions (`Penalis_Reactions`)**
    - Click **Like**, reload to confirm cookie persistence, click again to undo,
      and test direct switching between **Like** and **Dislike**.
    - Verify like counts match across the single post, `/author/<username>/`
      (**Total Likes** + per-card likes), `/dashboard/` (**Ringkasan**, **Daftar
      Karya**, published **Editor**), and Profile Share Cards.
    - As an administrator, verify manual Like/Dislike overrides work in Block
      Editor, Classic Editor, and `/wp-admin/edit.php` Quick Edit.
14. **Built-in Post Views Counter (`Penalis_Views`) & PVC Migration**
    - Open **Penalis → Pengaturan → Views**, run **Sinkronkan dari Post Views
      Counter**, deactivate/delete Post Views Counter, and confirm existing view
      counts and Atlas theme `Most Viewed` ordering remain intact.
    - Visit a published post in an incognito browser to confirm the JS beacon
      increments views once per dedup window and skips logged-in staff visits
      when staff exclusion is enabled.
    - As an administrator, verify manual Views overrides work in Block Editor,
      Classic Editor, and `/wp-admin/edit.php` Quick Edit (plus sortable `Views`
      column).
15. **Built-in Table of Contents (`Penalis_Toc`), Default Thumbnail & Avatar Backup**
    - Open **Penalis → Pengaturan → Table of Contents**, verify settings save,
      deactivate/delete LuckyWP Table of Contents, and confirm long posts (>= 4
      `H2`/`H3` headings) render the collapsed **Table of Contents** card with
      `Tampilkan / Sembunyikan` toggle, lowercase `#judul-bagian` anchors,
      smooth scroll, and per-post editor disable override (including legacy
      `_lwptoc_settings` posts).
    - Verify **Penalis → Pengaturan → Thumbnail** applies the fallback featured
      image to published posts without a thumbnail, and **Penalis → Pengaturan →
      Akun & Pendaftaran** uploads and clears the standalone site default avatar
      in `uploads/penalis-avatars/`.

