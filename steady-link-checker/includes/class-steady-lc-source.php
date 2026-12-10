<?php
/**
 * Base class for places that contain links.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * A source of links, such as post content. Add-ons register more sources
 * with the `steady_lc_sources` filter.
 */
abstract class Steady_LC_Source {

	/**
	 * Unique type key, stored in the instances table (max 30 chars).
	 *
	 * @return string
	 */
	abstract public function type();

	/**
	 * Next item ids after a cursor, ascending.
	 *
	 * @param int $after_id Last processed id.
	 * @param int $limit    Max ids.
	 * @return int[]
	 */
	abstract public function next_batch( $after_id, $limit );

	/**
	 * Links found in one item.
	 *
	 * @param int $id Item id.
	 * @return array List of ['url', 'element', 'text'].
	 */
	abstract public function extract( $id );

	/**
	 * Human label for one item.
	 *
	 * @param int $id Item id.
	 * @return string
	 */
	abstract public function label( $id );

	/**
	 * Admin URL where the item can be edited, or ''.
	 *
	 * @param int $id Item id.
	 * @return string
	 */
	public function edit_url( $id ) {
		unset( $id );
		return '';
	}

	/**
	 * Can the current user change this item?
	 *
	 * @param int $id Item id.
	 * @return bool
	 */
	public function can_edit( $id ) {
		unset( $id );
		return current_user_can( 'manage_options' );
	}

	/**
	 * Replace a URL in one item.
	 *
	 * @param int    $id      Item id.
	 * @param string $old_url Old normalized URL.
	 * @param string $new_url New URL.
	 * @return bool Whether the item changed.
	 */
	public function replace_url( $id, $old_url, $new_url ) {
		unset( $id, $old_url, $new_url );
		return false;
	}

	/**
	 * Remove links to a URL in one item.
	 *
	 * @param int    $id  Item id.
	 * @param string $url Normalized URL.
	 * @return bool Whether the item changed.
	 */
	public function unlink( $id, $url ) {
		unset( $id, $url );
		return false;
	}
}
