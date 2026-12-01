<?php
/**
 * Register an existing file inside uploads as an attachment (no metadata).
 * Usage: wp eval-file seed/cli/register-large-file.php <absolute-path> [title]
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

$sg_file  = (string) ( $args[0] ?? '' );
$sg_title = (string) ( $args[1] ?? basename( $sg_file ) );
if ( '' === $sg_file || ! file_exists( $sg_file ) ) {
	WP_CLI::error( "File not found: {$sg_file}" );
}

$sg_uploads = wp_upload_dir( null, false );
$sg_base    = trailingslashit( $sg_uploads['basedir'] );
if ( ! str_starts_with( $sg_file, $sg_base ) ) {
	WP_CLI::error( "File is not inside the uploads directory ({$sg_base})." );
}
$sg_relative = substr( $sg_file, strlen( $sg_base ) );

// Replace any previous registration of the same file.
foreach ( get_posts(
	array(
		'post_type'   => 'attachment',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		'meta_key'    => '_wp_attached_file',
		'meta_value'  => $sg_relative,
	)
) as $sg_old ) {
	$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->posts, array( 'ID' => $sg_old ) );
	$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->postmeta, array( 'post_id' => $sg_old ) );
}

$sg_id = wp_insert_attachment(
	array(
		'post_title'     => $sg_title,
		'post_mime_type' => 'application/octet-stream',
		'post_status'    => 'inherit',
		'post_content'   => 'Raw surveillance feed. Do not attempt to watch. It is mostly static and one squeak.',
		'guid'           => $sg_uploads['baseurl'] . '/' . $sg_relative,
	),
	$sg_file,
	0,
	true
);
if ( is_wp_error( $sg_id ) ) {
	WP_CLI::error( $sg_id->get_error_message() );
}
update_post_meta( $sg_id, '_wp_attached_file', $sg_relative );
update_post_meta( $sg_id, 'sg_large_file', (string) filesize( $sg_file ) );
WP_CLI::success( sprintf( 'Registered %s as attachment #%d (%s bytes).', $sg_relative, $sg_id, number_format( (float) filesize( $sg_file ) ) ) );
