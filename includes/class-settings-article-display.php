<?php
/**
 * Penalis → Pengaturan → Tampilan Artikel (TOC, Views, Default Thumbnail).
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles Table of Contents, Post Views, and Default Thumbnail settings.
 */
final class Penalis_Settings_Article_Display {

	/**
	 * Send bookmarked thumbnail URLs directly to the image panel.
	 *
	 * @return void
	 */
	public static function redirect_legacy_thumbnail() {
		if ( ! Penalis_Settings::is_current_screen() || ! Penalis_Settings::can_manage() ) {
			return;
		}

		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect source.
		if ( 'thumbnail' === $requested ) {
			wp_safe_redirect( Penalis_Settings::url( array( 'tab' => 'article-display' ) ) . '#penalis-thumbnail' );
			exit;
		}
	}

	/**
	 * Render the Thumbnail tab.
	 *
	 * @return void
	 */
	public static function render_thumbnail_tab() {
		$configured_id = Penalis_Default_Thumbnail::get_configured_id();
		$active_id     = Penalis_Default_Thumbnail::get_id();
		$missing_media = $configured_id > 0 && $active_id <= 0;
		$thumbnail_url = $active_id > 0 ? (string) wp_get_attachment_image_url( $active_id, 'medium' ) : '';
		$audit         = Penalis_Settings::default_thumbnail_audit();
		$audit_verb    = isset( $audit['state'] ) && '0' === (string) $audit['state'] ? 'Dihapus' : 'Diperbarui';
		$audit_line    = trim( Penalis_Settings::audit_sentence( $audit, $audit_verb ) );
		?>
		<div class="penalis-settings__panel" id="penalis-thumbnail">
			<h3>Thumbnail Bawaan</h3>
			<p class="description">
				Dipakai otomatis sebagai featured image untuk karya tulis (<code>post</code>) yang sudah
				terbit tetapi belum memiliki thumbnail, seperti karya lama sebelum Penalis Platform aktif.
				Karya baru yang masih berupa draft, revisi, atau menunggu review tetap wajib menggunakan
				thumbnail pilihan penulis sendiri.
			</p>

			<?php if ( $missing_media ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<strong>Gambar thumbnail bawaan sebelumnya tidak lagi ditemukan di Media Library.</strong>
						Pilih gambar baru atau hapus pengaturan ini agar kembali bersih.
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_default_thumbnail" />
				<?php wp_nonce_field( 'penalis_save_default_thumbnail' ); ?>
				<input type="hidden" name="penalis_default_thumbnail_id" id="penalis-default-thumbnail-id" value="<?php echo esc_attr( (string) $active_id ); ?>" />

				<div class="penalis-settings__thumbnail">
					<img
						id="penalis-default-thumbnail-preview"
						class="penalis-settings__thumbnail-preview"
						src="<?php echo esc_url( $thumbnail_url ); ?>"
						alt=""
						<?php echo '' === $thumbnail_url ? 'style="display:none;"' : ''; ?>
					/>
					<div class="penalis-settings__avatar-controls">
						<button type="button" class="button" id="penalis-default-thumbnail-choose">Pilih gambar</button>
					</div>
				</div>
				<?php Penalis_Settings::render_save_action( 'Simpan Thumbnail' ); ?>
				<?php if ( $configured_id > 0 ) : ?>
					<button type="submit" class="button penalis-button--danger" name="penalis_clear_default_thumbnail" value="1">Hapus thumbnail bawaan</button>
				<?php endif; ?>
			</form>

			<?php if ( '' !== $audit_line ) : ?>
				<p class="penalis-settings__note"><?php echo esc_html( $audit_line ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the Views tab.
	 *
	 * @return void
	 */
	public static function render_views_tab() {
		$dedup_minutes = Penalis_Views::dedup_minutes();
		$exclude_staff = Penalis_Views::should_exclude_staff();
		$status        = Penalis_Views::pvc_migration_status();
		$audit         = get_option( Penalis_Views::OPTION_AUDIT, array() );
		$audit_line    = is_array( $audit ) && isset( $audit['time'] )
			? trim( Penalis_Settings::audit_sentence( $audit, 'Diperbarui' ) )
			: '';
		?>
		<div class="penalis-settings__panel" id="penalis-views">
			<h3>Penghitung Views</h3>
			<p class="description">
				Menghitung total views setiap karya tulis (<code>post</code>) yang sudah terbit melalui
				beacon JavaScript ringan agar tetap akurat di balik page cache, menyaring bot/crawler,
				dan kompatibel dengan tampilan serta urutan <strong>Most Viewed</strong> tema Atlas.
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_views" />
				<?php wp_nonce_field( 'penalis_save_views' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="penalis-views-dedup-minutes">Jeda deduplikasi per pengunjung</label>
							</th>
							<td>
								<input
									type="number"
									id="penalis-views-dedup-minutes"
									name="penalis_views_dedup_minutes"
									value="<?php echo esc_attr( (string) $dedup_minutes ); ?>"
									min="0"
									max="<?php echo esc_attr( (string) Penalis_Views::MAX_DEDUP_MINUTES ); ?>"
									step="1"
									class="small-text"
								/>
								<span>menit</span>
								<p class="description">
									Dalam rentang waktu ini, refresh halaman dari browser yang sama tidak dihitung
									ulang (berbasis cookie). Isi <code>0</code> untuk menghitung setiap kunjungan
									non-bot tanpa jeda cookie (maksimal <?php echo esc_html( (string) Penalis_Views::MAX_DEDUP_MINUTES ); ?> menit / 24 jam).
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Kunjungan Senator (Admin &amp; Editor)</th>
							<td>
								<label for="penalis-views-exclude-staff">
									<input
										type="checkbox"
										id="penalis-views-exclude-staff"
										name="penalis_views_exclude_staff"
										value="1"
										<?php checked( $exclude_staff ); ?>
									/>
									Kecualikan kunjungan Administrator dan Editor yang sedang login
								</label>
								<p class="description">
									Disarankan aktif agar pengecekan artikel oleh pengelola situs tidak menambah
									angka views.
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<?php Penalis_Settings::render_save_action( 'Simpan Penghitung Views' ); ?>
			</form>

			<?php if ( '' !== $audit_line ) : ?>
				<p class="penalis-settings__note"><?php echo esc_html( $audit_line ); ?></p>
			<?php endif; ?>
		</div>

		<div class="penalis-settings__panel" id="penalis-views-migration">
			<h3>Migrasi dari Post Views Counter</h3>
			<p class="description">
				Menyalin total views (<code>type = 4, period = 'total'</code>) dari tabel
				<code><?php echo esc_html( Penalis_Views::pvc_table_name() ); ?></code> ke tabel internal
				<code><?php echo esc_html( Penalis_Views::table_name() ); ?></code> secara non-destruktif
				(tidak menghapus tabel PVC dan tidak pernah menurunkan angka yang sudah lebih tinggi).
			</p>

			<?php if ( $status['pvcPluginActive'] ) : ?>
				<div class="notice notice-info inline">
					<p>
						<strong>Plugin Post Views Counter masih aktif.</strong> Selama masih aktif,
						penghitungan views tetap ditangani oleh Post Views Counter agar tidak terjadi
						penghitungan ganda. Klik tombol sinkronkan di bawah tepat sebelum menonaktifkan
						Post Views Counter agar data terbaru ikut terbawa.
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $status['pvcTableExists'] && $status['pendingUpdates'] > 0 ) : ?>
				<div class="notice notice-warning inline">
					<p>
						Ada <strong><?php echo esc_html( number_format_i18n( $status['pendingUpdates'] ) ); ?></strong>
						post dengan angka views lebih tinggi di tabel Post Views Counter yang belum
						disinkronkan (total <?php echo esc_html( number_format_i18n( $status['pvcTotalPosts'] ) ); ?> post di PVC,
						<?php echo esc_html( number_format_i18n( $status['penalisTotalPosts'] ) ); ?> post di Penalis).
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-success inline">
					<p>
						<strong>Data views sudah tersinkron.</strong>
						Tercatat <?php echo esc_html( number_format_i18n( $status['penalisTotalPosts'] ) ); ?> post
						di tabel <code><?php echo esc_html( Penalis_Views::table_name() ); ?></code>.
						<?php if ( $status['pvcPluginActive'] ) : ?>
							Kamu dapat menonaktifkan plugin Post Views Counter kapan saja.
						<?php else : ?>
							Penalis Platform sedang aktif menangani seluruh penghitungan views dan
							kompatibilitas tema Atlas.
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $status['pvcTableExists'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="penalis_migrate_pvc_views" />
					<?php wp_nonce_field( 'penalis_migrate_pvc_views' ); ?>
					<p class="submit">
						<button type="submit" class="button <?php echo $status['pendingUpdates'] > 0 ? 'button-primary' : ''; ?>">
							Sinkronkan dari Post Views Counter
						</button>
					</p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the Table of Contents tab.
	 *
	 * @return void
	 */
	public static function render_toc_tab() {
		$settings   = Penalis_Toc::get_settings();
		$status     = Penalis_Toc::migration_status();
		$audit      = get_option( Penalis_Toc::OPTION_AUDIT, array() );
		$audit_line = is_array( $audit ) && isset( $audit['time'] )
			? trim( Penalis_Settings::audit_sentence( $audit, 'Diperbarui' ) )
			: '';
		?>
		<div class="penalis-settings__panel" id="penalis-toc">
			<h3>Table of Contents</h3>
			<p class="description">
				Membuat daftar isi otomatis pada karya tulis (<code>post</code>) panjang berdasarkan heading
				artikel, lengkap dengan anchor slug huruf kecil (<code>#judul-bagian</code>), tombol
				tampilkan/sembunyikan, serta integrasi cek SEO Table of Contents di Rank Math.
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_toc" />
				<?php wp_nonce_field( 'penalis_save_toc' ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">Auto-insert</th>
							<td>
								<label for="penalis-toc-enabled">
									<input
										type="checkbox"
										id="penalis-toc-enabled"
										name="penalis_toc_enabled"
										value="1"
										<?php checked( $settings['enabled'] ); ?>
									/>
									Aktifkan Table of Contents otomatis pada artikel (<code>post</code>)
								</label>
								<p class="description">
									Dapat dinonaktifkan per artikel melalui sidebar editor WordPress. Kamu juga bisa
									menempatkan manual dengan shortcode <code>[penalis_toc]</code>.
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="penalis-toc-title">Judul kotak</label>
							</th>
							<td>
								<input
									type="text"
									id="penalis-toc-title"
									name="penalis_toc_title"
									value="<?php echo esc_attr( $settings['title'] ); ?>"
									maxlength="80"
									class="regular-text"
								/>
								<p class="description">
									Bawaan: <code><?php echo esc_html( Penalis_Toc::DEFAULT_TITLE ); ?></code>. Jika
									dikosongkan, akan kembali ke judul bawaan.
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="penalis-toc-min-headings">Minimal jumlah heading</label>
							</th>
							<td>
								<input
									type="number"
									id="penalis-toc-min-headings"
									name="penalis_toc_min_headings"
									value="<?php echo esc_attr( (string) $settings['min_headings'] ); ?>"
									min="1"
									max="20"
									step="1"
									class="small-text"
								/>
								<span>heading</span>
								<p class="description">
									Table of Contents otomatis hanya tampil jika artikel memiliki minimal sejumlah
									heading yang cocok (bawaan: <?php echo esc_html( (string) Penalis_Toc::DEFAULT_MIN_HEADINGS ); ?>).
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Level heading yang dipindai</th>
							<td>
								<fieldset>
									<legend class="screen-reader-text">Level heading yang dipindai</legend>
									<?php foreach ( Penalis_Toc::ALLOWED_LEVELS as $level ) : ?>
										<label style="display:inline-block;margin-right:16px;">
											<input
												type="checkbox"
												name="penalis_toc_levels[]"
												value="<?php echo esc_attr( (string) $level ); ?>"
												<?php checked( in_array( $level, $settings['levels'], true ) ); ?>
											/>
											<?php echo esc_html( 'H' . $level ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
								<p class="description">
									Pilih minimal satu level heading (bawaan: <code>H2</code> dan <code>H3</code>).
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="penalis-toc-position">Posisi otomatis</label>
							</th>
							<td>
								<select id="penalis-toc-position" name="penalis_toc_position">
									<option value="top" <?php selected( $settings['position'], 'top' ); ?>>
										Di paling atas konten artikel
									</option>
									<option value="before_first_heading" <?php selected( $settings['position'], 'before_first_heading' ); ?>>
										Tepat sebelum heading pertama
									</option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row">Tampilan bawaan</th>
							<td>
								<label for="penalis-toc-default-collapsed">
									<input
										type="checkbox"
										id="penalis-toc-default-collapsed"
										name="penalis_toc_default_collapsed"
										value="1"
										<?php checked( $settings['default_collapsed'] ); ?>
									/>
									Tutup secara bawaan (<em>collapsed</em>) dengan tombol <strong>Tampilkan</strong>
								</label>
								<p class="description">
									Hapus centang jika ingin daftar isi langsung terbuka saat pembaca membuka artikel.
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row">Smooth scroll</th>
							<td>
								<label for="penalis-toc-smooth-scroll">
									<input
										type="checkbox"
										id="penalis-toc-smooth-scroll"
										name="penalis_toc_smooth_scroll"
										value="1"
										<?php checked( $settings['smooth_scroll'] ); ?>
									/>
									Aktifkan <em>smooth scroll</em> saat pembaca mengklik item daftar isi
								</label>
							</td>
						</tr>
					</tbody>
				</table>

				<?php Penalis_Settings::render_save_action( 'Simpan Table of Contents' ); ?>
			</form>

			<?php if ( '' !== $audit_line ) : ?>
				<p class="penalis-settings__note"><?php echo esc_html( $audit_line ); ?></p>
			<?php endif; ?>
		</div>

		<div class="penalis-settings__panel" id="penalis-toc-migration">
			<h3>Status Transisi LuckyWP Table of Contents</h3>
			<?php if ( $status['lwptocActive'] ) : ?>
				<div class="notice notice-info inline">
					<p>
						<strong>Plugin LuckyWP Table of Contents masih aktif.</strong> Selama plugin tersebut
						aktif, Table of Contents bawaan Penalis Platform tidak disisipkan agar tidak muncul ganda.
						Begitu LuckyWP Table of Contents dinonaktifkan atau dihapus, Penalis Platform akan
						langsung mengambil alih secara otomatis.
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-success inline">
					<p>
						<strong>Penalis Platform aktif menangani Table of Contents</strong> dan terdaftar pada
						pengecekan SEO Table of Contents di Rank Math.
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $status['legacyOverrideCount'] > 0 ) : ?>
				<p class="description">
					Ditemukan <strong><?php echo esc_html( number_format_i18n( $status['legacyOverrideCount'] ) ); ?></strong>
					artikel dengan pengaturan lama <code><?php echo esc_html( Penalis_Toc::LEGACY_META_KEY ); ?></code>
					dari LuckyWP Table of Contents; status nonaktif per artikel tersebut otomatis tetap dihormati.
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle the default featured image submission.
	 *
	 * @return void
	 */
	public static function handle_save_default_thumbnail() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_default_thumbnail' );

		$clear         = isset( $_POST['penalis_clear_default_thumbnail'] );
		$attachment_id = isset( $_POST['penalis_default_thumbnail_id'] ) ? absint( wp_unslash( $_POST['penalis_default_thumbnail_id'] ) ) : 0;

		if ( $clear ) {
			delete_option( Penalis_Default_Thumbnail::OPTION_ID );
			Penalis_Settings::record_audit( Penalis_Default_Thumbnail::OPTION_AUDIT, '0' );
			Penalis_Settings::redirect( 'article-display', 'thumbnail_cleared', array( 'penalis_section' => 'thumbnail' ) );
		}

		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			Penalis_Settings::redirect(
				'article-display',
				'',
				array(
					'penalis_section' => 'thumbnail',
					'penalis_error'   => 'thumbnail_invalid',
				)
			);
		}

		update_option( Penalis_Default_Thumbnail::OPTION_ID, $attachment_id, false );
		Penalis_Settings::record_audit( Penalis_Default_Thumbnail::OPTION_AUDIT, (string) $attachment_id );
		Penalis_Settings::redirect( 'article-display', 'thumbnail_saved', array( 'penalis_section' => 'thumbnail' ) );
	}

	/**
	 * Handle the Views settings submission.
	 *
	 * @return void
	 */
	public static function handle_save_views() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_views' );

		$raw_minutes = isset( $_POST['penalis_views_dedup_minutes'] ) ? wp_unslash( $_POST['penalis_views_dedup_minutes'] ) : Penalis_Views::DEFAULT_DEDUP_MINUTES; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized by sanitize_dedup_minutes().
		$minutes     = Penalis_Views::sanitize_dedup_minutes( $raw_minutes );
		$exclude     = isset( $_POST['penalis_views_exclude_staff'] ) ? '1' : '0';

		update_option( Penalis_Views::OPTION_DEDUP_MINUTES, $minutes, false );
		update_option( Penalis_Views::OPTION_EXCLUDE_STAFF, $exclude, false );
		Penalis_Settings::record_audit( Penalis_Views::OPTION_AUDIT, $minutes . ':' . $exclude );

		Penalis_Settings::redirect( 'article-display', 'views_saved', array( 'penalis_section' => 'views' ) );
	}

	/**
	 * Handle manual sync of lifetime views from Post Views Counter.
	 *
	 * @return void
	 */
	public static function handle_migrate_pvc_views() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_migrate_pvc_views' );

		Penalis_Views::migrate_from_pvc();

		if ( class_exists( 'Penalis_Authors' ) ) {
			Penalis_Authors::invalidate_cache();
		}

		Penalis_Settings::redirect( 'article-display', 'views_migrated', array( 'penalis_section' => 'views-migration' ) );
	}

	/**
	 * Handle the Table of Contents settings submission.
	 *
	 * @return void
	 */
	public static function handle_save_toc() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_toc' );

		$raw_levels = isset( $_POST['penalis_toc_levels'] ) && is_array( $_POST['penalis_toc_levels'] )
			? array_map( 'absint', wp_unslash( $_POST['penalis_toc_levels'] ) )
			: array();

		$settings = Penalis_Toc::sanitize_settings(
			array(
				'enabled'           => isset( $_POST['penalis_toc_enabled'] ),
				'title'             => isset( $_POST['penalis_toc_title'] ) ? wp_unslash( $_POST['penalis_toc_title'] ) : Penalis_Toc::DEFAULT_TITLE, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Penalis_Toc::sanitize_settings().
				'min_headings'      => isset( $_POST['penalis_toc_min_headings'] ) ? wp_unslash( $_POST['penalis_toc_min_headings'] ) : Penalis_Toc::DEFAULT_MIN_HEADINGS, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Penalis_Toc::sanitize_settings().
				'levels'            => $raw_levels,
				'position'          => isset( $_POST['penalis_toc_position'] ) ? wp_unslash( $_POST['penalis_toc_position'] ) : 'top', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Penalis_Toc::sanitize_settings().
				'default_collapsed' => isset( $_POST['penalis_toc_default_collapsed'] ),
				'smooth_scroll'     => isset( $_POST['penalis_toc_smooth_scroll'] ),
			)
		);

		update_option( Penalis_Toc::OPTION_SETTINGS, $settings, false );
		Penalis_Settings::record_audit(
			Penalis_Toc::OPTION_AUDIT,
			( $settings['enabled'] ? '1' : '0' ) . ':' . $settings['min_headings'] . ':' . ( $settings['default_collapsed'] ? 'collapsed' : 'expanded' )
		);

		Penalis_Settings::redirect( 'article-display', 'toc_saved', array( 'penalis_section' => 'toc' ) );
	}
}
