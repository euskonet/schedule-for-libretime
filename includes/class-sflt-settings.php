<?php
/**
 * Settings screen.
 *
 * @package ScheduleForLibreTime
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class SFLT_Settings {

	const PAGE = 'schedule-for-libretime';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . SFLT_Client::OPTION, array( 'SFLT_Client', 'flush_cache' ) );
		add_action( 'add_option_' . SFLT_Client::OPTION, array( 'SFLT_Client', 'flush_cache' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Colour picker on our screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'sflt-admin', SFLT_URL . 'assets/sflt-admin.js', array( 'jquery', 'wp-color-picker' ), SFLT_VERSION, true );
		wp_add_inline_style(
			'wp-color-picker',
			'.sflt-station{display:flex;gap:16px;align-items:center;margin:12px 0}.sflt-station img{max-height:56px;max-width:160px;background:#fff;padding:4px;border:1px solid #dcdcde}'
			. '.sflt-station dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:0}.sflt-station dt{font-weight:600}.sflt-station dd{margin:0}'
			. '.sflt-shows{columns:3 16em;margin:0}.sflt-shows li{break-inside:avoid}.sflt-shows .count{color:#646970}'
		);
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		add_options_page(
			__( 'LibreTime Schedule', 'schedule-for-libretime' ),
			__( 'LibreTime Schedule', 'schedule-for-libretime' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			SFLT_Client::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => SFLT_Client::defaults(),
			)
		);
	}

	/**
	 * Sanitize. Resolves the LibreTime server the user typed into a working base URL.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in   = is_array( $in ) ? $in : array();
		$out  = SFLT_Client::defaults();
		$prev = SFLT_Client::settings();

		$out['source'] = isset( $in['source'] ) && 'custom' === $in['source'] ? 'custom' : 'api';

		$server = trim( sanitize_text_field( $in['station_url'] ?? '' ) );
		if ( '' === $server ) {
			$out['station_url'] = '';
		} elseif ( $server === $prev['station_url'] ) {
			$out['station_url'] = $server; // Unchanged: no need to probe again.
		} else {
			$found              = SFLT_Client::discover( $server );
			$out['station_url'] = esc_url_raw( $found['url'], array( 'http', 'https' ) );
		}

		$out['custom_url'] = self::url( $in['custom_url'] ?? '' );
		$out['live_url']   = self::url( $in['live_url'] ?? '' );
		$out['stream_url'] = self::url( $in['stream_url'] ?? '' );

		$tz              = isset( $in['timezone'] ) ? sanitize_text_field( $in['timezone'] ) : '';
		$out['timezone'] = ( 'site' === $tz || in_array( $tz, timezone_identifiers_list(), true ) ) ? $tz : '';

		$hidden = isset( $in['hidden_shows'] ) && is_array( $in['hidden_shows'] ) ? $in['hidden_shows'] : array();
		$hidden = array_map(
			static function ( $name ) {
				return sanitize_text_field( $name );
			},
			$hidden
		);

		if ( empty( $in['shows_listed'] ) ) {
			// The show list was not on the form (e.g. the station was unreachable): keep what was saved.
			$out['hidden_shows']  = $prev['hidden_shows'];
			$out['hide_patterns'] = $prev['hide_patterns'];
			$out['merge_parts']   = $prev['merge_parts'];
		} else {
			$out['hidden_shows']  = array_values( array_unique( array_filter( $hidden, 'strlen' ) ) );
			$out['hide_patterns'] = sanitize_textarea_field( $in['hide_patterns'] ?? '' );
			$out['merge_parts']   = empty( $in['merge_parts'] ) ? 0 : 1;
		}
		$out['cache_minutes'] = min( 1440, max( 1, absint( $in['cache_minutes'] ?? 10 ) ) );
		$out['station_name']  = sanitize_text_field( $in['station_name'] ?? '' );
		$out['live_label']    = sanitize_text_field( $in['live_label'] ?? '' );
		$out['tz_note']       = sanitize_text_field( $in['tz_note'] ?? '' );
		$out['accent']        = (string) sanitize_hex_color( $in['accent'] ?? '' );
		$out['pill_color']    = (string) sanitize_hex_color( $in['pill_color'] ?? '' );
		$out['jsonld']        = empty( $in['jsonld'] ) ? 0 : 1;
		$out['ics']           = empty( $in['ics'] ) ? 0 : 1;
		$out['confirm_leave'] = empty( $in['confirm_leave'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * Sanitize an http(s) URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		return $url ? $url : '';
	}

	/**
	 * Settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = SFLT_Client::settings();
		$name    = SFLT_Client::OPTION;
		$field   = static function ( $key ) use ( $name ) {
			return esc_attr( $name . '[' . $key . ']' );
		};
		$station = SFLT_Client::get_station();
		$all     = SFLT_Client::get_schedule( false, true );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LibreTime Schedule', 'schedule-for-libretime' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sflt-station"><?php esc_html_e( 'LibreTime server', 'schedule-for-libretime' ); ?></label></th>
						<td>
							<input type="text" id="sflt-station" class="regular-text code" name="<?php echo $field( 'station_url' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['station_url'] ); ?>" placeholder="radio.example.com" autocomplete="off" spellcheck="false">
							<p class="description"><?php esc_html_e( 'Just the address of your LibreTime, e.g. radio.example.com. Name, logo, timezone, streams and schedule are picked up automatically.', 'schedule-for-libretime' ); ?></p>
						</td>
					</tr>
				</table>

				<?php self::status_box( $station, $all ); ?>

				<?php if ( ! is_wp_error( $all ) && ( $all['items'] || $s['hidden_shows'] ) ) : ?>
					<h2><?php esc_html_e( 'Shows', 'schedule-for-libretime' ); ?></h2>
					<p><?php esc_html_e( 'Untick filler blocks (automated music, jingles...) to keep them out of the schedule and the “Next” line.', 'schedule-for-libretime' ); ?></p>
					<?php
					$counts = array();
					foreach ( $all['items'] as $item ) {
						$counts[ $item['name'] ] = ( $counts[ $item['name'] ] ?? 0 ) + 1;
					}
					foreach ( $s['hidden_shows'] as $hidden_name ) {
						$counts += array( $hidden_name => 0 );
					}
					uksort( $counts, 'strnatcasecmp' );
					?>
					<input type="hidden" name="<?php echo $field( 'shows_listed' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1">
					<ul class="sflt-shows" data-field-name="<?php echo esc_attr( $name . '[hidden_shows][]' ); ?>">
						<?php foreach ( $counts as $show_name => $count ) : ?>
							<?php
							$by_pattern = ! in_array( $show_name, $s['hidden_shows'], true ) && SFLT_Client::is_hidden( $show_name );
							$visible    = ! SFLT_Client::is_hidden( $show_name );
							?>
							<li>
								<label>
									<input type="checkbox" class="sflt-show-toggle" value="<?php echo esc_attr( $show_name ); ?>" <?php checked( $visible ); ?> <?php disabled( $by_pattern ); ?>>
									<?php echo esc_html( $show_name ); ?>
									<span class="count">(<?php echo (int) $count; ?>)</span>
									<?php if ( $by_pattern ) : ?>
										<em><?php esc_html_e( 'hidden by pattern', 'schedule-for-libretime' ); ?></em>
									<?php endif; ?>
								</label>
								<?php if ( in_array( $show_name, $s['hidden_shows'], true ) ) : ?>
									<input type="hidden" name="<?php echo $field( 'hidden_shows' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>[]" value="<?php echo esc_attr( $show_name ); ?>">
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="sflt-patterns"><?php esc_html_e( 'Also hide shows named', 'schedule-for-libretime' ); ?></label></th>
							<td>
								<textarea id="sflt-patterns" class="regular-text code" rows="3" name="<?php echo $field( 'hide_patterns' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" placeholder="Music*"><?php echo esc_textarea( $s['hide_patterns'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'One per line; * matches anything. Useful for filler blocks created in the future, e.g. “Music*” hides “Music 03:00”, “Music 04:00”...', 'schedule-for-libretime' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Shows in several parts', 'schedule-for-libretime' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo $field( 'merge_parts' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['merge_parts'] ); ?>> <?php esc_html_e( 'Show consecutive blocks of the same show as a single entry', 'schedule-for-libretime' ); ?></label>
								<p class="description"><?php esc_html_e( 'For example, “Tracks Night” scheduled as 22:00–23:00, 23:00–00:00 and 00:00–01:00 is listed once as 22:00–01:00.', 'schedule-for-libretime' ); ?></p>
							</td>
						</tr>
					</table>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Display', 'schedule-for-libretime' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sflt-name"><?php esc_html_e( 'Station name', 'schedule-for-libretime' ); ?></label></th>
						<td><input type="text" id="sflt-name" class="regular-text" name="<?php echo $field( 'station_name' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['station_name'] ); ?>" placeholder="<?php echo esc_attr( $station['name'] ? $station['name'] : get_bloginfo( 'name' ) ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="sflt-stream"><?php esc_html_e( 'Stream for the play button', 'schedule-for-libretime' ); ?></label></th>
						<td>
							<?php $detected_stream = $station['streams'] ? $station['streams'][0]['url'] : ''; ?>
							<input type="url" id="sflt-stream" class="regular-text code" name="<?php echo $field( 'stream_url' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['stream_url'] ); ?>" placeholder="<?php echo esc_attr( $detected_stream ? $detected_stream : 'https://stream.example.com/live' ); ?>">
							<p class="description"><?php esc_html_e( 'Leave empty to use the main stream announced by LibreTime.', 'schedule-for-libretime' ); ?></p>
							<?php
							$effective = SFLT_Client::stream_url();
							if ( $effective && is_ssl() && 0 === stripos( $effective, 'http://' ) ) :
								?>
								<div class="notice notice-warning inline"><p><?php esc_html_e( 'This stream uses http:// but your site uses https://, so browsers will block it. Enter an https:// address for the same stream (for example through a proxy).', 'schedule-for-libretime' ); ?></p></div>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sflt-live-label"><?php esc_html_e( '“On air” badge text', 'schedule-for-libretime' ); ?></label></th>
						<td>
							<input type="text" id="sflt-live-label" class="regular-text" maxlength="40" name="<?php echo $field( 'live_label' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['live_label'] ); ?>" placeholder="<?php esc_attr_e( 'On air', 'schedule-for-libretime' ); ?>">
							<p class="description"><?php esc_html_e( 'Shown on the show that is on air and in the “On air” block, e.g. “Live”, “Now playing”, “Zuzenean”. Leave empty for the default. A label set on an individual block takes precedence.', 'schedule-for-libretime' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sflt-tz-note"><?php esc_html_e( 'Timetable time note', 'schedule-for-libretime' ); ?></label></th>
						<td>
							<input type="text" id="sflt-tz-note" class="regular-text" maxlength="120" name="<?php echo $field( 'tz_note' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['tz_note'] ); ?>" placeholder="<?php echo esc_attr( SFLT_Client::timezone_note( true ) ); ?>">
							<p class="description"><?php esc_html_e( 'Shown under the timetable, e.g. “Times in Bilbao”. Leave empty for the default shown in grey.', 'schedule-for-libretime' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sflt-accent"><?php esc_html_e( 'Accent colour', 'schedule-for-libretime' ); ?></label></th>
						<td>
							<?php $theme_accent = SFLT_Client::theme_accent(); ?>
							<input type="text" id="sflt-accent" class="sflt-color" data-default-color="<?php echo esc_attr( $theme_accent ? $theme_accent : '#d6213f' ); ?>" name="<?php echo $field( 'accent' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['accent'] ); ?>">
							<p class="description">
								<?php esc_html_e( 'Used for “Today”, “On air” and the play button. Everything else inherits your theme.', 'schedule-for-libretime' ); ?>
								<?php
								if ( $theme_accent ) {
									/* translators: %s: hex colour code. */
									printf( esc_html__( 'Leave empty to use your theme’s accent colour (%s).', 'schedule-for-libretime' ), '<code>' . esc_html( $theme_accent ) . '</code>' );
								} else {
									esc_html_e( 'Your theme does not publish an accent colour, so pick one here to match it (leave empty for the plugin’s red).', 'schedule-for-libretime' );
								}
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sflt-pill-color"><?php esc_html_e( 'Pill player colour', 'schedule-for-libretime' ); ?></label></th>
						<td>
							<input type="text" id="sflt-pill-color" class="sflt-color" name="<?php echo $field( 'pill_color' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['pill_color'] ); ?>">
							<p class="description"><?php esc_html_e( 'Background of the On air block in its “Pill” design. Leave empty to use the accent colour. The text colour is picked automatically, and the shade adjusted if needed so it stays readable. A pill can also have its own colours in the block’s Styles tab.', 'schedule-for-libretime' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Extras', 'schedule-for-libretime' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo $field( 'jsonld' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['jsonld'] ); ?>> <?php esc_html_e( 'Add schema.org data so search engines understand the schedule', 'schedule-for-libretime' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo $field( 'ics' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['ics'] ); ?>> <?php esc_html_e( 'Publish an iCalendar feed listeners can subscribe to', 'schedule-for-libretime' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo $field( 'confirm_leave' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['confirm_leave'] ); ?>> <?php esc_html_e( 'Ask for confirmation before leaving or closing the page while the live stream is playing', 'schedule-for-libretime' ); ?></label>
						</td>
					</tr>
				</table>

				<details <?php echo ( 'custom' === $s['source'] || $s['timezone'] ) ? 'open' : ''; ?>>
					<summary><strong><?php esc_html_e( 'Advanced', 'schedule-for-libretime' ); ?></strong></summary>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="sflt-tz"><?php esc_html_e( 'Timezone', 'schedule-for-libretime' ); ?></label></th>
							<td>
								<select id="sflt-tz" name="<?php echo $field( 'timezone' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>">
									<option value="" <?php selected( $s['timezone'], '' ); ?>>
										<?php
										/* translators: %s: timezone name. */
										printf( esc_html__( 'Station timezone (%s)', 'schedule-for-libretime' ), esc_html( $station['timezone'] ? $station['timezone'] : wp_timezone_string() ) );
										?>
									</option>
									<option value="site" <?php selected( $s['timezone'], 'site' ); ?>>
										<?php
										/* translators: %s: site timezone. */
										printf( esc_html__( 'Site timezone (%s)', 'schedule-for-libretime' ), esc_html( wp_timezone_string() ) );
										?>
									</option>
									<?php echo wp_timezone_choice( in_array( $s['timezone'], array( '', 'site' ), true ) ? '-' : $s['timezone'], get_user_locale() ); // phpcs:ignore WordPress.Security.EscapeOutput -- '-' matches nothing. ?>
								</select>
								<p class="description"><?php esc_html_e( 'Times are requested from LibreTime and shown in this timezone, whatever the visitor’s timezone.', 'schedule-for-libretime' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sflt-cache"><?php esc_html_e( 'Cache', 'schedule-for-libretime' ); ?></label></th>
							<td>
								<input type="number" id="sflt-cache" class="small-text" min="1" max="1440" name="<?php echo $field( 'cache_minutes' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['cache_minutes'] ); ?>"> <?php esc_html_e( 'minutes', 'schedule-for-libretime' ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Source', 'schedule-for-libretime' ); ?></th>
							<td>
								<fieldset>
									<label><input type="radio" name="<?php echo $field( 'source' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="api" <?php checked( $s['source'], 'api' ); ?>> <?php esc_html_e( 'LibreTime server (recommended)', 'schedule-for-libretime' ); ?></label><br>
									<label><input type="radio" name="<?php echo $field( 'source' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="custom" <?php checked( $s['source'], 'custom' ); ?>> <?php esc_html_e( 'Custom URLs (when LibreTime is not reachable from this server: a proxy or cache that returns LibreTime data)', 'schedule-for-libretime' ); ?></label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="sflt-custom"><?php esc_html_e( 'Custom schedule URL', 'schedule-for-libretime' ); ?></label></th>
							<td><input type="url" id="sflt-custom" class="regular-text code" name="<?php echo $field( 'custom_url' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['custom_url'] ); ?>" placeholder="https://example.com/week-info.json"></td>
						</tr>
						<tr>
							<th scope="row"><label for="sflt-live"><?php esc_html_e( 'Custom live info URL', 'schedule-for-libretime' ); ?></label></th>
							<td><input type="url" id="sflt-live" class="regular-text code" name="<?php echo $field( 'live_url' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['live_url'] ); ?>" placeholder="https://example.com/live-info-v2.json"></td>
						</tr>
					</table>
				</details>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'How to use it', 'schedule-for-libretime' ); ?></h2>
			<p><?php esc_html_e( 'In the block editor, add the “LibreTime Schedule” or “LibreTime On Air” blocks (they also work in widget areas). Anywhere else, use the shortcodes:', 'schedule-for-libretime' ); ?></p>
			<p><code>[libretime_schedule]</code> <code>[libretime_schedule layout="upcoming" limit="5"]</code> <code>[libretime_schedule layout="week" days="7" show_description="1"]</code> <code>[libretime_schedule layout="grid"]</code> <code>[libretime_now]</code></p>
			<p><?php esc_html_e( 'Schedule attributes:', 'schedule-for-libretime' ); ?> <code>layout</code> (list, week, upcoming, grid), <code>days</code> (1–14), <code>limit</code>, <code>title</code>, <code>show_end</code>, <code>show_description</code>, <code>show_images</code>, <code>show_empty</code>, <code>link</code>, <code>hide_past</code>, <code>heading</code>, <code>class</code>; <?php esc_html_e( 'for the grid also', 'schedule-for-libretime' ); ?> <code>weeks</code> (1, 2), <code>day_start</code> (auto, 0–23), <code>timezone_note</code>.<br>
			<?php esc_html_e( 'On air attributes:', 'schedule-for-libretime' ); ?> <code>show_track</code>, <code>show_next</code>, <code>show_image</code>, <code>show_player</code>, <code>align</code> (left, center, right), <code>design</code> (pill), <code>shape</code> (rounded, capsule), <code>background</code>, <code>text</code>, <code>refresh</code> (<?php esc_html_e( 'seconds, 0 = off', 'schedule-for-libretime' ); ?>), <code>label</code>, <code>class</code>.</p>
			<?php if ( $s['ics'] ) : ?>
				<p><?php esc_html_e( 'iCalendar feed:', 'schedule-for-libretime' ); ?> <a href="<?php echo esc_url( rest_url( 'sflt/v1/schedule.ics' ) ); ?>"><code><?php echo esc_html( rest_url( 'sflt/v1/schedule.ics' ) ); ?></code></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What was detected, and whether it works.
	 *
	 * @param array          $station  Station metadata.
	 * @param array|WP_Error $schedule Unfiltered schedule.
	 */
	private static function status_box( array $station, $schedule ) {
		$s = SFLT_Client::settings();
		if ( 'api' === $s['source'] && ! $s['station_url'] ) {
			return;
		}
		if ( is_wp_error( $schedule ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $schedule->get_error_message() ) . '</p></div>';
			return;
		}
		$tz       = SFLT_Client::timezone();
		$now      = time();
		$visible  = 0;
		$upcoming = array();
		foreach ( $schedule['items'] as $item ) {
			if ( $item['end'] > $now && ! SFLT_Client::is_hidden( $item['name'] ) ) {
				++$visible;
				$upcoming[] = $item;
			}
		}
		$live_ok = false;
		if ( SFLT_Client::live_url() ) {
			$now_data = SFLT_Client::get_now();
			$live_ok  = (bool) $now_data['track'] || (bool) $now_data['show'];
		}

		echo '<div class="notice ' . ( $schedule['stale'] ? 'notice-warning' : 'notice-success' ) . ' inline">';
		echo '<div class="sflt-station">';
		if ( $station['logo'] ) {
			echo '<img src="' . esc_url( $station['logo'] ) . '" alt="">';
		}
		echo '<dl>';
		if ( $station['name'] ) {
			echo '<dt>' . esc_html__( 'Station', 'schedule-for-libretime' ) . '</dt><dd>' . esc_html( $station['name'] . ( $station['description'] ? ' — ' . $station['description'] : '' ) ) . '</dd>';
		}
		if ( 'api' === $s['source'] ) {
			echo '<dt>' . esc_html__( 'Server', 'schedule-for-libretime' ) . '</dt><dd><code>' . esc_html( $s['station_url'] ) . '</code></dd>';
		}
		echo '<dt>' . esc_html__( 'Timezone', 'schedule-for-libretime' ) . '</dt><dd>' . esc_html( $tz->getName() ) . '</dd>';
		echo '<dt>' . esc_html__( 'Schedule', 'schedule-for-libretime' ) . '</dt><dd>';
		printf(
			/* translators: 1: number of shows, 2: date and time. */
			esc_html__( '%1$d upcoming shows (last update: %2$s)', 'schedule-for-libretime' ),
			(int) $visible,
			esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $schedule['fetched'], $tz ) )
		);
		if ( $schedule['stale'] ) {
			echo ' — ' . esc_html__( 'the station could not be reached; showing the last copy received.', 'schedule-for-libretime' );
		}
		echo '</dd>';
		if ( $upcoming ) {
			$next = array();
			foreach ( array_slice( $upcoming, 0, 3 ) as $item ) {
				$next[] = wp_date( 'D H:i', $item['start'], $tz ) . ' ' . $item['name'];
			}
			echo '<dt>' . esc_html__( 'Next', 'schedule-for-libretime' ) . '</dt><dd>' . esc_html( implode( ' · ', $next ) ) . '</dd>';
		}
		echo '<dt>' . esc_html__( 'Now playing', 'schedule-for-libretime' ) . '</dt><dd>' . ( $live_ok ? esc_html__( 'available', 'schedule-for-libretime' ) : esc_html__( 'not available (only the scheduled show will be shown)', 'schedule-for-libretime' ) ) . '</dd>';
		if ( $station['streams'] ) {
			$streams = array();
			foreach ( $station['streams'] as $stream ) {
				$streams[] = $stream['url'] . ( $stream['bitrate'] ? ' (' . $stream['bitrate'] . ' kbps' . ( $stream['codec'] ? ' ' . $stream['codec'] : '' ) . ')' : '' );
			}
			echo '<dt>' . esc_html__( 'Streams', 'schedule-for-libretime' ) . '</dt><dd>' . esc_html( implode( ', ', $streams ) ) . '</dd>';
		}
		echo '</dl></div></div>';
	}
}
