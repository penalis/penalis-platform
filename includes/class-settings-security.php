<?php
/**
 * Penalis → Pengaturan → Keamanan & Batas (CAPTCHA and rate limits).
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles the dashboard Turnstile CAPTCHA and rate-limit settings.
 */
final class Penalis_Settings_Security {

	/**
	 * Warn on every Penalis screen while the dashboard CAPTCHA is off.
	 *
	 * The warning is deliberately not dismissible: a disabled CAPTCHA is an
	 * operational state that must stay visible until somebody turns it back on,
	 * and it explains why the dashboard auth forms stop asking for verification.
	 *
	 * @return void
	 */
	public static function render_captcha_warning() {
		if ( Penalis_Settings::is_dashboard_captcha_enabled() || ! Penalis_Admin::is_penalis_screen() ) {
			return;
		}

		$audit   = Penalis_Settings::audit();
		$details = '';

		if ( ! empty( $audit ) ) {
			$who     = isset( $audit['user_login'] ) && '' !== (string) $audit['user_login'] ? (string) $audit['user_login'] : 'administrator';
			$details = sprintf(
				' Dinonaktifkan pada %1$s oleh %2$s.',
				Penalis_Datetime::format( (int) $audit['time'], 'j M Y H:i' ),
				$who
			);
		}

		printf(
			'<div class="notice notice-warning"><p><strong>CAPTCHA dashboard sedang nonaktif.</strong> Form login, pendaftaran, aktivasi, dan reset password di dashboard penulis tidak meminta verifikasi Turnstile.%s Halaman WordPress lain tetap terlindungi.</p></div>',
			esc_html( $details )
		);
	}

	/**
	 * Render the Keamanan (CAPTCHA) tab.
	 *
	 * @return void
	 */
	public static function render_captcha_tab() {
		$enabled = Penalis_Settings::is_dashboard_captcha_enabled();
		?>
		<div class="penalis-settings__panel" id="penalis-captcha">
			<h3>CAPTCHA Dashboard Penulis</h3>
			<p class="description">
				Mengatur apakah form login, pendaftaran, aktivasi akun, dan reset password di
				<code>/dashboard/</code> memakai Cloudflare Turnstile. Pengaturan ini hanya berlaku
				untuk dashboard Penalis; halaman WordPress lain tetap mengikuti pengaturan plugin
				Simple Cloudflare Turnstile.
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="penalis_save_captcha" />
				<?php wp_nonce_field( 'penalis_save_captcha' ); ?>

				<fieldset class="penalis-settings__group">
					<legend>Status CAPTCHA untuk form dashboard</legend>

					<div class="penalis-settings__choice">
						<input
							type="radio"
							id="penalis-captcha-enabled"
							name="penalis_dashboard_captcha"
							value="1"
							aria-describedby="penalis-captcha-enabled-help"
							<?php checked( $enabled ); ?>
						/>
						<div class="penalis-settings__choice-text">
							<label for="penalis-captcha-enabled">Aktif (disarankan)</label>
							<p class="description" id="penalis-captcha-enabled-help">
								Widget Turnstile tampil di form dashboard dan tokennya diverifikasi sebelum
								permintaan diproses.
							</p>
						</div>
					</div>

					<div class="penalis-settings__choice">
						<input
							type="radio"
							id="penalis-captcha-disabled"
							name="penalis_dashboard_captcha"
							value="0"
							aria-describedby="penalis-captcha-disabled-help"
							<?php checked( ! $enabled ); ?>
						/>
						<div class="penalis-settings__choice-text">
							<label for="penalis-captcha-disabled">Nonaktif sementara</label>
							<p class="description" id="penalis-captcha-disabled-help">
								Widget tidak ditampilkan dan token tidak diminta di dashboard. Gunakan hanya
								saat ada kendala, lalu nyalakan kembali.
							</p>
						</div>
					</div>
				</fieldset>

				<p class="penalis-settings__note">
					Selama CAPTCHA nonaktif, perlindungan lain tetap berjalan: honeypot, pembatasan
					percobaan per alamat IP, dan verifikasi email OTP.
				</p>

				<?php Penalis_Settings::render_save_action( 'Simpan CAPTCHA' ); ?>
			</form>
		</div>

		<div class="penalis-settings__panel" id="penalis-turnstile" lang="en">
			<h3>Simple Cloudflare Turnstile plugin status</h3>
			<p class="description">
				This section is informational only. Penalis reads the Turnstile configuration and
				never changes it, so turning off the dashboard CAPTCHA never weakens other WordPress
				pages. The copy here is deliberately English because it reports third-party plugin
				state.
			</p>

			<table class="widefat striped penalis-settings__status">
				<tbody>
					<?php foreach ( self::turnstile_status_rows() as $penalis_status_row ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $penalis_status_row['label'] ); ?></th>
							<td><?php echo esc_html( $penalis_status_row['value'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="description">
				Configuration and current status are reported separately because they answer
				different questions. Whitelist rules, the Cloudflare outage failover, and the
				<code>cfturnstile_widget_disable</code> filter bypass Turnstile for one request
				without changing the configuration, so a fully protected site can still show a
				bypassed current status for a logged-in administrator while anonymous visitors keep
				getting the widget.
			</p>

			<p class="penalis-settings__link">
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=cfturnstile' ) ); ?>">
					Open Turnstile settings &nearr;
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the Batas Percobaan tab.
	 *
	 * @return void
	 */
	public static function render_rate_limit_tab() {
		$actions  = Penalis_Rate_Limiter::actions();
		$rules    = Penalis_Rate_Limiter::limits();
		$defaults = Penalis_Rate_Limiter::defaults();
		$proxies  = get_option( Penalis_Rate_Limiter::OPTION_PROXIES, '' );
		$proxies  = is_string( $proxies ) ? $proxies : '';

		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		?>
		<div class="penalis-settings__warning">
			<p>
				<strong>Pengaturan ini bersifat sensitif dan dapat memengaruhi keamanan situs.</strong>
				Biarkan apa adanya jika Anda tidak yakin, atau gunakan tombol <em>Kembalikan ke Default</em>
				di bagian bawah halaman.
			</p>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="penalis_save_rate_limits" />
			<?php wp_nonce_field( 'penalis_save_rate_limits' ); ?>

			<div class="penalis-settings__panel" id="penalis-rate-limits">
				<h3>Batas Percobaan</h3>
				<p class="description">
					Setiap alur sensitif dibatasi jumlah percobaannya per jendela waktu. Nilai yang lebih
					kecil lebih aman tetapi lebih mudah mengganggu penulis yang salah memasukkan data;
					biarkan bawaan bila tidak ada alasan khusus.
				</p>

				<table class="widefat striped penalis-settings__table">
					<thead>
						<tr>
							<th scope="col">Alur</th>
							<th scope="col">Maksimal percobaan</th>
							<th scope="col">Per (menit)</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $actions as $action => $meta ) : ?>
							<?php $rule = $rules[ $action ]; ?>
							<tr>
								<th scope="row">
									<label for="penalis-rl-<?php echo esc_attr( $action ); ?>">
										<?php echo esc_html( (string) $meta['label'] ); ?>
									</label>
									<p class="description"><?php echo esc_html( (string) $meta['description'] ); ?></p>
								</th>
								<td>
									<input
										id="penalis-rl-<?php echo esc_attr( $action ); ?>"
										type="number"
										class="small-text"
										name="penalis_rate_limits[<?php echo esc_attr( $action ); ?>][limit]"
										value="<?php echo esc_attr( (string) $rule['limit'] ); ?>"
										placeholder="<?php echo esc_attr( (string) $defaults[ $action ]['limit'] ); ?>"
										min="1"
										max="<?php echo esc_attr( (string) Penalis_Rate_Limiter::MAX_LIMIT ); ?>"
										step="1"
									/>
								</td>
								<td>
									<input
										type="number"
										class="small-text"
										name="penalis_rate_limits[<?php echo esc_attr( $action ); ?>][window]"
										value="<?php echo esc_attr( (string) max( 1, (int) round( $rule['window'] / MINUTE_IN_SECONDS ) ) ); ?>"
										placeholder="<?php echo esc_attr( (string) (int) round( $defaults[ $action ]['window'] / MINUTE_IN_SECONDS ) ); ?>"
										min="1"
										max="<?php echo esc_attr( (string) ( Penalis_Rate_Limiter::MAX_WINDOW / MINUTE_IN_SECONDS ) ); ?>"
										step="1"
										aria-label="<?php echo esc_attr( 'Jendela waktu untuk ' . (string) $meta['label'] . ' dalam menit' ); ?>"
									/>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="penalis-settings__note">
					Nilai di luar rentang yang wajar diabaikan dan dikembalikan ke bawaan saat disimpan.
				</p>

				<?php
				$audit = Penalis_Settings::rate_audit();

				if ( ! empty( $audit ) ) :
					$audit_user = isset( $audit['user_login'] ) && '' !== (string) $audit['user_login']
						? (string) $audit['user_login']
						: 'administrator';
					$audit_time = Penalis_Datetime::format( (int) $audit['time'], 'j M Y H:i' );
					$audit_diff = isset( $audit['changes'] ) && is_array( $audit['changes'] ) ? $audit['changes'] : array();
					$shown      = array_slice( $audit_diff, 0, 8, true );
					$remaining  = count( $audit_diff ) - count( $shown );
					?>
					<div class="penalis-settings__audit">
						<p>
							<strong>Terakhir diubah</strong> oleh <code><?php echo esc_html( $audit_user ); ?></code>
							pada <?php echo esc_html( $audit_time ); ?>.
						</p>

						<?php if ( 'reset' === (string) $audit['action'] ) : ?>
							<p class="description">
								Nilai yang berlaku saat itu dikembalikan ke bawaan.
								<?php if ( ! empty( $shown ) ) : ?>
									Sebelumnya:
									<?php
									$previous = array();

									foreach ( $shown as $changed_action => $change ) {
										$label      = isset( $actions[ $changed_action ] ) ? (string) $actions[ $changed_action ]['label'] : (string) $changed_action;
										$previous[] = $label . ' ' . (int) $change['from']['limit'] . ' per ' . (int) round( $change['from']['window'] / MINUTE_IN_SECONDS ) . ' menit';
									}

									echo esc_html( implode( '; ', $previous ) );
									?>
								<?php endif; ?>
							</p>
						<?php elseif ( ! empty( $shown ) ) : ?>
							<ul class="penalis-settings__audit-list">
								<?php foreach ( $shown as $changed_action => $change ) : ?>
									<?php
									$label = isset( $actions[ $changed_action ] ) ? (string) $actions[ $changed_action ]['label'] : (string) $changed_action;
									$parts = array();

									if ( (int) $change['from']['limit'] !== (int) $change['to']['limit'] ) {
										$parts[] = sprintf(
											'maksimal %d → %d percobaan',
											(int) $change['from']['limit'],
											(int) $change['to']['limit']
										);
									}

									if ( (int) $change['from']['window'] !== (int) $change['to']['window'] ) {
										$parts[] = sprintf(
											'jendela %d → %d menit',
											(int) round( $change['from']['window'] / MINUTE_IN_SECONDS ),
											(int) round( $change['to']['window'] / MINUTE_IN_SECONDS )
										);
									}
									?>
									<li>
										<?php echo esc_html( $label ); ?>:
										<?php echo esc_html( implode( ', ', $parts ) ); ?>
									</li>
								<?php endforeach; ?>
							</ul>

							<?php if ( $remaining > 0 ) : ?>
								<p class="description">
									<?php echo esc_html( sprintf( 'dan %d nilai lainnya.', $remaining ) ); ?>
								</p>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="penalis-settings__panel" id="penalis-proxies">
				<h3>Proxy Tepercaya</h3>
				<p class="description">
					Pembatasan di atas bekerja per alamat IP. Bila situs berada di balik reverse proxy atau
					CDN, alamat yang terlihat oleh server adalah alamat proxy, sehingga semua pengunjung
					berbagi satu kuota. Isi daftar proxy di bawah agar Penalis membaca alamat asli
					pengunjung dari header proxy.
				</p>

				<p class="penalis-settings__note">
					IP yang terdeteksi untuk kunjungan ini:
					<code><?php echo esc_html( Penalis_Rate_Limiter::client_ip() ); ?></code>
					<span class="penalis-settings__muted">
						(alamat koneksi langsung: <code><?php echo esc_html( '' !== $remote ? $remote : 'tidak diketahui' ); ?></code>)
					</span>
				</p>

				<p>
					<label for="penalis-trusted-proxies">Daftar proxy tepercaya</label>
					<br />
					<textarea
						id="penalis-trusted-proxies"
						name="penalis_trusted_proxies"
						rows="4"
						class="large-text code"
						aria-describedby="penalis-trusted-proxies-help"
					><?php echo esc_textarea( $proxies ); ?></textarea>
				</p>
				<p class="description" id="penalis-trusted-proxies-help">
					Satu alamat per baris, boleh berupa CIDR. Contoh Cloudflare:
					<code>173.245.48.0/20</code>, <code>103.21.244.0/22</code>. Kosongkan bila situs
					diakses langsung tanpa proxy.
				</p>

				<p class="penalis-settings__note">
					Header proxy hanya dibaca bila koneksi datang dari salah satu alamat di daftar ini.
					Tanpa syarat itu, siapa pun bisa mengirim header sendiri dan memilih kuota orang lain.
				</p>
			</div>

			<?php Penalis_Settings::render_save_action( 'Simpan Batas & Proxy' ); ?>
		</form>

		<?php
		/*
		 * The reset lives in its own form below the main one, for two reasons:
		 * pressing Enter in a number field submits the first button of a form,
		 * and that must be "Simpan", never "Kembalikan ke Default". It also
		 * keeps the action scoped to the numbers — clearing the proxy list on a
		 * site behind a CDN would silently put every visitor in one bucket.
		 */
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="penalis-settings__reset">
			<input type="hidden" name="action" value="penalis_reset_rate_limits" />
			<?php wp_nonce_field( 'penalis_reset_rate_limits' ); ?>
			<button type="submit" class="button">Kembalikan ke Default</button>
			<span class="description">
				<?php
				echo esc_html(
					sprintf(
						'Mengembalikan %d batas percobaan ke nilai bawaan. Daftar proxy tepercaya tidak diubah.',
						count( Penalis_Rate_Limiter::actions() )
					)
				);
				?>
			</span>
		</form>
		<?php
	}

	/**
	 * Status rows for the Simple Cloudflare Turnstile card.
	 *
	 * The card reports third-party plugin state, so its copy is English even
	 * though the rest of the settings screen is Indonesian.
	 *
	 * Configuration and runtime state are kept apart on purpose. A site whose keys
	 * are set and tested is configured, yet Turnstile can still be bypassed for the
	 * current request by whitelist rules, the outage failover, or the
	 * `cfturnstile_widget_disable` filter. Reporting both facts through a single
	 * "not configured" label sends administrators hunting for a configuration
	 * problem that does not exist.
	 *
	 * @return array<int,array{label:string,value:string}>
	 */
	public static function turnstile_status_rows() {
		$plugin_active = function_exists( 'cfturnstile_check' );
		$state         = Penalis_Turnstile::availability();
		$reason        = (string) $state['reason'];

		$rows = array(
			array(
				'label' => 'Plugin',
				'value' => $plugin_active ? 'Active' : 'Not active',
			),
			array(
				'label' => 'Configuration',
				'value' => self::turnstile_configuration_label( $reason ),
			),
			array(
				'label' => 'Site key',
				'value' => '' !== self::turnstile_option( 'cfturnstile_key' ) ? 'Set' : 'Missing',
			),
			array(
				'label' => 'Secret key',
				'value' => '' !== self::turnstile_option( 'cfturnstile_secret' ) ? 'Set' : 'Missing',
			),
			array(
				'label' => 'Protected WordPress forms',
				'value' => self::protected_wordpress_forms(),
			),
			array(
				'label' => 'Current status',
				'value' => self::turnstile_runtime_label( $reason ),
			),
		);

		return $rows;
	}

	/**
	 * Read a Turnstile option as a trimmed string.
	 *
	 * @param string $name Option name.
	 * @return string
	 */
	private static function turnstile_option( $name ) {
		return trim( (string) get_option( $name, '' ) );
	}

	/**
	 * Describe whether the API keys are set and tested.
	 *
	 * Deliberately ignores whitelist, failover, and filter bypasses: those leave
	 * the configuration untouched, so they belong to the runtime row instead.
	 *
	 * @param string $reason Availability reason from `Penalis_Turnstile::availability()`.
	 * @return string
	 */
	private static function turnstile_configuration_label( $reason ) {
		switch ( $reason ) {
			case 'plugin_missing':
				return 'Unknown, the Turnstile plugin is not active';
			case 'keys_missing':
				return 'Incomplete, the site key or secret key is missing';
			case 'untested':
				return 'Keys saved but not tested yet';
			default:
				return 'Keys set and tested';
		}
	}

	/**
	 * Describe what Turnstile is doing on the current request.
	 *
	 * @param string $reason Availability reason from `Penalis_Turnstile::availability()`.
	 * @return string
	 */
	private static function turnstile_runtime_label( $reason ) {
		switch ( $reason ) {
			case 'plugin_missing':
				return 'Inactive, Turnstile is not loaded';
			case 'keys_missing':
				return 'Inactive, the API keys are missing';
			case 'untested':
				return 'Inactive, the keys have not been tested yet';
			case 'whitelisted':
				return 'Bypassed for this request, a whitelist rule matched (logged-in user, IP address, or user agent)';
			case 'filtered':
				return 'Bypassed, disabled by the cfturnstile_widget_disable filter';
			case 'failover':
				return 'Bypassed, the Cloudflare outage failover is set to allow';
			default:
				return 'Enforcing on this request';
		}
	}

	/**
	 * Whether Simple Cloudflare Turnstile protects a specific native form.
	 *
	 * @param string $name Third-party option name.
	 * @return bool
	 */
	private static function turnstile_form_enabled( $name ) {
		$value = self::turnstile_option( $name );

		return '' !== $value && '0' !== $value;
	}

	/**
	 * Human-readable list of the WordPress forms Turnstile protects.
	 *
	 * Reads the third-party toggles directly so the label describes the whole
	 * site, not the dashboard.
	 *
	 * @return string
	 */
	private static function protected_wordpress_forms() {
		if ( ! function_exists( 'cfturnstile_check' ) ) {
			return 'None, Turnstile is not active';
		}

		$forms = array();

		if ( self::turnstile_form_enabled( 'cfturnstile_login' ) ) {
			$forms[] = 'Login';
		}

		if ( self::turnstile_form_enabled( 'cfturnstile_register' ) ) {
			$forms[] = 'Registration';
		}

		if ( self::turnstile_form_enabled( 'cfturnstile_reset' ) ) {
			$forms[] = 'Password reset';
		}

		return empty( $forms ) ? 'None' : implode( ', ', $forms );
	}

	/**
	 * Handle the CAPTCHA switch submission.
	 *
	 * @return void
	 */
	public static function handle_save_captcha() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_captcha' );

		$state = Penalis_Settings::sanitize_state( isset( $_POST['penalis_dashboard_captcha'] ) ? wp_unslash( $_POST['penalis_dashboard_captcha'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalized by sanitize_state().

		$current = Penalis_Settings::is_dashboard_captcha_enabled() ? '1' : '0';

		if ( $state !== $current ) {
			update_option( Penalis_Settings::OPTION_CAPTCHA_ENABLED, $state, false );
			Penalis_Settings::record_audit( Penalis_Settings::OPTION_CAPTCHA_AUDIT, $state );
		}

		Penalis_Settings::redirect( 'security', 'saved', array( 'penalis_section' => 'captcha' ) );
	}

	/**
	 * Handle the rate-limit and trusted-proxy submission.
	 *
	 * Out-of-range numbers fall back to the default instead of being clamped:
	 * a mistyped "0" should not silently become "one attempt per hour", and a
	 * mistyped "99999" should not disable the limiter either.
	 *
	 * @return void
	 */
	public static function handle_save_rate_limits() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_save_rate_limits' );

		$raw = isset( $_POST['penalis_rate_limits'] ) && is_array( $_POST['penalis_rate_limits'] )
			? wp_unslash( $_POST['penalis_rate_limits'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cast to integers below.
			: array();

		$clean = array();

		foreach ( Penalis_Rate_Limiter::defaults() as $action => $default ) {
			$limit   = isset( $raw[ $action ]['limit'] ) ? absint( $raw[ $action ]['limit'] ) : 0;
			$minutes = isset( $raw[ $action ]['window'] ) ? absint( $raw[ $action ]['window'] ) : 0;

			$clean[ $action ] = array(
				'limit'  => ( $limit >= 1 && $limit <= Penalis_Rate_Limiter::MAX_LIMIT ) ? $limit : $default['limit'],
				'window' => ( $minutes >= 1 && ( $minutes * MINUTE_IN_SECONDS ) <= Penalis_Rate_Limiter::MAX_WINDOW )
					? $minutes * MINUTE_IN_SECONDS
					: $default['window'],
			);
		}

		$changes = Penalis_Rate_Limiter::diff( Penalis_Rate_Limiter::limits(), $clean );

		if ( ! empty( $changes ) ) {
			self::record_rate_audit( 'save', $changes );
		}

		update_option( Penalis_Rate_Limiter::OPTION_LIMITS, $clean, false );

		$raw_proxies = isset( $_POST['penalis_trusted_proxies'] )
			? sanitize_textarea_field( wp_unslash( $_POST['penalis_trusted_proxies'] ) )
			: '';

		$valid   = array();
		$invalid = 0;

		foreach ( preg_split( '/[\r\n,]+/', $raw_proxies ) as $entry ) {
			$entry = trim( (string) $entry );

			if ( '' === $entry ) {
				continue;
			}

			if ( Penalis_Rate_Limiter::is_valid_proxy_entry( $entry ) ) {
				$valid[] = $entry;
			} else {
				++$invalid;
			}
		}

		update_option( Penalis_Rate_Limiter::OPTION_PROXIES, implode( "\n", array_unique( $valid ) ), false );

		if ( $invalid > 0 ) {
			Penalis_Settings::redirect(
				'security',
				'',
				array(
					'penalis_section' => 'proxies',
					'penalis_error'   => 'proxy_invalid',
				)
			);
		}

		Penalis_Settings::redirect( 'security', 'saved', array( 'penalis_section' => 'rate-limits' ) );
	}

	/**
	 * Restore every rate limit to its built-in default.
	 *
	 * Deleting the option is the reset: `Penalis_Rate_Limiter::limits()` already
	 * falls back to `defaults()` for anything missing, so there is no second
	 * copy of the numbers to keep in sync.
	 *
	 * The trusted proxy list is deliberately untouched — it describes the
	 * network the site runs on, not a tuning value, and clearing it on a site
	 * behind a CDN would put every visitor into one rate-limit bucket.
	 *
	 * @return void
	 */
	public static function handle_reset_rate_limits() {
		if ( ! Penalis_Settings::can_manage() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_reset_rate_limits' );

		$changes = Penalis_Rate_Limiter::diff( Penalis_Rate_Limiter::limits(), Penalis_Rate_Limiter::defaults() );

		delete_option( Penalis_Rate_Limiter::OPTION_LIMITS );

		if ( ! empty( $changes ) ) {
			self::record_rate_audit( 'reset', $changes );
		}

		Penalis_Settings::redirect( 'security', 'rate_limits_reset', array( 'penalis_section' => 'rate-limits' ) );
	}

	/**
	 * Record who moved which rate limit, and from what to what.
	 *
	 * The diff is stored rather than the whole table: "registration 5 → 8" is
	 * the sentence an administrator needs after a lockout, and the eleven
	 * unchanged values are noise.
	 *
	 * @param string $action  `save` or `reset`.
	 * @param array  $changes Action => from/to pair, as produced by `Penalis_Rate_Limiter::diff()`.
	 * @return void
	 */
	private static function record_rate_audit( $action, array $changes ) {
		$user = wp_get_current_user();

		update_option(
			Penalis_Settings::OPTION_RATE_AUDIT,
			array(
				'action'     => 'reset' === $action ? 'reset' : 'save',
				'user_id'    => $user ? (int) $user->ID : 0,
				'user_login' => $user ? (string) $user->user_login : '',
				'time'       => time(),
				'changes'    => $changes,
			),
			false
		);
	}
}
