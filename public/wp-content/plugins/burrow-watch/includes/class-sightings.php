<?php
/**
 * Sightings data access.
 */

declare(strict_types=1);

namespace BurrowWatch;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sightings {

	public const MIN_THREAT = 1;
	public const MAX_THREAT = 5;

	/**
	 * Validate, sanitize and insert a sighting.
	 *
	 * @param array<string, mixed> $data
	 */
	public static function insert( array $data ): int|WP_Error {
		global $wpdb;

		$location    = sanitize_text_field( (string) ( $data['location'] ?? '' ) );
		$description = sanitize_textarea_field( (string) ( $data['description'] ?? '' ) );
		$email_raw   = trim( (string) ( $data['reporter_email'] ?? '' ) );
		$email       = '' === $email_raw ? '' : sanitize_email( $email_raw );
		$threat      = (int) ( $data['threat_level'] ?? self::MIN_THREAT );
		$threat      = max( self::MIN_THREAT, min( self::MAX_THREAT, $threat ) );

		if ( '' === $location || mb_strlen( $location ) > 191 ) {
			return new WP_Error( 'burrow_watch_invalid_location', __( 'Location is required (max 191 characters).', 'burrow-watch' ) );
		}
		if ( '' === $description ) {
			return new WP_Error( 'burrow_watch_invalid_description', __( 'Description is required.', 'burrow-watch' ) );
		}
		if ( '' !== $email_raw && ! is_email( $email ) ) {
			return new WP_Error( 'burrow_watch_invalid_email', __( 'Reporter email is invalid.', 'burrow-watch' ) );
		}

		// Stored in UTC.
		$reported_at = gmdate( 'Y-m-d H:i:s' );
		if ( ! empty( $data['reported_at'] ) ) {
			$ts = strtotime( (string) $data['reported_at'] . ' UTC' );
			if ( false === $ts ) {
				return new WP_Error( 'burrow_watch_invalid_date', __( 'reported_at is not a valid date.', 'burrow-watch' ) );
			}
			$reported_at = gmdate( 'Y-m-d H:i:s', $ts );
		}

		$suppress = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert(
			Installer::sightings_table(),
			array(
				'reported_at'    => $reported_at,
				'location'       => $location,
				'description'    => $description,
				'reporter_email' => $email,
				'threat_level'   => $threat,
			),
			array( '%s', '%s', '%s', '%s', '%d' )
		);
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );

		if ( false === $inserted ) {
			// Don't leak SQL to callers; log it instead.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[burrow-watch] insert failed: ' . $error );
			return new WP_Error( 'burrow_watch_db_error', __( 'Could not save the sighting.', 'burrow-watch' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/** Total sightings, or null if the table is unreadable. */
	public static function count(): ?int {
		global $wpdb;
		$table    = Installer::sightings_table();
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
		$wpdb->suppress_errors( $suppress );
		return null === $count ? null : (int) $count;
	}

	/**
	 * Rows from the stats view, or null when the view is missing/unreadable.
	 *
	 * @return array<int, array{location:string,total:string,max_threat:string,last_seen:string}>|null
	 */
	public static function stats(): ?array {
		global $wpdb;
		if ( ! Installer::view_exists() ) {
			return null;
		}
		$view     = Installer::view_name();
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( "SELECT location, total, max_threat, last_seen FROM `{$view}` ORDER BY total DESC, location ASC LIMIT 100", ARRAY_A );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		return '' !== $error ? null : ( $rows ?: array() );
	}

	/**
	 * Rows from the trigger-maintained counts table, or null if unreadable.
	 *
	 * @return array<int, array{location:string,total:string}>|null
	 */
	public static function counts(): ?array {
		global $wpdb;
		$table    = Installer::counts_table();
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results( "SELECT location, total FROM `{$table}` ORDER BY total DESC, location ASC LIMIT 100", ARRAY_A );
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		return '' !== $error ? null : ( $rows ?: array() );
	}
}
