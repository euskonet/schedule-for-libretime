<?php
/**
 * Public REST endpoints: JSON schedule, now playing and an iCalendar feed.
 *
 * @package ScheduleForLibreTime
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST API.
 */
class SFLT_REST {

	const NS = 'sflt/v1';

	/**
	 * Register routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/schedule',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'schedule' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/now',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'now' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/schedule\.ics',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ics' ),
				'permission_callback' => static function () {
					return (bool) SFLT_Client::settings()['ics'];
				},
			)
		);
	}

	/**
	 * GET /schedule
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function schedule() {
		$schedule = SFLT_Client::get_schedule();
		if ( is_wp_error( $schedule ) ) {
			return new WP_Error( $schedule->get_error_code(), __( 'The programme schedule is not available right now.', 'schedule-for-libretime' ), array( 'status' => 503 ) );
		}
		$tz    = SFLT_Client::timezone();
		$items = array();
		foreach ( $schedule['items'] as $item ) {
			$item['start_iso'] = wp_date( 'c', $item['start'], $tz );
			$item['end_iso']   = wp_date( 'c', $item['end'], $tz );
			$items[]           = $item;
		}
		$response = rest_ensure_response(
			array(
				'timezone' => $tz->getName(),
				'fetched'  => $schedule['fetched'],
				'shows'    => $items,
			)
		);
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * GET /now
	 *
	 * @return WP_REST_Response
	 */
	public static function now() {
		$response = rest_ensure_response( SFLT_Renderer::now_data() );
		$response->header( 'Cache-Control', 'public, max-age=20' );
		return $response;
	}

	/**
	 * GET /schedule.ics — the body is written by serve_ics().
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ics() {
		$schedule = SFLT_Client::get_schedule();
		if ( is_wp_error( $schedule ) ) {
			return new WP_Error( $schedule->get_error_code(), __( 'The programme schedule is not available right now.', 'schedule-for-libretime' ), array( 'status' => 503 ) );
		}
		return rest_ensure_response( self::build_ics( $schedule['items'] ) );
	}

	/**
	 * Send the iCalendar feed raw instead of JSON-encoded.
	 *
	 * @param bool             $served  Whether the request was already served.
	 * @param WP_HTTP_Response $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function serve_ics( $served, $result, $request ) {
		if ( $served || '/' . self::NS . '/schedule.ics' !== $request->get_route() || $result->is_error() ) {
			return $served;
		}
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="schedule.ics"' );
		header( 'Cache-Control: public, max-age=900' );
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput -- iCalendar text, escaped in build_ics().
		return true;
	}

	/**
	 * Build an iCalendar document.
	 *
	 * @param array $items Shows.
	 * @return string
	 */
	public static function build_ics( array $items ) {
		$s     = SFLT_Client::settings();
		$name  = SFLT_Client::station_name();
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$stamp = gmdate( 'Ymd\THis\Z' );

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Schedule for LibreTime//' . SFLT_VERSION . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::esc( $name ),
			'X-WR-TIMEZONE:' . SFLT_Client::timezone()->getName(),
			'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
			'X-PUBLISHED-TTL:PT6H',
		);
		foreach ( $items as $item ) {
			$uid     = ( $item['instance_id'] ? $item['instance_id'] : md5( $item['start'] . $item['name'] ) ) . '@' . $host;
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . $uid;
			$lines[] = 'DTSTAMP:' . $stamp;
			$lines[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', $item['start'] );
			$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', max( $item['end'], $item['start'] + 60 ) );
			$lines[] = 'SUMMARY:' . self::esc( $item['name'] );
			if ( $item['description'] ) {
				$lines[] = 'DESCRIPTION:' . self::esc( $item['description'] );
			}
			if ( $item['url'] ) {
				$lines[] = 'URL:' . $item['url'];
			}
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Escape an iCalendar TEXT value.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function esc( $text ) {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '' ), (string) $text );
	}

	/**
	 * Fold lines longer than 75 octets (RFC 5545 §3.1), without splitting UTF-8 characters.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( $line ) {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		$max   = 75;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( strlen( $chunk ) + strlen( $char ) > $max ) {
				$out  .= $chunk . "\r\n ";
				$chunk = '';
				$max   = 74; // Continuation lines start with a space.
			}
			$chunk .= $char;
		}
		return $out . $chunk;
	}
}
