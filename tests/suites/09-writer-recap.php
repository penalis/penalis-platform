<?php
/**
 * Suite 09: Penalis Wrapped (writer recap) config, aggregation, and persona rules.
 *
 * @package Penalis_Platform
 */

penalis_reset();

// 1. Config defaults, clamping, and frontend exposure.
$defaults = Penalis_Config::general_defaults();
penalis_same( false, $defaults['wrapped_enabled'], 'Penalis Wrapped defaults to disabled until enabled by admin' );
penalis_assert(
	$defaults['wrapped_year'] >= 2021 && $defaults['wrapped_year'] <= 2100,
	'Penalis Wrapped default year is within valid bounds'
);

$sanitized = Penalis_Config::sanitize_general(
	array(
		'wrapped_enabled' => true,
		'wrapped_year'    => 2026,
	)
);
penalis_same( true, $sanitized['wrapped_enabled'], 'sanitize_general preserves wrapped_enabled=true' );
penalis_same( 2026, $sanitized['wrapped_year'], 'sanitize_general preserves valid wrapped_year' );

$clamped_low = Penalis_Config::sanitize_general(
	array(
		'wrapped_year' => 1999,
	)
);
penalis_same( 2021, $clamped_low['wrapped_year'], 'sanitize_general clamps wrapped_year lower bound to 2021' );

$clamped_high = Penalis_Config::sanitize_general(
	array(
		'wrapped_year' => 2999,
	)
);
penalis_same( 2100, $clamped_high['wrapped_year'], 'sanitize_general clamps wrapped_year upper bound to 2100' );

update_option(
	Penalis_Config::OPTION_GENERAL,
	array(
		'wrapped_enabled' => true,
		'wrapped_year'    => 2026,
	)
);
$frontend_cfg = Penalis_Config::frontend_config();
penalis_same( true, $frontend_cfg['wrappedEnabled'], 'frontend_config exposes wrappedEnabled' );
penalis_same( 2026, $frontend_cfg['wrappedYear'], 'frontend_config exposes wrappedYear' );
penalis_same( true, Penalis_Writer_Recap::is_enabled(), 'Penalis_Writer_Recap::is_enabled reflects config' );
penalis_same( 2026, Penalis_Writer_Recap::active_year(), 'Penalis_Writer_Recap::active_year reflects config' );

// 2. Word count & reading/book-page estimates.
penalis_same( 0, Penalis_Writer_Recap::count_words( '' ), 'Empty HTML has 0 words' );
penalis_same( 6, Penalis_Writer_Recap::count_words( '<p>Hujan turun<br>di beranda</p><p>malam ini.</p>' ), 'Word count splits on block and br boundaries' );
penalis_same( 0, Penalis_Writer_Recap::estimate_book_pages( 0 ), '0 words estimates 0 book pages' );
penalis_same( 1, Penalis_Writer_Recap::estimate_book_pages( 80 ), 'Short positive word count rounds up to minimum 1 page' );
penalis_same( 4, Penalis_Writer_Recap::estimate_book_pages( 1000 ), '1000 words estimates 4 book pages' );
penalis_same( 0, Penalis_Writer_Recap::estimate_reading_minutes( 0 ), '0 words estimates 0 reading minutes' );
penalis_same( 5, Penalis_Writer_Recap::estimate_reading_minutes( 1000 ), '1000 words estimates 5 reading minutes' );

// 3. Empty state (0 posts in year).
$empty = Penalis_Writer_Recap::build_summary(
	array(),
	2026,
	array(
		'displayName' => 'Penulis Baru',
		'username'    => 'penulisbaru',
	)
);
penalis_same( 2026, $empty['year'], 'Empty recap preserves year' );
penalis_same( 'Penalis Wrapped 2026', $empty['title'], 'Recap title uses Penalis Wrapped {year}' );
penalis_same( false, $empty['hasPosts'], 'Empty recap has hasPosts=false' );
penalis_same( 0, $empty['totals']['posts'], 'Empty recap has 0 posts' );
penalis_same( 0, $empty['totals']['activeMonths'], 'Empty recap has 0 active months' );
penalis_same( 12, count( $empty['monthly'] ), 'Empty recap still returns 12 monthly buckets' );
penalis_same( null, $empty['peakMonth'], 'Empty recap has null peakMonth' );
penalis_same( null, $empty['topPost'], 'Empty recap has null topPost' );
penalis_same( '', $empty['persona']['title'], 'Empty recap has empty persona title' );

// 4. Single-post writer (1 post in year) — still eligible for slides & share card.
$single = Penalis_Writer_Recap::build_summary(
	array(
		array(
			'id'         => 101,
			'title'      => 'Senja di Stasiun',
			'url'        => 'https://penalis.com/senja-di-stasiun/',
			'date'       => '2026-07-14 10:00:00',
			'month'      => 7,
			'words'      => 140,
			'views'      => 512,
			'likes'      => 19,
			'excerpt'    => 'Kereta terakhir berangkat tanpa menunggu.',
			'tags'       => array( 'Puisi' ),
			'categories' => array( 'Sastra' ),
		),
	),
	2026,
	array(
		'displayName' => 'Raka',
		'username'    => 'raka',
		'isVerified'  => true,
	)
);
penalis_same( true, $single['hasPosts'], 'Single-post writer has hasPosts=true' );
penalis_same( 1, $single['totals']['posts'], 'Single-post writer has 1 post' );
penalis_same( 1, $single['totals']['activeMonths'], 'Single-post writer has 1 active month' );
penalis_same( 7, $single['peakMonth']['month'], 'Single-post writer peakMonth matches post month' );
penalis_same( 'Juli', $single['peakMonth']['fullLabel'], 'Single-post writer peakMonth fullLabel is Juli' );
penalis_same( 101, $single['firstPost']['id'], 'Single-post firstPost matches' );
penalis_same( 101, $single['latestPost']['id'], 'Single-post latestPost matches' );
penalis_same( 101, $single['topPost']['id'], 'Single-post topPost matches' );
penalis_same( 'Puitis Abis di Penalis', $single['persona']['title'], 'Single poetry post resolves Puitis Abis di Penalis persona' );
penalis_same( true, $single['writer']['isVerified'], 'Writer verified flag is preserved' );

// 5. Multi-post writer across 6 months (consistency persona + ranking + top 3 tags).
$multi_items = array();
$months      = array( 2, 4, 6, 7, 7, 9, 11 );
foreach ( $months as $idx => $month_num ) {
	$multi_items[] = array(
		'id'         => 200 + $idx,
		'title'      => 'Karya ' . ( $idx + 1 ),
		'url'        => 'https://penalis.com/karya-' . ( $idx + 1 ) . '/',
		'date'       => sprintf( '2026-%02d-10 08:00:00', $month_num ),
		'month'      => $month_num,
		'words'      => 300,
		'views'      => 3 === $idx ? 2500 : 400,
		'likes'      => 3 === $idx ? 90 : 10,
		'excerpt'    => 'Cuplikan karya ' . ( $idx + 1 ),
		'tags'       => $idx < 4 ? array( 'Cerpen', 'Prosa', 'Fiksi', 'Reflektif' ) : array( 'Cerpen', 'Esai' ),
		'categories' => array( 'Sastra' ),
	);
}
$multi = Penalis_Writer_Recap::build_summary( $multi_items, 2026 );
penalis_same( 7, $multi['totals']['posts'], 'Multi-post total posts count is 7' );
penalis_same( 2100, $multi['totals']['words'], 'Multi-post total words is 2100' );
penalis_same( 4900, $multi['totals']['views'], 'Multi-post total views sums accurately' );
penalis_same( 150, $multi['totals']['likes'], 'Multi-post total likes sums accurately' );
penalis_same( 6, $multi['totals']['activeMonths'], 'Multi-post activeMonths counts 6 distinct months' );
penalis_same( 7, $multi['peakMonth']['month'], 'Peak month is July with 2 posts' );
penalis_same( 2, $multi['peakMonth']['posts'], 'Peak month post count is 2' );
penalis_same( 203, $multi['topPost']['id'], 'Top post is selected by highest views' );
penalis_same( 3, count( $multi['topTags'] ), 'topTags is capped at 3 entries' );
penalis_same( 'Cerpen', $multi['topTags'][0]['name'], 'Most frequent tag ranks first' );
penalis_same( 7, $multi['topTags'][0]['count'], 'Most frequent tag count is 7' );
penalis_same( 'Konsisten Nulis di Penalis', $multi['persona']['title'], '6+ active months resolves Konsisten Nulis di Penalis persona' );

// 6. Persona checks for Cerpen, Esai, untagged debut, and fallback character image.
$fiction_persona = Penalis_Writer_Recap::resolve_persona( 3, 2, array( array( 'name' => 'Cerpen', 'count' => 3 ) ), array() );
penalis_same( 'Suka Cerita di Penalis', $fiction_persona['title'], 'Cerpen dominant tag resolves Suka Cerita di Penalis' );
penalis_same( 'penutur-kisah', $fiction_persona['slug'], 'Cerpen persona slug matches' );
penalis_assert( false !== strpos( $fiction_persona['imageUrl'], 'assets/images/wrapped/penutur-kisah.webp' ), 'Cerpen persona resolves penutur-kisah.webp URL' );

$essay_persona = Penalis_Writer_Recap::resolve_persona( 3, 2, array( array( 'name' => 'Esai', 'count' => 3 ) ), array() );
penalis_same( 'Sang Inspirator di Penalis', $essay_persona['title'], 'Esai dominant tag resolves Sang Inspirator di Penalis' );
penalis_assert( false !== strpos( $essay_persona['imageUrl'], 'assets/images/wrapped/pencatat-gagasan.webp' ), 'Esai persona resolves pencatat-gagasan.webp URL' );

$debut_persona = Penalis_Writer_Recap::resolve_persona( 1, 1, array(), array( array( 'name' => 'Sastra', 'count' => 1 ) ) );
penalis_same( 'Suara Baru di Penalis', $debut_persona['title'], 'Untagged debut post resolves Suara Baru di Penalis' );
penalis_assert( false !== strpos( $debut_persona['imageUrl'], 'assets/images/wrapped/suara-baru.webp' ), 'Debut persona resolves suara-baru.webp URL' );

$fallback_persona = Penalis_Writer_Recap::resolve_persona( 4, 2, array( array( 'name' => 'Musik', 'count' => 4 ) ), array() );
penalis_same( 'penulis-penalis', $fallback_persona['slug'], 'Fallback persona slug is penulis-penalis' );
penalis_assert( false !== strpos( $fallback_persona['imageUrl'], 'assets/images/wrapped/pencatat-gagasan.webp' ), 'Fallback persona reuses pencatat-gagasan.webp character' );

// 7. REST endpoint returns 404 when feature is disabled.
update_option(
	Penalis_Config::OPTION_GENERAL,
	array(
		'wrapped_enabled' => false,
		'wrapped_year'    => 2026,
	)
);
$disabled_res = Penalis_Rest_Community_Controller::handle_my_recap();
penalis_assert( is_wp_error( $disabled_res ), 'handle_my_recap returns WP_Error when disabled' );
penalis_same( 'penalis_wrapped_disabled', $disabled_res->get_error_code(), 'Disabled recap error code matches' );
