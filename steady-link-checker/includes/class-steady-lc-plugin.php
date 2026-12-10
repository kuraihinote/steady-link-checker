<?php
/**
 * Bootstrap.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires hooks, activation and upgrades.
 */
final class Steady_LC_Plugin {

	/**
	 * Singleton.
	 *
	 * @var Steady_LC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance and register hooks once.
	 *
	 * @return Steady_LC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function hooks() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( Steady_LC_Scanner::HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'save_post', array( 'Steady_LC_Scanner', 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( 'Steady_LC_Scanner', 'on_delete_post' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );

		if ( is_admin() ) {
			new Steady_LC_Admin();
		}
	}

	/**
	 * Cron callback.
	 */
	public static function tick() {
		Steady_LC_Scanner::run( 25 );
	}

	/**
	 * Add a 15-minute schedule.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function cron_schedules( $schedules ) {
		$schedules['steady_lc_quarter_hour'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (Steady Link Checker)', 'steady-link-checker' ),
		);
		return $schedules;
	}

	/**
	 * Make sure the cron event exists.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( Steady_LC_Scanner::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'steady_lc_quarter_hour', Steady_LC_Scanner::HOOK );
		}
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		Steady_LC_DB::install();
		add_option( Steady_LC_Settings::OPTION, Steady_LC_Settings::defaults(), '', false );
		Steady_LC_Scanner::start_full_scan();
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		self::schedule();
	}

	/**
	 * Deactivation: stop background work, keep data.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Steady_LC_Scanner::HOOK );
		delete_transient( Steady_LC_Scanner::LOCK );
	}

	/**
	 * Upgrade tables and restore the cron event if needed.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'steady_lc_db_version' ) !== Steady_LC_DB::DB_VERSION ) {
			Steady_LC_DB::install();
		}
		self::schedule();
	}
}
