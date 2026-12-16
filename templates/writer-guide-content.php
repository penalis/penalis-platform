<?php
/**
 * Writer guide body rendered by `[penalis_panduan]`.
 *
 * Expects `$penalis_guide` from `Penalis_Writer_Guide::build_context()`.
 * All user-facing copy is Indonesian, written for everyday writers — including
 * newcomers unfamiliar with web dashboards — with live limits and URLs read
 * directly from `Penalis_Config`.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$penalis_ctx = isset( $penalis_guide ) && is_array( $penalis_guide )
	? $penalis_guide
	: Penalis_Writer_Guide::build_context();

$penalis_dashboard_url    = (string) $penalis_ctx['dashboard_url'];
$penalis_register_url     = (string) $penalis_ctx['register_url'];
$penalis_activate_url     = (string) $penalis_ctx['activate_url'];
$penalis_forgot_url       = (string) $penalis_ctx['forgot_url'];
$penalis_authors_url      = (string) $penalis_ctx['authors_url'];
$penalis_daily_quotes_url = (string) $penalis_ctx['daily_quotes_url'];
$penalis_contact_url      = (string) $penalis_ctx['contact_url'];
$penalis_terms_url        = (string) $penalis_ctx['terms_url'];
$penalis_privacy_url      = (string) $penalis_ctx['privacy_url'];

$penalis_registration_open = ! empty( $penalis_ctx['registration_open'] );
$penalis_min_password      = max( 1, (int) $penalis_ctx['min_password'] );
$penalis_max_bio           = max( 1, (int) $penalis_ctx['max_bio'] );
$penalis_avatar_max_mb     = max( 1, (int) $penalis_ctx['avatar_max_mb'] );
$penalis_avatar_min_edge   = max( 1, (int) $penalis_ctx['avatar_min_edge'] );
$penalis_require_thumbnail = ! empty( $penalis_ctx['require_thumbnail'] );
$penalis_require_category  = ! empty( $penalis_ctx['require_category'] );
$penalis_min_tags          = max( 0, (int) $penalis_ctx['min_tags'] );
$penalis_quote_enabled     = ! empty( $penalis_ctx['quote_enabled'] );
$penalis_quote_max_length  = max( 1, (int) $penalis_ctx['quote_max_length'] );
$penalis_quote_max_lines   = max( 1, (int) $penalis_ctx['quote_max_lines'] );
$penalis_quote_ttl_hours   = max( 1, (int) $penalis_ctx['quote_ttl_hours'] );
$penalis_quote_daily_limit = max( 1, (int) $penalis_ctx['quote_daily_limit'] );
$penalis_otp_ttl_minutes   = max( 1, (int) $penalis_ctx['otp_ttl_minutes'] );
$penalis_otp_max_attempts  = max( 1, (int) $penalis_ctx['otp_max_attempts'] );

$penalis_toc_items = array(
	array(
		'id'    => 'memulai',
		'label' => 'Memulai & Akun',
	),
	array(
		'id'    => 'profil',
		'label' => 'Dashboard & Profil',
	),
	array(
		'id'    => 'menulis',
		'label' => 'Menulis & Kurasi',
	),
	array(
		'id'    => 'komunitas',
		'label' => 'Komunitas & Berbagi',
	),
	array(
		'id'    => 'keamanan',
		'label' => 'Pengaturan & Keamanan',
	),
	array(
		'id'    => 'faq',
		'label' => 'Pertanyaan Umum',
	),
);
?>
<div class="penalis-guide-root" data-penalis-guide>
	<div class="penalis-guide-container">
		<header class="penalis-guide-hero">
			<div class="penalis-guide-hero__eyebrow">
				<span class="penalis-guide-kicker">Panduan Penulis</span>
				<span class="penalis-guide-pill">Dashboard Penalis</span>
			</div>

			<h1 class="penalis-guide-hero__title">Panduan Lengkap Menulis di Penalis</h1>
			<p class="penalis-guide-hero__lead">
				Baru pertama kali bergabung atau ingin memahami cara kerja dashboard penulis? Halaman ini merangkum langkah demi langkah mulai dari pendaftaran akun, melengkapi profil, menulis dan mengirim karya, hingga pengaturan keamanan akun dengan bahasa yang ringkas dan mudah diikuti.
			</p>

			<div class="penalis-guide-hero__actions">
				<a class="penalis-guide-btn penalis-guide-btn--primary" href="<?php echo esc_url( $penalis_dashboard_url ); ?>">
					<span>Buka Dashboard</span>
					<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
				<?php if ( $penalis_registration_open ) : ?>
					<a class="penalis-guide-btn penalis-guide-btn--secondary" href="<?php echo esc_url( $penalis_register_url ); ?>">
						Daftar Jadi Penulis
					</a>
				<?php else : ?>
					<span class="penalis-guide-status-note">Pendaftaran penulis baru sedang ditutup sementara</span>
				<?php endif; ?>
				<a class="penalis-guide-btn penalis-guide-btn--ghost" href="<?php echo esc_url( $penalis_activate_url ); ?>">
					Aktifkan Akun Kontributor Lama
				</a>
			</div>

			<div class="penalis-guide-search" role="search">
				<label class="penalis-guide-sr-only" for="penalis-guide-search-input">Cari topik panduan penulis</label>
				<span class="penalis-guide-search__icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
				</span>
				<input
					type="search"
					id="penalis-guide-search-input"
					class="penalis-guide-search__input"
					placeholder="Cari topik panduan yang kamu butuhkan…"
					autocomplete="off"
					data-guide-search
				/>
				<button
					type="button"
					class="penalis-guide-search__clear"
					data-guide-search-clear
					aria-label="Hapus pencarian"
					hidden
				>
					<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
				</button>
			</div>
			<p class="penalis-guide-search__status" data-guide-search-status aria-live="polite"></p>
		</header>

		<section class="penalis-guide-journey" aria-label="Ringkasan alur bergabung di Penalis">
			<div class="penalis-guide-journey__head">
				<h2>Alur Singkat Menjadi Penulis di Penalis</h2>
				<p>Empat langkah utama dari membuat akun hingga karyamu dibaca publik di Penalis.</p>
			</div>
			<ol class="penalis-guide-stepper">
				<li class="penalis-guide-stepper__step">
					<span class="penalis-guide-stepper__num" aria-hidden="true">1</span>
					<div>
						<strong>Daftar &amp; Verifikasi Email</strong>
						<span>Buat akun lalu masukkan kode OTP 6 digit yang dikirim ke emailmu.</span>
					</div>
				</li>
				<li class="penalis-guide-stepper__step">
					<span class="penalis-guide-stepper__num" aria-hidden="true">2</span>
					<div>
						<strong>Lengkapi Profil Penulis</strong>
						<span>Pasang foto profil, atur nama publik, dan tulis bio singkatmu.</span>
					</div>
				</li>
				<li class="penalis-guide-stepper__step">
					<span class="penalis-guide-stepper__num" aria-hidden="true">3</span>
					<div>
						<strong>Tulis &amp; Submit Karya</strong>
						<span>Buat draft di editor, lalu kirim untuk review kapan pun kamu siap.</span>
					</div>
				</li>
				<li class="penalis-guide-stepper__step">
					<span class="penalis-guide-stepper__num" aria-hidden="true">4</span>
					<div>
						<strong>Review Senator &amp; Terbit</strong>
						<span>Tulisanmu akan dikurasi dengan santai dan publish di penalis.com</span>
					</div>
				</li>
			</ol>
		</section>

		<nav class="penalis-guide-mobile-nav" aria-label="Loncat ke bagian panduan">
			<?php foreach ( $penalis_toc_items as $penalis_item ) : ?>
				<a class="penalis-guide-mobile-nav__pill" href="#<?php echo esc_attr( $penalis_item['id'] ); ?>" data-guide-toc-link="<?php echo esc_attr( $penalis_item['id'] ); ?>">
					<?php echo esc_html( $penalis_item['label'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="penalis-guide-layout">
			<aside class="penalis-guide-sidebar" aria-label="Daftar isi panduan">
				<div class="penalis-guide-toc">
					<p class="penalis-guide-toc__title">Daftar Isi</p>
					<ul class="penalis-guide-toc__list">
						<?php foreach ( $penalis_toc_items as $penalis_item ) : ?>
							<li>
								<a class="penalis-guide-toc__link" href="#<?php echo esc_attr( $penalis_item['id'] ); ?>" data-guide-toc-link="<?php echo esc_attr( $penalis_item['id'] ); ?>">
									<?php echo esc_html( $penalis_item['label'] ); ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
					<div class="penalis-guide-toc__foot">
						<p>Masih bingung atau butuh bantuan langsung?</p>
						<a class="penalis-guide-toc__contact" href="<?php echo esc_url( $penalis_contact_url ); ?>">
							Hubungi Senator Penalis
						</a>
					</div>
				</div>
			</aside>

			<main class="penalis-guide-content">
				<div class="penalis-guide-empty" data-guide-empty hidden>
					<h3>Topik tidak ditemukan</h3>
					<p>Coba kata kunci yang lebih singkat seperti <strong>OTP</strong>, <strong>profil</strong>, <strong>editor</strong>, <strong>revisi</strong>, atau <strong>password</strong>.</p>
					<button type="button" class="penalis-guide-btn penalis-guide-btn--secondary" data-guide-search-reset>
						Tampilkan semua panduan
					</button>
				</div>

				<!-- 1. Memulai & Akun -->
				<section class="penalis-guide-section" id="memulai" data-guide-section>
					<div class="penalis-guide-section__head">
						<span class="penalis-guide-section__eyebrow">Bagian 1</span>
						<h2>Memulai &amp; Akun Penulis</h2>
						<p>Pilih jalur yang tepat: mendaftar sebagai penulis baru atau mengaktifkan akun kontributor lama.</p>
					</div>

					<article class="penalis-guide-card" id="daftar-akun" data-guide-item data-keywords="daftar registrasi buat akun baru otp verifikasi email kode">
						<div class="penalis-guide-card__top">
							<h3>Cara Mendaftar Penulis Baru</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="daftar-akun" aria-label="Salin tautan ke bagian Cara Mendaftar Penulis Baru">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Jika kamu belum pernah mengirim karya atau belum memiliki profil penulis di Penalis sebelumnya, ikuti langkah ini:</p>

						<ol class="penalis-guide-steps">
							<li>Buka halaman <a href="<?php echo esc_url( $penalis_register_url ); ?>">Buat Akun Penalis</a> (atau buka <a href="<?php echo esc_url( $penalis_dashboard_url ); ?>">Dashboard</a> lalu klik <strong>Buat Akun Penalis</strong>).</li>
							<li>Isi <strong>Nama Tampilan</strong> (nama yang ingin muncul di karya tulismu), <strong>Username</strong> (tanpa spasi, menjadi alamat halaman profilmu), <strong>Email aktif</strong>, dan <strong>Password</strong> minimal <strong><?php echo esc_html( (string) $penalis_min_password ); ?> karakter</strong>.</li>
							<li>Kolom <strong>Username Instagram</strong> bersifat opsional—berguna agar Senator Penalis mudah mengenal atau menandai akunmu saat publikasi.</li>
							<li>Centang kotak persetujuan <a href="<?php echo esc_url( $penalis_terms_url ); ?>">Ketentuan Layanan</a> &amp; <a href="<?php echo esc_url( $penalis_privacy_url ); ?>">Kebijakan Privasi</a>. Jika muncul kotak verifikasi keamanan (CAPTCHA), tunggu hingga tanda centang hijau tampil sebelum menekan tombol kirim.</li>
							<li>Cek kotak masuk email kamu untuk <strong>kode OTP 6 digit</strong>, masukkan kode tersebut di layar verifikasi dalam waktu <strong><?php echo esc_html( (string) $penalis_otp_ttl_minutes ); ?> menit</strong> (maksimal <?php echo esc_html( (string) $penalis_otp_max_attempts ); ?> kali percobaan).</li>
							<li>Begitu verifikasi berhasil, akunmu langsung berstatus <span class="penalis-guide-badge penalis-guide-badge--success">Penulis Aktif</span> dan kamu bisa langsung login ke dashboard tanpa menunggu persetujuan manual.</li>
						</ol>

						<div class="penalis-guide-mini-otp" aria-hidden="true">
							<span class="penalis-guide-mini-otp__label">Contoh tampilan kode OTP 6 digit di email &amp; layar verifikasi</span>
							<div class="penalis-guide-mini-otp__boxes">
								<span>4</span><span>8</span><span>2</span><span>9</span><span>1</span><span>5</span>
							</div>
						</div>

						<div class="penalis-guide-callout penalis-guide-callout--info">
							<strong>Tips jika email OTP belum terlihat:</strong> Periksa folder <em>Spam</em> atau tab <em>Promosi</em> di Gmail. Jika tetap belum masuk, tunggu beberapa saat lalu klik tombol <strong>Kirim ulang kode</strong> di layar verifikasi.
						</div>
					</article>

					<article class="penalis-guide-card" id="aktivasi-akun-lama" data-guide-item data-keywords="aktivasi kontributor lama legacy akun lama sudah pernah kirim karya">
						<div class="penalis-guide-card__top">
							<h3>Aktivasi Akun Kontributor Lama</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="aktivasi-akun-lama" aria-label="Salin tautan ke bagian Aktivasi Akun Kontributor Lama">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<div class="penalis-guide-callout penalis-guide-callout--warning">
							<strong>Jangan buat akun baru jika kamu sudah pernah menerbitkan karya di Penalis sebelumnya!</strong> Gunakan fitur aktivasi akun lama agar seluruh arsip karya dan alamat profil lamamu tetap tersambung ke akun yang sama.
						</div>

						<ol class="penalis-guide-steps">
							<li>Buka halaman <a href="<?php echo esc_url( $penalis_activate_url ); ?>">Aktifkan Akun Kontributor</a> dari layar login dashboard.</li>
							<li>Masukkan <strong>alamat email</strong> yang dulu pernah kamu gunakan saat mengirim karya ke Penalis.</li>
							<li>Cek email kamu untuk kode OTP 6 digit, masukkan kodenya, lalu buat <strong>password baru</strong> (minimal <?php echo esc_html( (string) $penalis_min_password ); ?> karakter).</li>
							<li>Setelah selesai, akun kontributor lamamu langsung aktif dan bisa dipakai untuk login seperti biasa.</li>
						</ol>
					</article>

					<article class="penalis-guide-card" id="login-dashboard" data-guide-item data-keywords="login masuk dashboard sign in logout keluar">
						<div class="penalis-guide-card__top">
							<h3>Cara Login &amp; Keluar (Logout)</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="login-dashboard" aria-label="Salin tautan ke bagian Cara Login dan Keluar">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Untuk mengakses dashboard, buka halaman <a href="<?php echo esc_url( $penalis_dashboard_url ); ?>">Dashboard Penulis</a> lalu masukkan <strong>username atau alamat email</strong> beserta passwordmu.</p>
						<ul class="penalis-guide-list">
							<li>Jika halaman menampilkan kotak verifikasi keamanan (CAPTCHA), tunggu hingga tanda centang hijau tampil sebelum menekan tombol login.</li>
							<li>Centang <strong>Simpan sesi login</strong> jika kamu login dari perangkat pribadi agar tidak perlu sering login ulang.</li>
							<li>Untuk keluar (<em>logout</em>), klik foto profil/avatar kecil di pojok kanan atas dashboard lalu pilih <strong>Logout</strong>.</li>
							<li>Jika kamu login sebelum sempat memverifikasi email saat pendaftaran, dashboard akan menampilkan kotak kuning di bagian atas untuk meminta ulang dan memasukkan kode OTP langsung di tempat.</li>
						</ul>
					</article>
				</section>

				<!-- 2. Dashboard & Profil -->
				<section class="penalis-guide-section" id="profil" data-guide-section>
					<div class="penalis-guide-section__head">
						<span class="penalis-guide-section__eyebrow">Bagian 2</span>
						<h2>Mengenal Dashboard &amp; Profil Penulis</h2>
						<p>Semua pengelolaan karya dan identitas penulismu tersedia dalam satu layar yang rapi dan bebas gangguan.</p>
					</div>

					<article class="penalis-guide-card" id="navigasi-dashboard" data-guide-item data-keywords="menu navigasi ringkasan daftar karya media notifikasi profil pengaturan">
						<div class="penalis-guide-card__top">
							<h3>Mengenal Menu di Dashboard</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="navigasi-dashboard" aria-label="Salin tautan ke bagian Mengenal Menu di Dashboard">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Di sisi kiri layar (atau baris menu atas di HP), terdapat enam halaman utama:</p>

						<div class="penalis-guide-menu-grid">
							<div class="penalis-guide-menu-item">
								<strong>Ringkasan</strong>
								<span>Halaman utama berisi panduan langkah awal, statistik karya &amp; views, aksi cepat, notifikasi terbaru, dan karya terbarumu.</span>
							</div>
							<div class="penalis-guide-menu-item">
								<strong>Daftar Karya</strong>
								<span>Menampilkan seluruh draft, kiriman yang sedang di-review, perlu revisi, hingga karya yang sudah terbit lengkap dengan filter status.</span>
							</div>
							<div class="penalis-guide-menu-item">
								<strong>Media</strong>
								<span>Kumpulan gambar yang pernah kamu unggah untuk karya tulis, beserta info di karya mana gambar tersebut dipakai.</span>
							</div>
							<div class="penalis-guide-menu-item">
								<strong>Notifikasi</strong>
								<span>Riwayat pemberitahuan dari Senator saat karyamu diterbitkan, membutuhkan revisi, atau ditolak.</span>
							</div>
							<div class="penalis-guide-menu-item">
								<strong>Profil</strong>
								<span>Tempat mengatur foto profil, nama tampilan publik, bio, username Instagram, dan tombol Bagikan Profil.</span>
							</div>
							<div class="penalis-guide-menu-item">
								<strong>Pengaturan</strong>
								<span>Pengaturan keamanan akun (ubah password, email, username) dan preferensi notifikasi dashboard/email.</span>
							</div>
						</div>
					</article>

					<article class="penalis-guide-card" id="edit-profil" data-guide-item data-keywords="edit profil avatar foto profil crop bio nama tampilan instagram onboarding langkah awal">
						<div class="penalis-guide-card__top">
							<h3>Melengkapi Profil Penulis</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="edit-profil" aria-label="Salin tautan ke bagian Melengkapi Profil Penulis">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Profilmu tampil di halaman publik penulis (serta di halaman <a href="<?php echo esc_url( $penalis_authors_url ); ?>">Kontributor Penalis</a>) dan di setiap karya yang diterbitkan. Buka menu <strong>Profil</strong> untuk mengatur:</p>

						<ul class="penalis-guide-list">
							<li><strong>Foto Profil:</strong> Klik <strong>Ganti foto</strong> lalu pilih gambar JPEG, PNG, GIF, atau WebP minimal <strong><?php echo esc_html( (string) $penalis_avatar_min_edge ); ?> &times; <?php echo esc_html( (string) $penalis_avatar_min_edge ); ?> piksel</strong> (maksimal <strong><?php echo esc_html( (string) $penalis_avatar_max_mb ); ?> MB</strong>). Kamu bisa menggeser dan memotong (<em>crop</em>) posisi foto langsung sebelum disimpan.</li>
							<li><strong>Nama Depan, Nama Belakang &amp; Nama Publik:</strong> Kamu bebas menentukan nama yang tampil ke pembaca—apakah nama lengkap, nama depan saja, username, atau nama pena kustom di pilihan <em>Tampilkan Nama Publik Sebagai</em>.</li>
							<li><strong>Bio:</strong> Tulis perkenalan singkat tentang dirimu agar lebih mudah dikenali oleh pembaca dan penulis lainnya. Panjang bio maksimal <strong><?php echo esc_html( (string) $penalis_max_bio ); ?> karakter</strong>.</li>
							<li><strong>Username Instagram:</strong> Opsional; cukup ketik nama akunnya saja (tanpa perlu menulis tautan lengkap). Informasi ini digunakan secara internal oleh Senator Penalis.</li>
						</ul>

						<div class="penalis-guide-callout penalis-guide-callout--info">
							<strong>Tips cepat:</strong> Saat profilmu belum lengkap, kartu <strong>Langkah Awal</strong> akan muncul di halaman <em>Ringkasan</em>. Klik salah satu langkah di kartu tersebut untuk langsung melompat ke kolom yang perlu diisi. Jika kamu tidak ingin melihat kartu itu lagi, klik <strong>Sembunyikan</strong> di pojok kanan atas kartu.
						</div>
					</article>
				</section>

				<!-- 3. Menulis, Mengirim & Kurasi -->
				<section class="penalis-guide-section" id="menulis" data-guide-section>
					<div class="penalis-guide-section__head">
						<span class="penalis-guide-section__eyebrow">Bagian 3</span>
						<h2>Menulis, Mengirim &amp; Proses Kurasi</h2>
						<p>Semua karya yang kamu kirim akan dibaca dan dikurasi terlebih dahulu oleh Senator Penalis sebelum tayang.</p>
					</div>

					<article class="penalis-guide-card" id="editor-karya" data-guide-item data-keywords="menulis editor draft autosave format puisi enter baris baru paragraf featured image sampul kategori tag submit kirim karya">
						<div class="penalis-guide-card__top">
							<h3>Menulis &amp; Mengirim Karya di Editor</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="editor-karya" aria-label="Salin tautan ke bagian Menulis dan Mengirim Karya di Editor">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<ol class="penalis-guide-steps">
							<li>Klik tombol <strong>Buat karya baru</strong> di <em>Ringkasan</em> atau di <em>Daftar Karya</em>.</li>
							<li>Tulis <strong>Judul</strong> dan isi karyamu. Editor dilengkapi fitur <strong>auto-save</strong> sehingga draft akan tersimpan otomatis saat kamu berhenti mengetik sejenak—kamu bisa menutup layar dan melanjutkannya lagi nanti.</li>
							<li>Gunakan bilah alat (<em>toolbar</em>) untuk menebalkan teks, memiringkan, membuat subjudul, daftar, kutipan (<em>blockquote</em>), tautan, atau menyisipkan gambar ilustrasi di tengah tulisan.</li>
							<li>Lengkapi panel metadata di sisi bawah editor: <strong>Kategori</strong>, <strong>Tag</strong>, dan <strong>Thumbnail</strong> (gambar sampul).</li>
							<li>Jika naskah sudah siap dibaca Senator, klik <strong>Submit Review</strong> lalu konfirmasi pengiriman.</li>
						</ol>

						<div class="penalis-guide-rules-box">
							<p class="penalis-guide-rules-box__title">Syarat Kelengkapan Sebelum Submit</p>
							<ul class="penalis-guide-rules-box__list">
								<li><strong>Judul &amp; isi karya:</strong> Wajib diisi.</li>
								<li>
									<strong>Kategori:</strong>
									<?php echo $penalis_require_category ? 'Wajib memilih minimal 1 kategori.' : 'Opsional (disarankan tetap memilih kategori yang sesuai).'; ?>
								</li>
								<li>
									<strong>Tag:</strong>
									<?php
									if ( $penalis_min_tags > 0 ) {
										printf( 'Wajib menambahkan minimal %d tag.', (int) $penalis_min_tags );
									} else {
										echo 'Opsional (membantu pembaca menemukan karyamu).';
									}
									?>
								</li>
								<li>
									<strong>Thumbnail (gambar sampul):</strong>
									<?php echo $penalis_require_thumbnail ? 'Wajib dipasang sebelum mengirim karya.' : 'Opsional (jika kosong, karya terbit menggunakan gambar bawaan Penalis).'; ?>
								</li>
							</ul>
						</div>

						<div class="penalis-guide-callout penalis-guide-callout--info">
							<strong>Tips menulis puisi, sajak, atau paragraf:</strong> Di editor Penalis, tekan <kbd>Enter</kbd> <strong>1 kali</strong> untuk turun ke baris baru yang rapat (cocok untuk baris puisi), dan tekan <kbd>Enter</kbd> <strong>2 kali</strong> untuk membuat paragraf atau bait baru dengan jarak.
						</div>
					</article>

					<article class="penalis-guide-card" id="status-karya" data-guide-item data-keywords="status karya draft menunggu review perlu revisi terbit ditolak senator kurasi kirim ulang resubmit read only tidak bisa edit perbaikan minor">
						<div class="penalis-guide-card__top">
							<h3>Memahami Status Karya &amp; Catatan Revisi</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="status-karya" aria-label="Salin tautan ke bagian Memahami Status Karya dan Catatan Revisi">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Setiap karya di <strong>Daftar Karya</strong> memiliki lencana (<em>badge</em>) status agar kamu selalu tahu posisinya saat ini:</p>

						<div class="penalis-guide-status-grid">
							<div class="penalis-guide-status-row">
								<span class="penalis-guide-badge penalis-guide-badge--neutral">Draft</span>
								<p>Naskah masih tersimpan pribadi di akunmu. Kamu bebas mengedit, menambah gambar, menghapus, atau submit kapan saja.</p>
							</div>
							<div class="penalis-guide-status-row">
								<span class="penalis-guide-badge penalis-guide-badge--warning">Menunggu Review</span>
								<p>Karyamu sudah masuk antrean kurasi Senator. Selama tahap ini naskah bersifat baca-saja (<em>read-only</em>) agar isi yang diperiksa Senator tidak berubah di tengah jalan.</p>
							</div>
							<div class="penalis-guide-status-row">
								<span class="penalis-guide-badge penalis-guide-badge--accent">Perlu Revisi</span>
								<p>Senator memberikan catatan perbaikan. Buka karya dari notifikasi atau <em>Daftar Karya</em>, baca kotak <strong>Catatan Revisi</strong>, perbaiki naskahmu, lalu klik <strong>Kirim Ulang</strong>.</p>
							</div>
							<div class="penalis-guide-status-row">
								<span class="penalis-guide-badge penalis-guide-badge--success">Terbit</span>
								<p>Karyamu sudah tayang di halaman publik Penalis! Kamu dapat melihat jumlah pembaca (<em>views</em>), apresiasi (<em>likes</em>), dan membagikannya lewat tombol <strong>Bagikan</strong>. Karya yang sudah terbit juga bersifat baca-saja (<em>read-only</em>) dan tidak dapat diedit sendiri—jika membutuhkan perbaikan minor (seperti <em>typo</em>), silakan minta bantuan Senator melalui halaman <a href="<?php echo esc_url( $penalis_contact_url ); ?>">Kontak</a>.</p>
							</div>
							<div class="penalis-guide-status-row">
								<span class="penalis-guide-badge penalis-guide-badge--danger">Ditolak</span>
								<p>Karya belum dapat diterbitkan disertai alasan dari Senator. Kamu tetap dapat membaca catatan tersebut di detail karya sebagai bahan evaluasi untuk tulisan berikutnya.</p>
							</div>
						</div>
					</article>

					<article class="penalis-guide-card" id="media-gambar" data-guide-item data-keywords="media upload gambar hapus gambar tidak bisa dihapus featured image">
						<div class="penalis-guide-card__top">
							<h3>Mengelola Media &amp; Gambar</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="media-gambar" aria-label="Salin tautan ke bagian Mengelola Media dan Gambar">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Semua gambar yang kamu <em>upload</em> melalui editor tersimpan di menu <strong>Media</strong> dan dapat dipakai kembali di tulisan lain.</p>
						<ul class="penalis-guide-list">
							<li>Format yang didukung adalah gambar <strong>JPEG, PNG, GIF, dan WebP</strong>.</li>
							<li>Foto profil disimpan terpisah dari galeri Media agar daftar aset karyamu tetap rapi.</li>
							<li>Jika sebuah gambar masih dipakai sebagai sampul (<em>thumbnail</em>) atau ilustrasi di dalam karya—baik draft, menunggu review, maupun terbit—tombol hapus otomatis dikunci supaya gambar pada karyamu tidak rusak.</li>
						</ul>
					</article>
				</section>

				<!-- 4. Fitur Komunitas & Berbagi -->
				<section class="penalis-guide-section" id="komunitas" data-guide-section>
					<div class="penalis-guide-section__head">
						<span class="penalis-guide-section__eyebrow">Bagian 4</span>
						<h2>Fitur Komunitas &amp; Berbagi Karya</h2>
						<p>Bagikan kalimatmu hari ini dan bagikan karyamu ke media sosial dengan tampilan yang estetik.</p>
					</div>

					<?php if ( $penalis_quote_enabled ) : ?>
						<article class="penalis-guide-card" id="kalimat-hari-ini" data-guide-item data-keywords="kalimat hari ini quote kutipan harian 24 jam status">
							<div class="penalis-guide-card__top">
								<h3>Menulis #KalimatHariIni</h3>
								<button type="button" class="penalis-guide-anchor" data-copy-anchor="kalimat-hari-ini" aria-label="Salin tautan ke bagian Menulis Kalimat Hari Ini">
									<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
									<span>Salin tautan</span>
								</button>
							</div>

							<p><strong>#KalimatHariIni</strong> adalah catatan singkat yang bisa kamu tulis langsung dari halaman <em>Ringkasan</em> untuk membagikan kalimatmu hari ini kepada sesama penulis dan pembaca.</p>
							<ul class="penalis-guide-list">
								<li>Panjang maksimal <strong><?php echo esc_html( (string) $penalis_quote_max_length ); ?> karakter</strong> (maksimal <?php echo esc_html( (string) $penalis_quote_max_lines ); ?> baris).</li>
								<li>Setiap kalimat tampil selama <strong><?php echo esc_html( (string) $penalis_quote_ttl_hours ); ?> jam</strong> di halaman profil publikmu dan di halaman <a href="<?php echo esc_url( $penalis_daily_quotes_url ); ?>">#KalimatHariIni</a>, lalu hilang otomatis tanpa riwayat permanen.</li>
								<li>Kamu bisa mengedit atau menghapus kalimat yang sedang aktif (batas gabungan terbit/edit maksimal <strong><?php echo esc_html( (string) $penalis_quote_daily_limit ); ?> kali dalam 24 jam</strong>). Mengedit kalimat tidak memperpanjang durasi tayangnya.</li>
							</ul>
						</article>
					<?php endif; ?>

					<article class="penalis-guide-card" id="kartu-bagikan" data-guide-item data-keywords="bagikan share card instagram story feed png kertas senja malam sorot kutipan">
						<div class="penalis-guide-card__top">
							<h3>Bagikan Karya &amp; Profil (Share Card)</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="kartu-bagikan" aria-label="Salin tautan ke bagian Bagikan Karya dan Profil">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<p>Kamu tidak perlu mendesain poster secara manual untuk mempromosikan tulisanmu. Klik tombol <strong>Bagikan</strong> di menu <em>Profil</em>, di kartu karya terbit pada <em>Daftar Karya</em>, atau di halaman artikel publik untuk membuat gambar siap unggah secara instan.</p>
						<ul class="penalis-guide-list">
							<li>Tersedia dua ukuran otomatis: <strong>Instagram Story (9:16)</strong> dan <strong>Feed Persegi (1:1)</strong> dalam format PNG tajam, plus tombol salin tautan cepat.</li>
							<li>Pembaca juga bisa menyorot potongan kalimat favorit di halaman artikel terbit untuk dijadikan kartu kutipan.</li>
						</ul>

						<div class="penalis-guide-swatches" aria-label="Pilihan tema kartu bagikan">
							<span class="penalis-guide-swatch penalis-guide-swatch--kertas">Tema Kertas</span>
							<span class="penalis-guide-swatch penalis-guide-swatch--senja">Tema Senja</span>
							<span class="penalis-guide-swatch penalis-guide-swatch--malam">Tema Malam</span>
						</div>
					</article>
				</section>

				<!-- 5. Pengaturan & Keamanan Akun -->
				<section class="penalis-guide-section" id="keamanan" data-guide-section>
					<div class="penalis-guide-section__head">
						<span class="penalis-guide-section__eyebrow">Bagian 5</span>
						<h2>Pengaturan &amp; Keamanan Akun</h2>
						<p>Kelola password, alamat email, username, preferensi notifikasi, dan bantuan akun dari menu Pengaturan.</p>
					</div>

					<article class="penalis-guide-card" id="ubah-password" data-guide-item data-keywords="ubah ganti password sandi keamanan sesi logout perangkat lain">
						<div class="penalis-guide-card__top">
							<h3>Mengubah Password</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="ubah-password" aria-label="Salin tautan ke bagian Mengubah Password">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<ol class="penalis-guide-steps">
							<li>Buka menu <strong>Pengaturan</strong> di dashboard lalu gulir ke bagian <strong>Ganti Password</strong>.</li>
							<li>Masukkan <strong>Password Saat Ini</strong>, lalu ketik <strong>Password Baru</strong> minimal <strong><?php echo esc_html( (string) $penalis_min_password ); ?> karakter</strong> beserta konfirmasinya.</li>
							<li>Klik <strong>Ganti Password</strong>. Demi keamanan, perangkat lain yang sedang login dengan akunmu akan otomatis dikeluarkan, sementara browser yang sedang kamu pakai tetap masuk tanpa terputus.</li>
						</ol>
					</article>

					<article class="penalis-guide-card" id="lupa-password" data-guide-item data-keywords="lupa password reset atur ulang sandi email tidak bisa login">
						<div class="penalis-guide-card__top">
							<h3>Lupa / Reset Password</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="lupa-password" aria-label="Salin tautan ke bagian Lupa atau Reset Password">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<ol class="penalis-guide-steps">
							<li>Buka halaman <a href="<?php echo esc_url( $penalis_forgot_url ); ?>">Lupa Password</a> (atau klik <strong>Lupa Password?</strong> di bawah tombol login dashboard).</li>
							<li>Masukkan <strong>alamat email</strong> yang terdaftar pada akunmu (bukan username), lalu kirim permintaan.</li>
							<li>Buka email dari Penalis dan klik tautan <strong>Atur Password Baru</strong>.</li>
							<li>Masukkan password baru minimal <?php echo esc_html( (string) $penalis_min_password ); ?> karakter, simpan, lalu login kembali dengan password barumu.</li>
						</ol>

						<div class="penalis-guide-callout penalis-guide-callout--info">
							<strong>Catatan keamanan:</strong> Tautan reset password hanya berlaku untuk satu kali penggunaan. Jika tautan sudah kedaluwarsa, kamu cukup meminta tautan baru dari halaman Lupa Password.
						</div>
					</article>

					<article class="penalis-guide-card" id="ubah-email-username" data-guide-item data-keywords="ubah email ganti email ubah username ganti username link profil redirect">
						<div class="penalis-guide-card__top">
							<h3>Mengubah Email &amp; Username</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="ubah-email-username" aria-label="Salin tautan ke bagian Mengubah Email dan Username">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<ul class="penalis-guide-list">
							<li><strong>Mengubah Email:</strong> Di menu <em>Pengaturan</em>, masukkan email baru dan password saat ini. Sistem akan mengirim <strong>kode OTP 6 digit ke email baru</strong>. Alamat email hanya akan berganti setelah kode tersebut kamu konfirmasi, sehingga email lamamu tetap aman jika terjadi salah ketik.</li>
							<li><strong>Mengubah Username:</strong> Di menu <em>Pengaturan</em>, masukkan username baru dan password saat ini. Setelah berhasil, tautan halaman profil lamamu otomatis diarahkan (<em>redirect</em>) ke alamat profil yang baru, jadi tautan yang sudah terlanjur dibagikan sebelumnya tidak akan rusak.</li>
						</ul>
					</article>

					<article class="penalis-guide-card" id="notifikasi-akun" data-guide-item data-keywords="preferensi notifikasi matikan email hapus akun delete account kontak senator">
						<div class="penalis-guide-card__top">
							<h3>Preferensi Notifikasi &amp; Penghapusan Akun</h3>
							<button type="button" class="penalis-guide-anchor" data-copy-anchor="notifikasi-akun" aria-label="Salin tautan ke bagian Preferensi Notifikasi dan Penghapusan Akun">
								<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
								<span>Salin tautan</span>
							</button>
						</div>

						<ul class="penalis-guide-list">
							<li><strong>Preferensi Notifikasi:</strong> Di <em>Pengaturan</em>, kamu dapat mengaktifkan atau menonaktifkan pemberitahuan untuk setiap status karya secara terpisah—baik di lonceng <strong>Dashboard</strong> maupun lewat <strong>Email</strong>.</li>
							<li><strong>Menghapus Akun:</strong> Demi melindungi arsip karya yang pernah diterbitkan dan mencegah penghapusan tidak sengaja, permintaan hapus akun diproses langsung bersama Senator melalui halaman <a href="<?php echo esc_url( $penalis_contact_url ); ?>">Kontak Penalis</a>.</li>
						</ul>
					</article>
				</section>

				<!-- 6. Pertanyaan Umum (FAQ) -->
				<section class="penalis-guide-section" id="faq" data-guide-section>
					<div class="penalis-guide-section__head">
						<span class="penalis-guide-section__eyebrow">Bagian 6</span>
						<h2>Pertanyaan Umum (FAQ)</h2>
						<p>Jawaban singkat untuk kendala yang paling sering dialami penulis.</p>
					</div>

					<div class="penalis-guide-faq-list">
						<details class="penalis-guide-faq" id="faq-otp" data-guide-item data-keywords="otp tidak masuk email spam kode verifikasi kedaluwarsa">
							<summary>Kode OTP tidak masuk ke email saya, harus bagaimana?</summary>
							<div class="penalis-guide-faq__body">
								<p>Pertama, pastikan alamat email yang diketik sudah benar tanpa salah huruf, lalu cek folder <strong>Spam</strong>, <strong>Junk</strong>, atau tab <strong>Promosi</strong>. Jika setelah 1–2 menit tetap belum masuk, klik <strong>Kirim ulang kode</strong> di layar verifikasi. Bila masih terkendala, hubungi Senator melalui halaman <a href="<?php echo esc_url( $penalis_contact_url ); ?>">Kontak</a>.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-captcha" data-guide-item data-keywords="captcha turnstile cloudflare verifikasi keamanan gagal kedaluwarsa tidak muncul muter terus adblock vpn incognito">
							<summary>Verifikasi keamanan (CAPTCHA) gagal atau kedaluwarsa, harus bagaimana?</summary>
							<div class="penalis-guide-faq__body">
								<p>Pastikan tanda centang hijau CAPTCHA sudah muncul sebelum menekan tombol kirim. Jika gagal, kedaluwarsa, atau terus memuat, coba <strong>muat ulang (<em>refresh</em>) halaman</strong>, matikan sementara <strong><em>ad blocker</em> atau VPN</strong>, atau buka lewat <strong>mode penyamaran (<em>Incognito</em>) / jaringan internet lain</strong>. Bila masih terkendala, hubungi Senator melalui halaman <a href="<?php echo esc_url( $penalis_contact_url ); ?>">Kontak</a>.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-akun-lama" data-guide-item data-keywords="kontributor lama pernah kirim karya akun lama daftar ulang">
							<summary>Saya dulu pernah mengirim karya di Penalis sebelum ada dashboard. Apakah harus daftar baru?</summary>
							<div class="penalis-guide-faq__body">
								<p>Tidak perlu daftar akun baru. Gunakan menu <a href="<?php echo esc_url( $penalis_activate_url ); ?>">Aktifkan Akun Kontributor</a> dan masukkan email yang kamu gunakan saat dulu mengirim karya agar karya-karya yang dulu sudah terbit tetap terhubung ke profil yang sama.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-edit-terbit" data-guide-item data-keywords="tidak bisa edit karya terbit menunggu review terkunci read only salah ketik typo">
							<summary>Kenapa karya yang sedang Menunggu Review atau sudah Terbit tidak bisa saya edit?</summary>
							<div class="penalis-guide-faq__body">
								<p>Saat berstatus <strong>Menunggu Review</strong>, naskah dikunci sementara agar isi yang sedang dibaca Senator tidak berubah di tengah proses kurasi. Untuk karya yang sudah <strong>Terbit</strong>, perubahan dilakukan oleh Senator demi menjaga keutuhan arsip publik—jika ada salah ketik (<em>typo</em>) penting yang perlu diperbaiki, silakan meminta bantuan edit ke Senator lewat halaman <a href="<?php echo esc_url( $penalis_contact_url ); ?>">Kontak</a>.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-hapus-media" data-guide-item data-keywords="gambar media tidak bisa dihapus dipakai terkunci">
							<summary>Kenapa ada gambar di menu Media yang tombol hapusnya tidak aktif?</summary>
							<div class="penalis-guide-faq__body">
								<p>Gambar tersebut masih terpasang sebagai <em>thumbnail</em> atau ilustrasi di salah satu karyamu. Lepaskan terlebih dahulu gambar dari karya terkait (jika masih berupa draft) sebelum menghapusnya dari Media. Gambar pada karya yang sudah terbit memang dilindungi agar tidak meninggalkan kotak kosong di artikel.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-puisi" data-guide-item data-keywords="puisi sajak bait baris rapat enter dua kali paragraf baru spasi">
							<summary>Bagaimana cara mengatur baris rapat puisi dan pindah bait/paragraf di editor?</summary>
							<div class="penalis-guide-faq__body">
								<p>Editor Penalis dirancang ramah untuk karya sastra: tekan <kbd>Enter</kbd> <strong>1 kali</strong> untuk pindah ke baris berikutnya secara rapat dalam bait yang sama, dan tekan <kbd>Enter</kbd> <strong>2 kali</strong> ketika ingin membuat paragraf atau bait baru dengan jarak.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-instagram" data-guide-item data-keywords="instagram wajib opsional profil tidak punya ig">
							<summary>Apakah saya wajib mengisi username Instagram?</summary>
							<div class="penalis-guide-faq__body">
								<p>Tidak wajib. Kolom Username Instagram bersifat <strong>opsional</strong>. Jika kamu tidak memiliki akun Instagram atau tidak ingin mencantumkannya, biarkan kosong saja—kamu tetap bisa menulis, mengirim karya, dan menyembunyikan kartu panduan <em>Langkah Awal</em> di Ringkasan.</p>
							</div>
						</details>

						<details class="penalis-guide-faq" id="faq-bantuan" data-guide-item data-keywords="bantuan kendala error hubungi senator kontak admin">
							<summary>Saya mengalami kendala lain yang belum ada di panduan ini, harus menghubungi siapa?</summary>
							<div class="penalis-guide-faq__body">
								<p>Kamu bisa langsung menghubungi Senator Penalis melalui halaman <a href="<?php echo esc_url( $penalis_contact_url ); ?>">Kontak</a>. Sertakan username atau alamat email akunmu serta penjelasan singkat kendala yang dialami agar lebih cepat dibantu.</p>
							</div>
						</details>
					</div>
				</section>

				<section class="penalis-guide-cta-band" aria-label="Aksi lanjutan">
					<div>
						<h2>Siap mulai menulis karyamu?</h2>
						<p>Masuk ke dashboard untuk mulai menyusun draft, atau hubungi Senator jika masih ada pertanyaan seputar akunmu.</p>
					</div>
					<div class="penalis-guide-cta-band__actions">
						<a class="penalis-guide-btn penalis-guide-btn--primary" href="<?php echo esc_url( $penalis_dashboard_url ); ?>">
							Buka Dashboard
						</a>
						<a class="penalis-guide-btn penalis-guide-btn--secondary" href="<?php echo esc_url( $penalis_contact_url ); ?>">
							Hubungi Senator
						</a>
					</div>
				</section>
			</main>
		</div>
	</div>
</div>
