<?php
/**
 * Plugin Name:       Schedule for LibreTime
 * Plugin URI:        https://github.com/euskonet/schedule-for-libretime
 * Description:       Show your LibreTime station's programme schedule and what's on air right now, natively in your theme: shortcodes, blocks, iCal feed and schema.org data. No iframes.
 * Version:           1.7.3
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            euskonet
 * Author URI:        https://profiles.wordpress.org/euskonet/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       schedule-for-libretime
 * Domain Path:       /languages
 *
 * LibreTime is a trademark of its respective owners. This plugin is not
 * affiliated with or endorsed by the LibreTime project.
 *
 * @package ScheduleForLibreTime
 */

defined( 'ABSPATH' ) || exit;

define( 'SFLT_VERSION', '1.7.3' );
define( 'SFLT_FILE', __FILE__ );
define( 'SFLT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SFLT_URL', plugin_dir_url( __FILE__ ) );

require_once SFLT_DIR . 'includes/class-sflt-client.php';
require_once SFLT_DIR . 'includes/class-sflt-renderer.php';
require_once SFLT_DIR . 'includes/class-sflt-rest.php';
require_once SFLT_DIR . 'includes/class-sflt-settings.php';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'schedule-for-libretime', false, dirname( plugin_basename( SFLT_FILE ) ) . '/languages' );

		wp_register_style( 'sflt', SFLT_URL . 'assets/sflt.css', array(), SFLT_VERSION );
		wp_register_script(
			'sflt',
			SFLT_URL . 'assets/sflt.js',
			array(),
			SFLT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		add_shortcode( 'libretime_schedule', array( 'SFLT_Renderer', 'shortcode_schedule' ) );
		add_shortcode( 'libretime_now', array( 'SFLT_Renderer', 'shortcode_now' ) );

		register_block_type( SFLT_DIR . 'blocks/schedule' );
		register_block_type( SFLT_DIR . 'blocks/now-playing' );
		foreach ( array( 'sflt-schedule-editor-script', 'sflt-now-playing-editor-script' ) as $handle ) {
			wp_set_script_translations( $handle, 'schedule-for-libretime', SFLT_DIR . 'languages' );
		}
	}
);

/*
 * Prefer the translations bundled with the plugin over the WordPress.org language pack when the
 * plugin ships a file for the site's locale. The language pack is downloaded automatically and
 * normally wins, but it can lag behind new versions (strings added since are then shown in
 * English). Locales the plugin does not bundle keep using the language pack.
 */
add_filter(
	'load_textdomain_mofile',
	static function ( $mofile, $domain ) {
		if ( 'schedule-for-libretime' !== $domain || 0 !== strpos( wp_normalize_path( $mofile ), wp_normalize_path( WP_LANG_DIR ) ) ) {
			return $mofile;
		}
		$bundled = SFLT_DIR . 'languages/' . basename( $mofile );
		return is_readable( $bundled ) ? $bundled : $mofile;
	},
	10,
	2
);
add_filter(
	'load_script_translation_file',
	static function ( $file, $handle, $domain ) {
		if ( 'schedule-for-libretime' !== $domain || ! $file || 0 !== strpos( wp_normalize_path( $file ), wp_normalize_path( WP_LANG_DIR ) ) ) {
			return $file;
		}
		$bundled = SFLT_DIR . 'languages/' . basename( $file );
		return is_readable( $bundled ) ? $bundled : $file;
	},
	10,
	3
);

add_action( 'rest_api_init', array( 'SFLT_REST', 'register_routes' ) );
add_filter( 'rest_pre_serve_request', array( 'SFLT_REST', 'serve_ics' ), 10, 4 );
add_action( 'wp_footer', array( 'SFLT_Renderer', 'print_jsonld' ), 20 );

if ( is_admin() ) {
	SFLT_Settings::init();
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'options-general.php?page=schedule-for-libretime' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'schedule-for-libretime' ) . '</a>' );
		return $links;
	}
);
