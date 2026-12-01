<?php
/**
 * Schema installer: tables (dbDelta), stats VIEW and counts TRIGGER.
 *
 * The view and trigger are deliberately separate from the tables so a database
 * copy that skips them can be detected at runtime instead of fataling.
 */

declare(strict_types=1);

namespace BurrowWatch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Installer {

	public const DB_VERSION_OPTION = 'burrow_watch_db_version';

	public static function sightings_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sg_sightings';
	}

	public static function counts_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'sg_sighting_counts';
	}

	public static function view_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'sg_sighting_stats';
	}

	public static function trigger_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'sg_sightings_after_insert';
	}

	/**
	 * Install or repair everything. Never throws; returns per-step results.
	 *
	 * @return array<string, array{ok:bool, error:string}>
	 */
	public static function install(): array {
		$results = array(
			'tables'  => self::create_tables(),
			'view'    => self::create_view(),
			'trigger' => self::create_trigger(),
		);

		update_option( self::DB_VERSION_OPTION, BURROW_WATCH_DB_VERSION, false );

		foreach ( $results as $step => $result ) {
			if ( ! $result['ok'] ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( '[burrow-watch] install step "%s" failed: %s', $step, $result['error'] ) );
			}
		}

		return $results;
	}

	public static function maybe_upgrade(): void {
		if ( get_option( self::DB_VERSION_OPTION ) !== BURROW_WATCH_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * @return array{ok:bool, error:string}
	 */
	private static function create_tables(): array {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$sightings       = self::sightings_table();
		$counts          = self::counts_table();

		// dbDelta is whitespace-sensitive: two spaces after PRIMARY KEY, one column per line.
		$sql = "CREATE TABLE {$sightings} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reported_at datetime NOT NULL,
  location varchar(191) NOT NULL,
  description text NOT NULL,
  reporter_email varchar(100) NOT NULL DEFAULT '',
  threat_level tinyint(3) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  KEY location (location),
  KEY reported_at (reported_at)
) {$charset_collate};
CREATE TABLE {$counts} (
  location varchar(191) NOT NULL,
  total bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (location)
) {$charset_collate};";

		$suppress = $wpdb->suppress_errors( true );
		dbDelta( $sql );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );

		$ok = self::table_exists( $sightings ) && self::table_exists( $counts );

		return array(
			'ok'    => $ok,
			'error' => $ok ? '' : ( $error ?: 'tables missing after dbDelta' ),
		);
	}

	/**
	 * @return array{ok:bool, error:string}
	 */
	private static function create_view(): array {
		$view      = self::view_name();
		$sightings = self::sightings_table();

		// SQL SECURITY INVOKER keeps the view usable after a copy to a server without the original definer.
		return self::run_statements(
			array(
				"DROP VIEW IF EXISTS `{$view}`",
				"CREATE SQL SECURITY INVOKER VIEW `{$view}` AS
					SELECT location,
						COUNT(*) AS total,
						MAX(threat_level) AS max_threat,
						MAX(reported_at) AS last_seen
					FROM `{$sightings}`
					GROUP BY location",
			),
			static fn(): bool => self::view_exists()
		);
	}

	/**
	 * @return array{ok:bool, error:string}
	 */
	private static function create_trigger(): array {
		$trigger   = self::trigger_name();
		$sightings = self::sightings_table();
		$counts    = self::counts_table();

		return self::run_statements(
			array(
				"DROP TRIGGER IF EXISTS `{$trigger}`",
				"CREATE TRIGGER `{$trigger}` AFTER INSERT ON `{$sightings}`
					FOR EACH ROW
					INSERT INTO `{$counts}` (location, total) VALUES (NEW.location, 1)
					ON DUPLICATE KEY UPDATE total = total + 1",
			),
			static fn(): bool => self::trigger_exists()
		);
	}

	/**
	 * Run DDL statements, collecting the first error (e.g. missing TRIGGER/CREATE VIEW privilege).
	 *
	 * @param string[]       $statements
	 * @param callable():bool $verify
	 * @return array{ok:bool, error:string}
	 */
	private static function run_statements( array $statements, callable $verify ): array {
		global $wpdb;

		$suppress = $wpdb->suppress_errors( true );
		$error    = '';
		foreach ( $statements as $statement ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- identifiers only, built from $wpdb->prefix.
			if ( false === $wpdb->query( $statement ) ) {
				$error = $wpdb->last_error ?: 'query failed';
				break;
			}
		}
		$wpdb->suppress_errors( $suppress );

		$ok = '' === $error && $verify();

		return array(
			'ok'    => $ok,
			'error' => $ok ? '' : ( $error ?: 'object missing after create' ),
		);
	}

	public static function table_exists( string $table ): bool {
		global $wpdb;
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND TABLE_TYPE = 'BASE TABLE'",
				$table
			)
		);
		return (int) $found > 0;
	}

	public static function view_exists(): bool {
		global $wpdb;
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				self::view_name()
			)
		);
		return (int) $found > 0;
	}

	public static function trigger_exists(): bool {
		global $wpdb;
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = %s',
				self::trigger_name()
			)
		);
		return (int) $found > 0;
	}
}
