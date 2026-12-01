<?php
/**
 * Print a short summary of seeded content.
 * Usage: wp eval-file seed/cli/summary.php
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

global $wpdb;

$sg_count = static fn ( string $type ): int => (int) $wpdb->get_var(
	$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('auto-draft', 'trash')", $type )
);

$sg_files = 0;
$sg_bytes = 0;
$sg_base  = wp_upload_dir( null, false )['basedir'];
if ( is_dir( $sg_base ) ) {
	try {
		$sg_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sg_base, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $sg_it as $sg_f ) {
			if ( $sg_f->isLink() || ! $sg_f->isFile() ) {
				continue;
			}
			++$sg_files;
			$sg_bytes += (int) $sg_f->getSize();
		}
	} catch ( Throwable $e ) {
		WP_CLI::warning( 'Could not walk uploads: ' . $e->getMessage() );
	}
}

$sg_rows = array(
	array( 'item' => 'home', 'value' => home_url() ),
	array( 'item' => 'posts', 'value' => $sg_count( 'post' ) ),
	array( 'item' => 'pages', 'value' => $sg_count( 'page' ) ),
	array( 'item' => 'attachments', 'value' => $sg_count( 'attachment' ) ),
	array( 'item' => 'comments', 'value' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments}" ) ),
	array( 'item' => 'upload files', 'value' => $sg_files ),
	array( 'item' => 'upload bytes', 'value' => sprintf( '%d (%s)', $sg_bytes, size_format( $sg_bytes, 1 ) ) ),
	array( 'item' => 'uploads dir', 'value' => $sg_base ),
);
WP_CLI\Utils\format_items( 'table', $sg_rows, array( 'item', 'value' ) );
