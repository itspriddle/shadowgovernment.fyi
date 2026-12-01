<?php
/**
 * Plugin Name: Tinfoil Hat
 * Description: Loads first among mu-plugins, sends X-Tinfoil-Hat, and reports its load position via the sg_tinfoil_info filter. Test site for a WordPress hosting platform.
 * Version:     0.1.0
 * License:     GPL-2.0-or-later
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function (): void {
	$loaded_at = microtime( true );
	$self      = wp_normalize_path( (string) realpath( __FILE__ ) );

	$mu_files = function_exists( 'wp_get_mu_plugins' ) ? wp_get_mu_plugins() : array();
	$mu_paths = array_map( static fn( string $f ): string => wp_normalize_path( (string) ( realpath( $f ) ?: $f ) ), $mu_files );
	$index    = array_search( $self, $mu_paths, true );
	$position = false === $index ? -1 : (int) $index;

	$names  = array_map( 'basename', $mu_paths );
	$before = $position >= 0 ? array_slice( $names, 0, $position ) : array();
	$after  = $position >= 0 ? array_slice( $names, $position + 1 ) : array();

	// Did any other mu-plugin get included before us?
	$included = array_map( static fn( string $f ): string => wp_normalize_path( $f ), get_included_files() );
	$others   = array_diff( $mu_paths, array( $self ) );
	$loaded_before_others = array() === array_intersect( $others, $included );

	$info = array(
		'loaded_at'            => $loaded_at,
		'position'             => $position, // 0-based index in wp_get_mu_plugins(); -1 if not found.
		'loaded_before_others' => $loaded_before_others,
		'before'               => array_values( $before ),
		'after'                => array_values( $after ),
	);

	add_filter( 'sg_tinfoil_info', static fn(): array => $info );

	if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		add_action(
			'send_headers',
			static function (): void {
				if ( ! headers_sent() ) {
					header( 'X-Tinfoil-Hat: on' );
				}
			}
		);
	}
} )();
