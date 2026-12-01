<?php
/**
 * REST: GET /wp-json/sg/v1/status — public, read-only health check.
 */

declare(strict_types=1);

namespace BurrowWatch;

use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rest {

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			'sg/v1',
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Shared by REST and WP-CLI.
	 *
	 * @return array{version:string, theme_version:?string, last_debunk:?int, sightings:?int, view_ok:bool, trigger_ok:bool, tinfoil:mixed}
	 */
	public static function status_data(): array {
		$theme         = wp_get_theme( 'shadowgov' );
		$last_debunk   = (int) get_option( Cron::OPTION, 0 );

		return array(
			'version'       => BURROW_WATCH_VERSION,
			'theme_version' => $theme->exists() ? (string) $theme->get( 'Version' ) : null,
			'last_debunk'   => $last_debunk > 0 ? $last_debunk : null,
			'sightings'     => Sightings::count(),
			'view_ok'       => Installer::view_exists(),
			'trigger_ok'    => Installer::trigger_exists(),
			'tinfoil'       => apply_filters( 'sg_tinfoil_info', null ),
		);
	}

	public static function status(): WP_REST_Response {
		$response = new WP_REST_Response( self::status_data(), 200 );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}
}
