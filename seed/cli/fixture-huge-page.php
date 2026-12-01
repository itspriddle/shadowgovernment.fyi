<?php
/**
 * huge-page fixture helper: a page with more than 5 MB of post_content.
 * Usage: wp eval-file seed/cli/fixture-huge-page.php [undo]
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

$sg_slug = 'huge-page';
$sg_old  = get_page_by_path( $sg_slug, OBJECT, 'page' );
if ( $sg_old ) {
	wp_delete_post( $sg_old->ID, true );
	WP_CLI::log( "Deleted existing page #{$sg_old->ID}." );
}
if ( 'undo' === ( $args[0] ?? '' ) ) {
	WP_CLI::success( 'huge-page removed.' );
	return;
}

$sg_admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $sg_admins[0] ?? 0 ) );
kses_remove_filters();
add_filter( 'wp_revisions_to_keep', '__return_zero' );

$sg_target = 5 * 1024 * 1024 + 256 * 1024; // 5.25 MB.
$sg_chunks = array();
$sg_size   = 0;
for ( $sg_i = 1; $sg_size < $sg_target; $sg_i++ ) {
	$sg_chunk    = sprintf(
		"<!-- wp:paragraph -->\n<p>Transcript line %06d: the burrow hummed in B-flat. The acorn said nothing. The top hat moved %d centimeters to the left. 🦫 Nobody saw anything. Nobody ever sees anything.</p>\n<!-- /wp:paragraph -->\n\n",
		$sg_i,
		$sg_i % 97
	);
	$sg_chunks[] = $sg_chunk;
	$sg_size    += strlen( $sg_chunk );
}
$sg_content = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">The Complete Burrow Transcripts</h2>\n<!-- /wp:heading -->\n\n" . implode( '', $sg_chunks );

$sg_id = wp_insert_post(
	wp_slash(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Huge Page',
			'post_name'    => $sg_slug,
			'post_content' => $sg_content,
		)
	),
	true
);
if ( is_wp_error( $sg_id ) ) {
	WP_CLI::error( 'Could not create the huge page (check max_allowed_packet): ' . $sg_id->get_error_message() );
}
global $wpdb;
$sg_stored = (int) $wpdb->get_var( $wpdb->prepare( "SELECT LENGTH(post_content) FROM {$wpdb->posts} WHERE ID = %d", $sg_id ) );
WP_CLI::success( sprintf( 'Created page #%d (%s) with %s bytes of content.', $sg_id, get_permalink( $sg_id ), number_format( $sg_stored ) ) );
