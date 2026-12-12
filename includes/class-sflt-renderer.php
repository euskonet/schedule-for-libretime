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
			'layout'           => 'list',  // list | week | upcoming | grid.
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
			'weeks'            => 2,       // Grid: 1 = this week, 2 = this week and next.
			'day_start'        => 'auto',  // Grid: hour the broadcast day starts at (0-23), or auto.
			'timezone_note'    => 1,       // Grid: say which timezone the times are in.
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
			'align'       => '',      // left | center | right.
			'design'      => '',      // '' (standard) | pill.
			'shape'       => 'rounded', // Pill: rounded (rounded corners) | capsule.
			'background'  => '',      // Shortcode only: background colour (blocks use the colour panel).
			'text'        => '',      // Shortcode only: text colour.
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
	 * @param array  $data        data-* attributes.
	 * @param string $extra_style Extra inline CSS.
	 * @return string
	 */
	private static function open_attrs( $classes, $wrapper, array $data = array(), $extra_style = '' ) {
		$accent = SFLT_Client::accent();
		$style  = $accent['color'] ? '--sflt-accent:' . $accent['color'] . ';--sflt-accent-text:' . $accent['text'] : '';
		$style  = trim( $style . ( $style && $extra_style ? ';' : '' ) . $extra_style, ';' );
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
		$layout = in_array( $atts['layout'], array( 'list', 'week', 'upcoming', 'grid' ), true ) ? $atts['layout'] : 'list';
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
		$hide    = 'grid' !== $layout && self::bool( $atts['hide_past'] ); // The grid keeps past shows, dimmed.
		$html    = '<div' . self::open_attrs( $classes, $wrapper, array( 'sflt-hide-past' => $hide ? '1' : '0' ) ) . '>';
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

		if ( 'grid' === $layout ) {
			$day_tag = 'p' === $heading ? 'p' : 'h' . min( 6, (int) substr( $heading, 1 ) + ( '' !== trim( (string) $atts['title'] ) ? 1 : 0 ) );
			$html   .= self::grid_html( $schedule['items'], $atts, $opts, $tz, $now, $day_tag );
			if ( $schedule['stale'] && current_user_can( 'manage_options' ) ) {
				$html .= '<p class="sflt-stale">' . esc_html__( 'Showing a cached copy: the station could not be reached.', 'schedule-for-libretime' ) . '</p>';
			}
			return $html . '</div>';
		}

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
	 * Timetable: one column per day, time running down, for this week (and optionally the next).
	 *
	 * The "broadcast day" starts after the night gap (e.g. 07:00) so that a show running past
	 * midnight stays in the column of the day it started. Long stretches with no shows in the
	 * whole week are drawn compressed. Narrow containers get a list per day instead (CSS).
	 *
	 * @param array[]      $items   Shows.
	 * @param array        $atts    Attributes.
	 * @param array        $opts    Item options.
	 * @param DateTimeZone $tz      Timezone.
	 * @param int          $now     Now.
	 * @param string       $day_tag Heading tag for days in the list fallback.
	 * @return string
	 */
	private static function grid_html( array $items, array $atts, array $opts, DateTimeZone $tz, $now, $day_tag ) {
		$weeks       = min( 2, max( 1, (int) $atts['weeks'] ) );
		$sow         = (int) get_option( 'start_of_week', 1 );
		$today       = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );
		$first_day   = $today->modify( '-' . ( ( (int) $today->format( 'w' ) - $sow + 7 ) % 7 ) . ' days' );
		$time_format = get_option( 'time_format', 'H:i' );

		list( $start_hour, $span ) = self::grid_hours( $items, $tz, $first_day, 7 * $weeks, $atts['day_start'] );

		$html = '';
		if ( 2 === $weeks ) {
			$html .= '<div class="sflt-grid-nav" hidden>';
			foreach ( array( __( 'This week', 'schedule-for-libretime' ), __( 'Next week', 'schedule-for-libretime' ) ) as $w => $label ) {
				$html .= '<button type="button" class="sflt-grid-tab" data-week="' . $w . '" aria-pressed="' . ( 0 === $w ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
			}
			$html .= '</div>';
		}

		/* translators: Short date format for the timetable's day headers, e.g. "Mon 30". */
		$head_format = _x( 'D j', 'short day format', 'schedule-for-libretime' );
		/* translators: Date format for day headings, see https://www.php.net/manual/datetime.format.php */
		$long_format = _x( 'l, F j', 'day heading date format', 'schedule-for-libretime' );

		for ( $w = 0; $w < $weeks; $w++ ) {
			$days = array();
			for ( $d = 0; $d < 7; $d++ ) {
				$date   = $first_day->modify( '+' . ( 7 * $w + $d ) . ' days' );
				$start  = $date->setTime( $start_hour, 0 )->getTimestamp();
				$days[] = array(
					'date'     => $date,
					'start'    => $start,
					'end'      => $start + $span * HOUR_IN_SECONDS,
					'segments' => array(),
				);
			}

			// Cut each show into the part that falls inside each broadcast day.
			$busy = array_fill( 0, $span, false );
			foreach ( $items as $item ) {
				$end = $item['end'] > $item['start'] ? $item['end'] : $item['start'] + 15 * MINUTE_IN_SECONDS;
				foreach ( $days as $d => $day ) {
					if ( $item['start'] >= $day['end'] || $end <= $day['start'] ) {
						continue;
					}
					$m0 = self::grid_minute( max( $item['start'], $day['start'] ), $day['date'], $start_hour, $span, $tz );
					$m1 = $end >= $day['end'] ? $span * 60 : self::grid_minute( $end, $day['date'], $start_hour, $span, $tz );
					if ( $m1 <= $m0 ) {
						continue;
					}
					$days[ $d ]['segments'][] = array(
						'item'   => $item,
						'm0'     => $m0,
						'm1'     => $m1,
						'before' => $item['start'] < $day['start'],
						'after'  => $end > $day['end'],
					);
					for ( $h = intdiv( $m0, 60 ); $h < $span && $h * 60 < $m1; $h++ ) {
						$busy[ $h ] = true;
					}
				}
			}

			// Rows: 5 minutes each. Runs of 2+ empty hours are drawn compressed.
			$gap = array_fill( 0, $span, false );
			for ( $h = 0; $h < $span; ) {
				if ( $busy[ $h ] ) {
					++$h;
					continue;
				}
				$run = $h;
				while ( $run < $span && ! $busy[ $run ] ) {
					++$run;
				}
				if ( $run - $h >= 2 ) {
					for ( $k = $h; $k < $run; $k++ ) {
						$gap[ $k ] = true;
					}
				}
				$h = $run;
			}
			$rows = array( 'auto' );
			for ( $h = 0; $h < $span; ) {
				$k = $h;
				while ( $k < $span && $gap[ $k ] === $gap[ $h ] ) {
					++$k;
				}
				$rows[] = 'repeat(' . ( ( $k - $h ) * 12 ) . ', calc(var(' . ( $gap[ $h ] ? '--sflt-hour-gap' : '--sflt-hour' ) . ') / 12))';
				$h      = $k;
			}
			$rows[]  = '.75rem'; // Room for the closing time below the last hour.
			$end_row = 2 + $span * 12;

			$last  = $days[6]['date'];
			$label = wp_date( 'j M', $first_day->modify( '+' . ( 7 * $w ) . ' days' )->getTimestamp(), $tz ) . ' – ' . wp_date( 'j M', $last->setTime( 12, 0 )->getTimestamp(), $tz );

			$html .= '<section class="sflt-grid-week" data-week="' . $w . '" aria-label="' . esc_attr( $label ) . '">';
			if ( ! in_array( true, $busy, true ) ) {
				// Typical for next week before the station has scheduled it.
				$html .= '<p class="sflt-empty">' . esc_html__( 'No schedule has been published for this week yet.', 'schedule-for-libretime' ) . '</p></section>';
				continue;
			}
			$html .= '<div class="sflt-grid" style="grid-template-rows:' . esc_attr( implode( ' ', $rows ) ) . '">';
			$html .= '<div class="sflt-grid-corner" style="grid-area:1/1"></div>';

			foreach ( $days as $d => $day ) {
				$state = self::grid_day_state( $day, $now );
				$col   = $d + 2;
				$html .= '<div class="sflt-grid-day' . $state . '" style="grid-area:1/' . $col . '" data-start="' . (int) $day['start'] . '" data-end="' . (int) $day['end'] . '">'
					. esc_html( wp_date( $head_format, $day['date']->setTime( 12, 0 )->getTimestamp(), $tz ) ) . '</div>';
				$html .= '<div class="sflt-grid-col' . $state . '" style="grid-row:2/' . $end_row . ';grid-column:' . $col . '" data-start="' . (int) $day['start'] . '" data-end="' . (int) $day['end'] . '" aria-hidden="true"></div>';
			}

			$hour0 = $first_day->setTime( $start_hour, 0 )->getTimestamp();
			for ( $h = 0; $h < $span; $h++ ) {
				if ( $gap[ $h ] && $h > 0 && $gap[ $h - 1 ] ) {
					continue; // Inside a compressed run: one marker for the whole run.
				}
				$row   = 2 + $h * 12;
				$label = wp_date( $time_format, $hour0 + $h * HOUR_IN_SECONDS, $tz );
				if ( $gap[ $h ] ) {
					$len = 0;
					while ( $h + $len < $span && $gap[ $h + $len ] ) {
						++$len;
					}
					$html .= '<div class="sflt-grid-gap" style="grid-row:' . $row . '/span ' . ( $len * 12 ) . ';grid-column:2/-1" aria-hidden="true"></div>';
				}
				$html .= '<div class="sflt-grid-line" style="grid-row:' . $row . ';grid-column:2/-1" aria-hidden="true"></div>';
				$html .= '<div class="sflt-grid-time' . ( $gap[ $h ] ? ' is-gap' : '' ) . '" style="grid-row:' . $row . '/span 12;grid-column:1" aria-hidden="true">' . esc_html( $label ) . '</div>';
			}
			// Closing line and time, so it is clear where the last shows end (e.g. 02:00).
			$html .= '<div class="sflt-grid-line is-end" style="grid-row:' . $end_row . ';grid-column:2/-1" aria-hidden="true"></div>';
			$html .= '<div class="sflt-grid-time is-end" style="grid-row:' . $end_row . ';grid-column:1" aria-hidden="true">' . esc_html( wp_date( $time_format, $hour0 + $span * HOUR_IN_SECONDS, $tz ) ) . '</div>';

			foreach ( $days as $d => $day ) {
				$day_name = wp_date( $long_format, $day['date']->setTime( 12, 0 )->getTimestamp(), $tz );
				foreach ( $day['segments'] as $seg ) {
					$html .= self::grid_event_html( $seg, $d + 2, $day_name, $opts, $tz, $now );
				}
			}
			$html .= '<div class="sflt-grid-now" hidden aria-hidden="true"></div>';
			$html .= '</div>';

			// List version of the same week, shown instead of the grid in narrow containers.
			$html .= '<div class="sflt-grid-list">';
			foreach ( $days as $day ) {
				$list = array();
				foreach ( $day['segments'] as $seg ) {
					if ( ! $seg['before'] ) {
						$list[] = $seg['item'];
					}
				}
				if ( ! $list && ! self::bool( $atts['show_empty'] ) ) {
					continue;
				}
				$noon  = $day['date']->setTime( 12, 0 )->getTimestamp();
				$html .= '<section class="sflt-day' . self::grid_day_state( $day, $now ) . '">';
				$html .= '<' . $day_tag . ' class="sflt-day-title"><span class="sflt-day-date">' . esc_html( wp_date( $long_format, $noon, $tz ) ) . '</span></' . $day_tag . '>';
				if ( $list ) {
					$html .= '<ul class="sflt-items">';
					foreach ( $list as $item ) {
						$html .= self::item_html( $item, $opts, $tz, $now );
					}
					$html .= '</ul>';
				} else {
					$html .= '<p class="sflt-empty">' . esc_html__( 'No shows scheduled.', 'schedule-for-libretime' ) . '</p>';
				}
				$html .= '</section>';
			}
			$html .= '</div>';
			$html .= '</section>';
		}

		if ( self::bool( $atts['timezone_note'] ) ) {
			$html .= '<p class="sflt-grid-tz">' . esc_html( SFLT_Client::timezone_note() ) . '</p>';
		}

		return $html;
	}

	/**
	 * Which hours the timetable shows: it starts after the night gap (the longest stretch
	 * without shows that contains 04:00) and spans 24 hours minus that gap.
	 *
	 * @param array[]           $items     Shows.
	 * @param DateTimeZone      $tz        Timezone.
	 * @param DateTimeImmutable $first_day First day shown, at midnight.
	 * @param int               $num_days  Days shown.
	 * @param mixed             $override  'auto' or an hour (0-23).
	 * @return int[] { start hour, number of hours }
	 */
	private static function grid_hours( array $items, DateTimeZone $tz, DateTimeImmutable $first_day, $num_days, $override ) {
		if ( is_numeric( $override ) && (int) $override >= 0 && (int) $override <= 23 ) {
			return array( (int) $override, 24 );
		}
		$from = $first_day->getTimestamp();
		$to   = $first_day->modify( '+' . ( $num_days + 1 ) . ' days' )->getTimestamp();
		$busy = array_fill( 0, 24, false );
		$any  = false;
		foreach ( $items as $item ) {
			$end = min( $item['end'] > $item['start'] ? $item['end'] : $item['start'] + 900, $item['start'] + DAY_IN_SECONDS );
			if ( $end <= $from || $item['start'] >= $to ) {
				continue;
			}
			$any = true;
			$t   = ( new DateTimeImmutable( '@' . $item['start'] ) )->setTimezone( $tz );
			$t   = $t->setTime( (int) $t->format( 'G' ), 0 );
			while ( $t->getTimestamp() < $end ) {
				$busy[ (int) $t->format( 'G' ) ] = true;
				$t                               = $t->modify( '+1 hour' );
			}
		}
		if ( ! $any || $busy[4] ) {
			return array( 0, 24 );
		}
		$a = 4;
		$b = 4;
		while ( $b - $a < 23 && ! $busy[ ( $a + 23 ) % 24 ] ) {
			--$a;
		}
		while ( $b - $a < 23 && ! $busy[ ( $b + 1 ) % 24 ] ) {
			++$b;
		}
		return array( ( $b + 1 ) % 24, 24 - ( $b - $a + 1 ) );
	}

	/**
	 * Minutes from the start of a broadcast day, by wall clock (so DST days line up with the hour labels).
	 *
	 * @param int               $ts         Timestamp.
	 * @param DateTimeImmutable $date       The broadcast day's date.
	 * @param int               $start_hour Hour the broadcast day starts at.
	 * @param int               $span       Hours shown.
	 * @param DateTimeZone      $tz         Timezone.
	 * @return int
	 */
	private static function grid_minute( $ts, DateTimeImmutable $date, $start_hour, $span, DateTimeZone $tz ) {
		$local = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
		$days  = (int) $date->diff( $local->setTime( 0, 0 ) )->format( '%r%a' );
		$m     = $days * 1440 + (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' ) - $start_hour * 60;
		return max( 0, min( $span * 60, $m ) );
	}

	/**
	 * " is-today" / " is-past" for a broadcast day.
	 *
	 * @param array $day Day.
	 * @param int   $now Now.
	 * @return string
	 */
	private static function grid_day_state( array $day, $now ) {
		if ( $day['start'] <= $now && $now < $day['end'] ) {
			return ' is-today';
		}
		return $day['end'] <= $now ? ' is-past' : '';
	}

	/**
	 * One show in the timetable.
	 *
	 * @param array        $seg      Segment of a show within a day.
	 * @param int          $col      Grid column.
	 * @param string       $day_name Day name for screen readers.
	 * @param array        $opts     Options.
	 * @param DateTimeZone $tz       Timezone.
	 * @param int          $now      Now.
	 * @return string
	 */
	private static function grid_event_html( array $seg, $col, $day_name, array $opts, DateTimeZone $tz, $now ) {
		$item        = $seg['item'];
		$time_format = get_option( 'time_format', 'H:i' );
		$from        = wp_date( $time_format, $item['start'], $tz );
		$to          = $item['end'] > $item['start'] ? wp_date( $time_format, $item['end'], $tz ) : '';
		$when        = $from . ( $to ? '–' . $to : '' );
		$row0        = 2 + intdiv( $seg['m0'], 5 );
		$row1        = 2 + max( (int) ceil( $seg['m1'] / 5 ), intdiv( $seg['m0'], 5 ) + 1 );
		$classes     = 'sflt-grid-event';
		$classes    .= $item['start'] <= $now && $now < $item['end'] ? ' is-live' : '';
		$classes    .= $item['end'] <= $now ? ' is-past' : '';
		$classes    .= $seg['before'] ? ' is-cont-before' : '';
		$classes    .= $seg['after'] ? ' is-cont-after' : '';
		$classes    .= $row1 - $row0 <= 6 ? ' is-short' : '';

		$name = esc_html( $item['name'] );
		if ( $opts['link'] && $item['url'] ) {
			$name = '<a href="' . esc_url( $item['url'] ) . '">' . $name . '</a>';
		}
		$title = $when . ' ' . $item['name'] . ( $item['description'] ? "\n" . $item['description'] : '' );

		$html  = '<div class="' . $classes . '" style="grid-row:' . $row0 . '/' . $row1 . ';grid-column:' . (int) $col . '"'
			. ' data-start="' . (int) $item['start'] . '" data-end="' . (int) $item['end'] . '" title="' . esc_attr( $title ) . '">';
		$html .= '<span class="sflt-sr">' . esc_html( $day_name ) . ', </span>';
		$html .= '<span class="sflt-grid-when">' . esc_html( $when ) . '</span> ';
		$html .= '<span class="sflt-grid-name">' . $name . '</span>';
		$html .= ' <span class="sflt-badge">' . esc_html( SFLT_Client::live_label() ) . '</span>';
		if ( $opts['show_description'] && $item['description'] ) {
			$html .= '<span class="sflt-grid-desc">' . esc_html( $item['description'] ) . '</span>';
		}
		$html .= '</div>';
		return $html;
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

		$align  = in_array( $atts['align'], array( 'center', 'right' ), true ) ? ' sflt-align-' . $atts['align'] : '';
		$design = 'pill' === $atts['design'] ? ' is-pill' . ( 'capsule' === $atts['shape'] ? ' is-capsule' : '' ) : '';
		$colors = '';
		$style  = '';
		$bg     = sanitize_hex_color( $atts['background'] );
		$fg     = sanitize_hex_color( $atts['text'] );
		if ( $bg ) {
			$colors .= ' has-background';
			$style  .= 'background-color:' . $bg . ';';
		} elseif ( $design ) {
			// Default pill colours: the pill colour setting (or the accent), kept readable.
			$pill   = SFLT_Client::pill_colors();
			$style .= '--sflt-pill-bg:' . $pill['bg'] . ';--sflt-pill-text:' . $pill['text'] . ';';
		}
		if ( $fg ) {
			$colors .= ' has-text-color';
			$style  .= 'color:' . $fg . ';';
		}
		$classes = trim( 'sflt sflt-now' . $design . $align . $colors . ( $data['show'] || $data['track'] ? ' is-live' : '' ) . ' ' . self::class_list( $atts['class'] ) );
		$attrs   = array(
			'sflt-refresh'  => (string) $refresh,
			'sflt-endpoint' => rest_url( 'sflt/v1/now' ),
			'sflt-track'    => $show_track ? '1' : '0',
			'sflt-next'     => $show_next ? '1' : '0',
			'sflt-image'    => $show_image ? '1' : '0',
		);

		$html = '<div' . self::open_attrs( $classes, $wrapper, $attrs, rtrim( $style, ';' ) ) . ' aria-live="polite">';
		if ( $stream ) {
			$html .= '<button type="button" class="sflt-play" data-sflt-stream="' . esc_url( $stream ) . '"'
				. ( SFLT_Client::settings()['confirm_leave'] ? ' data-sflt-confirm-leave="1"' : '' )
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
		$html .= '<span class="sflt-now-main">';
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
		$html .= '</span>';
		if ( $show_next ) {
			$next  = $data['next'];
			$html .= ' <span class="sflt-now-next"' . ( $next ? '' : ' hidden' ) . '>'
				. '<span class="sflt-now-next-label">' . esc_html__( 'Next:', 'schedule-for-libretime' ) . '</span> '
				. '<span class="sflt-now-next-time">' . esc_html( $next ? $next['time'] : '' ) . '</span> '
				. '<span class="sflt-now-next-name">' . esc_html( $next ? $next['name'] : '' ) . '</span>'
				. '</span>';
		}
		$html .= '</div></div>';
		if ( $design ) {
			$html = preg_replace( '/<div class="sflt-now-body">/', '<div class="sflt-now-body" title="' . esc_attr( self::now_title( $label, $data, $show_track, $show_next ) ) . '">', $html, 1 );
		}
		return $html;
	}

	/**
	 * Plain-text version of the On air block, for the pill's tooltip.
	 *
	 * @param string $label      Badge text.
	 * @param array  $data       now_data().
	 * @param bool   $show_track Include the track.
	 * @param bool   $show_next  Include the next show.
	 * @return string
	 */
	private static function now_title( $label, array $data, $show_track, $show_next ) {
		$parts = array( $label );
		if ( $data['show'] ) {
			$parts[] = $data['show']['name'];
		}
		if ( $show_track && $data['track'] ) {
			$parts[] = $data['track']['text'];
		}
		$title = implode( ' · ', $parts );
		if ( $show_next && $data['next'] ) {
			$title .= "\n" . __( 'Next:', 'schedule-for-libretime' ) . ' ' . $data['next']['time'] . ' ' . $data['next']['name'];
		}
		return $title;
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
