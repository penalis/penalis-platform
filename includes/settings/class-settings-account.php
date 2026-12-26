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
		$has_avatar  = Penalis_Avatar::has_default_avatar();
		$avatar_url  = Penalis_Avatar::default_avatar_url( 128 );
		$account_cfg = Penalis_Config::account();
		$max_mb      = isset( $account_cfg['avatar_max_mb'] ) ? (int) $account_cfg['avatar_max_mb'] : 5;
		$min_edge    = isset( $account_cfg['avatar_min_edge'] ) ? (int) $account_cfg['avatar_min_edge'] : 100;
		?>
		<div class="penalis-settings__panel" id="penalis-avatar">
			<h3>Foto Profil Bawaan</h3>
			<p class="description">
				Dipakai untuk penulis yang belum memilih foto sendiri. Gambar disimpan di
				<code>wp-content/uploads/penalis-avatars/</code> sebagai JPEG persegi agar tampil
				konsisten di arsip penulis, direktori kontributor, dan komentar tanpa menambah
				item di Media Library.
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="penalis_save_default_avatar" />
				<?php wp_nonce_field( 'penalis_default_avatar' ); ?>

				<div class="penalis-settings__avatar">
					<img
						id="penalis-default-avatar-preview"
						class="penalis-settings__avatar-preview"
						src="<?php echo esc_url( $avatar_url ); ?>"
						alt=""
						<?php echo '' === $avatar_url ? 'style="display:none;"' : ''; ?>
					/>
					<div class="penalis-settings__avatar-controls">
						<label for="penalis-default-avatar-file" class="screen-reader-text">Pilih gambar foto profil bawaan</label>
						<input
							type="file"
							id="penalis-default-avatar-file"
							name="penalis_default_avatar_file"
							accept="image/jpeg,image/png,image/webp,image/gif"
						/>
						<p class="description">
							Format JPG, PNG, WebP, atau GIF (minimal <?php echo esc_html( (string) $min_edge ); ?>×<?php echo esc_html( (string) $min_edge ); ?> px, maksimal <?php echo esc_html( (string) $max_mb ); ?> MB).
						</p>
					</div>
				</div>
				<?php Penalis_Settings::render_save_action( 'Simpan Foto Profil' ); ?>
				<?php if ( $has_avatar ) : ?>
					<button type="submit" class="button penalis-button--danger" name="penalis_clear_default_avatar" value="1">Hapus foto bawaan</button>
				<?php endif; ?>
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
}
