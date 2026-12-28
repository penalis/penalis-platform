<?php
/**
 * Standalone profile photo storage and built-in WordPress avatar provider.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores cropped profile photos in a dedicated uploads subfolder (`penalis-avatars/`)
 * so the WordPress Media Library stays reserved for article assets.
 *
 * Legacy accounts that already have an attachment ID stored in `_penalis_legacy_avatar_id`
 * continue to resolve that attachment as a read-only fallback until migrated.
 * Replacing or clearing an avatar detaches the legacy meta without ever deleting
 * Media Library attachments, while immediately removing the superseded derived file
 * inside `penalis-avatars/` so storage stays at one file per user (plus one optional
 * site-wide default avatar file).
 */
final class Penalis_Avatar {

	/**
	 * User meta key storing the standalone avatar filename inside `penalis-avatars/`.
	 */
	public const META_FILE = '_penalis_avatar_file';

	/**
	 * Penalis-owned user meta key storing a legacy Media Library attachment ID.
	 */
	public const META_LEGACY_ID = '_penalis_legacy_avatar_id';

	/**
	 * Option storing the standalone site-wide default avatar filename inside `penalis-avatars/`.
	 */
	public const OPTION_DEFAULT_AVATAR_FILE = 'penalis_default_avatar_file';

	/**
	 * Legacy option storing a Media Library attachment ID for the site-wide default avatar.
	 *
	 * Kept as a read-only fallback until migrated to `penalis_default_avatar_file`.
	 */
	public const OPTION_DEFAULT_AVATAR_ID = 'penalis_default_avatar_id';

	/**
	 * Uploads subfolder dedicated to cropped profile photos.
	 */
	public const SUBDIR = 'penalis-avatars';

	/**
	 * Target square output dimension in pixels (matches `CROP_OUTPUT_SIZE`).
	 */
	public const OUTPUT_SIZE = 256;

	/**
	 * JPEG output quality (0-100).
	 */
	public const OUTPUT_QUALITY = 85;

	/**
	 * Maximum accepted upload size in bytes (5 MiB).
	 */
	public const MAX_FILE_SIZE = 5242880;

	/**
	 * Whether a filename matches the strict server-generated standalone user pattern.
	 *
	 * Only basenames matching `u{user_id}-{12-hex}.jpg` are ever read or deleted,
	 * preventing path traversal and arbitrary file operations.
	 *
	 * @param mixed $filename Candidate filename.
	 * @return bool
	 */
	public static function is_valid_filename( $filename ) {
		return is_string( $filename ) && 1 === preg_match( '/^u[0-9]+-[a-f0-9]{12}\.jpg$/', $filename );
	}

	/**
	 * Whether a filename matches the strict server-generated site default pattern.
	 *
	 * Only basenames matching `default-{12-hex}.jpg` are ever read or deleted.
	 *
	 * @param mixed $filename Candidate filename.
	 * @return bool
	 */
	public static function is_valid_default_filename( $filename ) {
		return is_string( $filename ) && 1 === preg_match( '/^default-[a-f0-9]{12}\.jpg$/', $filename );
	}

	/**
	 * Effective maximum upload size in bytes.
	 *
	 * @return int
	 */
	public static function max_file_size() {
		$configured = class_exists( 'Penalis_Config' )
			? (int) Penalis_Config::account()['avatar_max_mb'] * 1024 * 1024
			: self::MAX_FILE_SIZE;

		if ( function_exists( 'wp_max_upload_size' ) ) {
			$wp_max = (int) wp_max_upload_size();
			if ( $wp_max > 0 && $wp_max < $configured ) {
				return $wp_max;
			}
		}

		return $configured;
	}

	/**
	 * Resolve the dedicated avatar storage directory path and public URL.
	 *
	 * @return array{path:string,url:string}|WP_Error
	 */
	public static function storage_dir() {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return new WP_Error(
				'penalis_avatar_storage_unavailable',
				'Direktori penyimpanan foto profil tidak tersedia.',
				array( 'status' => 500 )
			);
		}

		return array(
			'path' => untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::SUBDIR,
			'url'  => untrailingslashit( (string) $uploads['baseurl'] ) . '/' . self::SUBDIR,
		);
	}

	/**
	 * Ensure the dedicated avatar subfolder exists and is hardened against
	 * directory listing and PHP execution.
	 *
	 * @return array{path:string,url:string}|WP_Error
	 */
	public static function ensure_storage_dir() {
		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		if ( ! is_dir( $dir['path'] ) && ! wp_mkdir_p( $dir['path'] ) ) {
			return new WP_Error(
				'penalis_avatar_storage_unavailable',
				'Direktori penyimpanan foto profil tidak dapat dibuat.',
				array( 'status' => 500 )
			);
		}

		$index_file = $dir['path'] . '/index.php';
		if ( ! file_exists( $index_file ) && is_writable( $dir['path'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Checking dedicated uploads subfolder before writing guard files.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing static directory index guard inside uploads.
			file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}

		$htaccess_file = $dir['path'] . '/.htaccess';
		if ( ! file_exists( $htaccess_file ) && is_writable( $dir['path'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Checking dedicated uploads subfolder before writing guard files.
			$rules  = "Options -Indexes\n";
			$rules .= "<FilesMatch \"\\.(?:php|phtml|phar|php[3-8])$\">\n";
			$rules .= "\t<IfModule mod_authz_core.c>\n";
			$rules .= "\t\tRequire all denied\n";
			$rules .= "\t</IfModule>\n";
			$rules .= "\t<IfModule !mod_authz_core.c>\n";
			$rules .= "\t\tOrder allow,deny\n";
			$rules .= "\t\tDeny from all\n";
			$rules .= "\t</IfModule>\n";
			$rules .= "</FilesMatch>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing static security guard inside uploads.
			file_put_contents( $htaccess_file, $rules );
		}

		return $dir;
	}

	/**
	 * Stored standalone avatar filename for a user, or an empty string when none.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_file( $user_id ) {
		$value = get_user_meta( (int) $user_id, self::META_FILE, true );

		return self::is_valid_filename( $value ) ? $value : '';
	}

	/**
	 * Absolute path to the user's standalone avatar file when it exists on disk.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_file_path( $user_id ) {
		$filename = self::get_file( $user_id );
		if ( '' === $filename ) {
			return '';
		}

		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return '';
		}

		$path = $dir['path'] . '/' . $filename;

		return is_file( $path ) && is_readable( $path ) ? $path : '';
	}

	/**
	 * Public URL to the user's standalone avatar file when it exists on disk.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function get_file_url( $user_id ) {
		$filename = self::get_file( $user_id );
		if ( '' === $filename ) {
			return '';
		}

		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return '';
		}

		$path = $dir['path'] . '/' . $filename;
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		return $dir['url'] . '/' . $filename;
	}

	/**
	 * Stored standalone site default avatar filename, or an empty string when none.
	 *
	 * @return string
	 */
	public static function get_default_file() {
		$value = get_option( self::OPTION_DEFAULT_AVATAR_FILE, '' );

		return self::is_valid_default_filename( $value ) ? $value : '';
	}

	/**
	 * Absolute path to the standalone site default avatar file when it exists on disk.
	 *
	 * @return string
	 */
	public static function get_default_file_path() {
		$filename = self::get_default_file();
		if ( '' === $filename ) {
			return '';
		}

		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return '';
		}

		$path = $dir['path'] . '/' . $filename;

		return is_file( $path ) && is_readable( $path ) ? $path : '';
	}

	/**
	 * Public URL to the standalone site default avatar file when it exists on disk.
	 *
	 * @return string
	 */
	public static function get_default_file_url() {
		$filename = self::get_default_file();
		if ( '' === $filename ) {
			return '';
		}

		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return '';
		}

		$path = $dir['path'] . '/' . $filename;
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		return $dir['url'] . '/' . $filename;
	}

	/**
	 * Whether the site currently has a configured default avatar (standalone or legacy).
	 *
	 * @return bool
	 */
	public static function has_default_avatar() {
		return '' !== self::get_default_file_path() || self::default_avatar_id() > 0;
	}

	/**
	 * Public URL to the configured site default avatar (standalone preferred, legacy fallback).
	 *
	 * @param int $size Requested square size in pixels for legacy attachment fallback.
	 * @return string
	 */
	public static function default_avatar_url( $size = 96 ) {
		$standalone_url = self::get_default_file_url();
		if ( '' !== $standalone_url ) {
			return $standalone_url;
		}

		$attachment_id = self::default_avatar_id();
		if ( $attachment_id <= 0 ) {
			return '';
		}

		$image = self::image_src( $attachment_id, max( 1, (int) $size ) );

		return $image && ! empty( $image[0] ) ? (string) $image[0] : '';
	}

	/**
	 * Legacy attachment-based avatar ID, if the user still uses one.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function get_id( $user_id ) {
		$user_id   = (int) $user_id;
		$protected = get_user_meta( $user_id, self::META_LEGACY_ID, true );

		return is_numeric( $protected ) && (int) $protected > 0 ? (int) $protected : 0;
	}

	/**
	 * Whether the user currently has a custom profile photo (standalone or legacy).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function has_avatar( $user_id ) {
		$user_id = (int) $user_id;

		if ( '' !== self::get_file_path( $user_id ) ) {
			return true;
		}

		$attachment_id = self::get_id( $user_id );

		return $attachment_id > 0 && wp_attachment_is_image( $attachment_id );
	}

	/**
	 * Public avatar URL resolved through WordPress's avatar pipeline.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Square size in pixels.
	 * @return string
	 */
	public static function get_url( $user_id, $size = 96 ) {
		return (string) get_avatar_url( (int) $user_id, array( 'size' => (int) $size ) );
	}

	/**
	 * Validate, re-encode, and store an uploaded profile photo in `penalis-avatars/`.
	 *
	 * Follows a safe write-new -> update-meta -> delete-old sequence so a failure
	 * mid-upload never leaves the user without their previous photo. Any legacy
	 * attachment meta is detached without deleting the Media Library attachment.
	 *
	 * @param int                 $user_id User ID.
	 * @param array<string,mixed> $file    Uploaded file entry (from `$_FILES`).
	 * @return string|WP_Error Stored filename on success.
	 */
	public static function upload( $user_id, $file ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error(
				'penalis_avatar_invalid_user',
				'Akun pengguna tidak ditemukan.',
				array( 'status' => 400 )
			);
		}

		$tmp = self::validate_uploaded_file( $file );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$dir = self::ensure_storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$filename = self::generate_filename( 'u' . $user_id, $dir['path'] );
		if ( is_wp_error( $filename ) ) {
			return $filename;
		}

		$dest  = $dir['path'] . '/' . $filename;
		$saved = self::process_and_save_image( $tmp, $dest, true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$previous_file = self::get_file( $user_id );
		$updated       = update_user_meta( $user_id, self::META_FILE, $filename );

		// Verify the DB write succeeded before detaching legacy meta or removing
		// the previous file. Re-reading disambiguates a real DB failure from a
		// no-op false return when the stored value is unchanged.
		if ( false === $updated && self::get_file( $user_id ) !== $filename ) {
			self::delete_standalone_file( $filename );

			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		// Detach any legacy attachment ID without touching the Media Library attachment.
		delete_user_meta( $user_id, self::META_LEGACY_ID );

		// Immediately remove the superseded derived avatar file so each user keeps one file.
		if ( '' !== $previous_file && $previous_file !== $filename ) {
			self::delete_standalone_file( $previous_file );
		}

		return $filename;
	}

	/**
	 * Validate, re-encode, and store the site-wide default avatar in `penalis-avatars/`.
	 *
	 * Follows a safe write-new -> update-option -> delete-old sequence and detaches
	 * any legacy `penalis_default_avatar_id` without deleting Media Library attachments.
	 *
	 * @param array<string,mixed> $file Uploaded file entry (from `$_FILES`).
	 * @return string|WP_Error Stored filename on success.
	 */
	public static function upload_default( $file ) {
		$tmp = self::validate_uploaded_file( $file );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$dir = self::ensure_storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$filename = self::generate_filename( 'default', $dir['path'] );
		if ( is_wp_error( $filename ) ) {
			return $filename;
		}

		$dest  = $dir['path'] . '/' . $filename;
		$saved = self::process_and_save_image( $tmp, $dest, true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$previous_file = self::get_default_file();
		$updated       = update_option( self::OPTION_DEFAULT_AVATAR_FILE, $filename, false );

		if ( false === $updated && self::get_default_file() !== $filename ) {
			self::delete_standalone_file( $filename );

			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil bawaan tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		update_option( self::OPTION_DEFAULT_AVATAR_ID, '0', false );

		if ( '' !== $previous_file && $previous_file !== $filename ) {
			self::delete_standalone_file( $previous_file );
		}

		return $filename;
	}

	/**
	 * Remove the site-wide default avatar.
	 *
	 * Deletes the standalone default file in `penalis-avatars/` immediately and
	 * detaches any legacy Media Library attachment ID without deleting the attachment.
	 *
	 * @return void
	 */
	public static function clear_default() {
		$previous_file = self::get_default_file();

		delete_option( self::OPTION_DEFAULT_AVATAR_FILE );
		update_option( self::OPTION_DEFAULT_AVATAR_ID, '0', false );

		if ( '' !== $previous_file ) {
			self::delete_standalone_file( $previous_file );
		}
	}

	/**
	 * Validate a PHP `$_FILES` entry and return its readable temporary file path.
	 *
	 * @param mixed $file Uploaded file entry.
	 * @return string|WP_Error
	 */
	private static function validate_uploaded_file( $file ) {
		if ( ! is_array( $file ) ) {
			return new WP_Error(
				'penalis_avatar_missing',
				'Pilih gambar untuk foto profil kamu.',
				array( 'status' => 400 )
			);
		}

		$upload_error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $upload_error ) {
			if ( UPLOAD_ERR_INI_SIZE === $upload_error || UPLOAD_ERR_FORM_SIZE === $upload_error ) {
				return new WP_Error(
					'penalis_avatar_too_large',
					'Ukuran gambar terlalu besar. Maksimal 5 MB.',
					array( 'status' => 400 )
				);
			}

			return new WP_Error(
				'penalis_avatar_upload_failed',
				'Gambar tidak dapat di-upload. Silakan coba lagi.',
				array( 'status' => 400 )
			);
		}

		$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( '' === $tmp || ! is_file( $tmp ) || ! is_readable( $tmp ) ) {
			return new WP_Error(
				'penalis_avatar_unreadable',
				'File yang di-upload tidak dapat divalidasi.',
				array( 'status' => 400 )
			);
		}

		$size = (int) filesize( $tmp );
		if ( $size <= 0 ) {
			return new WP_Error(
				'penalis_avatar_empty',
				'File gambar kosong atau rusak.',
				array( 'status' => 400 )
			);
		}

		if ( $size > self::max_file_size() ) {
			return new WP_Error(
				'penalis_avatar_too_large',
				'Ukuran gambar terlalu besar. Maksimal 5 MB.',
				array( 'status' => 400 )
			);
		}

		return $tmp;
	}

	/**
	 * Validate an image file, flatten transparency, crop/resize square, and save as JPEG.
	 *
	 * @param string $source_path      Readable local image path.
	 * @param string $dest_path        Destination JPEG path inside `penalis-avatars/`.
	 * @param bool   $enforce_min_edge Whether to enforce `Penalis_Policy::validate_avatar()` minimum edge.
	 * @return true|WP_Error
	 */
	private static function process_and_save_image( $source_path, $dest_path, $enforce_min_edge = true ) {
		$info = @getimagesize( $source_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid uploads trigger PHP notices.
		if ( false === $info || ! isset( $info[0], $info[1], $info[2] ) ) {
			return new WP_Error(
				'penalis_avatar_invalid',
				'File yang di-upload bukan gambar yang valid.',
				array( 'status' => 400 )
			);
		}

		$width  = (int) $info[0];
		$height = (int) $info[1];
		$mime   = self::mime_from_imagetype( (int) $info[2] );

		if ( $enforce_min_edge ) {
			$policy_error = Penalis_Policy::validate_avatar( $mime, $width, $height, true );
			if ( '' !== $policy_error ) {
				return new WP_Error( 'penalis_avatar_invalid', $policy_error, array( 'status' => 400 ) );
			}
		} elseif ( '' === $mime || $width <= 0 || $height <= 0 ) {
			return new WP_Error(
				'penalis_avatar_invalid',
				'Format gambar tidak didukung atau dimensi tidak valid.',
				array( 'status' => 400 )
			);
		}

		$flattened_tmp = 'image/jpeg' !== $mime ? self::flatten_transparency_to_temp( $source_path, $mime ) : '';
		$editor_source = '' !== $flattened_tmp ? $flattened_tmp : $source_path;

		try {
			$editor = wp_get_image_editor( $editor_source );

			if ( is_wp_error( $editor ) ) {
				return new WP_Error(
					'penalis_avatar_process_failed',
					'Foto profil tidak dapat diproses. Silakan coba gambar lain.',
					array( 'status' => 400 )
				);
			}

			$account_cfg    = class_exists( 'Penalis_Config' ) ? Penalis_Config::account() : array();
			$output_size    = isset( $account_cfg['avatar_output_size'] ) ? (int) $account_cfg['avatar_output_size'] : self::OUTPUT_SIZE;
			$output_quality = isset( $account_cfg['avatar_output_quality'] ) ? (int) $account_cfg['avatar_output_quality'] : self::OUTPUT_QUALITY;

			// Normalize to a square JPEG capped at output_size. Re-encoding through
			// GD/Imagick strips EXIF metadata and any trailing payload.
			if ( $width !== $height || $width > $output_size || $height > $output_size ) {
				$target  = min( $output_size, $width, $height );
				$resized = $editor->resize( $target, $target, true );

				if ( is_wp_error( $resized ) ) {
					return new WP_Error(
						'penalis_avatar_process_failed',
						'Foto profil tidak dapat diproses. Silakan coba gambar lain.',
						array( 'status' => 400 )
					);
				}
			}

			$editor->set_quality( $output_quality );
			$saved = $editor->save( $dest_path, 'image/jpeg' );
		} finally {
			if ( '' !== $flattened_tmp && is_file( $flattened_tmp ) ) {
				wp_delete_file( $flattened_tmp );
			}
		}

		if ( is_wp_error( $saved ) ) {
			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		$saved_path = isset( $saved['path'] ) ? (string) $saved['path'] : $dest_path;
		if ( $saved_path !== $dest_path && is_file( $saved_path ) ) {
			wp_delete_file( $saved_path );
			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		if ( ! is_file( $dest_path ) || ! is_readable( $dest_path ) ) {
			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		return true;
	}

	/**
	 * Remove the user's profile photo.
	 *
	 * Removes the standalone derived file inside `penalis-avatars/` immediately.
	 * Any legacy Media Library attachment is only detached (never deleted).
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function clear( $user_id ) {
		$user_id       = (int) $user_id;
		$previous_file = self::get_file( $user_id );

		delete_user_meta( $user_id, self::META_FILE );
		delete_user_meta( $user_id, self::META_LEGACY_ID );

		if ( '' !== $previous_file ) {
			self::delete_standalone_file( $previous_file );
		}
	}

	/**
	 * Import a local image file as a user's standalone avatar in `penalis-avatars/`.
	 *
	 * Used by WP-CLI legacy migration so valid historical avatars smaller than
	 * `avatar_min_edge` are still normalized to square JPEGs without rejection.
	 * Follows the same write-new -> update-meta -> detach-legacy sequence as `upload()`.
	 *
	 * @param int    $user_id     User ID.
	 * @param string $source_path Readable local image path.
	 * @return string|WP_Error Stored filename on success.
	 */
	public static function import_from_file( $user_id, $source_path ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error(
				'penalis_avatar_invalid_user',
				'Akun pengguna tidak ditemukan.',
				array( 'status' => 400 )
			);
		}

		$source_path = (string) $source_path;
		if ( '' === $source_path || ! is_file( $source_path ) || ! is_readable( $source_path ) ) {
			return new WP_Error(
				'penalis_avatar_unreadable',
				'File sumber foto profil tidak dapat dibaca.',
				array( 'status' => 400 )
			);
		}

		$dir = self::ensure_storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$filename = self::generate_filename( 'u' . $user_id, $dir['path'] );
		if ( is_wp_error( $filename ) ) {
			return $filename;
		}

		$dest  = $dir['path'] . '/' . $filename;
		$saved = self::process_and_save_image( $source_path, $dest, false );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$previous_file = self::get_file( $user_id );
		$updated       = update_user_meta( $user_id, self::META_FILE, $filename );

		if ( false === $updated && self::get_file( $user_id ) !== $filename ) {
			self::delete_standalone_file( $filename );

			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		delete_user_meta( $user_id, self::META_LEGACY_ID );

		if ( '' !== $previous_file && $previous_file !== $filename ) {
			self::delete_standalone_file( $previous_file );
		}

		return $filename;
	}

	/**
	 * Import a local image file as the standalone site-wide default avatar.
	 *
	 * Detaches `penalis_default_avatar_id` without deleting any Media Library attachment.
	 *
	 * @param string $source_path Readable local image path.
	 * @return string|WP_Error Stored filename on success.
	 */
	public static function import_default_from_file( $source_path ) {
		$source_path = (string) $source_path;
		if ( '' === $source_path || ! is_file( $source_path ) || ! is_readable( $source_path ) ) {
			return new WP_Error(
				'penalis_avatar_unreadable',
				'File sumber foto profil bawaan tidak dapat dibaca.',
				array( 'status' => 400 )
			);
		}

		$dir = self::ensure_storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$filename = self::generate_filename( 'default', $dir['path'] );
		if ( is_wp_error( $filename ) ) {
			return $filename;
		}

		$dest  = $dir['path'] . '/' . $filename;
		$saved = self::process_and_save_image( $source_path, $dest, false );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$previous_file = self::get_default_file();
		$updated       = update_option( self::OPTION_DEFAULT_AVATAR_FILE, $filename, false );

		if ( false === $updated && self::get_default_file() !== $filename ) {
			self::delete_standalone_file( $filename );

			return new WP_Error(
				'penalis_avatar_save_failed',
				'Foto profil bawaan tidak dapat disimpan. Silakan coba lagi.',
				array( 'status' => 500 )
			);
		}

		update_option( self::OPTION_DEFAULT_AVATAR_ID, '0', false );

		if ( '' !== $previous_file && $previous_file !== $filename ) {
			self::delete_standalone_file( $previous_file );
		}

		return $filename;
	}

	/**
	 * Resolve a readable local file path for a Media Library attachment.
	 *
	 * Prefers the local uploads file when present on disk and falls back to
	 * downloading the attachment URL (for R2-offloaded media) into a temp file.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{path:string,cleanup:bool,source:string}|WP_Error
	 */
	public static function resolve_attachment_source_file( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error(
				'penalis_avatar_invalid_attachment',
				sprintf( 'Attachment #%d bukan gambar yang valid.', $attachment_id )
			);
		}

		if ( function_exists( 'get_attached_file' ) ) {
			$local_path = (string) get_attached_file( $attachment_id );
			if ( '' !== $local_path && is_file( $local_path ) && is_readable( $local_path ) ) {
				return array(
					'path'    => $local_path,
					'cleanup' => false,
					'source'  => 'disk',
				);
			}
		}

		$url = (string) wp_get_attachment_url( $attachment_id );
		if ( '' === $url ) {
			return new WP_Error(
				'penalis_avatar_missing_url',
				sprintf( 'Attachment #%d tidak memiliki URL publik.', $attachment_id )
			);
		}

		if ( ! function_exists( 'wp_safe_remote_get' ) ) {
			return new WP_Error(
				'penalis_avatar_http_unavailable',
				'HTTP client WordPress tidak tersedia untuk mengunduh attachment.'
			);
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'penalis_avatar_download_failed',
				sprintf( 'Gagal mengunduh attachment #%d: %s', $attachment_id, $response->get_error_message() )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error(
				'penalis_avatar_download_http_error',
				sprintf( 'Gagal mengunduh attachment #%d (HTTP %d).', $attachment_id, $code )
			);
		}

		$body = (string) wp_remote_retrieve_body( $response );
		$len  = strlen( $body );
		if ( 0 === $len ) {
			return new WP_Error(
				'penalis_avatar_download_empty',
				sprintf( 'Respons attachment #%d kosong.', $attachment_id )
			);
		}

		$max_bytes = max( self::MAX_FILE_SIZE * 2, self::max_file_size() );
		if ( $len > $max_bytes ) {
			return new WP_Error(
				'penalis_avatar_download_too_large',
				sprintf( 'Ukuran attachment #%d melebihi batas aman migrasi.', $attachment_id )
			);
		}

		$temp = function_exists( 'wp_tempnam' )
			? wp_tempnam( 'penalis-avatar-legacy-' . $attachment_id )
			: tempnam( sys_get_temp_dir(), 'penalis-avatar-legacy-' );

		if ( ! is_string( $temp ) || '' === $temp ) {
			return new WP_Error(
				'penalis_avatar_temp_failed',
				'Tidak dapat membuat file sementara untuk migrasi avatar.'
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing downloaded attachment bytes to temporary file before image normalization.
		$written = file_put_contents( $temp, $body );
		if ( false === $written ) {
			wp_delete_file( $temp );

			return new WP_Error(
				'penalis_avatar_temp_write_failed',
				'Gagal menulis file sementara untuk migrasi avatar.'
			);
		}

		return array(
			'path'    => $temp,
			'cleanup' => true,
			'source'  => 'remote',
		);
	}

	/**
	 * Migrate a single user's legacy Media Library avatar into `penalis-avatars/`.
	 *
	 * Never deletes Media Library attachments. When the user's legacy attachment ID
	 * matches `$legacy_default_id`, detaches the user meta instead of duplicating
	 * the site default avatar.
	 *
	 * @param int  $user_id           User ID.
	 * @param bool $dry_run           Preview without writing files or DB changes.
	 * @param int  $legacy_default_id Optional legacy site default attachment ID to detect duplicates.
	 * @return array{status:string,user_id:int,attachment_id:int,file:string,message:string}
	 */
	public static function migrate_legacy_user( $user_id, $dry_run = false, $legacy_default_id = 0 ) {
		$user_id           = (int) $user_id;
		$legacy_default_id = (int) $legacy_default_id;
		$base              = array(
			'status'        => 'skipped',
			'user_id'       => $user_id,
			'attachment_id' => 0,
			'file'          => '',
			'message'       => '',
		);

		if ( '' !== self::get_file( $user_id ) ) {
			$base['file']    = self::get_file( $user_id );
			$base['message'] = 'Already using standalone avatar.';
			return $base;
		}

		$attachment_id = self::get_id( $user_id );
		if ( $attachment_id <= 0 ) {
			$base['message'] = 'No legacy avatar metadata.';
			return $base;
		}

		$base['attachment_id'] = $attachment_id;

		if ( $legacy_default_id > 0 && $attachment_id === $legacy_default_id ) {
			if ( $dry_run ) {
				$base['status']  = 'dry_run';
				$base['message'] = sprintf( 'Would detach legacy default attachment #%d (fallback to site default).', $attachment_id );
				return $base;
			}

			delete_user_meta( $user_id, self::META_LEGACY_ID );
			$base['status']  = 'detached_default';
			$base['message'] = sprintf( 'Detached legacy default attachment #%d.', $attachment_id );
			return $base;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			$base['status']  = 'error';
			$base['message'] = sprintf( 'Attachment #%d is missing or not an image.', $attachment_id );
			return $base;
		}

		if ( $dry_run ) {
			$local_path      = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $attachment_id ) : '';
			$source_label    = ( '' !== $local_path && is_file( $local_path ) ) ? 'disk' : 'remote';
			$base['status']  = 'dry_run';
			$base['message'] = sprintf( 'Would migrate attachment #%d (%s) to penalis-avatars/.', $attachment_id, $source_label );
			return $base;
		}

		$source = self::resolve_attachment_source_file( $attachment_id );
		if ( is_wp_error( $source ) ) {
			$base['status']  = 'error';
			$base['message'] = $source->get_error_message();
			return $base;
		}

		try {
			$result = self::import_from_file( $user_id, $source['path'] );
		} finally {
			if ( ! empty( $source['cleanup'] ) && is_file( $source['path'] ) ) {
				wp_delete_file( $source['path'] );
			}
		}

		if ( is_wp_error( $result ) ) {
			$base['status']  = 'error';
			$base['message'] = $result->get_error_message();
			return $base;
		}

		$base['status']  = 'migrated';
		$base['file']    = $result;
		$base['message'] = sprintf( 'Migrated attachment #%d (%s) -> %s.', $attachment_id, $source['source'], $result );
		return $base;
	}

	/**
	 * Migrate the legacy site-wide default avatar (`penalis_default_avatar_id`) into `penalis-avatars/`.
	 *
	 * @param bool $dry_run Preview without writing files or DB changes.
	 * @return array{status:string,attachment_id:int,file:string,message:string}
	 */
	public static function migrate_legacy_default( $dry_run = false ) {
		$base = array(
			'status'        => 'skipped',
			'attachment_id' => 0,
			'file'          => '',
			'message'       => '',
		);

		$existing_file = self::get_default_file();
		if ( '' !== $existing_file ) {
			$base['file']    = $existing_file;
			$base['message'] = 'Site default avatar already uses standalone file.';
			return $base;
		}

		$attachment_id = self::default_avatar_id();
		if ( $attachment_id <= 0 ) {
			$base['message'] = 'No legacy site default avatar configured.';
			return $base;
		}

		$base['attachment_id'] = $attachment_id;

		if ( $dry_run ) {
			$local_path      = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $attachment_id ) : '';
			$source_label    = ( '' !== $local_path && is_file( $local_path ) ) ? 'disk' : 'remote';
			$base['status']  = 'dry_run';
			$base['message'] = sprintf( 'Would migrate site default attachment #%d (%s) to penalis-avatars/.', $attachment_id, $source_label );
			return $base;
		}

		$source = self::resolve_attachment_source_file( $attachment_id );
		if ( is_wp_error( $source ) ) {
			$base['status']  = 'error';
			$base['message'] = $source->get_error_message();
			return $base;
		}

		try {
			$result = self::import_default_from_file( $source['path'] );
		} finally {
			if ( ! empty( $source['cleanup'] ) && is_file( $source['path'] ) ) {
				wp_delete_file( $source['path'] );
			}
		}

		if ( is_wp_error( $result ) ) {
			$base['status']  = 'error';
			$base['message'] = $result->get_error_message();
			return $base;
		}

		$base['status']  = 'migrated';
		$base['file']    = $result;
		$base['message'] = sprintf( 'Migrated site default attachment #%d (%s) -> %s.', $attachment_id, $source['source'], $result );
		return $base;
	}

	/**
	 * Collect a diagnostic summary of avatar storage across all users and the site default.
	 *
	 * @return array{total_users:int,standalone_ok:int,standalone_missing:int,legacy_users:int,no_avatar:int,default_mode:string,default_file:string,default_legacy_id:int}
	 */
	public static function storage_status() {
		$user_ids           = get_users( array( 'fields' => 'ID' ) );
		$standalone_ok      = 0;
		$standalone_missing = 0;
		$legacy_users       = 0;
		$no_avatar          = 0;

		foreach ( $user_ids as $uid ) {
			$uid  = (int) $uid;
			$file = self::get_file( $uid );

			if ( '' !== $file ) {
				if ( '' !== self::get_file_path( $uid ) ) {
					++$standalone_ok;
				} else {
					++$standalone_missing;
				}
			} elseif ( self::get_id( $uid ) > 0 ) {
				++$legacy_users;
			} else {
				++$no_avatar;
			}
		}

		$default_file      = self::get_default_file();
		$default_legacy_id = self::default_avatar_id();
		if ( '' !== $default_file && '' !== self::get_default_file_path() ) {
			$default_mode = 'standalone';
		} elseif ( $default_legacy_id > 0 ) {
			$default_mode = 'legacy';
		} else {
			$default_mode = 'none';
		}

		return array(
			'total_users'        => count( $user_ids ),
			'standalone_ok'      => $standalone_ok,
			'standalone_missing' => $standalone_missing,
			'legacy_users'       => $legacy_users,
			'no_avatar'          => $no_avatar,
			'default_mode'       => $default_mode,
			'default_file'       => $default_file,
			'default_legacy_id'  => $default_legacy_id,
		);
	}

	/**
	 * Extract unique legacy attachment IDs from a decoded `migrate-legacy` JSON manifest.
	 *
	 * @param mixed $manifest Decoded JSON manifest array.
	 * @return int[] Sorted unique positive attachment IDs.
	 */
	public static function extract_manifest_attachment_ids( $manifest ) {
		if ( ! is_array( $manifest ) ) {
			return array();
		}

		$ids = array();

		if ( isset( $manifest['default'] ) && is_array( $manifest['default'] ) && ! empty( $manifest['default']['attachment_id'] ) ) {
			$default_id = (int) $manifest['default']['attachment_id'];
			if ( $default_id > 0 ) {
				$ids[ $default_id ] = true;
			}
		}

		if ( isset( $manifest['users'] ) && is_array( $manifest['users'] ) ) {
			foreach ( $manifest['users'] as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['attachment_id'] ) ) {
					continue;
				}
				$att_id = (int) $entry['attachment_id'];
				if ( $att_id > 0 ) {
					$ids[ $att_id ] = true;
				}
			}
		}

		$unique = array_map( 'intval', array_keys( $ids ) );
		sort( $unique, SORT_NUMERIC );

		return $unique;
	}

	/**
	 * Map attachment IDs currently used by site identity or branding settings.
	 *
	 * @return array<int,string> Attachment ID => human-readable reason.
	 */
	public static function protected_site_asset_ids() {
		$protected = array();

		$site_icon = (int) get_option( 'site_icon', 0 );
		if ( $site_icon > 0 ) {
			$protected[ $site_icon ] = 'Used as WordPress site_icon.';
		}

		if ( function_exists( 'get_theme_mod' ) ) {
			$custom_logo = (int) get_theme_mod( 'custom_logo', 0 );
			if ( $custom_logo > 0 ) {
				$protected[ $custom_logo ] = 'Used as theme custom_logo.';
			}
		}

		if ( class_exists( 'Penalis_Config' ) ) {
			$general = Penalis_Config::general();
			if ( ! empty( $general['brand_logo_id'] ) ) {
				$protected[ (int) $general['brand_logo_id'] ] = 'Used as Share Card brand logo.';
			}
			if ( ! empty( $general['brand_icon_id'] ) ) {
				$protected[ (int) $general['brand_icon_id'] ] = 'Used as Share Card brand icon.';
			}

			$email = Penalis_Config::email_branding();
			if ( ! empty( $email['logo_id'] ) ) {
				$protected[ (int) $email['logo_id'] ] = 'Used as transactional email header logo.';
			}
		}

		return $protected;
	}

	/**
	 * Verify whether a legacy avatar attachment is safe to permanently prune.
	 *
	 * Guards against deleting missing/non-image posts, site identity/branding assets,
	 * or any attachment still referenced by posts, thumbnails, or avatar settings.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{eligible:bool,attachment_id:int,file:string,reason:string}
	 */
	public static function inspect_prune_candidate( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		$file          = $attachment_id > 0 ? (string) get_post_meta( $attachment_id, '_wp_attached_file', true ) : '';
		$base          = array(
			'eligible'      => false,
			'attachment_id' => $attachment_id,
			'file'          => $file,
			'reason'        => '',
		);

		if ( $attachment_id <= 0 ) {
			$base['reason'] = 'Invalid attachment ID.';
			return $base;
		}

		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			$base['reason'] = 'Attachment not found (already deleted or not an attachment).';
			return $base;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			$base['reason'] = 'Attachment is not an image.';
			return $base;
		}

		$protected = self::protected_site_asset_ids();
		if ( isset( $protected[ $attachment_id ] ) ) {
			$base['reason'] = $protected[ $attachment_id ];
			return $base;
		}

		if ( class_exists( 'Penalis_Media_Usage' ) ) {
			$usage = Penalis_Media_Usage::inspect( $attachment_id );
			if ( ! empty( $usage['inUse'] ) ) {
				$base['reason'] = '' !== (string) $usage['reason']
					? (string) $usage['reason']
					: 'Attachment is still in use.';
				return $base;
			}
		}

		$base['eligible'] = true;
		$base['reason']   = 'Unused legacy avatar attachment.';

		return $base;
	}

	/**
	 * Delete a single validated standalone avatar file (user or default) from `penalis-avatars/`.
	 *
	 * @param string $filename Stored basename.
	 * @return bool
	 */
	public static function delete_standalone_file( $filename ) {
		if ( ! self::is_valid_filename( $filename ) && ! self::is_valid_default_filename( $filename ) ) {
			return false;
		}

		$dir = self::storage_dir();
		if ( is_wp_error( $dir ) ) {
			return false;
		}

		$path = $dir['path'] . '/' . $filename;
		if ( ! is_file( $path ) ) {
			return false;
		}

		wp_delete_file( $path );

		return ! file_exists( $path );
	}

	/**
	 * Register the built-in avatar provider.
	 *
	 * @return void
	 */
	public static function register_provider() {
		add_filter( 'pre_get_avatar_data', array( __CLASS__, 'filter_avatar_data' ), 10, 2 );
	}

	/**
	 * Supply avatar data from standalone storage, legacy attachment, or site default.
	 *
	 * WordPress calls this filter for both get_avatar() and get_avatar_url(),
	 * and re-invokes it with a doubled size for the 2x srcset entry.
	 *
	 * Identifiers that resolve to no user (guest commenters, Gravatar hashes)
	 * still receive the site default photo when configured, keeping rendering
	 * deterministic and avoiding outbound Gravatar requests.
	 *
	 * @param array<string,mixed> $args        Avatar arguments.
	 * @param mixed               $id_or_email User identifier.
	 * @return array<string,mixed>
	 */
	public static function filter_avatar_data( $args, $id_or_email ) {
		if ( ! empty( $args['force_default'] ) ) {
			return $args;
		}

		$user_id = self::resolve_user_id( $id_or_email );

		$size = isset( $args['size'] ) ? (int) $args['size'] : 96;
		$size = $size > 0 ? $size : 96;

		if ( $user_id > 0 ) {
			// 1. Dedicated standalone file in `penalis-avatars/`.
			$standalone_url = self::get_file_url( $user_id );
			if ( '' !== $standalone_url ) {
				$args['url']          = $standalone_url;
				$args['found_avatar'] = true;
				$args['width']        = $size;
				$args['height']       = $size;

				return self::apply_user_alt( $args, $user_id );
			}

			// 2. Read-only fallback to legacy attachment-based avatar.
			$attachment_id = self::get_id( $user_id );
			if ( $attachment_id > 0 && wp_attachment_is_image( $attachment_id ) ) {
				$image = self::image_src( $attachment_id, $size );

				if ( $image ) {
					$args['url']          = $image[0];
					$args['found_avatar'] = true;
					$args['width']        = (int) $image[1];
					$args['height']       = (int) $image[2];

					return self::apply_user_alt( $args, $user_id );
				}
			}
		}

		return self::apply_default_avatar( $args, $size );
	}

	/**
	 * Fill in the avatar alt text from the user's display name when empty.
	 *
	 * @param array<string,mixed> $args    Avatar arguments.
	 * @param int                 $user_id User ID.
	 * @return array<string,mixed>
	 */
	private static function apply_user_alt( $args, $user_id ) {
		if ( isset( $args['alt'] ) && '' === (string) $args['alt'] ) {
			$user = get_userdata( $user_id );

			if ( $user ) {
				$args['alt'] = $user->display_name;
			}
		}

		return $args;
	}

	/**
	 * Use the site default photo for users without one.
	 *
	 * Prefers the standalone file in `penalis-avatars/` (`penalis_default_avatar_file`)
	 * and falls back to the legacy Media Library attachment (`penalis_default_avatar_id`)
	 * until migrated.
	 *
	 * @param array<string,mixed> $args Avatar arguments.
	 * @param int                 $size Requested size.
	 * @return array<string,mixed>
	 */
	private static function apply_default_avatar( $args, $size ) {
		$standalone_url = self::get_default_file_url();
		if ( '' !== $standalone_url ) {
			$args['url']          = $standalone_url;
			$args['found_avatar'] = false; // Keep the avatar-default class.
			$args['width']        = $size;
			$args['height']       = $size;

			return $args;
		}

		$attachment_id = self::default_avatar_id();

		if ( $attachment_id <= 0 ) {
			return $args;
		}

		$image = self::image_src( $attachment_id, $size );

		if ( ! $image ) {
			return $args;
		}

		$args['url']          = $image[0];
		$args['found_avatar'] = false; // Keep the avatar-default class.
		$args['width']        = (int) $image[1];
		$args['height']       = (int) $image[2];

		return $args;
	}

	/**
	 * Attachment image source for a square size, falling back to the original.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $size          Requested square size.
	 * @return array<int,mixed>|false
	 */
	private static function image_src( $attachment_id, $size ) {
		$image = wp_get_attachment_image_src( $attachment_id, array( $size, $size ) );

		if ( ! $image ) {
			$image = wp_get_attachment_image_src( $attachment_id, 'full' );
		}

		return $image;
	}

	/**
	 * Legacy site default photo attachment ID, when still configured.
	 *
	 * @return int
	 */
	public static function default_avatar_id() {
		$attachment_id = (int) get_option( self::OPTION_DEFAULT_AVATAR_ID, 0 );

		return $attachment_id > 0 && wp_attachment_is_image( $attachment_id ) ? $attachment_id : 0;
	}

	/**
	 * Resolve a user ID from the shapes core passes to avatar filters.
	 *
	 * @param mixed $id_or_email User ID, email, WP_User, WP_Post, or WP_Comment.
	 * @return int
	 */
	public static function resolve_user_id( $id_or_email ) {
		if ( $id_or_email instanceof WP_User ) {
			return (int) $id_or_email->ID;
		}

		if ( $id_or_email instanceof WP_Post ) {
			return (int) $id_or_email->post_author;
		}

		if ( $id_or_email instanceof WP_Comment ) {
			return (int) $id_or_email->user_id;
		}

		if ( is_numeric( $id_or_email ) ) {
			return (int) $id_or_email;
		}

		if ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );

			return $user ? (int) $user->ID : 0;
		}

		return 0;
	}

	/**
	 * Generate a unique `{prefix}-{12-hex}.jpg` filename inside the target directory.
	 *
	 * @param string $prefix Filename prefix (`u{user_id}` or `default`).
	 * @param string $dir    Storage directory path.
	 * @return string|WP_Error
	 */
	private static function generate_filename( $prefix, $dir ) {
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			try {
				$token = bin2hex( random_bytes( 6 ) );
			} catch ( Exception $e ) {
				return new WP_Error(
					'penalis_avatar_entropy_failed',
					'Foto profil tidak dapat diproses saat ini. Silakan coba lagi.',
					array( 'status' => 500 )
				);
			}

			$filename = $prefix . '-' . $token . '.jpg';

			if ( ! file_exists( $dir . '/' . $filename ) ) {
				return $filename;
			}
		}

		return new WP_Error(
			'penalis_avatar_name_collision',
			'Foto profil tidak dapat disimpan saat ini. Silakan coba lagi.',
			array( 'status' => 500 )
		);
	}

	/**
	 * Map a PHP `IMAGETYPE_*` constant to a canonical allowed MIME type.
	 *
	 * @param int $imagetype Constant from `getimagesize()[2]`.
	 * @return string Empty string when unsupported.
	 */
	private static function mime_from_imagetype( $imagetype ) {
		$map = array(
			IMAGETYPE_JPEG => 'image/jpeg',
			IMAGETYPE_PNG  => 'image/png',
			IMAGETYPE_GIF  => 'image/gif',
			IMAGETYPE_WEBP => 'image/webp',
		);

		return isset( $map[ $imagetype ] ) ? $map[ $imagetype ] : '';
	}

	/**
	 * Composite a non-JPEG image onto an opaque white canvas so transparent pixels
	 * do not turn black when encoded to JPEG.
	 *
	 * Returns the path to a temporary opaque PNG file, or an empty string when
	 * flattening is unavailable (in which case the caller falls back to the
	 * original source).
	 *
	 * @param string $source Source image path.
	 * @param string $mime   Verified MIME type (`image/png`, `image/gif`, `image/webp`).
	 * @return string
	 */
	private static function flatten_transparency_to_temp( $source, $mime ) {
		if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) ) {
			$src = false;
			if ( 'image/png' === $mime && function_exists( 'imagecreatefrompng' ) ) {
				$src = @imagecreatefrompng( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Corrupt image inputs trigger warnings.
			} elseif ( 'image/webp' === $mime && function_exists( 'imagecreatefromwebp' ) ) {
				$src = @imagecreatefromwebp( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Corrupt image inputs trigger warnings.
			} elseif ( 'image/gif' === $mime && function_exists( 'imagecreatefromgif' ) ) {
				$src = @imagecreatefromgif( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Corrupt image inputs trigger warnings.
			}

			if ( false !== $src ) {
				$w      = imagesx( $src );
				$h      = imagesy( $src );
				$canvas = $w > 0 && $h > 0 ? imagecreatetruecolor( $w, $h ) : false;

				if ( false !== $canvas ) {
					$white = imagecolorallocate( $canvas, 255, 255, 255 );
					imagefill( $canvas, 0, 0, $white );
					imagealphablending( $canvas, true );
					imagecopy( $canvas, $src, 0, 0, 0, 0, $w, $h );

					$temp = function_exists( 'wp_tempnam' )
						? wp_tempnam( 'penalis-avatar-flat.png' )
						: tempnam( sys_get_temp_dir(), 'penalis-avatar-flat-' );

					$ok = is_string( $temp ) && '' !== $temp && imagepng( $canvas, $temp );

					imagedestroy( $canvas );
					imagedestroy( $src );

					if ( $ok ) {
						return $temp;
					}

					if ( is_string( $temp ) && '' !== $temp && is_file( $temp ) ) {
						wp_delete_file( $temp );
					}

					return '';
				}

				imagedestroy( $src );
			}
		}

		if ( class_exists( 'Imagick' ) && defined( 'Imagick::ALPHACHANNEL_REMOVE' ) ) {
			try {
				$imagick = new Imagick( $source );
				$imagick->setImageBackgroundColor( '#ffffff' );
				$imagick->setImageAlphaChannel( Imagick::ALPHACHANNEL_REMOVE );
				$flattened = $imagick->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
				$imagick->clear();

				$temp = function_exists( 'wp_tempnam' )
					? wp_tempnam( 'penalis-avatar-flat.png' )
					: tempnam( sys_get_temp_dir(), 'penalis-avatar-flat-' );

				if ( is_string( $temp ) && '' !== $temp ) {
					$flattened->setImageFormat( 'png' );
					$written = $flattened->writeImage( $temp );
					$flattened->clear();

					if ( $written ) {
						return $temp;
					}

					if ( is_file( $temp ) ) {
						wp_delete_file( $temp );
					}
				} else {
					$flattened->clear();
				}
			} catch ( Exception $e ) {
				return '';
			}
		}

		return '';
	}
}
