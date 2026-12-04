<?php
/**
 * HTML output: shortcodes, blocks and JSON-LD.
 *
 * @package ScheduleForLibreTime
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renderer.
 */
class SFLT_Renderer {

	/**
	 * Shows rendered on this page, for JSON-LD.
	 *
	 * @var array
	 */
	private static $rendered = array();

	/**
	 * Default schedule attributes.
	 *
	 * @return array
	 */
	public static function schedule_defaults() {
		return array(
			'layout'           => 'list',  // list | week | upcoming.
			'days'             => 7,
			'limit'            => 0,
			'title'            => '',
			'show_end'         => 1,
			'show_description' => 0,
			'show_images'      => 0,
			'show_empty'       => 1,
			'link'             => 1,
			'hide_past'        => 1,
			'heading'          => 'h3',
			'class'            => '',
		);
	}

	/**
	 * Default now-playing attributes.
	 *
	 * @return array
	 */
	public static function now_defaults() {
		return array(
			'show_track'  => 1,
			'show_next'   => 1,
			'show_image'  => 0,
			'show_player' => 1,
			'refresh'     => 60,
			'label'       => '',
			'class'       => '',
		);
	}

	/**
	 * [libretime_schedule] shortcode.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_schedule( $atts ) {
		$atts = shortcode_atts( self::schedule_defaults(), is_array( $atts ) ? $atts : array(), 'libretime_schedule' );
		return self::render_schedule( $atts );
	}

	/**
	 * [libretime_now] shortcode.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_now( $atts ) {
		$atts = shortcode_atts( self::now_defaults(), is_array( $atts ) ? $atts : array(), 'libretime_now' );
		return self::render_now( $atts );
	}

	/**
	 * Truthy shortcode value ("1", "yes", "true", true).
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function bool( $v ) {
		return is_bool( $v ) ? $v : in_array( strtolower( (string) $v ), array( '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * Enqueue front-end assets.
	 */
	private static function enqueue() {
		wp_enqueue_style( 'sflt' );
		wp_enqueue_script( 'sflt' );
	}

	/**
	 * Opening tag attributes shared by every widget.
	 *
	 * @param string $classes Classes.
	 * @param string $wrapper Block wrapper attributes, if any.
	 * @param array  $data    data-* attributes.
	 * @return string
	 */
	private static function open_attrs( $classes, $wrapper, array $data = array() ) {
		$accent = SFLT_Client::accent();
		$style  = $accent['color'] ? '--sflt-accent:' . $accent['color'] . ';--sflt-accent-text:' . $accent['text'] : '';
		$out    = '';
		if ( $wrapper ) {
			// Merge our classes and style into the block wrapper attributes.
			$wrapper = preg_replace( '/class="([^"]*)"/', 'class="$1 ' . esc_attr( $classes ) . '"', $wrapper, 1, $n );
			if ( ! $n ) {
				$wrapper .= ' class="' . esc_attr( $classes ) . '"';
			}
			if ( $style ) {
				$wrapper = preg_match( '/style="/', $wrapper )
					? preg_replace( '/style="([^"]*)"/', 'style="$1;' . esc_attr( $style ) . '"', $wrapper, 1 )
					: $wrapper . ' style="' . esc_attr( $style ) . '"';
			}
			$out = ' ' . $wrapper;
		} else {
			$out = ' class="' . esc_attr( $classes ) . '"' . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' );
		}
		foreach ( $data as $k => $v ) {
			$out .= ' data-' . $k . '="' . esc_attr( $v ) . '"';
		}
		return $out;
	}

	/**
	 * Sanitize a space separated class list.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	private static function class_list( $classes ) {
		return implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $classes ) ) ) );
	}

	/**
	 * Error / notice box. Details only for people who can fix it.
	 *
	 * @param WP_Error $error Error.
	 * @return string
	 */
	private static function error_box( WP_Error $error ) {
		$msg = __( 'The programme schedule is not available right now.', 'schedule-for-libretime' );
		if ( current_user_can( 'manage_options' ) ) {
			$msg .= ' ' . $error->get_error_message();
		}
		return '<p class="sflt-empty">' . esc_html( $msg ) . '</p>';
	}

	/**
	 * Render the schedule.
	 *
	 * @param array  $atts    Attributes (see schedule_defaults()).
	 * @param string $wrapper Extra wrapper attributes (from blocks).
	 * @return string
	 */
	public static function render_schedule( array $atts, $wrapper = '' ) {
		$atts   = wp_parse_args( $atts, self::schedule_defaults() );
		$layout = in_array( $atts['layout'], array( 'list', 'week', 'upcoming' ), true ) ? $atts['layout'] : 'list';
		$days   = min( 14, max( 1, (int) $atts['days'] ) );
		$limit  = max( 0, (int) $atts['limit'] );
		if ( 'upcoming' === $layout && ! $limit ) {
			$limit = 5;
		}
		$heading = in_array( $atts['heading'], array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ), true ) ? $atts['heading'] : 'h3';
		$opts    = array(
			'show_end'         => self::bool( $atts['show_end'] ),
			'show_description' => self::bool( $atts['show_description'] ),
			'show_images'      => self::bool( $atts['show_images'] ),
			'link'             => self::bool( $atts['link'] ),
			'with_day'         => 'upcoming' === $layout,
		);

		self::enqueue();

		$classes = trim( 'sflt sflt-schedule sflt-layout-' . $layout . ' ' . self::class_list( $atts['class'] ) );
		$html    = '<div' . self::open_attrs( $classes, $wrapper, array( 'sflt-hide-past' => self::bool( $atts['hide_past'] ) ? '1' : '0' ) ) . '>';
		if ( '' !== trim( (string) $atts['title'] ) ) {
			$html .= '<' . $heading . ' class="sflt-title">' . esc_html( $atts['title'] ) . '</' . $heading . '>';
		}

		$schedule = SFLT_Client::get_schedule();
		if ( is_wp_error( $schedule ) ) {
			return $html . self::error_box( $schedule ) . '</div>';
		}

		$tz    = SFLT_Client::timezone();
		$now   = time();
		$today = wp_date( 'Y-m-d', $now, $tz );

		// Upcoming shows only (including the one on air), optionally capped.
		$items = array();
		foreach ( $schedule['items'] as $item ) {
			if ( $item['end'] > $now || ( $item['end'] === $item['start'] && $item['start'] >= $now ) ) {
				$items[] = $item;
			}
		}

		if ( 'upcoming' === $layout ) {
			$items = array_slice( $items, 0, $limit );
			if ( ! $items ) {
				$html .= '<p class="sflt-empty">' . esc_html__( 'No upcoming shows.', 'schedule-for-libretime' ) . '</p>';
			} else {
				$html .= '<ul class="sflt-items">';
				foreach ( $items as $item ) {
					$html .= self::item_html( $item, $opts, $tz, $now );
				}
				$html .= '</ul>';
			}
			return $html . '</div>';
		}

		// Group by local day. A show that started yesterday and is still on air goes under today.
		$day_keys = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$day_keys[] = wp_date( 'Y-m-d', strtotime( $today . ' 12:00:00 +' . $i . ' days' ), new DateTimeZone( 'UTC' ) );
		}
		$by_day = array_fill_keys( $day_keys, array() );
		$count  = 0;
		foreach ( $items as $item ) {
			$key = wp_date( 'Y-m-d', $item['start'], $tz );
			if ( $key < $today ) {
				$key = $today;
			}
			if ( ! isset( $by_day[ $key ] ) ) {
				continue;
			}
			if ( $limit && $count >= $limit ) {
				break;
			}
			$by_day[ $key ][] = $item;
			++$count;
		}

		$show_empty = self::bool( $atts['show_empty'] );
		$day_tag    = 'p' === $heading ? 'p' : 'h' . min( 6, (int) substr( $heading, 1 ) + ( '' !== trim( (string) $atts['title'] ) ? 1 : 0 ) );
		/* translators: Date format for day headings, see https://www.php.net/manual/datetime.format.php */
		$date_format = _x( 'l, F j', 'day heading date format', 'schedule-for-libretime' );
		$tomorrow    = $day_keys[1] ?? '';

		$html .= '<div class="sflt-days">';
		foreach ( $by_day as $key => $day_items ) {
			if ( ! $day_items && ! $show_empty ) {
				continue;
			}
			$noon  = ( new DateTimeImmutable( $key . ' 12:00:00', $tz ) )->getTimestamp();
			$label = '';
			if ( $key === $today ) {
				$label = __( 'Today', 'schedule-for-libretime' );
			} elseif ( $key === $tomorrow ) {
				$label = __( 'Tomorrow', 'schedule-for-libretime' );
			}
			$html .= '<section class="sflt-day' . ( $key === $today ? ' is-today' : '' ) . '" data-day="' . esc_attr( $key ) . '">';
			$html .= '<' . $day_tag . ' class="sflt-day-title">';
			if ( $label ) {
				$html .= '<span class="sflt-day-label">' . esc_html( $label ) . '</span> ';
			}
			$html .= '<span class="sflt-day-date">' . esc_html( wp_date( $date_format, $noon, $tz ) ) . '</span>';
			$html .= '</' . $day_tag . '>';
			if ( $day_items ) {
				$html .= '<ul class="sflt-items">';
				foreach ( $day_items as $item ) {
					$html .= self::item_html( $item, $opts, $tz, $now );
				}
				$html .= '</ul>';
			}
			$html .= '<p class="sflt-empty"' . ( $day_items ? ' hidden' : '' ) . '>' . esc_html__( 'No shows scheduled.', 'schedule-for-libretime' ) . '</p>';
			$html .= '</section>';
		}
		$html .= '</div>';

		if ( $schedule['stale'] && current_user_can( 'manage_options' ) ) {
			$html .= '<p class="sflt-stale">' . esc_html__( 'Showing a cached copy: the station could not be reached.', 'schedule-for-libretime' ) . '</p>';
		}

		return $html . '</div>';
	}

	/**
	 * One show.
	 *
	 * @param array        $item Show.
	 * @param array        $opts Options.
	 * @param DateTimeZone $tz   Timezone.
	 * @param int          $now  Now.
	 * @return string
	 */
	private static function item_html( array $item, array $opts, DateTimeZone $tz, $now ) {
		self::$rendered[ $item['instance_id'] ? $item['instance_id'] : $item['start'] . $item['name'] ] = $item;

		$time_format = get_option( 'time_format', 'H:i' );
		$live        = $item['start'] <= $now && $now < $item['end'];

		$html = '<li class="sflt-item' . ( $live ? ' is-live' : '' ) . '" data-start="' . (int) $item['start'] . '" data-end="' . (int) $item['end'] . '">';
		if ( $opts['show_images'] && $item['image'] ) {
			$html .= '<img class="sflt-image" src="' . esc_url( $item['image'] ) . '" alt="" loading="lazy" decoding="async" width="56" height="56">';
		}
		$html .= '<div class="sflt-body">';
		$html .= '<span class="sflt-when">';
		if ( $opts['with_day'] ) {
			$day   = wp_date( 'Y-m-d', $item['start'], $tz );
			$today = wp_date( 'Y-m-d', $now, $tz );
			if ( $day === $today ) {
				$day_label = __( 'Today', 'schedule-for-libretime' );
			} elseif ( wp_date( 'Y-m-d', $now + DAY_IN_SECONDS, $tz ) === $day ) {
				$day_label = __( 'Tomorrow', 'schedule-for-libretime' );
			} else {
				/* translators: Short date format for upcoming shows, e.g. "Mon 30". */
				$day_label = wp_date( _x( 'D j', 'short day format', 'schedule-for-libretime' ), $item['start'], $tz );
			}
			$html .= '<span class="sflt-day-short">' . esc_html( $day_label ) . '</span> ';
		}
		$html .= '<time class="sflt-time" datetime="' . esc_attr( wp_date( 'c', $item['start'], $tz ) ) . '">' . esc_html( wp_date( $time_format, $item['start'], $tz ) ) . '</time>';
		if ( $opts['show_end'] && $item['end'] > $item['start'] ) {
			$html .= '<span class="sflt-sep" aria-hidden="true">–</span><time class="sflt-time sflt-end" datetime="' . esc_attr( wp_date( 'c', $item['end'], $tz ) ) . '">' . esc_html( wp_date( $time_format, $item['end'], $tz ) ) . '</time>';
		}
		$html .= '</span> ';
		$name  = esc_html( $item['name'] );
		if ( $opts['link'] && $item['url'] ) {
			$name = '<a href="' . esc_url( $item['url'] ) . '">' . $name . '</a>';
		}
		$html .= '<span class="sflt-name">' . $name . '</span>';
		$html .= ' <span class="sflt-badge">' . esc_html( SFLT_Client::live_label() ) . '</span>';
		if ( $opts['show_description'] && $item['description'] ) {
			$html .= '<p class="sflt-desc">' . esc_html( $item['description'] ) . '</p>';
		}
		$html .= '</div></li>';
		return $html;
	}

	/**
	 * Data for the now-playing widget (also used by the REST endpoint).
	 *
	 * @return array
	 */
	public static function now_data() {
		$now         = SFLT_Client::get_now();
		$tz          = SFLT_Client::timezone();
		$time_format = get_option( 'time_format', 'H:i' );
		$show        = $now['show'];
		$next        = $now['next'];
		$logo        = SFLT_Client::get_station()['logo'];
		return array(
			'image' => $show && $show['image'] ? $show['image'] : $logo,
			'show'  => $show ? array(
				'name'  => $show['name'],
				'url'   => $show['url'],
				'image' => $show['image'],
				'start' => $show['start'],
				'end'   => $show['end'],
				'time'  => wp_date( $time_format, $show['start'], $tz ) . '–' . wp_date( $time_format, $show['end'], $tz ),
			) : null,
			'track' => $now['track'],
			'next'  => $next ? array(
				'name'  => $next['name'],
				'url'   => $next['url'],
				'start' => $next['start'],
				'time'  => wp_date( $time_format, $next['start'], $tz ),
			) : null,
		);
	}

	/**
	 * Render the now-playing widget.
	 *
	 * @param array  $atts    Attributes (see now_defaults()).
	 * @param string $wrapper Extra wrapper attributes (from blocks).
	 * @return string
	 */
	public static function render_now( array $atts, $wrapper = '' ) {
		$atts       = wp_parse_args( $atts, self::now_defaults() );
		$show_track = self::bool( $atts['show_track'] );
		$show_next  = self::bool( $atts['show_next'] );
		$show_image = self::bool( $atts['show_image'] );
		$stream     = self::bool( $atts['show_player'] ) ? SFLT_Client::stream_url() : '';
		$refresh    = max( 0, (int) $atts['refresh'] );
		if ( $refresh && $refresh < 15 ) {
			$refresh = 15;
		}

		self::enqueue();

		$data  = self::now_data();
		$label = '' !== trim( (string) $atts['label'] ) ? $atts['label'] : SFLT_Client::live_label();

		$classes = trim( 'sflt sflt-now' . ( $data['show'] || $data['track'] ? ' is-live' : '' ) . ' ' . self::class_list( $atts['class'] ) );
		$attrs   = array(
			'sflt-refresh'  => (string) $refresh,
			'sflt-endpoint' => rest_url( 'sflt/v1/now' ),
			'sflt-track'    => $show_track ? '1' : '0',
			'sflt-next'     => $show_next ? '1' : '0',
			'sflt-image'    => $show_image ? '1' : '0',
		);

		$html = '<div' . self::open_attrs( $classes, $wrapper, $attrs ) . ' aria-live="polite">';
		if ( $stream ) {
			$html .= '<button type="button" class="sflt-play" data-sflt-stream="' . esc_url( $stream ) . '"'
				. ' data-label-play="' . esc_attr__( 'Listen live', 'schedule-for-libretime' ) . '"'
				. ' data-label-pause="' . esc_attr__( 'Stop', 'schedule-for-libretime' ) . '"'
				. ' data-label-loading="' . esc_attr__( 'Connecting to the live stream…', 'schedule-for-libretime' ) . '"'
				. ' data-label-error="' . esc_attr__( 'The live stream could not be played. Try again.', 'schedule-for-libretime' ) . '"'
				. ' aria-label="' . esc_attr__( 'Listen live', 'schedule-for-libretime' ) . '" aria-pressed="false">'
				. '<svg class="sflt-icon-play" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M8 5v14l11-7z" fill="currentColor"/></svg>'
				. '<svg class="sflt-icon-stop" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="M7 7h10v10H7z" fill="currentColor"/></svg>'
				. '<svg class="sflt-icon-load" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2.5" opacity=".3"/><path d="M12 3a9 9 0 0 1 9 9" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>'
				. '</button>';
		}
		$img   = $show_image ? $data['image'] : '';
		$html .= '<img class="sflt-now-image" src="' . esc_url( $img ) . '" alt="" width="64" height="64"' . ( $img ? '' : ' hidden' ) . '>';
		$html .= '<div class="sflt-now-body">';
		$html .= '<span class="sflt-now-label">' . esc_html( $label ) . '</span> ';

		$show_html = '';
		if ( $data['show'] ) {
			$show_html = esc_html( $data['show']['name'] );
			if ( $data['show']['url'] ) {
				$show_html = '<a href="' . esc_url( $data['show']['url'] ) . '">' . $show_html . '</a>';
			}
		} elseif ( ! $data['track'] ) {
			$show_html = esc_html__( 'Nothing scheduled right now', 'schedule-for-libretime' );
		}
		$html .= '<span class="sflt-now-show">' . $show_html . '</span>';

		if ( $show_track ) {
			$text  = $data['track'] ? $data['track']['text'] : '';
			$html .= ' <span class="sflt-now-track"' . ( $text ? '' : ' hidden' ) . '>' . esc_html( $text ) . '</span>';
		}
		if ( $show_next ) {
			$next  = $data['next'];
			$html .= ' <span class="sflt-now-next"' . ( $next ? '' : ' hidden' ) . '>'
				. '<span class="sflt-now-next-label">' . esc_html__( 'Next:', 'schedule-for-libretime' ) . '</span> '
				. '<span class="sflt-now-next-time">' . esc_html( $next ? $next['time'] : '' ) . '</span> '
				. '<span class="sflt-now-next-name">' . esc_html( $next ? $next['name'] : '' ) . '</span>'
				. '</span>';
		}
		$html .= '</div></div>';
		return $html;
	}

	/**
	 * Print schema.org BroadcastEvent data for the shows shown on this page.
	 */
	public static function print_jsonld() {
		if ( ! self::$rendered || ! SFLT_Client::settings()['jsonld'] ) {
			return;
		}
		$s       = SFLT_Client::settings();
		$tz      = SFLT_Client::timezone();
		$service = array(
			'@type' => 'BroadcastService',
			'name'  => SFLT_Client::station_name(),
			'url'   => home_url( '/' ),
		);
		$logo    = SFLT_Client::get_station()['logo'];
		if ( $logo ) {
			$service['logo'] = $logo;
		}
		$graph = array();
		foreach ( array_slice( self::$rendered, 0, 50 ) as $item ) {
			$event = array(
				'@type'       => 'BroadcastEvent',
				'name'        => $item['name'],
				'startDate'   => wp_date( 'c', $item['start'], $tz ),
				'endDate'     => wp_date( 'c', $item['end'], $tz ),
				'publishedOn' => $service,
			);
			if ( $item['description'] ) {
				$event['description'] = $item['description'];
			}
			if ( $item['image'] ) {
				$event['image'] = $item['image'];
			}
			if ( $item['url'] ) {
				$event['url'] = $item['url'];
			}
			$graph[] = $event;
		}
		wp_print_inline_script_tag(
			wp_json_encode(
				array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
			),
			array( 'type' => 'application/ld+json' )
		);
	}
}
