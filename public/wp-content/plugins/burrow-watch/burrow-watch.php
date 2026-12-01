<?php
/**
 * Plugin Name:       Burrow Watch
 * Description:       Citizen reporting network for suspicious groundhog activity. Test site for a WordPress hosting platform: exercises custom tables, a MySQL view, a trigger, cron, mail and REST.
 * Plugin URI:        https://github.com/itspriddle/shadowgovernment.fyi
 * Version:           0.1.0
 * Update URI:        false
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            The Burrow Watch Committee (definitely not a front)
 * License:           GPL-2.0-or-later
 * Text Domain:       burrow-watch
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BURROW_WATCH_VERSION    = '0.1.0';
const BURROW_WATCH_DB_VERSION = '1';
const BURROW_WATCH_FILE       = __FILE__;

require_once __DIR__ . '/includes/class-installer.php';
require_once __DIR__ . '/includes/class-sightings.php';
require_once __DIR__ . '/includes/class-shortcodes.php';
require_once __DIR__ . '/includes/class-cron.php';
require_once __DIR__ . '/includes/class-rest.php';

/**
 * Insert a sighting. Public API (see contract).
 *
 * @param array{location?:string,description?:string,reporter_email?:string,threat_level?:int|string,reported_at?:string} $data
 * @return int|WP_Error Inserted row ID or error.
 */
function burrow_watch_insert_sighting( array $data ): int|WP_Error {
	return \BurrowWatch\Sightings::insert( $data );
}

register_activation_hook( __FILE__, static function (): void {
	\BurrowWatch\Installer::install();
	\BurrowWatch\Cron::schedule();
} );

register_deactivation_hook( __FILE__, array( \BurrowWatch\Cron::class, 'unschedule' ) );

// Run the installer when the stored schema version is behind (plugin updated without reactivation).
add_action( 'plugins_loaded', array( \BurrowWatch\Installer::class, 'maybe_upgrade' ) );

\BurrowWatch\Shortcodes::register();
\BurrowWatch\Cron::register();
\BurrowWatch\Rest::register();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-cli.php';
	WP_CLI::add_command( 'burrow-watch', \BurrowWatch\Cli::class );
}
