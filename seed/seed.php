<?php
/**
 * Shadow Government seed entry point. Run via bin/seed, or directly:
 *
 *     wp eval-file seed/seed.php
 *
 * Idempotent: wipes posts, media, comments, terms, seeded users and seeded
 * options, then rebuilds everything. Env: SEED_DOSSIERS (default 160).
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	echo "Run this file with: wp eval-file seed/seed.php\n";
	return;
}

$sg_seed_dir = __DIR__;
if ( ! is_file( $sg_seed_dir . '/inc/class-sg-seeder.php' ) && ! empty( $args[0] ) ) {
	$sg_seed_dir = rtrim( (string) $args[0], '/' );
}

require_once $sg_seed_dir . '/inc/class-sg-seed-images.php';
require_once $sg_seed_dir . '/inc/class-sg-seed-content.php';
require_once $sg_seed_dir . '/inc/class-sg-seed-elementor.php';
require_once $sg_seed_dir . '/inc/class-sg-seeder.php';

( new SG_Seeder( $sg_seed_dir ) )->run();
