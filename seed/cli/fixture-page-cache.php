<?php
/**
 * page-cache fixture helper: enable WP Super Cache so it writes
 * advanced-cache.php and WP_CACHE into wp-config.php.
 * Usage: wp eval-file seed/cli/fixture-page-cache.php enable|status
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

$sg_mode   = (string) ( $args[0] ?? 'enable' );
$sg_config = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
$sg_report = static function () use ( $sg_config ): array {
	$advanced = WP_CONTENT_DIR . '/advanced-cache.php';
	$has_adv  = file_exists( $advanced );
	$has_def  = (bool) preg_match( '#^\s*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true#mi', (string) file_get_contents( $sg_config ) );
	WP_CLI::log( sprintf( 'advanced-cache.php: %s; WP_CACHE in %s: %s', $has_adv ? 'present' : 'absent', $sg_config, $has_def ? 'yes' : 'no' ) );
	return array( $has_adv, $has_def );
};

if ( 'status' === $sg_mode ) {
	$sg_report();
	return;
}

if ( ! function_exists( 'wp_cache_enable' ) || ! function_exists( 'wpsupercache_activate' ) ) {
	WP_CLI::error( 'WP Super Cache is not active.' );
}

// WP-CLI loads plugins inside a function, so WPSC's config globals may be unset here.
global $wp_cache_config_file, $wp_cache_check_wp_config, $cache_path, $cache_enabled;
if ( defined( 'WPCACHECONFIGPATH' ) && empty( $wp_cache_config_file ) ) {
	$wp_cache_config_file = WPCACHECONFIGPATH . '/wp-cache-config.php';
}
if ( ! empty( $wp_cache_config_file ) && file_exists( $wp_cache_config_file ) ) {
	include $wp_cache_config_file; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
}
$wp_cache_check_wp_config = true;

ob_start();
wpsupercache_activate();
if ( function_exists( 'wp_cache_check_global_config' ) ) {
	wp_cache_check_global_config();
}
wp_cache_enable();
$sg_noise = trim( wp_strip_all_tags( (string) ob_get_clean() ) );
if ( '' !== $sg_noise ) {
	WP_CLI::debug( $sg_noise, 'sg-fixture' );
}

[ $sg_adv, $sg_def ] = $sg_report();
if ( $sg_adv && $sg_def ) {
	WP_CLI::success( 'Page cache enabled.' );
} else {
	WP_CLI::warning( 'WP Super Cache did not write everything (file permissions?).' );
}
