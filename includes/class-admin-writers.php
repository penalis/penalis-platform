<?php
/**
 * Penalis → Penulis Penalis writer management screen, Users list column, and account actions.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Penulis Penalis management console and handles administrator account actions.
 */
final class Penalis_Admin_Writers {

	private const FILTER_SENATOR = 'senator';

	/**
	 * Save the default profile photo.
	 *
	 * The success and validation redirects return to the photo panel under
	 * Penalis → Pengaturan → Akun & Pendaftaran.
	 *
	 * @return void
	 */
	public static function save_default_avatar() {
		if ( ! Penalis_Admin::can_manage_settings() ) {
			wp_die( 'Kamu tidak memiliki izin untuk mengubah pengaturan ini.', '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'penalis_default_avatar' );

		$clear  = isset( $_POST['penalis_clear_default_avatar'] );
		$avatar = isset( $_POST['penalis_default_avatar_id'] ) ? absint( wp_unslash( $_POST['penalis_default_avatar_id'] ) ) : 0;

		if ( ! $clear && ( $avatar <= 0 || ! wp_attachment_is_image( $avatar ) ) ) {
			Penalis_Settings::redirect(
				'registration',
				'',
				array(
					'penalis_error'   => 'avatar_invalid',
					'penalis_section' => 'avatar',
				)
			);
		}

		if ( $clear ) {
			update_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID, '0', false );
			update_option( 'avatar_default_wp_user_avatar', '' );
			update_option( 'avatar_default', 'mystery' );
		} else {
			update_option( Penalis_Avatar::OPTION_DEFAULT_AVATAR_ID, $avatar, false );
			update_option( 'avatar_default_wp_user_avatar', $avatar );
			update_option( 'avatar_default', 'wp_user_avatar' );
		}

		Penalis_Settings::redirect( 'registration', 'avatar_saved', array( 'penalis_section' => 'avatar' ) );
	}

	/**
	 * Add a status column to the Users list.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function add_status_column( $columns ) {
		$columns['penalis_status'] = 'Status Penalis';
		return $columns;
	}

	/**
	 * Render the status column.
	 *
	 * @param string $output      Output.
	 * @param string $column_name Column.
	 * @param int    $user_id     User ID.
	 * @return string
	 */
	public static function render_status_column( $output, $column_name, $user_id ) {
		if ( 'penalis_status' !== $column_name ) {
			return $output;
		}

		$status = Penalis_Account_Status::get_status( $user_id );

		if ( '' === $status ) {
			return '<span class="penalis-status penalis-status--legacy"><span class="penalis-status__dot" aria-hidden="true"></span>Akun lama</span>';
		}

		return sprintf(
			'<span class="penalis-status penalis-status--%1$s"><span class="penalis-status__dot" aria-hidden="true"></span>%2$s</span>',
			esc_attr( $status ),
			esc_html( Penalis_Policy::status_label( $status ) )
		);
	}

	/**
	 * Render the management page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! Penalis_Admin::can_access() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melihat halaman ini.', '', array( 'response' => 403 ) );
		}

		$can_manage = Penalis_Admin::can_manage_writers();
		$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged      = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// An unknown filter value would silently fall back to the default query
		// while leaving no tab highlighted, so normalise it up front.
		if ( 'legacy' !== $status && self::FILTER_SENATOR !== $status && ! Penalis_Policy::is_valid_status( $status ) ) {
			$status = '';
		}

		// The legacy tab lists contributor profiles that predate this plugin.
		// They have no Penalis metadata, so they are queried by role instead.
		$is_legacy_view  = 'legacy' === $status;
		$is_senator_view = self::FILTER_SENATOR === $status;
		$senator_filter  = array(
			'meta_key'   => Penalis_Account_Status::META_SENATOR, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		);

		$per_page = 25;
		$args     = array(
			'number'  => $per_page,
			'offset'  => ( $paged - 1 ) * $per_page,
			'fields'  => 'all',
			'orderby' => 'registered',
			'order'   => 'DESC',
		);

		if ( $is_legacy_view ) {
			$args['role']       = 'contributor';
			$args['meta_query'] = self::legacy_contributor_meta_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		} elseif ( $is_senator_view ) {
			$args += $senator_filter;
		} elseif ( '' !== $status && Penalis_Policy::is_valid_status( $status ) ) {
			$args['meta_key']   = Penalis_Account_Status::META_STATUS; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = $status; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		} else {
			// "All managed" excludes legacy accounts, which intentionally have
			// no Penalis status metadata.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => Penalis_Account_Status::META_STATUS,
					'compare' => 'EXISTS',
				),
			);
		}

		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$query = new WP_User_Query( $args );
		$users = $query->get_results();
		$total = (int) $query->get_total();

		$tabs = array(
			''                                          => 'Semua yang dikelola',
			Penalis_Policy::STATUS_ACTIVE               => 'Aktif',
			Penalis_Policy::STATUS_PENDING_VERIFICATION => 'Menunggu verifikasi',
			Penalis_Policy::STATUS_SUSPENDED            => 'Ditangguhkan',
			self::FILTER_SENATOR                        => 'Senator',
			'legacy'                                    => 'Akun lama (belum diaktifkan)',
		);

		$counts = self::status_counts();
		if ( $is_senator_view && '' === $search ) {
			$counts[ self::FILTER_SENATOR ] = $total;
		} else {
			$senators                       = new WP_User_Query(
				$senator_filter + array(
					'fields'      => 'ID',
					'number'      => 1,
					'count_total' => true,
				)
			);
			$counts[ self::FILTER_SENATOR ] = (int) $senators->get_total();
		}

		?>
		<div class="wrap penalis-writers">
			<h1 class="wp-heading-inline">Penulis Penalis</h1>
			<?php if ( $can_manage ) : ?>
				<a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>" class="page-title-action">Semua pengguna</a>
			<?php endif; ?>
			<hr class="wp-header-end">

			<?php if ( isset( $_GET['penalis_message'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( self::message_for( sanitize_key( wp_unslash( $_GET['penalis_message'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['penalis_error'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( self::message_for( sanitize_key( wp_unslash( $_GET['penalis_error'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
				<p class="penalis-intro">
					Kelola akun penulis komunitas Penalis di sini. Pendaftar yang telah memverifikasi alamat
					email otomatis menjadi penulis aktif; kamu dapat mengirim ulang email verifikasi,
					mengaktifkan akun kontributor lama, atau menangguhkan akun jika ditemukan pelanggaran
					atau indikasi spam.
				</p>
			<?php else : ?>
				<p class="penalis-intro">
					Lihat status akun penulis komunitas Penalis. Tindakan akun hanya dapat dilakukan administrator.
				</p>
			<?php endif; ?>

			<?php if ( Penalis_Admin::can_manage_settings() ) : ?>
				<p class="penalis-intro">
					Foto profil bawaan situs diatur di
					<a href="<?php echo esc_url( Penalis_Settings::url( array( 'tab' => 'registration' ) ) ); ?>">Pengaturan → Akun &amp; Pendaftaran</a>.
				</p>
			<?php endif; ?>

			<ul class="subsubsub">
				<?php foreach ( $tabs as $value => $label ) : ?>
					<?php
					$tab_args   = array( 'status' => $value );
					$is_current = $status === $value;
					if ( '' !== $search ) {
						$tab_args['s'] = $search;
					}
					$tab_url = Penalis_Admin::writers_url( $tab_args );
					?>
					<li>
						<a
							href="<?php echo esc_url( $tab_url ); ?>"
							class="<?php echo esc_attr( $is_current ? 'current' : '' ); ?>"
							<?php echo $is_current ? 'aria-current="page"' : ''; ?>
						>
							<?php echo esc_html( $label ); ?>
							<span class="count">(<?php echo esc_html( (string) ( $counts[ $value ] ?? 0 ) ); ?>)</span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<form method="get" class="penalis-toolbar">
				<input type="hidden" name="page" value="<?php echo esc_attr( Penalis_Admin::PAGE_SLUG ); ?>">
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
				<label for="penalis-search" class="screen-reader-text">Cari penulis</label>
				<input
					type="search"
					id="penalis-search"
					name="s"
					value="<?php echo esc_attr( $search ); ?>"
					placeholder="Cari nama, username, atau email"
				>
				<button type="submit" class="button">Cari</button>
				<?php $clear_url = Penalis_Admin::writers_url( array( 'status' => $status ) ); ?>
				<?php if ( '' !== $search ) : ?>
					<a class="button button-link" href="<?php echo esc_url( $clear_url ); ?>">Hapus pencarian</a>
				<?php endif; ?>
				<span class="penalis-toolbar__count">
					<?php echo esc_html( number_format_i18n( $total ) ); ?> akun
				</span>
			</form>

			<div class="penalis-table-wrap">
				<table class="wp-list-table widefat fixed striped penalis-table">
					<thead>
						<tr>
							<th scope="col" class="penalis-col-writer">Penulis</th>
							<th scope="col" class="penalis-col-email">Email</th>
							<th scope="col" class="penalis-col-instagram">Instagram</th>
							<th scope="col" class="penalis-col-status">Status</th>
							<th scope="col" class="penalis-col-date">Terdaftar</th>
							<th scope="col" class="penalis-col-actions"><?php echo esc_html( $can_manage ? 'Tindakan' : 'Riwayat' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $users ) ) : ?>
						<tr>
							<td colspan="6">
								<div class="penalis-empty__inner">
									<p class="penalis-empty__title">
										<?php echo '' !== $search ? 'Tidak ada akun yang cocok' : 'Belum ada akun di tampilan ini'; ?>
									</p>
									<p class="penalis-empty__text">
										<?php if ( '' !== $search ) : ?>
											Coba kata kunci lain, atau <a href="<?php echo esc_url( $clear_url ); ?>">hapus pencarian</a>.
										<?php elseif ( $is_legacy_view ) : ?>
											Semua akun kontributor lama sudah diaktifkan.
										<?php else : ?>
											Pilih tab lain untuk melihat akun dengan status berbeda.
										<?php endif; ?>
									</p>
								</div>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $users as $user ) : ?>
							<?php
							$user_id          = (int) $user->ID;
							$user_status      = Penalis_Account_Status::get_status( $user_id );
							$access           = Penalis_Account_Status::is_access_enabled( $user_id );
							$instagram        = Penalis_Account_Status::get_instagram( $user_id );
							$is_senator       = Penalis_Account_Status::is_senator( $user_id );
							$can_mark_senator = ! $is_senator && Penalis_Policy::can_mark_senator( (array) $user->roles, $user_status );
							$can_suspend      = Penalis_Policy::can_transition( $user_status, Penalis_Policy::STATUS_SUSPENDED );
							$can_reactivate   = Penalis_Policy::can_transition( $user_status, Penalis_Policy::STATUS_ACTIVE );
							$needs_password   = Penalis_Account_Status::needs_password( $user_id );
							$mail_failed      = Penalis_Account_Status::has_recent_email_failure( $user_id );
							$is_protected     = user_can( $user, 'manage_options' );
							$senator_context  = array(
								'status' => $status,
								's'      => $search,
								'paged'  => $paged,
							);
							?>
							<tr>
								<td>
									<div class="penalis-writer">
										<?php
										// get_avatar() returns false when avatars are
										// disabled site-wide; keep the row aligned anyway.
										$avatar = get_avatar( $user_id, 36, '', '', array( 'class' => 'penalis-writer__avatar' ) );
										if ( $avatar ) {
											echo wp_kses_post( $avatar );
										} else {
											echo '<span class="penalis-writer__avatar" aria-hidden="true"></span>';
										}
										?>
										<div>
											<strong class="penalis-writer__name">
												<a
													href="<?php echo esc_url( get_author_posts_url( $user_id ) ); ?>"
													target="_blank"
													rel="noopener noreferrer"
												>
													<?php echo esc_html( $user->display_name ); ?>
												</a>
											</strong>
											<span class="penalis-writer__login"><?php echo esc_html( $user->user_login ); ?></span>
										</div>
									</div>
								</td>
								<td>
									<a href="<?php echo esc_url( 'mailto:' . $user->user_email ); ?>"><?php echo esc_html( $user->user_email ); ?></a>
								</td>
								<td>
									<?php if ( '' !== $instagram ) : ?>
										<a
											class="penalis-writer__instagram"
											href="<?php echo esc_url( Penalis_Account_Status::instagram_url( $instagram ) ); ?>"
											target="_blank"
											rel="noopener noreferrer"
										>
											@<?php echo esc_html( $instagram ); ?>
										</a>
									<?php else : ?>
										<span class="penalis-muted">&mdash;</span>
									<?php endif; ?>
								</td>
								<td>
									<span class="penalis-status penalis-status--<?php echo esc_attr( '' === $user_status ? 'legacy' : $user_status ); ?>">
										<span class="penalis-status__dot" aria-hidden="true"></span>
										<?php echo esc_html( '' === $user_status ? 'Akun lama' : Penalis_Policy::status_label( $user_status ) ); ?>
									</span>
									<?php if ( $access || $needs_password || $mail_failed || $is_senator ) : ?>
										<div class="penalis-flags">
											<?php if ( $is_senator ) : ?>
												<span class="penalis-flag penalis-flag--senator">Senator Penalis</span>
											<?php endif; ?>
											<?php if ( $access ) : ?>
												<span class="penalis-flag penalis-flag--ok">Akses dashboard aktif</span>
											<?php endif; ?>
											<?php if ( $needs_password ) : ?>
												<span class="penalis-flag">Belum punya password</span>
											<?php endif; ?>
											<?php if ( $mail_failed ) : ?>
												<span class="penalis-flag penalis-flag--warn">Email terakhir gagal</span>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</td>
								<td>
									<span class="penalis-date"><?php echo esc_html( Penalis_Datetime::format_gmt( $user->user_registered, Penalis_Datetime::date_format() ) ); ?></span>
									<span class="penalis-muted"><?php echo esc_html( Penalis_Datetime::format_gmt( $user->user_registered, Penalis_Datetime::time_format() ) ); ?></span>
								</td>
								<td>
									<?php if ( ! $can_manage ) : ?>
										<p class="penalis-hint">Read-only mode. Tindakan akun hanya dapat dilakukan administrator.</p>
									<?php elseif ( $is_protected ) : ?>
										<p class="penalis-hint">Akun administrator tidak dapat diubah dari layar ini.</p>
									<?php else : ?>
										<div class="penalis-actions">
											<?php if ( $is_legacy_view ) : ?>
												<?php self::action_button( $user_id, 'legacy_send_activation', 'Kirim kode aktivasi' ); ?>
												<?php self::action_button( $user_id, 'legacy_vouch', 'Aktifkan langsung', false, true ); ?>
											<?php endif; ?>

											<?php if ( Penalis_Policy::STATUS_PENDING_VERIFICATION === $user_status ) : ?>
												<?php self::action_button( $user_id, 'resend_verification', 'Kirim ulang kode verifikasi' ); ?>
											<?php endif; ?>

											<?php if ( $can_reactivate && Penalis_Policy::STATUS_SUSPENDED === $user_status ) : ?>
												<?php self::action_button( $user_id, 'reactivate', 'Aktifkan kembali', false, true ); ?>
											<?php endif; ?>

											<?php if ( $is_senator ) : ?>
												<?php self::action_button( $user_id, 'unmark_senator', 'Hapus tanda Senator', false, false, $senator_context ); ?>
											<?php elseif ( $can_mark_senator ) : ?>
												<?php self::action_button( $user_id, 'mark_senator', 'Tandai sebagai Senator', false, false, $senator_context ); ?>
											<?php endif; ?>

											<?php if ( $can_suspend ) : ?>
												<?php self::action_button( $user_id, 'suspend', 'Tangguhkan', true ); ?>
											<?php endif; ?>
										</div>

										<?php if ( $is_legacy_view ) : ?>
											<p class="penalis-hint">
												Akun lama belum punya password. &ldquo;Aktifkan langsung&rdquo; melewati
												verifikasi email, mengaktifkan akun penulis, dan mengirim link atur password.
											</p>
										<?php endif; ?>
									<?php endif; ?>

									<?php
									$log = Penalis_Account_Status::get_log( $user_id );
									if ( ! empty( $log ) ) :
										$entries = array_slice( array_reverse( $log ), 0, 3 );
										?>
										<details class="penalis-history">
											<summary>Riwayat (<?php echo esc_html( (string) count( $log ) ); ?>)</summary>
											<ul class="penalis-history__list">
												<?php foreach ( $entries as $entry ) : ?>
													<li class="penalis-history__item">
														<span class="penalis-history__time"><?php echo esc_html( Penalis_Datetime::format( (int) $entry['time'], 'j M Y H:i' ) ); ?></span>
														<span class="penalis-history__flow">
															<?php
															echo esc_html(
																sprintf(
																	'%1$s → %2$s',
																	self::status_short_label( (string) $entry['from'] ),
																	self::status_short_label( (string) $entry['to'] )
																)
															);
															?>
														</span>
														<span class="penalis-history__reason"><?php echo esc_html( self::reason_label( (string) $entry['reason'] ) ); ?></span>
													</li>
												<?php endforeach; ?>
											</ul>
										</details>
									<?php endif; ?>

									<?php if ( $can_manage && is_email( $user->user_email ) ) : ?>
										<p class="penalis-writer__log-link">
											<a href="<?php echo esc_url( Penalis_Email_Log_Admin::recipient_url( $user->user_email ) ); ?>">
												Log Email &rarr;
											</a>
										</p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
				</table>
			</div>

			<?php
			$pagination_base = add_query_arg(
				array_filter(
					array(
						'page'   => Penalis_Admin::PAGE_SLUG,
						'status' => $status,
						's'      => $search,
					),
					static fn( $value ) => '' !== $value
				),
				admin_url( 'admin.php' )
			);
			Penalis_Admin::render_pagination( $total, $per_page, $paged, $pagination_base );
			?>

			<?php
			if ( $can_manage ) {
				Penalis_Admin::render_confirm_modal(
					'penalis-writer-confirm',
					'Konfirmasi Tindakan Akun',
					'Akun penulis:',
					'penalis-writer-confirm-account',
					'penalis-writer-confirm-account-text'
				);
			}
			?>
		</div>
		<?php
	}

	/**
	 * Count accounts per status for the filter tabs and overview summaries.
	 *
	 * Six small queries on an admin screen is cheaper than loading every user
	 * just to count them, and the numbers stay correct without a cache.
	 *
	 * @return array<string,int>
	 */
	public static function status_counts() {
		$counts = array( '' => 0 );

		foreach ( Penalis_Policy::statuses() as $status ) {
			$counts[ $status ] = Penalis_Account_Status::count_by_status( $status );
			$counts['']       += $counts[ $status ];
		}

		$legacy = new WP_User_Query(
			array(
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
				'role'        => 'contributor',
				'meta_query'  => self::legacy_contributor_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		$counts['legacy'] = (int) $legacy->get_total();

		return $counts;
	}

	/**
	 * Build the user meta query matching unmanaged pre-plugin contributor accounts.
	 *
	 * @return array<int|string,mixed>
	 */
	public static function legacy_contributor_meta_query() {
		return array(
			'relation' => 'AND',
			array(
				'key'     => Penalis_Account_Status::META_STATUS,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => Penalis_Account_Status::META_ACCESS,
				'compare' => 'NOT EXISTS',
			),
		);
	}

	/**
	 * Short status label for the audit log.
	 *
	 * The full labels are written for writers; the log needs something that fits
	 * on one line.
	 *
	 * @param string $status Status value.
	 * @return string
	 */
	private static function status_short_label( $status ) {
		$labels = array(
			''                                          => 'Baru',
			Penalis_Policy::STATUS_PENDING_VERIFICATION => 'Menunggu verifikasi',
			Penalis_Policy::STATUS_ACTIVE               => 'Aktif',
			Penalis_Policy::STATUS_SUSPENDED            => 'Ditangguhkan',
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Human label for an audit log reason code.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	private static function reason_label( $reason ) {
		$labels = array(
			'registration'          => 'Pendaftaran mandiri',
			'email_verified'        => 'Email diverifikasi',
			'legacy_self_activated' => 'Aktivasi mandiri akun kontributor',
			'legacy_converted'      => 'Konversi akun kontributor',
			'admin_vouched'         => 'Diaktifkan langsung oleh Senator',
			'admin_reactivated'     => 'Diaktifkan kembali oleh Senator',
			'admin_suspended'       => 'Ditangguhkan oleh Senator',
		);

		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : ( '' === $reason ? 'Tanpa keterangan' : $reason );
	}

	/**
	 * Render a nonce-protected action button.
	 *
	 * @param int                 $user_id User ID.
	 * @param string              $action  Action.
	 * @param string              $label   Label.
	 * @param bool                $danger  Whether the action is destructive.
	 * @param bool                $primary Whether the action is the recommended next step.
	 * @param array<string,mixed> $context Optional filter/pagination state to preserve on redirect.
	 * @return void
	 */
	private static function action_button( $user_id, $action, $label, $danger = false, $primary = false, $context = array() ) {
		$classes = 'button';

		if ( $danger ) {
			$classes .= ' penalis-button--danger';
		} elseif ( $primary ) {
			$classes .= ' button-primary';
		} else {
			$classes .= ' button-secondary';
		}

		$user         = get_userdata( (int) $user_id );
		$display_name = $user ? (string) $user->display_name : '';
		$user_login   = $user ? (string) $user->user_login : '';
		$user_email   = $user ? (string) $user->user_email : '';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="penalis_account_action">
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
			<input type="hidden" name="penalis_action" value="<?php echo esc_attr( $action ); ?>">
			<?php if ( ! empty( $context['status'] ) ) : ?>
				<input type="hidden" name="redirect_status" value="<?php echo esc_attr( (string) $context['status'] ); ?>">
			<?php endif; ?>
			<?php if ( isset( $context['s'] ) && '' !== $context['s'] ) : ?>
				<input type="hidden" name="redirect_s" value="<?php echo esc_attr( (string) $context['s'] ); ?>">
			<?php endif; ?>
			<?php if ( ! empty( $context['paged'] ) && (int) $context['paged'] > 1 ) : ?>
				<input type="hidden" name="redirect_paged" value="<?php echo esc_attr( (string) (int) $context['paged'] ); ?>">
			<?php endif; ?>
			<?php wp_nonce_field( 'penalis_account_' . $action . '_' . $user_id ); ?>
			<button
				type="submit"
				class="<?php echo esc_attr( $classes ); ?>"
				data-penalis-writer-action="<?php echo esc_attr( $action ); ?>"
				data-penalis-writer-name="<?php echo esc_attr( $display_name ); ?>"
				data-penalis-writer-login="<?php echo esc_attr( $user_login ); ?>"
				data-penalis-writer-email="<?php echo esc_attr( $user_email ); ?>"
			>
				<?php echo esc_html( $label ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Handle administrator actions.
	 *
	 * @return void
	 */
	public static function handle_account_action() {
		if ( ! Penalis_Admin::can_manage_writers() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melakukan tindakan ini.', '', array( 'response' => 403 ) );
		}

		$user_id = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		$action  = isset( $_POST['penalis_action'] ) ? sanitize_key( wp_unslash( $_POST['penalis_action'] ) ) : '';

		check_admin_referer( 'penalis_account_' . $action . '_' . $user_id );

		if ( $user_id <= 0 ) {
			self::redirect( 'invalid_user' );
		}

		$allowed_actions = array(
			'suspend',
			'reactivate',
			'resend_verification',
			'legacy_send_activation',
			'legacy_vouch',
			'mark_senator',
			'unmark_senator',
		);
		if ( ! in_array( $action, $allowed_actions, true ) ) {
			self::redirect( 'invalid_action' );
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			self::redirect( 'invalid_user' );
		}

		// Never allow an administrator to be suspended here.
		if ( user_can( $user, 'manage_options' ) ) {
			self::redirect( 'protected_account' );
		}

		$actor = get_current_user_id();

		switch ( $action ) {
			case 'reactivate':
				$result = Penalis_Account_Status::transition( $user_id, Penalis_Policy::STATUS_ACTIVE, 'admin_reactivated', $actor );
				break;

			case 'suspend':
				$result = Penalis_Account_Status::transition( $user_id, Penalis_Policy::STATUS_SUSPENDED, 'admin_suspended', $actor );
				break;

			case 'resend_verification':
				$result = self::resend_verification( $user_id );
				break;

			case 'legacy_send_activation':
				$result = self::legacy_send_activation( $user_id );
				break;

			case 'legacy_vouch':
				$result = Penalis_Account_Status::convert_legacy(
					$user_id,
					Penalis_Policy::STATUS_ACTIVE,
					'admin_vouched',
					$actor,
					true
				);

				// The account still has no password. Send a reset link so the
				// owner can set one; without it they could not sign in at all.
				if ( ! is_wp_error( $result ) ) {
					$key = get_password_reset_key( $user );
					if ( ! is_wp_error( $key ) ) {
						Penalis_Emails::send_password_reset( $user_id, $key );
					}
				}
				break;

			case 'mark_senator':
				$current_status = Penalis_Account_Status::get_status( $user_id );
				if ( ! Penalis_Policy::can_mark_senator( (array) $user->roles, $current_status ) ) {
					$result = new WP_Error(
						'penalis_invalid_senator_target',
						'Hanya akun penulis aktif atau akun lama yang dapat ditandai sebagai Senator.',
						array( 'status' => 409 )
					);
				} else {
					Penalis_Account_Status::set_senator( $user_id, true );
					$result = true;
				}
				break;

			case 'unmark_senator':
				Penalis_Account_Status::set_senator( $user_id, false );
				$result = true;
				break;

			default:
				$result = new WP_Error( 'penalis_invalid_action', 'Tindakan tidak valid.', array( 'status' => 400 ) );
		}

		$redirect_args = array();
		if ( in_array( $action, array( 'mark_senator', 'unmark_senator' ), true ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via check_admin_referer().
			$redirect_status = isset( $_POST['redirect_status'] ) ? sanitize_key( wp_unslash( $_POST['redirect_status'] ) ) : '';
			if ( 'legacy' === $redirect_status || self::FILTER_SENATOR === $redirect_status || Penalis_Policy::is_valid_status( $redirect_status ) ) {
				$redirect_args['status'] = $redirect_status;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via check_admin_referer().
			$redirect_search = isset( $_POST['redirect_s'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_s'] ) ) : '';
			if ( '' !== $redirect_search ) {
				$redirect_args['s'] = $redirect_search;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above via check_admin_referer().
			$redirect_paged = isset( $_POST['redirect_paged'] ) ? (int) $_POST['redirect_paged'] : 0;
			// Removing a result may empty the current page of the Senator list.
			if ( $redirect_paged > 1 && ! ( self::FILTER_SENATOR === $redirect_status && 'unmark_senator' === $action ) ) {
				$redirect_args['paged'] = $redirect_paged;
			}
		}

		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', $result->get_error_code(), $redirect_args );
		}

		$new_status = Penalis_Account_Status::get_status( $user_id );

		if ( in_array( $action, array( 'reactivate', 'suspend' ), true ) ) {
			Penalis_Emails::send_status_notification( $user_id, $new_status );
		}

		$success_key = 'done';
		if ( 'mark_senator' === $action ) {
			$success_key = 'senator_marked';
		} elseif ( 'unmark_senator' === $action ) {
			$success_key = 'senator_unmarked';
		}

		self::redirect( 'success', $success_key, $redirect_args );
	}

	/**
	 * Send an activation code for a legacy account.
	 *
	 * @param int $user_id User ID.
	 * @return true|WP_Error
	 */
	private static function legacy_send_activation( $user_id ) {
		if ( ! Penalis_Account_Status::is_legacy_account( $user_id ) ) {
			return new WP_Error( 'penalis_not_legacy', 'Akun ini bukan akun kontributor lama.', array( 'status' => 409 ) );
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'penalis_user_not_found', 'Akun tidak ditemukan.', array( 'status' => 404 ) );
		}

		Penalis_Otp::unlock( $user_id );
		$challenge = Penalis_Otp::issue( 'legacy', $user_id, $user->user_email, false );

		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}

		return true;
	}

	/**
	 * Resend a verification email for an administrator.
	 *
	 * @param int $user_id User ID.
	 * @return true|WP_Error
	 */
	private static function resend_verification( $user_id ) {
		$status = Penalis_Account_Status::get_status( $user_id );

		if ( Penalis_Policy::STATUS_PENDING_VERIFICATION !== $status ) {
			return new WP_Error( 'penalis_invalid_transition', 'Akun ini tidak sedang menunggu verifikasi.', array( 'status' => 409 ) );
		}

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return new WP_Error( 'penalis_user_not_found', 'Akun tidak ditemukan.', array( 'status' => 404 ) );
		}

		Penalis_Otp::unlock( $user_id );
		$challenge = Penalis_Otp::issue( 'registration', $user_id, $user->user_email, false );

		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}

		return true;
	}

	/**
	 * Redirect back to the management page.
	 *
	 * @param string              $type       Message type.
	 * @param string              $value      Message key.
	 * @param array<string,mixed> $extra_args Optional query arguments to preserve.
	 * @return void
	 */
	private static function redirect( $type, $value = '1', $extra_args = array() ) {
		$args = is_array( $extra_args ) ? $extra_args : array();

		if ( 'success' === $type ) {
			$args['penalis_message'] = $value;
		} else {
			$args['penalis_error'] = $value;
		}

		wp_safe_redirect( Penalis_Admin::writers_url( $args ) );
		exit;
	}

	/**
	 * Map message keys to human text.
	 *
	 * @param string $key Message key.
	 * @return string
	 */
	private static function message_for( $key ) {
		$messages = array(
			'done'                           => 'Status akun telah diperbarui.',
			'senator_marked'                 => 'Akun telah ditandai sebagai Senator Penalis.',
			'senator_unmarked'               => 'Tanda Senator telah dihapus dari akun ini.',
			'error'                          => 'Status akun tidak dapat diperbarui.',
			'invalid_user'                   => 'Akun yang dipilih tidak ditemukan.',
			'invalid_action'                 => 'Tindakan tersebut tidak diizinkan.',
			'protected_account'              => 'Akun administrator tidak dapat diubah di sini.',
			'penalis_invalid_transition'     => 'Perubahan status tersebut tidak diizinkan untuk akun ini.',
			'penalis_invalid_senator_target' => 'Hanya akun penulis aktif atau akun lama yang dapat ditandai sebagai Senator.',
			'penalis_email_failed'           => 'Email verifikasi tidak dapat dikirim. Status akun tidak diubah.',
			'penalis_rate_limited'           => 'Terlalu banyak permintaan kode. Silakan coba lagi nanti.',
			'penalis_not_legacy'             => 'Akun ini bukan akun kontributor lama yang dapat diaktifkan.',
			'penalis_role_conflict'          => 'Akun ini memiliki peran yang tidak dapat disetujui melalui alur kerja penulis.',
			'avatar_saved'                   => 'Foto profil bawaan telah diperbarui.',
			'avatar_invalid'                 => 'Pilih gambar yang valid untuk foto profil bawaan.',
		);

		return isset( $messages[ $key ] ) ? $messages[ $key ] : 'Permintaan telah diselesaikan.';
	}
}
