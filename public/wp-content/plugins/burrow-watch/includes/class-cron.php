<?php
/**
 * Cron: sg_debunk_pulse (every five minutes) and sg_daily_debunk (daily digest).
 */

declare(strict_types=1);

namespace BurrowWatch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cron {

	public const PULSE    = 'sg_debunk_pulse';
	public const DAILY    = 'sg_daily_debunk';
	public const SCHEDULE = 'sg_five_minutes';
	public const OPTION   = 'sg_last_debunk';

	public static function register(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedule' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::PULSE, array( self::class, 'pulse' ) );
		add_action( self::DAILY, array( self::class, 'daily' ) );
	}

	/**
	 * @param array<string, array{interval:int, display:string}> $schedules
	 * @return array<string, array{interval:int, display:string}>
	 */
	public static function add_schedule( $schedules ): array {
		$schedules = is_array( $schedules ) ? $schedules : array();
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (Burrow Watch)', 'burrow-watch' ),
		);
		return $schedules;
	}

	/** Idempotent: runs on activation and lazily on init. */
	public static function schedule(): void {
		// The custom interval must be known even when called from the activation hook.
		if ( ! has_filter( 'cron_schedules', array( self::class, 'add_schedule' ) ) ) {
			add_filter( 'cron_schedules', array( self::class, 'add_schedule' ) );
		}
		if ( ! wp_next_scheduled( self::PULSE ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::PULSE );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::PULSE );
		wp_clear_scheduled_hook( self::DAILY );
	}

	public static function pulse(): void {
		update_option( self::OPTION, time(), false );
	}

	public static function daily(): void {
		update_option( self::OPTION, time(), false );

		$count  = Sightings::count();
		$counts = Sightings::counts();

		$lines = array(
			'Burrow Watch daily debunk digest',
			'Date: ' . wp_date( 'Y-m-d H:i:s T' ),
			'',
			'Total sightings: ' . ( null === $count ? 'unknown (table unreadable)' : (string) $count ),
			'Stats view: ' . ( Installer::view_exists() ? 'present' : 'MISSING' ),
			'Counts trigger: ' . ( Installer::trigger_exists() ? 'present' : 'MISSING' ),
		);
		if ( $counts ) {
			$lines[] = '';
			$lines[] = 'Sightings by location (trigger-maintained):';
			foreach ( array_slice( $counts, 0, 20 ) as $row ) {
				$lines[] = sprintf( '  %s: %d', $row['location'], (int) $row['total'] );
			}
		}
		$lines[] = '';
		$lines[] = 'Groundhog Day has been debunked again. Stay vigilant.';

		wp_mail(
			(string) get_option( 'admin_email' ),
			sprintf( '[Burrow Watch] Daily debunk digest: %s sightings', null === $count ? '?' : (string) $count ),
			implode( "\n", $lines ),
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);
	}
}
