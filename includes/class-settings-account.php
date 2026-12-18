<?php
/**
 * Penalis → Pengaturan → Akun & Pendaftaran (registration switch & avatar backup).
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles public registration and legacy avatar settings.
 */
final class Penalis_Settings_Account {

	/**
	 * Render the Pendaftaran tab.
	 *
	 * @return void
	 */
	public static function render_registration_tab() {
		$open  = Penalis_Settings::is_registration_enabled();
		$audit = Penalis_Settings::registration_audit();
		?>
		<div class="penalis-settings__panel" id="penalis-registration">
			<header class="penalis-settings__panel-header">
				<h3>Pendaftaran Penulis Baru</h3>
				<span class="penalis-status <?php echo $open ? 'penalis-status--active' : 'penalis-status--legacy'; ?>"><?php echo $open ? 'Terbuka' : 'Ditutup sementara'; ?></span>
			</header>
			<p class="description">
				Atur apakah pengunjung bisa membuat akun penulis dari dashboard.
			</p>

			<?php if ( ! $open && ! empty( $audit ) ) : ?>
				<p class="penalis-settings__note"><?php echo esc_html( trim( Penalis_Settings::audit_sentence( $audit, 'Ditutup' ) ) ); ?></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_registration" />
				<?php wp_nonce_field( 'penalis_save_registration' ); ?>

				<fieldset class="penalis-settings__group">
					<legend>Status pendaftaran</legend>

					<div class="penalis-settings__choice">
						<input
							type="radio"
							id="penalis-registration-open"
							name="penalis_registration_enabled"
							value="1"
							aria-describedby="penalis-registration-open-help"
							<?php checked( $open ); ?>
						/>
						<div class="penalis-settings__choice-text">
							<label for="penalis-registration-open">Terbuka (disarankan)</label>
							<p class="description" id="penalis-registration-open-help">
								Tombol &ldquo;Buat Akun Penalis&rdquo; tampil di dashboard dan formulir
								pendaftaran menerima akun baru.
							</p>
						</div>
					</div>

					<div class="penalis-settings__choice">
						<input
							type="radio"
							id="penalis-registration-closed"
							name="penalis_registration_enabled"
							value="0"
							aria-describedby="penalis-registration-closed-help"
							<?php checked( ! $open ); ?>
						/>
						<div class="penalis-settings__choice-text">
							<label for="penalis-registration-closed">Ditutup sementara</label>
							<p class="description" id="penalis-registration-closed-help">
								Pengunjung baru tidak bisa mendaftar. Login, aktivasi akun lama, dan reset password tetap tersedia.
							</p>
						</div>
					</div>
				</fieldset>

				<?php Penalis_Settings::render_save_action( 'Simpan Pendaftaran' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the Foto Profil tab.
	 *
	 * @return void
	 */
	public static function render_avatar_tab() {
		$avatar_id  = Penalis_Avatar::default_avatar_id();
		$avatar_url = $avatar_id > 0 ? (string) wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) : '';
		$migration  = Penalis_Avatar::legacy_migration_status();
		$needs_sync = $migration['pendingUsers'] > 0 || $migration['defaultNeedsBackup'];
		?>
		<div class="penalis-settings__panel" id="penalis-avatar">
			<h3>Foto Profil Bawaan</h3>
			<p class="description">
				Dipakai untuk penulis yang belum memilih foto sendiri. Gambar ini disimpan sebagai
				foto profil bawaan situs, sehingga tampil konsisten di arsip penulis, direktori
				kontributor, dan komentar.
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_default_avatar" />
				<?php wp_nonce_field( 'penalis_default_avatar' ); ?>
				<input type="hidden" name="penalis_default_avatar_id" id="penalis-default-avatar-id" value="<?php echo esc_attr( (string) $avatar_id ); ?>" />

				<div class="penalis-settings__avatar">
					<img
						id="penalis-default-avatar-preview"
						class="penalis-settings__avatar-preview"
						src="<?php echo esc_url( $avatar_url ); ?>"
						alt=""
						<?php echo '' === $avatar_url ? 'style="display:none;"' : ''; ?>
					/>
					<div class="penalis-settings__avatar-controls">
						<button type="button" class="button" id="penalis-default-avatar-choose">Pilih gambar</button>
					</div>
				</div>
				<?php Penalis_Settings::render_save_action( 'Simpan Foto Profil' ); ?>
				<?php if ( $avatar_id > 0 ) : ?>
					<button type="submit" class="button penalis-button--danger" name="penalis_clear_default_avatar" value="1">Hapus foto bawaan</button>
				<?php endif; ?>
			</form>
		</div>

		<div class="penalis-settings__panel" id="penalis-legacy-avatars">
			<h3>Foto Profil Lama (One User Avatar)</h3>
			<p class="description">
				Plugin <strong>One User Avatar</strong> menghapus metadata <code><?php echo esc_html( Penalis_Avatar::meta_key() ); ?></code>
				secara otomatis ketika di-uninstall dari halaman Plugins. Penalis Platform menyalin referensi
				foto profil lama tersebut ke metadata internal <code>_penalis_legacy_avatar_id</code> dan
				<code>penalis_default_avatar_id</code> secara non-destruktif agar foto profil penulis tetap
				aman saat One User Avatar dihapus.
			</p>

			<?php if ( $needs_sync ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<strong>Perlu sinkronisasi sebelum menghapus One User Avatar.</strong>
						<?php if ( $migration['pendingUsers'] > 0 ) : ?>
							Masih ada <?php echo esc_html( number_format_i18n( $migration['pendingUsers'] ) ); ?> akun dengan foto profil lama yang belum disalin.
						<?php endif; ?>
						<?php if ( $migration['defaultNeedsBackup'] ) : ?>
							Foto profil bawaan lama belum disalin ke pengaturan internal Penalis.
						<?php endif; ?>
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-success inline">
					<p>
						<strong>Foto profil lama sudah diamankan.</strong>
						<?php if ( $migration['protectedUsers'] > 0 ) : ?>
							<?php echo esc_html( number_format_i18n( $migration['protectedUsers'] ) ); ?> akun tercatat menggunakan salinan pelindung <code>_penalis_legacy_avatar_id</code>.
						<?php else : ?>
							Tidak ada metadata foto profil lama yang belum disalin.
						<?php endif; ?>
						Plugin One User Avatar aman untuk dihapus.
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_migrate_legacy_avatars" />
				<?php wp_nonce_field( 'penalis_migrate_legacy_avatars' ); ?>
				<p class="submit">
					<button type="submit" class="button <?php echo $needs_sync ? 'button-primary' : ''; ?>">
						<?php echo $needs_sync ? 'Amankan foto profil lama sekarang' : 'Sinkronkan ulang foto profil lama'; ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle the registration switch submission.
	 *
	 * Closing registration never touches existing accounts, so this handler only
	 * writes the option the signup workflow already reads.
	 *
	 * @return void
	 */
	public static function handle_save_registration() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_registration' );

		$state = Penalis_Settings::sanitize_state( isset( $_POST['penalis_registration_enabled'] ) ? wp_unslash( $_POST['penalis_registration_enabled'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized by sanitize_state().

		$current = Penalis_Settings::is_registration_enabled() ? '1' : '0';

		if ( $state !== $current ) {
			update_option( Penalis_Settings::OPTION_REGISTRATION_ENABLED, $state, false );
			Penalis_Settings::record_audit( Penalis_Settings::OPTION_REGISTRATION_AUDIT, $state );
		}

		Penalis_Settings::redirect( 'registration', 'saved', array( 'penalis_section' => 'registration' ) );
	}

	/**
	 * Handle manual re-sync of legacy One User Avatar metadata into Penalis keys.
	 *
	 * @return void
	 */
	public static function handle_migrate_legacy_avatars() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_migrate_legacy_avatars' );

		Penalis_Avatar::migrate_legacy_avatars();

		Penalis_Settings::redirect( 'registration', 'legacy_avatars_migrated', array( 'penalis_section' => 'legacy-avatars' ) );
	}
}
