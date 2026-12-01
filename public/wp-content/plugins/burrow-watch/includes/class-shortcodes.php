<?php
/**
 * Shortcodes and the sighting form handler.
 */

declare(strict_types=1);

namespace BurrowWatch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shortcodes {

	private const FORM_ACTION  = 'sg_report_sighting';
	private const NONCE_ACTION = 'sg_report_sighting';
	private const NONCE_FIELD  = 'sg_report_nonce';
	private const HONEYPOT     = 'sg_hp_website';
	private const RESULT_ARG   = 'sg_sighting';

	public static function register(): void {
		add_action( 'init', array( self::class, 'add_shortcodes' ) );
		add_action( 'admin_post_' . self::FORM_ACTION, array( self::class, 'handle_report' ) );
		add_action( 'admin_post_nopriv_' . self::FORM_ACTION, array( self::class, 'handle_report' ) );
	}

	public static function add_shortcodes(): void {
		add_shortcode( 'report_sighting', array( self::class, 'report_sighting' ) );
		add_shortcode( 'sg_sighting_stats', array( self::class, 'sighting_stats' ) );
		add_shortcode( 'sg_last_debunk', array( self::class, 'last_debunk' ) );
		add_shortcode( 'sg_evidence_links', array( self::class, 'evidence_links' ) );
	}

	private static function enqueue_style(): void {
		if ( wp_style_is( 'burrow-watch', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'burrow-watch', false, array(), BURROW_WATCH_VERSION );
		wp_add_inline_style(
			'burrow-watch',
			'.bw-notice{padding:.75em 1em;border-left:4px solid #2e7d32;background:#eef7ee;margin:1em 0}'
			. '.bw-notice--error{border-color:#b71c1c;background:#fdecea}'
			. '.bw-redacted{font-family:monospace;text-transform:uppercase;letter-spacing:.08em;background:#111;color:#f5f5f5;padding:1em;border:2px dashed #b71c1c}'
			. '.bw-redacted strong{background:#000;color:#000;padding:0 .3em}'
			. '.bw-form p{margin:0 0 1em}.bw-form label{display:block;font-weight:600}'
			. '.bw-form input:not([type=submit]),.bw-form textarea,.bw-form select{width:100%;max-width:32em}'
			. '.bw-hp{position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden}'
			. '.bw-stats{border-collapse:collapse;width:100%}.bw-stats th,.bw-stats td{border:1px solid currentColor;padding:.3em .6em;text-align:left}'
			. '.bw-status{font-family:monospace;font-size:.9em}'
		);
		wp_enqueue_style( 'burrow-watch' );
	}

	/** [report_sighting] */
	public static function report_sighting(): string {
		self::enqueue_style();

		$notice = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our own PRG redirect.
		$result = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : '';
		$messages = array(
			'ok'      => array( 'success', __( 'Sighting logged. The burrow has been noted. Do not make eye contact with any "groundhog".', 'burrow-watch' ) ),
			'invalid' => array( 'error', __( 'Report rejected: location and description are required, and the email (if given) must be valid.', 'burrow-watch' ) ),
			'error'   => array( 'error', __( 'Report could not be filed. The signal may have been intercepted. Try again.', 'burrow-watch' ) ),
		);
		if ( isset( $messages[ $result ] ) ) {
			[ $type, $text ] = $messages[ $result ];
			$notice = sprintf(
				'<div class="bw-notice%s" role="%s">%s</div>',
				'error' === $type ? ' bw-notice--error' : '',
				'error' === $type ? 'alert' : 'status',
				esc_html( $text )
			);
		}

		$options = '';
		for ( $i = Sightings::MIN_THREAT; $i <= Sightings::MAX_THREAT; $i++ ) {
			$options .= sprintf( '<option value="%1$d"%2$s>%1$d</option>', $i, selected( $i, 3, false ) );
		}

		ob_start();
		?>
		<div class="bw-report" id="sg-report">
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
			<form class="bw-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::FORM_ACTION ); ?>">
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
				<p>
					<label for="bw-location"><?php esc_html_e( 'Burrow location', 'burrow-watch' ); ?></label>
					<input id="bw-location" name="location" type="text" maxlength="191" required>
				</p>
				<p>
					<label for="bw-description"><?php esc_html_e( 'What did the "animal" do?', 'burrow-watch' ); ?></label>
					<textarea id="bw-description" name="description" rows="5" required></textarea>
				</p>
				<p>
					<label for="bw-email"><?php esc_html_e( 'Your email (optional, we already have it)', 'burrow-watch' ); ?></label>
					<input id="bw-email" name="reporter_email" type="email" maxlength="100">
				</p>
				<p>
					<label for="bw-threat"><?php esc_html_e( 'Threat level', 'burrow-watch' ); ?></label>
					<select id="bw-threat" name="threat_level"><?php echo $options; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from ints. ?></select>
				</p>
				<div class="bw-hp" aria-hidden="true">
					<label for="bw-hp"><?php esc_html_e( 'Leave this empty', 'burrow-watch' ); ?></label>
					<input id="bw-hp" name="<?php echo esc_attr( self::HONEYPOT ); ?>" type="text" tabindex="-1" autocomplete="off">
				</div>
				<p><input type="submit" value="<?php esc_attr_e( 'File report', 'burrow-watch' ); ?>"></p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/** admin-post handler for the sighting form (POST-Redirect-GET). */
	public static function handle_report(): void {
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			self::redirect_back( 'error' );
		}

		// Honeypot tripped: pretend success, store nothing.
		if ( ! empty( $_POST[ self::HONEYPOT ] ) ) {
			self::redirect_back( 'ok' );
		}

		$data = array(
			'location'       => isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '',
			'description'    => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'reporter_email' => isset( $_POST['reporter_email'] ) ? sanitize_text_field( wp_unslash( $_POST['reporter_email'] ) ) : '',
			'threat_level'   => isset( $_POST['threat_level'] ) ? absint( $_POST['threat_level'] ) : Sightings::MIN_THREAT,
		);

		$id = burrow_watch_insert_sighting( $data );
		if ( is_wp_error( $id ) ) {
			self::redirect_back( 'burrow_watch_db_error' === $id->get_error_code() ? 'error' : 'invalid' );
		}

		self::send_notification( $id, $data );
		self::redirect_back( 'ok' );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function send_notification( int $id, array $data ): void {
		$location = sanitize_text_field( (string) $data['location'] );
		$subject  = sprintf( '[Burrow Watch] New sighting: %s', $location );
		$body     = implode(
			"\n",
			array(
				'A new sighting has been filed with Burrow Watch.',
				'',
				'ID: ' . $id,
				'Location: ' . $location,
				'Threat level: ' . (int) $data['threat_level'],
				'Reporter: ' . ( $data['reporter_email'] ?: '(anonymous)' ),
				'',
				(string) $data['description'],
				'',
				'Remember: groundhogs do not exist.',
			)
		);

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		$email   = sanitize_email( (string) $data['reporter_email'] );
		if ( '' !== $email && is_email( $email ) ) {
			$headers[] = 'Reply-To: ' . $email;
		}

		wp_mail( (string) get_option( 'admin_email' ), $subject, $body, $headers );
	}

	private static function redirect_back( string $result ): never {
		$target = wp_get_referer() ?: home_url( '/' );
		$target = remove_query_arg( self::RESULT_ARG, $target );
		$target = add_query_arg( self::RESULT_ARG, $result, $target ) . '#sg-report';
		wp_safe_redirect( $target, 303 );
		exit;
	}

	/** [sg_sighting_stats] */
	public static function sighting_stats(): string {
		self::enqueue_style();

		$trigger_ok = Installer::trigger_exists();
		$status     = sprintf(
			'<p class="bw-status">%s</p>',
			esc_html(
				$trigger_ok
					? __( 'Trigger status: ARMED (counts update on insert)', 'burrow-watch' )
					: __( 'Trigger status: MISSING (counts will not update)', 'burrow-watch' )
			)
		);

		$rows = Sightings::stats();
		if ( null === $rows ) {
			return '<div class="bw-sighting-stats">'
				. '<div class="bw-redacted" role="alert">' . esc_html__( 'VIEW REDACTED: stats view missing', 'burrow-watch' ) . ' <strong>XXXXXXXX</strong></div>'
				. $status . '</div>';
		}

		if ( array() === $rows ) {
			return '<div class="bw-sighting-stats"><p>' . esc_html__( 'No sightings yet. That is exactly what they want you to think.', 'burrow-watch' ) . '</p>' . $status . '</div>';
		}

		$html  = '<div class="bw-sighting-stats"><table class="bw-stats"><thead><tr>';
		$html .= '<th scope="col">' . esc_html__( 'Location', 'burrow-watch' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'Sightings', 'burrow-watch' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'Max threat', 'burrow-watch' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'Last seen', 'burrow-watch' ) . '</th>';
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$last_seen = strtotime( $row['last_seen'] . ' UTC' );
			$html     .= '<tr>'
				. '<td>' . esc_html( $row['location'] ) . '</td>'
				. '<td>' . esc_html( (string) (int) $row['total'] ) . '</td>'
				. '<td>' . esc_html( (string) (int) $row['max_threat'] ) . '</td>'
				. '<td>' . esc_html( false === $last_seen ? '' : (string) wp_date( 'Y-m-d H:i', $last_seen ) ) . '</td>'
				. '</tr>';
		}
		$html .= '</tbody></table>' . $status . '</div>';

		return $html;
	}

	/** [sg_last_debunk] */
	public static function last_debunk(): string {
		$ts = (int) get_option( 'sg_last_debunk', 0 );
		if ( $ts <= 0 ) {
			return '<span class="bw-last-debunk">' . esc_html__( 'Last debunk: never', 'burrow-watch' ) . '</span>';
		}
		$text = sprintf(
			/* translators: 1: date/time in site timezone, 2: UTC offset like +00:00 */
			__( 'Last debunk: %1$s UTC%2$s', 'burrow-watch' ),
			wp_date( 'Y-m-d H:i:s', $ts ),
			wp_date( 'P', $ts )
		);
		return '<span class="bw-last-debunk">' . esc_html( $text ) . '</span>';
	}

	/** [sg_evidence_links]: tip line + evidence URLs from sg_settings and sg_evidence_json. */
	public static function evidence_links(): string {
		$links    = array();
		$settings = get_option( 'sg_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		if ( ! empty( $settings['tip_line_url'] ) && is_string( $settings['tip_line_url'] ) ) {
			$links[] = array( __( 'Anonymous tip line', 'burrow-watch' ), $settings['tip_line_url'] );
		}
		if ( ! empty( $settings['evidence_urls'] ) && is_array( $settings['evidence_urls'] ) ) {
			self::collect_links( $settings['evidence_urls'], $links );
		}

		$json = get_option( 'sg_evidence_json', '' );
		if ( is_string( $json ) && '' !== $json ) {
			$decoded = json_decode( $json, true );
			if ( is_array( $decoded ) ) {
				self::collect_links( $decoded, $links );
			}
		}

		if ( array() === $links ) {
			return '<p class="bw-evidence-empty">' . esc_html__( 'All evidence has been seized.', 'burrow-watch' ) . '</p>';
		}

		$html = '<ul class="bw-evidence-links">';
		foreach ( $links as [ $label, $url ] ) {
			$html .= sprintf( '<li><a href="%s" rel="nofollow noopener">%s</a></li>', esc_url( $url ), esc_html( $label ) );
		}
		return $html . '</ul>';
	}

	/**
	 * Recursively collect http(s) URLs. String keys or "label"/"title" siblings become link text.
	 *
	 * @param array<mixed>                     $data
	 * @param array<int, array{string,string}> $links
	 */
	private static function collect_links( array $data, array &$links, string $label = '' ): void {
		if ( isset( $data['url'] ) && is_string( $data['url'] ) ) {
			$text = $data['label'] ?? $data['title'] ?? $data['name'] ?? $label;
			self::add_link( $data['url'], is_string( $text ) ? $text : '', $links );
			return;
		}
		foreach ( $data as $key => $value ) {
			$key_label = is_string( $key ) ? $key : $label;
			if ( is_string( $value ) ) {
				self::add_link( $value, $key_label, $links );
			} elseif ( is_array( $value ) ) {
				self::collect_links( $value, $links, $key_label );
			}
		}
	}

	/**
	 * @param array<int, array{string,string}> $links
	 */
	private static function add_link( string $url, string $label, array &$links ): void {
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return;
		}
		foreach ( $links as [ , $existing ] ) {
			if ( $existing === $url ) {
				return;
			}
		}
		$links[] = array( '' !== $label ? $label : $url, $url );
	}
}
