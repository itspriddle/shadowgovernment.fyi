<?php
/**
 * Shadow Government child theme.
 *
 * @package shadowgov
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue the child stylesheet (parent styles load via theme.json/blocks).
 */
function shadowgov_enqueue_styles(): void {
	$version = (string) wp_get_theme( 'shadowgov' )->get( 'Version' );

	wp_enqueue_style(
		'shadowgov',
		get_stylesheet_uri(),
		array(),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'shadowgov_enqueue_styles' );

/**
 * Editor parity for the dossier styles.
 */
function shadowgov_editor_styles(): void {
	add_editor_style( 'style.css' );
}
add_action( 'after_setup_theme', 'shadowgov_editor_styles' );

/**
 * Register the sg_clearance post meta.
 */
function shadowgov_register_meta(): void {
	register_post_meta(
		'post',
		'sg_clearance',
		array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => static fn(): bool => current_user_can( 'edit_posts' ),
		)
	);
}
add_action( 'init', 'shadowgov_register_meta' );

/**
 * [sg_build] => "Build v{theme version}".
 */
function shadowgov_build_shortcode(): string {
	$version = (string) wp_get_theme( 'shadowgov' )->get( 'Version' );

	return '<span class="sg-build">' . esc_html( sprintf( 'Build v%s', $version ) ) . '</span>';
}

/**
 * [sg_clearance] => clearance badge for the current post. Defaults to TOP SECRET.
 */
function shadowgov_clearance_shortcode(): string {
	$post_id   = get_the_ID() ?: get_queried_object_id();
	$clearance = $post_id ? trim( (string) get_post_meta( (int) $post_id, 'sg_clearance', true ) ) : '';

	if ( '' === $clearance ) {
		$clearance = 'TOP SECRET';
	}

	return sprintf(
		'<span class="sg-clearance"><span class="sg-clearance__label">%1$s</span> <span class="sg-clearance__level">%2$s</span></span>',
		esc_html__( 'CLEARANCE LEVEL:', 'shadowgov' ),
		esc_html( strtoupper( $clearance ) )
	);
}

add_shortcode( 'sg_build', 'shadowgov_build_shortcode' );
add_shortcode( 'sg_clearance', 'shadowgov_clearance_shortcode' );
