<?php
/**
 * Clean up on uninstall.
 *
 * @package ScheduleForLibreTime
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
delete_option( 'sflt_settings' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'sflt\\_%' OR option_name LIKE '\\_transient\\_sflt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_sflt\\_%'" );
