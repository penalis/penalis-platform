<?php
/**
 * Penalis → Pengaturan → Data, Cache & Log (uninstall data removal opt-in).
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles the opt-in plugin uninstall data removal policy.
 */
final class Penalis_Settings_Data {

	/**
	 * Render the Data tab.
	 *
	 * @return void
	 */
	public static function render_data_tab() {
		$remove = Penalis_Settings::should_remove_data();
		$audit  = Penalis_Settings::remove_data_audit();
		?>
		<div class="penalis-settings__panel penalis-settings__panel--danger" id="penalis-uninstall">
			<h3>Data Saat Plugin Dihapus</h3>
			<p class="description">
				Secara bawaan, menghapus plugin Penalis Platform tidak menghapus data apa pun.
				Pilihan di bawah ini hanya berlaku ketika plugin benar-benar dihapus dari halaman
				Plugins, bukan ketika dinonaktifkan.
			</p>

			<?php if ( $remove ) : ?>
				<div class="notice notice-error inline">
					<p>
						<strong>Penghapusan data sedang aktif.</strong> Jika plugin dihapus, data Penalis
						akan dibuang permanen.<?php echo esc_html( Penalis_Settings::audit_sentence( $audit, 'Diaktifkan' ) ); ?>
					</p>
				</div>
			<?php endif; ?>

			<h4>Yang dihapus saat plugin dihapus</h4>
			<ul class="penalis-settings__list">
				<li>Status akun dan metadata penulis Penalis pada setiap akun.</li>
				<li>Metadata editorial pada karya tulis: status review, catatan revisi, dan riwayatnya.</li>
				<li>Role <code>Penalis Writer</code>.</li>
				<li>Opsi dan transient milik plugin ini.</li>
				<li>
					Halaman <code>/dashboard/</code>, hanya jika halaman itu dibuat oleh plugin ini.
				</li>
			</ul>

			<h4>Yang tetap disimpan</h4>
			<ul class="penalis-settings__list">
				<li>Akun pengguna beserta alamat email dan password-nya.</li>
				<li>Karya tulis, termasuk yang sudah terbit, beserta status publish-nya.</li>
				<li>Media, kategori, tag, dan komentar.</li>
				<li>Data milik plugin lain.</li>
			</ul>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_data" />
				<?php wp_nonce_field( 'penalis_save_data' ); ?>

				<fieldset class="penalis-settings__group">
					<legend>Penghapusan data</legend>

					<div class="penalis-settings__choice">
						<input
							type="checkbox"
							id="penalis-remove-data"
							name="penalis_remove_data"
							value="1"
							aria-describedby="penalis-remove-data-help"
							<?php checked( $remove ); ?>
						/>
						<div class="penalis-settings__choice-text">
							<label for="penalis-remove-data">Hapus data Penalis saat plugin dihapus</label>
							<p class="description" id="penalis-remove-data-help">
								Akun pengguna dan karya tulis tetap disimpan. Rincian data yang dibuang tercantum di atas.
							</p>
						</div>
					</div>

					<div class="penalis-settings__confirm" data-penalis-uninstall-confirm="<?php echo $remove ? 'active' : 'inactive'; ?>">
						<label for="penalis-remove-data-confirm">
							Ketik <code>HAPUS</code> untuk mengaktifkan
						</label>
						<input
							type="text"
							class="regular-text"
							id="penalis-remove-data-confirm"
							name="penalis_remove_data_confirm"
							value=""
							autocomplete="off"
							aria-describedby="penalis-remove-data-confirm-help"
						/>
						<p class="description" id="penalis-remove-data-confirm-help">
							Diperlukan hanya saat mengaktifkan penghapusan data. Membiarkannya kosong
							saat opsi sudah aktif tidak mengubah apa pun.
						</p>
					</div>
				</fieldset>

				<?php Penalis_Settings::render_save_action( 'Simpan Kebijakan Data' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle the uninstall opt-in submission.
	 *
	 * Enabling data removal is destructive, so the transition from off to on
	 * requires the typed confirmation the screen asks for. Turning it off is
	 * always allowed without it.
	 *
	 * @return void
	 */
	public static function handle_save_data() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_data' );

		$state   = Penalis_Settings::sanitize_opt_in( isset( $_POST['penalis_remove_data'] ) ? wp_unslash( $_POST['penalis_remove_data'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized by sanitize_opt_in().
		$current = Penalis_Settings::should_remove_data() ? '1' : '0';

		if ( '1' === $state && '0' === $current ) {
			$confirm = isset( $_POST['penalis_remove_data_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['penalis_remove_data_confirm'] ) ) : '';

			if ( ! self::is_data_confirmation_valid( $confirm ) ) {
				Penalis_Settings::redirect(
					'data',
					'',
					array(
						'penalis_section' => 'uninstall',
						'penalis_error'   => 'data_confirm',
					)
				);
			}
		}

		if ( $state !== $current ) {
			update_option( Penalis_Settings::OPTION_REMOVE_DATA, $state, false );
			Penalis_Settings::record_audit( Penalis_Settings::OPTION_REMOVE_DATA_AUDIT, $state );
		}

		Penalis_Settings::redirect( 'data', 'saved', array( 'penalis_section' => 'uninstall' ) );
	}

	/**
	 * Whether a submitted confirmation matches the word the screen asks for.
	 *
	 * Case and surrounding whitespace are ignored so a mobile keyboard that
	 * capitalizes automatically does not block a deliberate confirmation.
	 *
	 * @param string $value Raw submitted value.
	 * @return bool
	 */
	public static function is_data_confirmation_valid( $value ) {
		return 'HAPUS' === strtoupper( trim( (string) $value ) );
	}
}
