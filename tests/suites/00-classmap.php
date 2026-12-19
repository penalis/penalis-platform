<?php
/**
 * Guard against missing or incorrect entries in the bundled class map.
 *
 * @package Penalis_Platform
 */

$penalis_class_files = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( PENALIS_PLATFORM_DIR . 'includes', FilesystemIterator::SKIP_DOTS )
);
foreach ( $penalis_class_files as $penalis_class_file ) {
	if ( ! $penalis_class_file->isFile() || ! preg_match( '/^class-(.+)\.php$/', $penalis_class_file->getFilename(), $penalis_class_match ) ) {
		continue;
	}

	$penalis_class_name = 'Penalis_' . str_replace( '-', '_', $penalis_class_match[1] );
	penalis_platform_autoload( $penalis_class_name );
	penalis_assert(
		class_exists( $penalis_class_name, false )
		&& realpath( ( new ReflectionClass( $penalis_class_name ) )->getFileName() ) === $penalis_class_file->getRealPath(),
		"Class map must load {$penalis_class_name} from {$penalis_class_file->getPathname()}."
	);
}
