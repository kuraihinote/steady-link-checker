<?php
/**
 * Post content source.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Links in the content of published posts, pages and custom post types.
 */
class Steady_LC_Source_Posts extends Steady_LC_Source {

	/**
	 * Type key.
	 *
	 * @return string
	 */
	public function type() {
		return 'post';
	}

	/**
	 * Post types to scan.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = (array) Steady_LC_Settings::get( 'post_types' );
		/**
		 * Filters the post types whose content is scanned.
		 *
		 * @param string[] $types Post type names.
		 */
		return array_values( array_filter( (array) apply_filters( 'steady_lc_post_types', $types ) ) );
	}

	/**
	 * Next post ids.
	 *
	 * @param int $after_id Cursor.
	 * @param int $limit    Max ids.
	 * @return int[]
	 */
	public function next_batch( $after_id, $limit ) {
		$types = self::post_types();
		if ( empty( $types ) ) {
			return array();
		}
		global $wpdb;
		$ids = array();
		foreach ( $types as $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset pagination over published IDs; WP_Query cannot page by "ID greater than".
			$found = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM %i WHERE ID > %d AND post_status = 'publish' AND post_type = %s ORDER BY ID ASC LIMIT %d",
					$wpdb->posts,
					(int) $after_id,
					$type,
					(int) $limit
				)
			);
			$ids   = array_merge( $ids, array_map( 'intval', $found ) );
		}
		sort( $ids );
		return array_slice( $ids, 0, (int) $limit );
	}

	/**
	 * Links in one post.
	 *
	 * @param int $id Post id.
	 * @return array
	 */
	public function extract( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return array();
		}
		return Steady_LC_Html::extract( $post->post_content, get_permalink( $post ), (bool) Steady_LC_Settings::get( 'check_images' ) );
	}

	/**
	 * Post title.
	 *
	 * @param int $id Post id.
	 * @return string
	 */
	public function label( $id ) {
		$title = get_the_title( $id );
		/* translators: %d: post ID. */
		return '' !== $title ? $title : sprintf( __( '(no title) #%d', 'steady-link-checker' ), $id );
	}

	/**
	 * Edit link.
	 *
	 * @param int $id Post id.
	 * @return string
	 */
	public function edit_url( $id ) {
		return (string) get_edit_post_link( $id, 'raw' );
	}

	/**
	 * Capability check.
	 *
	 * @param int $id Post id.
	 * @return bool
	 */
	public function can_edit( $id ) {
		return current_user_can( 'edit_post', $id );
	}

	/**
	 * Replace a URL in the post content.
	 *
	 * @param int    $id      Post id.
	 * @param string $old_url Old URL.
	 * @param string $new_url New URL.
	 * @return bool
	 */
	public function replace_url( $id, $old_url, $new_url ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return false;
		}
		$updated = Steady_LC_Html::replace_url( $post->post_content, $old_url, $new_url, get_permalink( $post ) );
		return $this->save( $post, $updated );
	}

	/**
	 * Remove links to a URL from the post content.
	 *
	 * @param int    $id  Post id.
	 * @param string $url URL.
	 * @return bool
	 */
	public function unlink( $id, $url ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return false;
		}
		$updated = Steady_LC_Html::unlink( $post->post_content, $url, get_permalink( $post ) );
		return $this->save( $post, $updated );
	}

	/**
	 * Save new content if it changed. Creates a normal revision.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content New content.
	 * @return bool
	 */
	private function save( $post, $content ) {
		if ( $content === $post->post_content ) {
			return false;
		}
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
		return ! is_wp_error( $result );
	}
}
