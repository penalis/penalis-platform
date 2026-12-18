<?php
/**
 * Penalis → Ringkasan overview screen.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the unified Penalis Platform editorial & writer overview screen.
 */
final class Penalis_Admin_Overview {

	/**
	 * Render the unified Penalis Platform overview page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! Penalis_Admin::can_access() ) {
			wp_die( 'Kamu tidak memiliki izin untuk melihat halaman ini.', '', array( 'response' => 403 ) );
		}

		$user_counts    = Penalis_Admin_Writers::status_counts();
		$article_counts = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::state_counts() : array();
		$pending_posts  = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::recent_pending_submissions( 5 ) : array();
		$recent_users   = self::recent_registered_writers( 5 );

		$pending_review_count    = isset( $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] : 0;
		$changes_requested_count = isset( $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] : 0;
		$rejected_article_count  = isset( $article_counts[ Penalis_Editorial_Policy::STATE_REJECTED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_REJECTED ] : 0;
		$published_article_count = isset( $article_counts[ Penalis_Editorial_Policy::STATE_PUBLISHED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_PUBLISHED ] : 0;

		$active_writer_count        = isset( $user_counts[ Penalis_Policy::STATUS_ACTIVE ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_ACTIVE ] : 0;
		$pending_verification_count = isset( $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] : 0;
		$suspended_writer_count     = isset( $user_counts[ Penalis_Policy::STATUS_SUSPENDED ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_SUSPENDED ] : 0;
		$legacy_writer_count        = isset( $user_counts['legacy'] ) ? (int) $user_counts['legacy'] : 0;
		?>
		<div class="wrap penalis-overview">
			<h1 class="wp-heading-inline">Penalis Platform</h1>
			<a href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>" class="page-title-action">Review Karya Tulis</a>
			<a href="<?php echo esc_url( Penalis_Admin::writers_url() ); ?>" class="page-title-action">Penulis Penalis</a>
			<a href="<?php echo esc_url( Penalis_Dashboard::dashboard_url() ); ?>" class="page-title-action" target="_blank" rel="noopener noreferrer">Buka Dashboard &nearr;</a>
			<hr class="wp-header-end">

			<p class="penalis-intro">
				Pusat kurasi Penalis. Pantau antrean karya tulis yang menunggu review dan
				kelola akun penulis di satu tempat.
			</p>

			<div class="penalis-overview__section">
				<h2 class="penalis-overview__section-title">Antrean Karya Tulis</h2>
				<div class="penalis-overview__stats">
					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ) ); ?>"
						class="penalis-overview__stat <?php echo $pending_review_count > 0 ? 'penalis-overview__stat--attention' : ''; ?>"
					>
						<span class="penalis-overview__stat-label">Menunggu review</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $pending_review_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Review submit &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Perlu revisi</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $changes_requested_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat daftar &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_REJECTED ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Ditolak</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $rejected_article_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat daftar &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PUBLISHED ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Terbit</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $published_article_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat karya tulis terbit &rarr;</span>
					</a>
				</div>
			</div>

			<div class="penalis-overview__section">
				<h2 class="penalis-overview__section-title">Status Akun Penulis</h2>
				<div class="penalis-overview__stats">
					<a
						href="<?php echo esc_url( Penalis_Admin::writers_url( array( 'status' => Penalis_Policy::STATUS_ACTIVE ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Penulis aktif</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $active_writer_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Kelola penulis &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Admin::writers_url( array( 'status' => Penalis_Policy::STATUS_PENDING_VERIFICATION ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Menunggu verifikasi email</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $pending_verification_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat akun &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Admin::writers_url( array( 'status' => Penalis_Policy::STATUS_SUSPENDED ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Akun ditangguhkan</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $suspended_writer_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat akun &rarr;</span>
					</a>

					<a
						href="<?php echo esc_url( Penalis_Admin::writers_url( array( 'status' => 'legacy' ) ) ); ?>"
						class="penalis-overview__stat"
					>
						<span class="penalis-overview__stat-label">Akun lama (belum aktif)</span>
						<span class="penalis-overview__stat-value"><?php echo esc_html( number_format_i18n( $legacy_writer_count ) ); ?></span>
						<span class="penalis-overview__stat-hint">Lihat akun lama &rarr;</span>
					</a>
				</div>
			</div>

			<?php
			$perf_cfg     = Penalis_Config::performance();
			$trend_weeks  = (int) $perf_cfg['analytics_weeks'];
			$trend_bounds = Penalis_Analytics::week_boundaries( $trend_weeks );
			$trend_series = Penalis_Analytics::weekly_submissions( $trend_weeks );
			$trend_since  = (int) $trend_bounds[0];
			$trend_rate   = Penalis_Analytics::approval_rate( $trend_since );
			$trend_ttp    = Penalis_Analytics::time_to_publish( $trend_since );
			$trend_top    = Penalis_Analytics::top_authors( $trend_since, (int) $perf_cfg['analytics_top_authors'] );
			$trend_counts = array_column( $trend_series, 'count' );
			$trend_peak   = max( 1, $trend_counts ? (int) max( $trend_counts ) : 0 );
			$trend_total  = (int) array_sum( $trend_counts );
			?>
			<div class="penalis-overview__section">
				<h2 class="penalis-overview__section-title">Tren <?php echo esc_html( (string) $trend_weeks ); ?> Minggu Terakhir</h2>

				<div class="penalis-trend">
					<div class="penalis-trend__card penalis-trend__card--chart">
						<h3 class="penalis-trend__card-title">Karya tulis disubmit per minggu</h3>

						<?php if ( 0 === $trend_total ) : ?>
							<p class="penalis-overview__empty">
								Belum ada karya tulis yang disubmit dalam <?php echo esc_html( (string) $trend_weeks ); ?> minggu terakhir.
							</p>
						<?php else : ?>
							<ul class="penalis-trend__bars">
								<?php foreach ( $trend_series as $trend_bucket ) : ?>
									<?php
									$trend_height = (int) round( ( (int) $trend_bucket['count'] / $trend_peak ) * 100 );
									?>
									<li class="penalis-trend__bar-item">
										<span class="penalis-trend__bar-value"><?php echo esc_html( number_format_i18n( (int) $trend_bucket['count'] ) ); ?></span>
										<span class="penalis-trend__bar-track">
											<span class="penalis-trend__bar <?php echo 0 === (int) $trend_bucket['count'] ? 'is-empty' : ''; ?>" style="height: <?php echo esc_attr( (string) max( 3, $trend_height ) ); ?>%"></span>
										</span>
										<span class="penalis-trend__bar-label"><?php echo esc_html( Penalis_Datetime::format( (int) $trend_bucket['start'], 'j M' ) ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>

					<div class="penalis-trend__card">
						<h3 class="penalis-trend__card-title">Rata-rata waktu terbit</h3>
						<?php
						$trend_duration = Penalis_Analytics::duration( $trend_ttp['median_days'] );
						$trend_decimals = ( null !== $trend_duration && floor( (float) $trend_duration['value'] ) !== (float) $trend_duration['value'] ) ? 1 : 0;
						?>
						<p class="penalis-trend__value">
							<?php if ( null === $trend_duration ) : ?>
								&mdash;
							<?php else : ?>
								<?php echo esc_html( number_format_i18n( (float) $trend_duration['value'], $trend_decimals ) ); ?>
								<span class="penalis-trend__unit"><?php echo esc_html( (string) $trend_duration['unit'] ); ?></span>
							<?php endif; ?>
						</p>
						<p class="penalis-trend__hint">
							<?php
							echo esc_html(
								0 === (int) $trend_ttp['sample']
									? 'Belum ada karya yang terbit pada rentang ini.'
									: sprintf( 'Median dari %s karya yang terbit.', number_format_i18n( (int) $trend_ttp['sample'] ) )
							);
							?>
						</p>

						<h3 class="penalis-trend__card-title penalis-trend__card-title--spaced">Tingkat persetujuan</h3>
						<p class="penalis-trend__value">
							<?php if ( null === $trend_rate['rate'] ) : ?>
								&mdash;
							<?php else : ?>
								<?php echo esc_html( number_format_i18n( (float) $trend_rate['rate'], 1 ) ); ?><span class="penalis-trend__unit">%</span>
							<?php endif; ?>
						</p>
						<p class="penalis-trend__hint">
							<?php
							echo esc_html(
								null === $trend_rate['rate']
									? 'Belum ada keputusan review pada rentang ini.'
									: sprintf(
										'%s disetujui, %s ditolak.',
										number_format_i18n( (int) $trend_rate['approved'] ),
										number_format_i18n( (int) $trend_rate['rejected'] )
									)
							);
							?>
						</p>
					</div>

					<div class="penalis-trend__card penalis-trend__card--authors">
						<h3 class="penalis-trend__card-title">Penulis teratas</h3>
						<?php if ( empty( $trend_top ) ) : ?>
							<p class="penalis-trend__hint">Belum ada karya yang terbit pada rentang ini.</p>
						<?php else : ?>
							<ol class="penalis-trend__authors">
								<?php foreach ( $trend_top as $trend_author ) : ?>
									<li class="penalis-trend__author">
										<span class="penalis-trend__author-name"><?php echo esc_html( (string) $trend_author['name'] ); ?></span>
										<span class="penalis-trend__author-count">
											<?php echo esc_html( sprintf( '%s karya', number_format_i18n( (int) $trend_author['count'] ) ) ); ?>
										</span>
									</li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>
					</div>
				</div>

				<p class="penalis-overview__note">
					Angka dihitung dari metadata alur review. Waktu terbit diukur dari submit terakhir sampai
					persetujuan, dan tingkat persetujuan hanya membandingkan karya yang disetujui dengan yang
					ditolak pada rentang ini.
				</p>
			</div>

			<div class="penalis-overview__panels">
				<div class="penalis-overview__card">
					<div class="penalis-overview__card-header">
						<h2>Karya Tulis Menunggu Review</h2>
						<a class="penalis-overview__card-link" href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>">
							Lihat semua &rarr;
						</a>
					</div>
					<?php if ( empty( $pending_posts ) ) : ?>
						<p class="penalis-overview__empty">Tidak ada karya tulis yang menunggu review saat ini.</p>
					<?php else : ?>
						<ul class="penalis-overview__list">
							<?php foreach ( $pending_posts as $post ) : ?>
								<?php
								$author     = get_userdata( (int) $post->post_author );
								$submitted  = Penalis_Editorial_Workflow::get_submitted_at( $post );
								$cycle      = max( 1, Penalis_Editorial_Workflow::get_review_cycle( $post ) );
								$detail_url = Penalis_Editorial_Admin::detail_url( (int) $post->ID );
								?>
								<li class="penalis-overview__item">
									<div class="penalis-overview__item-main">
										<a class="penalis-overview__item-title" href="<?php echo esc_url( $detail_url ); ?>">
											<?php echo esc_html( '' !== $post->post_title ? $post->post_title : '(tanpa judul)' ); ?>
										</a>
										<span class="penalis-overview__item-meta">
											<?php
											echo esc_html(
												sprintf(
													'%1$s · Review Cycle #%2$d · %3$s',
													$author ? $author->display_name : 'Penulis tidak ditemukan',
													$cycle,
													$submitted > 0
														? Penalis_Datetime::format( $submitted, 'j M Y H:i' )
														: Penalis_Datetime::format_local( $post->post_modified, 'j M Y H:i' )
												)
											);
											?>
										</span>
									</div>
									<a class="button button-small button-primary" href="<?php echo esc_url( $detail_url ); ?>">
										Review
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>

				<div class="penalis-overview__card">
					<div class="penalis-overview__card-header">
						<h2>Penulis Terdaftar Terbaru</h2>
						<a class="penalis-overview__card-link" href="<?php echo esc_url( Penalis_Admin::writers_url() ); ?>">
							Kelola semua penulis &rarr;
						</a>
					</div>
					<?php if ( empty( $recent_users ) ) : ?>
						<p class="penalis-overview__empty">Belum ada penulis terdaftar yang dikelola.</p>
					<?php else : ?>
						<ul class="penalis-overview__list">
							<?php foreach ( $recent_users as $user ) : ?>
								<?php
								$user_id         = (int) $user->ID;
								$user_status     = Penalis_Account_Status::get_status( $user_id );
								$instagram       = Penalis_Account_Status::get_instagram( $user_id );
								$manage_user_url = Penalis_Admin::writers_url(
									array(
										's' => $user->user_login,
									)
								);
								?>
								<li class="penalis-overview__item">
									<div class="penalis-overview__user">
										<?php
										$avatar = function_exists( 'get_avatar' ) ? get_avatar( $user_id, 34, '', '', array( 'class' => 'penalis-overview__avatar' ) ) : '';
										if ( $avatar ) {
											echo wp_kses_post( $avatar );
										} else {
											echo '<span class="penalis-overview__avatar" aria-hidden="true"></span>';
										}
										?>
										<div class="penalis-overview__item-main">
											<a class="penalis-overview__item-title" href="<?php echo esc_url( $manage_user_url ); ?>">
												<?php echo esc_html( $user->display_name ); ?>
											</a>
											<span class="penalis-overview__item-meta">
												<?php
												$meta_parts = array(
													$user->user_login,
													$user->user_email,
												);
												if ( '' !== $instagram ) {
													$meta_parts[] = '@' . $instagram;
												}
												$meta_parts[] = Penalis_Datetime::format_gmt( $user->user_registered, Penalis_Datetime::date_format() );
												echo esc_html( implode( ' · ', $meta_parts ) );
												?>
											</span>
										</div>
									</div>
									<span class="penalis-status penalis-status--<?php echo esc_attr( '' === $user_status ? 'legacy' : $user_status ); ?>">
										<span class="penalis-status__dot" aria-hidden="true"></span>
										<?php echo esc_html( '' === $user_status ? 'Akun lama' : Penalis_Policy::status_label( $user_status ) ); ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Recent managed writer accounts ordered by registration date.
	 *
	 * @param int $limit Max items.
	 * @return WP_User[]
	 */
	private static function recent_registered_writers( $limit = 5 ) {
		$query = new WP_User_Query(
			array(
				'number'     => max( 1, (int) $limit ),
				'fields'     => 'all',
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => Penalis_Account_Status::META_STATUS,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$users = $query->get_results();

		return is_array( $users ) ? $users : array();
	}
}
