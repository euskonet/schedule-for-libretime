<?php
/**
 * Talks to LibreTime (or a compatible JSON endpoint), caches and normalises the data.
 *
 * @package ScheduleForLibreTime
 */

defined( 'ABSPATH' ) || exit;

/**
 * LibreTime API client.
 */
class SFLT_Client {

	const OPTION = 'sflt_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'source'        => 'api',  // 'api' = LibreTime server, 'custom' = any week-info compatible JSON URL.
			'station_url'   => '',     // Resolved base URL, e.g. https://radio.example.com.
			'custom_url'    => '',
			'live_url'      => '',     // Optional live-info(-v2) URL for 'custom' mode.
			'timezone'      => '',     // '' = station timezone (auto), 'site' = site timezone, or an IANA name.
			'cache_minutes' => 10,
			'station_name'  => '',     // Empty = name from LibreTime.
			'stream_url'    => '',     // Empty = first stream announced by LibreTime.
			'hidden_shows'  => array(), // Exact show names to hide.
			'hide_patterns' => '',
			'merge_parts'   => 1,      // Join back-to-back blocks of the same show into one entry.     // One wildcard pattern per line, e.g. "Musica*".
			'live_label'    => '',     // Text of the "On air" badge. Empty = translated default.
			'tz_note'       => '',     // Text under the timetable. Empty = default ("Times are shown in <city> time.").
			'accent'        => '',
			'pill_color'    => '',     // Background of the pill player. Empty = the accent colour.
			'jsonld'        => 1,
			'ics'           => 1,
			'confirm_leave' => 1,      // Ask before leaving the page while the stream is playing.
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Timezone used to interpret and display times.
	 *
	 * @return DateTimeZone
	 */
	public static function timezone() {
		$tz = self::settings()['timezone'];
		if ( '' === $tz ) {
			$station = self::get_station();
			$tz      = $station['timezone'];
		}
		if ( $tz && 'site' !== $tz ) {
			try {
				return new DateTimeZone( $tz );
			} catch ( Exception $e ) {
				return wp_timezone(); // Unknown name: use the site timezone.
			}
		}
		return wp_timezone();
	}

	/**
	 * Turn whatever the user typed ("radio.example.com", "https://radio.example.com/api/week-info", ...)
	 * into a working LibreTime base URL. Tries https first, then http.
	 *
	 * @param string $input User input.
	 * @return array { url: string, ok: bool, metadata: array|null }
	 */
	public static function discover( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return array(
				'url'      => '',
				'ok'       => false,
				'metadata' => null,
			);
		}
		if ( ! preg_match( '#^https?://#i', $input ) ) {
			$input = 'https://' . ltrim( $input, '/' );
		}
		$parts = wp_parse_url( $input );
		if ( empty( $parts['host'] ) ) {
			return array(
				'url'      => '',
				'ok'       => false,
				'metadata' => null,
			);
		}
		$path = isset( $parts['path'] ) ? preg_replace( '#/(api|login|embed|index\.php)(/.*)?$#i', '', $parts['path'] ) : '';
		$tail = $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . untrailingslashit( $path );

		$schemes = 'http' === strtolower( $parts['scheme'] ) ? array( 'http', 'https' ) : array( 'https', 'http' );
		foreach ( $schemes as $scheme ) {
			$base = $scheme . '://' . $tail;
			$res  = wp_remote_get(
				$base . '/api/station-metadata',
				array(
					'timeout'     => 6,
					'redirection' => 2,
				)
			);
			if ( is_wp_error( $res ) ) {
				continue;
			}
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( 200 === (int) wp_remote_retrieve_response_code( $res ) && is_array( $data ) ) {
				return array(
					'url'      => $base,
					'ok'       => true,
					'metadata' => $data,
				);
			}
			// The server answered, so the scheme is right even if metadata is not public.
			return array(
				'url'      => $base,
				'ok'       => false,
				'metadata' => null,
			);
		}
		return array(
			'url'      => $schemes[0] . '://' . $tail,
			'ok'       => false,
			'metadata' => null,
		);
	}

	/**
	 * Station information from LibreTime (/api/station-metadata), cached for 12 hours.
	 *
	 * @param bool $force Skip the cache.
	 * @return array { name, description, logo, timezone, locale, streams: array[] }
	 */
	public static function get_station( $force = false ) {
		$empty = array(
			'name'        => '',
			'description' => '',
			'logo'        => '',
			'timezone'    => '',
			'locale'      => '',
			'streams'     => array(),
		);
		$s     = self::settings();
		if ( 'api' !== $s['source'] || ! $s['station_url'] ) {
			return $empty;
		}
		$raw = self::fetch_json( untrailingslashit( $s['station_url'] ) . '/api/station-metadata', 12 * HOUR_IN_SECONDS, $force );
		if ( is_wp_error( $raw ) || ! is_array( $raw['data'] ) ) {
			return $empty;
		}
		$d       = $raw['data'];
		$streams = array();
		if ( isset( $d['stream_data'] ) && is_array( $d['stream_data'] ) ) {
			foreach ( $d['stream_data'] as $stream ) {
				if ( is_array( $stream ) && ! empty( $stream['url'] ) ) {
					$streams[] = array(
						'url'     => esc_url_raw( $stream['url'] ),
						'codec'   => isset( $stream['codec'] ) ? sanitize_text_field( $stream['codec'] ) : '',
						'bitrate' => isset( $stream['bitrate'] ) ? (int) $stream['bitrate'] : 0,
						'mobile'  => ! empty( $stream['mobile'] ),
					);
				}
			}
		}
		$tz   = isset( $d['timezone'] ) && in_array( $d['timezone'], timezone_identifiers_list(), true ) ? $d['timezone'] : '';
		$logo = self::absolute_url( $d['logo'] ?? '', untrailingslashit( $s['station_url'] ) );
		if ( $logo && ! self::logo_is_real( $logo ) ) {
			$logo = '';
		}
		return array(
			'name'        => self::clean( $d['name'] ?? '' ),
			'description' => self::clean( $d['description'] ?? '' ),
			'logo'        => $logo,
			'timezone'    => $tz,
			'locale'      => self::clean( $d['locale'] ?? '' ),
			'streams'     => $streams,
		);
	}

	/**
	 * LibreTime serves a fully transparent placeholder when no logo was uploaded. Detect it (cached).
	 *
	 * @param string $url Logo URL.
	 * @return bool
	 */
	private static function logo_is_real( $url ) {
		$key    = 'sflt_logo_' . md5( $url );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return 'yes' === $cached;
		}
		$real = true;
		$res  = wp_remote_get(
			$url,
			array(
				'timeout'             => 6,
				'limit_response_size' => 512 * 1024,
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			$real = false;
		} elseif ( function_exists( 'imagecreatefromstring' ) ) {
			$img = @imagecreatefromstring( wp_remote_retrieve_body( $res ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $img ) {
				$real   = false;
				$w      = imagesx( $img );
				$h      = imagesy( $img );
				$step_x = max( 1, (int) floor( $w / 24 ) );
				$step_y = max( 1, (int) floor( $h / 24 ) );
				for ( $x = 0; $x < $w && ! $real; $x += $step_x ) {
					for ( $y = 0; $y < $h; $y += $step_y ) {
						if ( ( ( imagecolorat( $img, $x, $y ) >> 24 ) & 0x7F ) < 127 ) {
							$real = true; // Found a pixel that is not fully transparent.
							break;
						}
					}
				}
			}
		}
		set_transient( $key, $real ? 'yes' : 'no', 12 * HOUR_IN_SECONDS );
		return $real;
	}

	/**
	 * Station name: setting, else LibreTime, else the site name.
	 *
	 * @return string
	 */
	public static function station_name() {
		$s = self::settings();
		if ( $s['station_name'] ) {
			return $s['station_name'];
		}
		$station = self::get_station();
		return $station['name'] ? $station['name'] : get_bloginfo( 'name' );
	}

	/**
	 * Join consecutive parts of the same show ("Tracks Night" 22:00–23:00, 23:00–00:00, ...)
	 * into one entry spanning them all. Parts must share the name and follow each other
	 * with at most a minute in between.
	 *
	 * @param array[] $items Shows sorted by start time.
	 * @return array[]
	 */
	public static function merge_parts( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			$last = count( $out ) - 1;
			if ( $last >= 0
				&& self::same_show( $out[ $last ]['name'], $item['name'] )
				&& $out[ $last ]['end'] > $out[ $last ]['start']
				&& $item['start'] >= $out[ $last ]['end'] - 60
				&& $item['start'] <= $out[ $last ]['end'] + 60 ) {
				$out[ $last ]['end'] = max( $out[ $last ]['end'], $item['end'] );
				foreach ( array( 'description', 'url', 'image', 'genre' ) as $field ) {
					if ( '' === $out[ $last ][ $field ] && '' !== $item[ $field ] ) {
						$out[ $last ][ $field ] = $item[ $field ];
					}
				}
				continue;
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Same show name, ignoring case and surrounding spaces.
	 *
	 * @param string $a Name.
	 * @param string $b Name.
	 * @return bool
	 */
	private static function same_show( $a, $b ) {
		return 0 === strcasecmp( trim( (string) $a ), trim( (string) $b ) );
	}

	/**
	 * Does a track artist name the current show? True for "EnRedAndo" during "EnRedAndo",
	 * "EnRedAndo (Repetición)" or "EnRedAndo - Especial", false for unrelated names.
	 *
	 * @param string $artist    Track artist.
	 * @param string $show_name Show name.
	 * @return bool
	 */
	private static function names_match( $artist, $show_name ) {
		$artist = trim( (string) $artist );
		if ( '' === $artist ) {
			return false;
		}
		if ( 0 === strcasecmp( $artist, $show_name ) ) {
			return true;
		}
		// The show name starts with the artist, followed by something that is not part of a word.
		return (bool) preg_match( '/^' . preg_quote( $artist, '/' ) . '(?=[\s(\[\-–—:|·,])/iu', $show_name );
	}

	/**
	 * Accent colour: the setting, else the theme's own accent (block themes, or classic themes
	 * with an editor colour palette), else empty so the stylesheet default applies.
	 *
	 * @return array { color: string, text: string, source: 'setting'|'theme'|'' }
	 */
	public static function accent() {
		$color  = sanitize_hex_color( self::settings()['accent'] );
		$source = $color ? 'setting' : '';
		if ( ! $color ) {
			$color  = self::theme_accent();
			$source = $color ? 'theme' : '';
		}
		return array(
			'color'  => (string) $color,
			'text'   => $color ? self::readable_text( $color ) : '',
			'source' => $source,
		);
	}

	/**
	 * The theme's accent colour, from its palette (theme.json or editor-color-palette).
	 *
	 * @return string Hex colour, or '' if the theme has none.
	 */
	public static function theme_accent() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return '';
		}
		$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
		if ( ! is_array( $palette ) || ! $palette ) {
			return '';
		}
		$by_slug = array();
		foreach ( $palette as $entry ) {
			if ( isset( $entry['slug'], $entry['color'] ) && sanitize_hex_color( $entry['color'] ) ) {
				$by_slug[ strtolower( $entry['slug'] ) ] = $entry['color'];
			}
		}
		// Names themes commonly give their brand / accent colour, most specific first.
		foreach ( array( 'primary', 'accent', 'accent-1', 'brand', 'theme-primary', 'secondary', 'accent-2' ) as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				return $by_slug[ $slug ];
			}
		}
		return '';
	}

	/**
	 * Text colour for the accent background. White, as most themes do, unless the accent is so
	 * light that white falls below a 3:1 contrast (WCAG minimum for bold text and UI parts);
	 * then near-black.
	 *
	 * @param string $hex Background colour.
	 * @return string
	 */
	public static function readable_text( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#fff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		$with_white = 1.05 / ( $lum + 0.05 );
		return $with_white >= 3 ? '#fff' : '#111';
	}

	/**
	 * Relative luminance of a colour (WCAG).
	 *
	 * @param string $hex Colour.
	 * @return float|null Null if it is not a hex colour.
	 */
	private static function luminance( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			return null;
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		return $lum;
	}

	/**
	 * Colours of the pill player: its own colour from the settings, else the accent (else the
	 * plugin's red). The text is white or near-black, whichever suits, and the background is
	 * darkened or lightened just enough for the text to reach 4.5:1 (WCAG AA for body text).
	 *
	 * @return array { bg: string, text: string }
	 */
	public static function pill_colors() {
		$base = sanitize_hex_color( self::settings()['pill_color'] );
		if ( ! $base ) {
			$accent = self::accent();
			$base   = $accent['color'] ? $accent['color'] : '#d6213f';
		}
		$text = self::readable_text( $base );
		return array(
			'bg'   => self::readable_background( $base, $text ),
			'text' => $text,
		);
	}

	/**
	 * A background as close as possible to $color on which $text reaches 4.5:1.
	 *
	 * @param string $color Background colour.
	 * @param string $text  '#fff' or '#111'.
	 * @return string Hex colour.
	 */
	private static function readable_background( $color, $text ) {
		$target = '#fff' === $text ? array( 0, 0, 0 ) : array( 255, 255, 255 );
		$hex    = ltrim( $color, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb       = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		$fg        = '#fff' === $text ? 1.0 : (float) self::luminance( '#111111' );
		$candidate = '#' . $hex;
		for ( $mix = 0; $mix <= 0.6; $mix += 0.05 ) {
			$c = array();
			foreach ( $rgb as $i => $v ) {
				$c[] = (int) round( $v + ( $target[ $i ] - $v ) * $mix );
			}
			$candidate = sprintf( '#%02x%02x%02x', $c[0], $c[1], $c[2] );
			$bg        = (float) self::luminance( $candidate );
			if ( ( max( $fg, $bg ) + 0.05 ) / ( min( $fg, $bg ) + 0.05 ) >= 4.5 ) {
				break;
			}
		}
		return $candidate;
	}

	/**
	 * Note under the timetable: the setting, else "Times are shown in <city> time."
	 *
	 * @param bool $default_only Ignore the setting (for the settings placeholder).
	 * @return string
	 */
	public static function timezone_note( $default_only = false ) {
		$custom = trim( (string) self::settings()['tz_note'] );
		if ( '' !== $custom && ! $default_only ) {
			return $custom;
		}
		$city = str_replace( '_', ' ', substr( strrchr( '/' . self::timezone()->getName(), '/' ), 1 ) );
		/* translators: %s: city of the timezone, e.g. "Madrid". */
		return sprintf( __( 'Times are shown in %s time.', 'schedule-for-libretime' ), $city );
	}

	/**
	 * Text of the "On air" badge: setting, else the translated default.
	 *
	 * @return string
	 */
	public static function live_label() {
		$label = trim( (string) self::settings()['live_label'] );
		return '' !== $label ? $label : __( 'On air', 'schedule-for-libretime' );
	}

	/**
	 * Stream to play: setting, else the first (main) stream announced by LibreTime.
	 *
	 * @return string
	 */
	public static function stream_url() {
		$s = self::settings();
		if ( $s['stream_url'] ) {
			return $s['stream_url'];
		}
		$station = self::get_station();
		return $station['streams'] ? $station['streams'][0]['url'] : '';
	}

	/**
	 * Is this show hidden (filler like "Music 03:00")?
	 *
	 * @param string $name Show name.
	 * @return bool
	 */
	public static function is_hidden( $name ) {
		$s = self::settings();
		if ( in_array( $name, (array) $s['hidden_shows'], true ) ) {
			return true;
		}
		foreach ( preg_split( '/\R/', (string) $s['hide_patterns'] ) as $pattern ) {
			$pattern = trim( $pattern );
			if ( '' === $pattern ) {
				continue;
			}
			$regex = '/^' . str_replace( array( '\\*', '\\?' ), array( '.*', '.' ), preg_quote( $pattern, '/' ) ) . '$/iu';
			if ( preg_match( $regex, $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * IANA-ish name of the timezone, to pass to LibreTime.
	 *
	 * @return string
	 */
	private static function timezone_param() {
		$name = self::timezone()->getName();
		// LibreTime only accepts named zones; offsets like "+02:00" are skipped and the station default is used.
		return preg_match( '#^[A-Za-z_]+(/[A-Za-z0-9_+\-]+)*$#', $name ) ? $name : '';
	}

	/**
	 * Base URL of the LibreTime station, without trailing slash.
	 *
	 * @return string
	 */
	public static function base_url() {
		$s = self::settings();
		if ( 'api' === $s['source'] ) {
			return untrailingslashit( $s['station_url'] );
		}
		// For custom endpoints use scheme+host, so relative image paths still resolve.
		$parts = wp_parse_url( $s['custom_url'] );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		return ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * URL that returns the weekly schedule.
	 *
	 * @return string
	 */
	public static function schedule_url() {
		$s = self::settings();
		if ( 'custom' === $s['source'] ) {
			return $s['custom_url'];
		}
		if ( ! $s['station_url'] ) {
			return '';
		}
		$args = array();
		$tz   = self::timezone_param();
		if ( $tz ) {
			$args['timezone'] = $tz;
		}
		return add_query_arg( $args, self::base_url() . '/api/week-info' );
	}

	/**
	 * URL that returns live info (current show and track). Empty if unavailable.
	 *
	 * @return string
	 */
	public static function live_url() {
		$s = self::settings();
		if ( 'custom' === $s['source'] ) {
			return $s['live_url'];
		}
		if ( ! $s['station_url'] ) {
			return '';
		}
		$args = array(
			'days'  => 1,
			'shows' => 1,
		);
		$tz   = self::timezone_param();
		if ( $tz ) {
			$args['timezone'] = $tz;
		}
		return add_query_arg( $args, self::base_url() . '/api/live-info-v2' );
	}

	/**
	 * Normalised schedule: a chronological list of shows.
	 *
	 * @param bool $force Skip the cache.
	 * @param bool $all   Include hidden shows.
	 * @return array|WP_Error { items: array[], fetched: int, stale: bool }
	 */
	public static function get_schedule( $force = false, $all = false ) {
		$url = self::schedule_url();
		if ( ! $url ) {
			return new WP_Error( 'sflt_not_configured', __( 'The LibreTime station is not configured yet.', 'schedule-for-libretime' ) );
		}
		$ttl = max( 1, (int) self::settings()['cache_minutes'] ) * MINUTE_IN_SECONDS;
		$raw = self::fetch_json( $url, $ttl, $force );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$items = self::normalize_schedule( $raw['data'], self::timezone(), self::base_url() );
		if ( self::settings()['merge_parts'] ) {
			$items = self::merge_parts( $items );
		}
		if ( ! $all ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( $item ) {
						return ! self::is_hidden( $item['name'] );
					}
				)
			);
		}
		return array(
			'items'   => $items,
			'fetched' => $raw['fetched'],
			'stale'   => $raw['stale'],
		);
	}

	/**
	 * What is on air now, and what comes next.
	 *
	 * @param bool $force Skip the cache.
	 * @return array { show: array|null, track: array|null, next: array|null }
	 */
	public static function get_now( $force = false ) {
		$now    = time();
		$result = array(
			'show'  => null,
			'track' => null,
			'next'  => null,
		);

		$schedule = self::get_schedule( $force );
		if ( ! is_wp_error( $schedule ) ) {
			foreach ( $schedule['items'] as $item ) {
				if ( $item['start'] <= $now && $now < $item['end'] ) {
					$result['show'] = $item;
				} elseif ( $item['start'] > $now && ! $result['next'] ) {
					$result['next'] = $item;
				}
			}
		}

		$live_url = self::live_url();
		if ( $live_url ) {
			$raw = self::fetch_json( $live_url, 30, $force );
			if ( ! is_wp_error( $raw ) ) {
				$live      = self::normalize_live( $raw['data'], self::timezone(), self::base_url() );
				$live_show = $live['show'];
				if ( $live_show && ! self::is_hidden( $live_show['name'] ) ) {
					// The schedule entry has the times of the whole show when its parts were merged.
					if ( ! $result['show'] || ! self::same_show( $result['show']['name'], $live_show['name'] ) ) {
						$result['show'] = $live_show;
					}
				}
				$live_next = $live['next'];
				if ( $live_next && ( self::is_hidden( $live_next['name'] )
					|| ( $result['show'] && self::same_show( $result['show']['name'], $live_next['name'] ) && $live_next['start'] <= $result['show']['end'] ) ) ) {
					$live_next = null; // Filler, or just the next part of the show on air.
				}
				if ( $live_next && ! $result['next'] ) {
					$result['next'] = $live_next;
				}
				$result['track'] = $live['track'];
				// "Gaming Room – Episode 136" during the show "Gaming Room": show just "Episode 136".
				if ( $result['track'] && $result['show'] ) {
					$show_name = $result['show']['name'];
					$track     = $result['track'];
					if ( $track['title'] && self::names_match( $track['artist'], $show_name ) ) {
						$result['track']['text'] = $track['title'];
					} elseif ( 0 === stripos( $track['text'], $show_name ) ) {
						$rest                    = trim( preg_replace( '/^[\s\-–—:|·]+/u', '', substr( $track['text'], strlen( $show_name ) ) ) );
						$result['track']['text'] = '' !== $rest ? $rest : $track['text'];
					}
					if ( 0 === strcasecmp( $result['track']['text'], $show_name ) ) {
						$result['track'] = null; // Nothing new to say.
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Fetch and cache a JSON document. Falls back to the last good copy when the station is unreachable.
	 *
	 * @param string $url   URL.
	 * @param int    $ttl   Cache lifetime in seconds.
	 * @param bool   $force Skip the cache.
	 * @return array|WP_Error { data: mixed, fetched: int, stale: bool }
	 */
	private static function fetch_json( $url, $ttl, $force = false ) {
		$key = 'sflt_' . md5( $url );
		if ( ! $force ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				$cached['stale'] = false;
				return $cached;
			}
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 8,
				'headers'    => array( 'Accept' => 'application/json, text/javascript;q=0.9, */*;q=0.5' ),
				'user-agent' => 'ScheduleForLibreTime/' . SFLT_VERSION . '; ' . home_url( '/' ),
			)
		);

		$error = null;
		if ( is_wp_error( $response ) ) {
			$error = $response;
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			// LibreTime may wrap the payload in a JSONP callback; strip it just in case.
			$body = preg_replace( '/^\s*[\w$.]+\s*\((.*)\)\s*;?\s*$/s', '$1', $body );
			$data = json_decode( $body, true );
			if ( 401 === $code || 403 === $code ) {
				$error = new WP_Error( 'sflt_forbidden', __( 'LibreTime refused the request. In LibreTime, go to Settings → General and enable public access to the schedule (“Public LibreTime API” / “Allow remote websites to access schedule info”).', 'schedule-for-libretime' ) );
			} elseif ( $code < 200 || $code >= 300 ) {
				/* translators: %d: HTTP status code. */
				$error = new WP_Error( 'sflt_http', sprintf( __( 'The station answered with HTTP error %d.', 'schedule-for-libretime' ), $code ) );
			} elseif ( null === $data || ! is_array( $data ) ) {
				$error = new WP_Error( 'sflt_json', __( 'The station did not return valid JSON. Check the URL.', 'schedule-for-libretime' ) );
			} else {
				$payload = array(
					'data'    => $data,
					'fetched' => time(),
				);
				set_transient( $key, $payload, $ttl );
				update_option( $key . '_last', $payload, false );
				$payload['stale'] = false;
				return $payload;
			}
		}

		$last = get_option( $key . '_last' );
		if ( is_array( $last ) && isset( $last['data'] ) ) {
			// Serve the last good copy and retry in a minute instead of hammering a dead station.
			set_transient( $key, $last, MINUTE_IN_SECONDS );
			$last['stale'] = true;
			return $last;
		}
		return $error;
	}

	/**
	 * Remove every cached response.
	 */
	public static function flush_cache() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_sflt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_sflt\\_%'" );
	}

	/**
	 * Turn a week-info style payload (or a flat list of shows) into a sorted list of shows.
	 *
	 * Accepts: { monday: [...], tuesday: [...], ..., nextsunday: [...] }, a flat array of shows,
	 * or a live-info-v2 payload.
	 *
	 * @param mixed        $data Decoded JSON.
	 * @param DateTimeZone $tz   Timezone of naive timestamps.
	 * @param string       $base Station base URL, for relative image paths.
	 * @return array[]
	 */
	public static function normalize_schedule( $data, DateTimeZone $tz, $base = '' ) {
		$raw = array();
		self::collect_shows( $data, $raw, 0 );

		$items = array();
		foreach ( $raw as $show ) {
			$item = self::normalize_show( $show, $tz, $base );
			if ( ! $item ) {
				continue;
			}
			$key           = $item['instance_id'] ? 'i' . $item['instance_id'] : $item['start'] . '|' . $item['name'];
			$items[ $key ] = $item;
		}
		$items = array_values( $items );
		usort(
			$items,
			static function ( $a, $b ) {
				return $a['start'] <=> $b['start'];
			}
		);
		return $items;
	}

	/**
	 * Recursively collect things that look like shows.
	 *
	 * @param mixed $node  Node.
	 * @param array $out   Output.
	 * @param int   $depth Recursion depth.
	 */
	private static function collect_shows( $node, array &$out, $depth ) {
		if ( ! is_array( $node ) || $depth > 3 ) {
			return;
		}
		if ( self::looks_like_show( $node ) ) {
			$out[] = $node;
			return;
		}
		foreach ( $node as $key => $child ) {
			// Skip live-info "tracks" (they are songs, not shows) and station metadata.
			if ( in_array( $key, array( 'tracks', 'station', 'previous', 'current', 'next' ), true ) && 0 === $depth && isset( $node['shows'] ) ) {
				continue;
			}
			self::collect_shows( $child, $out, $depth + 1 );
		}
	}

	/**
	 * Does this array look like a show?
	 *
	 * @param array $node Node.
	 * @return bool
	 */
	private static function looks_like_show( array $node ) {
		return isset( $node['name'] ) && is_scalar( $node['name'] )
			&& ( isset( $node['starts'] ) || isset( $node['start_timestamp'] ) || isset( $node['start'] ) );
	}

	/**
	 * Normalise one show.
	 *
	 * @param array        $show Raw show.
	 * @param DateTimeZone $tz   Timezone.
	 * @param string       $base Base URL.
	 * @return array|null
	 */
	private static function normalize_show( array $show, DateTimeZone $tz, $base ) {
		$start = self::parse_time( self::pick( $show, array( 'starts', 'start_timestamp', 'start' ) ), $tz );
		$end   = self::parse_time( self::pick( $show, array( 'ends', 'end_timestamp', 'end' ) ), $tz );
		if ( ! $start ) {
			return null;
		}
		if ( ! $end || $end < $start ) {
			$end = $start;
		}

		$description = self::clean( self::pick( $show, array( 'instance_description' ) ) );
		if ( '' === $description ) {
			$description = self::clean( self::pick( $show, array( 'description' ) ) );
		}

		return array(
			'id'          => (int) self::pick( $show, array( 'id', 'show_id' ) ),
			'instance_id' => (int) self::pick( $show, array( 'instance_id' ) ),
			'name'        => self::clean( $show['name'] ),
			'description' => $description,
			'genre'       => self::clean( self::pick( $show, array( 'genre' ) ) ),
			'url'         => self::absolute_url( self::pick( $show, array( 'url' ) ), '' ),
			'image'       => self::absolute_url( self::pick( $show, array( 'image_path' ) ), $base ),
			'record'      => ! empty( $show['record'] ),
			'start'       => $start,
			'end'         => $end,
		);
	}

	/**
	 * Normalise a live-info / live-info-v2 payload.
	 *
	 * @param mixed        $data Decoded JSON.
	 * @param DateTimeZone $tz   Timezone.
	 * @param string       $base Base URL.
	 * @return array
	 */
	public static function normalize_live( $data, DateTimeZone $tz, $base = '' ) {
		$out = array(
			'show'  => null,
			'track' => null,
			'next'  => null,
		);
		if ( ! is_array( $data ) ) {
			return $out;
		}

		// live-info-v2 nests the shows under "shows" and the songs under "tracks";
		// the older live-info has "currentShow" / "nextShow" lists and the song in "current".
		$current_show = null;
		$next_show    = null;
		if ( isset( $data['shows'] ) && is_array( $data['shows'] ) ) {
			$current_show = isset( $data['shows']['current'] ) ? $data['shows']['current'] : null;
			$next_show    = isset( $data['shows']['next'] ) ? $data['shows']['next'] : null;
		} else {
			$current_show = isset( $data['currentShow'] ) ? $data['currentShow'] : null;
			$next_show    = isset( $data['nextShow'] ) ? $data['nextShow'] : null;
		}
		foreach ( array(
			'show' => $current_show,
			'next' => $next_show,
		) as $slot => $node ) {
			if ( is_array( $node ) && ! self::looks_like_show( $node ) ) {
				$node = reset( $node ); // A list: take the first one.
			}
			if ( is_array( $node ) && self::looks_like_show( $node ) ) {
				$out[ $slot ] = self::normalize_show( $node, $tz, $base );
			}
		}

		$track = null;
		if ( isset( $data['tracks']['current'] ) ) {
			$track = $data['tracks']['current'];
		} elseif ( isset( $data['current'] ) ) {
			$track = $data['current'];
		}
		if ( is_array( $track ) ) {
			$meta   = isset( $track['metadata'] ) && is_array( $track['metadata'] ) ? $track['metadata'] : array();
			$artist = self::clean( self::pick( $meta, array( 'artist_name' ) ) );
			$title  = self::clean( self::pick( $meta, array( 'track_title' ) ) );
			$name   = self::clean( self::pick( $track, array( 'name' ) ) );
			$type   = self::clean( self::pick( $track, array( 'type' ) ) );
			$text   = ( $artist && $title ) ? $artist . ' – ' . $title : ( $title ? $title : $name );
			if ( '' !== $text || 'livestream' === $type ) {
				$out['track'] = array(
					'artist' => $artist,
					'title'  => $title,
					'text'   => $text,
					'type'   => $type,
				);
			}
		}
		return $out;
	}

	/**
	 * Parse a timestamp: "Y-m-d H:i:s" (in $tz), ISO 8601 with offset, or a Unix epoch.
	 *
	 * @param mixed        $value Value.
	 * @param DateTimeZone $tz    Timezone for naive values.
	 * @return int|null Unix timestamp.
	 */
	public static function parse_time( $value, DateTimeZone $tz ) {
		if ( null === $value || '' === $value || is_array( $value ) ) {
			return null;
		}
		if ( is_numeric( $value ) ) {
			$n = (float) $value;
			return (int) ( $n > 1e12 ? $n / 1000 : $n );
		}
		try {
			$dt = new DateTimeImmutable( (string) $value, $tz );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * First non-empty key.
	 *
	 * @param array $arr  Array.
	 * @param array $keys Keys.
	 * @return mixed
	 */
	private static function pick( array $arr, array $keys ) {
		foreach ( $keys as $k ) {
			if ( isset( $arr[ $k ] ) && '' !== $arr[ $k ] ) {
				return $arr[ $k ];
			}
		}
		return null;
	}

	/**
	 * Plain text, without double-encoded entities.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clean( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return trim( wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * Resolve a possibly relative URL.
	 *
	 * @param mixed  $value URL.
	 * @param string $base  Base.
	 * @return string
	 */
	private static function absolute_url( $value, $base ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( preg_match( '#^https?://#i', $value ) ) {
			return esc_url_raw( $value );
		}
		if ( 0 === strpos( $value, '//' ) ) {
			return esc_url_raw( 'https:' . $value );
		}
		if ( $base && '/' === $value[0] ) {
			return esc_url_raw( $base . $value );
		}
		if ( ! $base && preg_match( '#^[a-z0-9.-]+\.[a-z]{2,}(/|$)#i', $value ) ) {
			return esc_url_raw( 'https://' . $value ); // "www.example.com" typed in LibreTime's show URL field.
		}
		return '';
	}
}
