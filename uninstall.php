<?php
/**
 * Uninstall: remove settings, scan results and the backup table.
 *
 * @package PageLean
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'pagelean_settings' );
delete_option( 'pagelean_widget_usage' );
delete_option( 'pagelean_db_version' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table on uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pagelean_backups' ) );
