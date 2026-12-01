<?php
/**
 * WP-CLI: wp burrow-watch install|status
 */

declare(strict_types=1);

namespace BurrowWatch;

use WP_CLI;
use WP_CLI\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the Burrow Watch surveillance network.
 */
final class Cli {

	/**
	 * Create/repair tables, the stats view and the counts trigger, and schedule cron.
	 *
	 * ## EXAMPLES
	 *
	 *     wp burrow-watch install
	 *
	 * @param string[] $args
	 * @param array<string, string> $assoc_args
	 */
	public function install( array $args, array $assoc_args ): void {
		$results = Installer::install();
		Cron::schedule();

		$rows = array();
		foreach ( $results as $step => $result ) {
			$rows[] = array(
				'step'   => $step,
				'ok'     => $result['ok'] ? 'yes' : 'no',
				'error'  => $result['error'],
			);
		}
		Utils\format_items( 'table', $rows, array( 'step', 'ok', 'error' ) );

		$failed = array_filter( $results, static fn( array $r ): bool => ! $r['ok'] );
		if ( $failed ) {
			WP_CLI::warning( sprintf( '%d install step(s) failed: %s', count( $failed ), implode( ', ', array_keys( $failed ) ) ) );
			return;
		}
		WP_CLI::success( 'Burrow Watch installed. The burrows are listening.' );
	}

	/**
	 * Show plugin health: tables, view, trigger, cron, tinfoil.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp burrow-watch status
	 *
	 * @param string[] $args
	 * @param array<string, string> $assoc_args
	 */
	public function status( array $args, array $assoc_args ): void {
		$data   = Rest::status_data();
		$counts = Sightings::counts();

		$fmt_ts = static fn( int|false|null $ts ): string => $ts ? wp_date( 'Y-m-d H:i:s T', $ts ) . " ({$ts})" : 'never';
		$bool   = static fn( bool $b ): string => $b ? 'yes' : 'no';

		$rows = array(
			array( 'check' => 'version', 'value' => $data['version'] ),
			array( 'check' => 'db_version', 'value' => (string) get_option( Installer::DB_VERSION_OPTION, '(none)' ) ),
			array( 'check' => 'theme_version', 'value' => $data['theme_version'] ?? '(shadowgov not installed)' ),
			array( 'check' => 'sightings_table', 'value' => $bool( Installer::table_exists( Installer::sightings_table() ) ) ),
			array( 'check' => 'counts_table', 'value' => $bool( Installer::table_exists( Installer::counts_table() ) ) ),
			array( 'check' => 'view_ok', 'value' => $bool( $data['view_ok'] ) ),
			array( 'check' => 'trigger_ok', 'value' => $bool( $data['trigger_ok'] ) ),
			array( 'check' => 'sightings', 'value' => null === $data['sightings'] ? 'unreadable' : (string) $data['sightings'] ),
			array( 'check' => 'counts_total', 'value' => null === $counts ? 'unreadable' : (string) array_sum( array_map( 'intval', array_column( $counts, 'total' ) ) ) ),
			array( 'check' => 'last_debunk', 'value' => $fmt_ts( $data['last_debunk'] ) ),
			array( 'check' => 'next_' . Cron::PULSE, 'value' => $fmt_ts( wp_next_scheduled( Cron::PULSE ) ) ),
			array( 'check' => 'next_' . Cron::DAILY, 'value' => $fmt_ts( wp_next_scheduled( Cron::DAILY ) ) ),
			array( 'check' => 'tinfoil', 'value' => null === $data['tinfoil'] ? '(mu-plugin not loaded)' : (string) wp_json_encode( $data['tinfoil'] ) ),
		);

		Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'check', 'value' ) );
	}
}
