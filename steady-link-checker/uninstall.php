<?php
/**
 * Remove all plugin data on uninstall.
 *
 * @package SteadyLinkChecker
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-steady-lc-db.php';

Steady_LC_DB::drop();
delete_option( 'steady_lc_settings' );
delete_option( 'steady_lc_scan' );
delete_option( 'steady_lc_db_version' );
delete_transient( 'steady_lc_lock' );
wp_clear_scheduled_hook( 'steady_lc_tick' );
