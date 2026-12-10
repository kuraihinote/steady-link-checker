<?php
/**
 * Plugin settings.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitizes and stores the plugin settings.
 */
class Steady_LC_Settings {

	const OPTION = 'steady_lc_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'    => array( 'post', 'page' ),
			'check_images'  => 1,
			'recheck_days'  => 7,
			'timeout'       => 10,
			'batch_size'    => 30,
			'skip_patterns' => '',
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Exclusion patterns, one per line, matched as plain substrings.
	 *
	 * @return string[]
	 */
	public static function exclusions() {
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get( 'skip_patterns' ) );
		return array_values( array_filter( array_map( 'trim', $lines ) ) );
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$clean    = array();

		$public_types = get_post_types( array( 'public' => true ), 'names' );
		$types        = isset( $input['post_types'] ) ? (array) $input['post_types'] : array();
		$types        = array_map( 'sanitize_key', $types );

		$clean['post_types']    = array_values( array_intersect( $types, $public_types ) );
		$clean['check_images']  = empty( $input['check_images'] ) ? 0 : 1;
		$clean['recheck_days']  = isset( $input['recheck_days'] ) ? min( 90, max( 1, absint( $input['recheck_days'] ) ) ) : $defaults['recheck_days'];
		$clean['timeout']       = isset( $input['timeout'] ) ? min( 30, max( 3, absint( $input['timeout'] ) ) ) : $defaults['timeout'];
		$clean['batch_size']    = isset( $input['batch_size'] ) ? min( 100, max( 5, absint( $input['batch_size'] ) ) ) : $defaults['batch_size'];
		$clean['skip_patterns'] = isset( $input['skip_patterns'] ) ? sanitize_textarea_field( $input['skip_patterns'] ) : '';

		return $clean;
	}
}
