<?php
/**
 * Penalis Platform WP Dashboard overview widget.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the editorial overview widget on `/wp-admin/index.php`.
 */
final class Penalis_Admin_Dashboard_Widget {

	/**
	 * Register the Penalis Platform overview widget on the main WP Dashboard.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! Penalis_Admin::can_access() || ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'penalis_platform_overview_widget',
			'Penalis Platform — Ringkasan Editorial',
			array( 'Penalis_Admin', 'render_dashboard_widget' )
		);
	}

	/**
	 * Scoped CSS for the Penalis Platform WP Dashboard widget.
	 *
	 * @return string
	 */
	public static function css() {
		return '.pn-dw-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:14px;}' .
			'.pn-dw-kpi{display:flex;flex-direction:column;gap:2px;padding:10px 12px;border:1px solid #dcdcde;border-radius:6px;background:#f6f7f7;text-decoration:none;color:#1d2327;transition:border-color .15s,background .15s;}' .
			'.pn-dw-kpi:hover{border-color:#7c3aed;background:#faf5ff;color:#1d2327;}' .
			'.pn-dw-kpi--warn{border-color:#f59e0b;background:#fffbeb;}' .
			'.pn-dw-kpi--warn:hover{border-color:#d97706;background:#fef3c7;}' .
			'.pn-dw-kpi__label{font-size:11px;font-weight:600;color:#646970;text-transform:uppercase;letter-spacing:.02em;}' .
			'.pn-dw-kpi__val{font-size:20px;font-weight:700;line-height:1.2;color:#1d2327;}' .
			'.pn-dw-kpi--warn .pn-dw-kpi__val{color:#b45309;}' .
			'.pn-dw-kpi__sub{font-size:11px;color:#646970;}' .
			'.pn-dw-head{display:flex;align-items:center;justify-content:space-between;margin:0 0 8px;font-size:12px;font-weight:600;color:#1d2327;}' .
			'.pn-dw-list{margin:0;padding:0;list-style:none;border-top:1px solid #f0f0f1;}' .
			'.pn-dw-item{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #f0f0f1;}' .
			'.pn-dw-item:last-child{border-bottom:0;}' .
			'.pn-dw-item__main{min-width:0;display:flex;flex-direction:column;gap:2px;}' .
			'.pn-dw-item__title{font-weight:600;color:#1d2327;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}' .
			'.pn-dw-item__title:hover{color:#7c3aed;}' .
			'.pn-dw-item__meta{font-size:11.5px;color:#646970;}' .
			'.pn-dw-empty{margin:6px 0 0;padding:10px 12px;border-radius:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-size:12.5px;}' .
			'.pn-dw-foot{display:flex;flex-wrap:wrap;gap:12px;margin-top:12px;padding-top:10px;border-top:1px solid #f0f0f1;font-size:12px;}' .
			'.pn-dw-foot a{text-decoration:none;font-weight:500;}';
	}

	/**
	 * Render the Penalis Platform overview widget on `/wp-admin/index.php`.
	 *
	 * @return void
	 */
	public static function render() {
		$user_counts    = Penalis_Admin_Writers::status_counts();
		$article_counts = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::state_counts() : array();
		$pending_posts  = class_exists( 'Penalis_Editorial_Admin' ) ? Penalis_Editorial_Admin::recent_pending_submissions( 5 ) : array();
		$active_quotes  = class_exists( 'Penalis_Daily_Quotes_Admin' ) ? (int) Penalis_Daily_Quotes_Admin::active_count() : 0;

		$pending_review_count       = isset( $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_PENDING_REVIEW ] : 0;
		$changes_requested_count    = isset( $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] ) ? (int) $article_counts[ Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ] : 0;
		$active_writer_count        = isset( $user_counts[ Penalis_Policy::STATUS_ACTIVE ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_ACTIVE ] : 0;
		$pending_verification_count = isset( $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] ) ? (int) $user_counts[ Penalis_Policy::STATUS_PENDING_VERIFICATION ] : 0;

		$quotes_url = class_exists( 'Penalis_Daily_Quotes_Admin' )
			? admin_url( 'admin.php?page=' . Penalis_Daily_Quotes_Admin::PAGE_SLUG )
			: admin_url( 'admin.php?page=' . Penalis_Admin::MENU_SLUG );
		?>
		<div class="pn-dw-grid">
			<a
				href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_PENDING_REVIEW ) ); ?>"
				class="pn-dw-kpi <?php echo $pending_review_count > 0 ? 'pn-dw-kpi--warn' : ''; ?>"
			>
				<span class="pn-dw-kpi__label">Menunggu Review</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $pending_review_count ) ); ?></span>
			</a>

			<a
				href="<?php echo esc_url( Penalis_Editorial_Admin::list_url( Penalis_Editorial_Policy::STATE_CHANGES_REQUESTED ) ); ?>"
				class="pn-dw-kpi"
			>
				<span class="pn-dw-kpi__label">Perlu Revisi</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $changes_requested_count ) ); ?></span>
			</a>

			<a
				href="<?php echo esc_url( Penalis_Admin::writers_url( array( 'status' => Penalis_Policy::STATUS_ACTIVE ) ) ); ?>"
				class="pn-dw-kpi"
			>
				<span class="pn-dw-kpi__label">Penulis Aktif</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $active_writer_count ) ); ?></span>
				<?php if ( $pending_verification_count > 0 ) : ?>
					<span class="pn-dw-kpi__sub"><?php echo esc_html( number_format_i18n( $pending_verification_count ) ); ?> belum verifikasi</span>
				<?php endif; ?>
			</a>

			<a href="<?php echo esc_url( $quotes_url ); ?>" class="pn-dw-kpi">
				<span class="pn-dw-kpi__label">#KalimatHariIni</span>
				<span class="pn-dw-kpi__val"><?php echo esc_html( number_format_i18n( $active_quotes ) ); ?></span>
				<span class="pn-dw-kpi__sub">Aktif 24 jam</span>
			</a>
		</div>

		<p class="pn-dw-head">
			<span>Antrean Review Terbaru</span>
			<?php if ( $pending_review_count > 0 ) : ?>
				<a href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>">Lihat semua &rarr;</a>
			<?php endif; ?>
		</p>

		<?php if ( empty( $pending_posts ) ) : ?>
			<p class="pn-dw-empty">Semua karya tulis sudah direview. Tidak ada antrean saat ini.</p>
		<?php else : ?>
			<ul class="pn-dw-list">
				<?php foreach ( $pending_posts as $post ) : ?>
					<?php
					$author     = get_userdata( (int) $post->post_author );
					$submitted  = Penalis_Editorial_Workflow::get_submitted_at( $post );
					$detail_url = Penalis_Editorial_Admin::detail_url( (int) $post->ID );
					?>
					<li class="pn-dw-item">
						<div class="pn-dw-item__main">
							<a class="pn-dw-item__title" href="<?php echo esc_url( $detail_url ); ?>">
								<?php echo esc_html( '' !== $post->post_title ? $post->post_title : '(tanpa judul)' ); ?>
							</a>
							<span class="pn-dw-item__meta">
								<?php
								echo esc_html(
									sprintf(
										'%1$s · %2$s',
										$author ? $author->display_name : 'Penulis tidak ditemukan',
										$submitted > 0
											? Penalis_Datetime::format( $submitted, 'j M Y H:i' )
											: Penalis_Datetime::format_local( $post->post_modified, 'j M Y H:i' )
									)
								);
								?>
							</span>
						</div>
						<a class="button button-small" href="<?php echo esc_url( $detail_url ); ?>">Review</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<div class="pn-dw-foot">
			<a href="<?php echo esc_url( Penalis_Editorial_Admin::list_url() ); ?>">Review Karya Tulis</a>
			<a href="<?php echo esc_url( Penalis_Admin::writers_url() ); ?>">Penulis Penalis</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Penalis_Admin::MENU_SLUG ) ); ?>">Ringkasan Lengkap &rarr;</a>
		</div>
		<?php
	}
}
