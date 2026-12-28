<?php
/**
 * WP-CLI commands for standalone avatar diagnostics and legacy Media Library migration.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Penalis standalone avatars via WP-CLI (`wp penalis avatar`).
 */
final class Penalis_Avatar_Cli {

	/**
	 * Show a summary of avatar storage across all users and the site default.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (table, json, yaml).
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp penalis avatar status
	 *     wp penalis avatar status --format=json
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 * @return void
	 */
	public function status( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI command signature.
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$stats  = Penalis_Avatar::storage_status();

		$rows = array(
			array(
				'metric' => 'total_users',
				'value'  => (string) $stats['total_users'],
			),
			array(
				'metric' => 'standalone_ok',
				'value'  => (string) $stats['standalone_ok'],
			),
			array(
				'metric' => 'standalone_missing',
				'value'  => (string) $stats['standalone_missing'],
			),
			array(
				'metric' => 'legacy_users',
				'value'  => (string) $stats['legacy_users'],
			),
			array(
				'metric' => 'no_avatar',
				'value'  => (string) $stats['no_avatar'],
			),
			array(
				'metric' => 'default_mode',
				'value'  => (string) $stats['default_mode'],
			),
			array(
				'metric' => 'default_file',
				'value'  => '' !== $stats['default_file'] ? $stats['default_file'] : '-',
			),
			array(
				'metric' => 'default_legacy_id',
				'value'  => (string) $stats['default_legacy_id'],
			),
		);

		WP_CLI\Utils\format_items( $format, $rows, array( 'metric', 'value' ) );
	}

	/**
	 * Migrate legacy Media Library user avatars (and optionally site default) to `penalis-avatars/`.
	 *
	 * Non-destructive: never deletes WordPress Media Library attachments or R2 objects.
	 * Run as the web-server user (`sudo -u www-data wp ...`) on production so newly created
	 * files match PHP-FPM ownership.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Preview which accounts and attachments would be migrated without modifying files or DB.
	 *
	 * [--user-id=<id>]
	 * : Migrate only a single user ID (useful for canary testing).
	 *
	 * [--limit=<n>]
	 * : Maximum number of legacy users to process in this run (0 = no limit).
	 * ---
	 * default: 0
	 * ---
	 *
	 * [--include-default]
	 * : Also migrate legacy `penalis_default_avatar_id` into `penalis-avatars/default-*.jpg`.
	 *
	 * [--manifest=<path>]
	 * : Optional JSON output path recording each migrated user and legacy attachment ID for audit/rollback.
	 *
	 * ## EXAMPLES
	 *
	 *     wp penalis avatar migrate-legacy --dry-run --include-default
	 *     wp penalis avatar migrate-legacy --user-id=1
	 *     sudo -u www-data wp penalis avatar migrate-legacy --include-default --manifest=/tmp/avatar-migration.json
	 *
	 * @subcommand migrate-legacy
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 * @return void
	 */
	public function migrate_legacy( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI command signature.
		$dry_run         = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$include_default = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'include-default', false );
		$target_user_id  = isset( $assoc_args['user-id'] ) ? absint( $assoc_args['user-id'] ) : 0;
		$limit           = isset( $assoc_args['limit'] ) ? absint( $assoc_args['limit'] ) : 0;
		$manifest_path   = isset( $assoc_args['manifest'] ) ? (string) $assoc_args['manifest'] : '';

		if ( ! $dry_run && function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			WP_CLI::warning( 'Running as root. On production, prefer `sudo -u www-data wp ...` so file ownership matches PHP-FPM.' );
		}

		// Capture legacy default ID before migrating it so users pointing to the same
		// attachment (e.g., default-avatar.webp) are detached instead of duplicated.
		$legacy_default_id = Penalis_Avatar::default_avatar_id();

		$manifest = array(
			'generated_at' => gmdate( 'c' ),
			'dry_run'      => $dry_run,
			'default'      => null,
			'users'        => array(),
		);

		$counts = array(
			'migrated'         => 0,
			'detached_default' => 0,
			'dry_run'          => 0,
			'skipped'          => 0,
			'error'            => 0,
		);

		if ( $include_default ) {
			$default_res         = Penalis_Avatar::migrate_legacy_default( $dry_run );
			$manifest['default'] = $default_res;

			if ( 'error' === $default_res['status'] ) {
				WP_CLI::warning( sprintf( '[default] %s', $default_res['message'] ) );
			} else {
				WP_CLI::log( sprintf( '[default] %s (%s)', $default_res['status'], $default_res['message'] ) );
			}
		}

		$user_ids = $this->resolve_target_user_ids( $target_user_id, $limit );

		foreach ( $user_ids as $uid ) {
			$res = Penalis_Avatar::migrate_legacy_user( $uid, $dry_run, $legacy_default_id );

			if ( isset( $counts[ $res['status'] ] ) ) {
				++$counts[ $res['status'] ];
			}

			if ( 'skipped' !== $res['status'] ) {
				$manifest['users'][] = $res;
			}

			if ( 'error' === $res['status'] ) {
				WP_CLI::warning( sprintf( '[user #%d] %s', $uid, $res['message'] ) );
			} elseif ( 'skipped' !== $res['status'] ) {
				WP_CLI::log( sprintf( '[user #%d] %s — %s', $uid, $res['status'], $res['message'] ) );
			}
		}

		if ( '' !== $manifest_path ) {
			$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Explicit user-supplied CLI manifest output path.
			if ( is_string( $json ) && false !== file_put_contents( $manifest_path, $json . "\n" ) ) {
				WP_CLI::log( sprintf( 'Manifest written to %s', $manifest_path ) );
			} else {
				WP_CLI::warning( sprintf( 'Failed to write manifest to %s', $manifest_path ) );
			}
		}

		if ( $dry_run ) {
			WP_CLI::success(
				sprintf(
					'Dry run complete: %d matched, %d skipped, %d errors.',
					$counts['dry_run'],
					$counts['skipped'],
					$counts['error']
				)
			);
			return;
		}

		$summary = sprintf(
			'Migration complete: %d migrated, %d detached_default, %d skipped, %d errors.',
			$counts['migrated'],
			$counts['detached_default'],
			$counts['skipped'],
			$counts['error']
		);

		if ( $counts['error'] > 0 ) {
			WP_CLI::warning( $summary );
		} else {
			WP_CLI::success( $summary );
		}
	}

	/**
	 * Permanently delete migrated legacy avatar attachments from Media Library (and R2 via Penalis Media).
	 *
	 * Reads the exact attachment IDs recorded in a `migrate-legacy` JSON manifest and runs
	 * multi-layer safety guards (`Penalis_Media_Usage::inspect()`, site branding assets, image check)
	 * before deleting each attachment with `wp_delete_attachment( $id, true )`.
	 *
	 * ## OPTIONS
	 *
	 * --manifest=<path>
	 * : Path to the JSON manifest written by `wp penalis avatar migrate-legacy --manifest=...`.
	 *
	 * [--dry-run]
	 * : Verify every attachment in the manifest without deleting anything.
	 *
	 * [--limit=<n>]
	 * : Maximum number of unique attachment IDs to process in this run (0 = no limit).
	 * ---
	 * default: 0
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     sudo -u www-data wp penalis avatar prune-legacy-media --manifest=/var/www/penalis/backups/avatar-migration.json --dry-run
	 *     sudo -u www-data wp penalis avatar prune-legacy-media --manifest=/var/www/penalis/backups/avatar-migration.json
	 *
	 * @subcommand prune-legacy-media
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 * @return void
	 */
	public function prune_legacy_media( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI command signature.
		$manifest_path = isset( $assoc_args['manifest'] ) ? (string) $assoc_args['manifest'] : '';
		$dry_run       = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$limit         = isset( $assoc_args['limit'] ) ? absint( $assoc_args['limit'] ) : 0;

		if ( '' === $manifest_path || ! is_file( $manifest_path ) || ! is_readable( $manifest_path ) ) {
			WP_CLI::error( sprintf( 'Manifest file not found or unreadable: %s', $manifest_path ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local CLI manifest JSON file.
		$raw     = file_get_contents( $manifest_path );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $decoded ) ) {
			WP_CLI::error( sprintf( 'Invalid JSON manifest: %s', $manifest_path ) );
		}

		$attachment_ids = Penalis_Avatar::extract_manifest_attachment_ids( $decoded );
		if ( empty( $attachment_ids ) ) {
			WP_CLI::success( 'No attachment IDs found in manifest.' );
			return;
		}

		if ( $limit > 0 ) {
			$attachment_ids = array_slice( $attachment_ids, 0, $limit );
		}

		if ( ! $dry_run && function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			WP_CLI::warning( 'Running as root. On production, prefer `sudo -u www-data wp ...`.' );
		}

		$eligible = 0;
		$deleted  = 0;
		$skipped  = 0;
		$errors   = 0;

		foreach ( $attachment_ids as $att_id ) {
			$check      = Penalis_Avatar::inspect_prune_candidate( $att_id );
			$file_label = '' !== $check['file'] ? $check['file'] : '(no file meta)';

			if ( ! $check['eligible'] ) {
				++$skipped;
				WP_CLI::warning( sprintf( '[att #%d] skipped (%s) — %s', $att_id, $file_label, $check['reason'] ) );
				continue;
			}

			if ( $dry_run ) {
				++$eligible;
				WP_CLI::log( sprintf( '[att #%d] eligible — %s', $att_id, $file_label ) );
				continue;
			}

			$result = wp_delete_attachment( $att_id, true );
			if ( false === $result || null === $result ) {
				++$errors;
				WP_CLI::warning( sprintf( '[att #%d] delete failed — %s', $att_id, $file_label ) );
				continue;
			}

			++$deleted;
			WP_CLI::log( sprintf( '[att #%d] deleted — %s', $att_id, $file_label ) );
		}

		if ( $dry_run ) {
			WP_CLI::success(
				sprintf(
					'Dry run complete: %d eligible, %d skipped, %d total in manifest.',
					$eligible,
					$skipped,
					count( $attachment_ids )
				)
			);
			return;
		}

		$summary = sprintf(
			'Prune complete: %d deleted, %d skipped, %d errors.',
			$deleted,
			$skipped,
			$errors
		);

		if ( $errors > 0 ) {
			WP_CLI::warning( $summary );
		} else {
			WP_CLI::success( $summary );
		}
	}

	/**
	 * Resolve user IDs to process for legacy migration.
	 *
	 * @param int $target_user_id Specific user ID, or 0 for all legacy users.
	 * @param int $limit          Maximum users to return (0 = unlimited).
	 * @return int[]
	 */
	private function resolve_target_user_ids( $target_user_id, $limit ) {
		if ( $target_user_id > 0 ) {
			return array( $target_user_id );
		}

		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->usermeta ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WP-CLI batch migration scan.
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND CAST(meta_value AS UNSIGNED) > 0 ORDER BY user_id ASC",
					Penalis_Avatar::META_LEGACY_ID
				)
			);
			$ids  = array_values( array_filter( array_map( 'intval', (array) $rows ) ) );
		} else {
			$ids = array();
			foreach ( get_users( array( 'fields' => 'ID' ) ) as $uid ) {
				$uid = (int) $uid;
				if ( Penalis_Avatar::get_id( $uid ) > 0 ) {
					$ids[] = $uid;
				}
			}
		}

		if ( $limit > 0 ) {
			$ids = array_slice( $ids, 0, $limit );
		}

		return $ids;
	}
}
