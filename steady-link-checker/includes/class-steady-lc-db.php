<?php
/**
 * Database layer: two small custom tables.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables; results change on every scan, so object caching would serve stale data.

/**
 * Creates and queries the links and instances tables.
 */
class Steady_LC_DB {

	const DB_VERSION = '1';

	/**
	 * Links table name.
	 *
	 * @return string
	 */
	public static function links_table() {
		global $wpdb;
		return $wpdb->prefix . 'steady_lc_links';
	}

	/**
	 * Instances table name.
	 *
	 * @return string
	 */
	public static function instances_table() {
		global $wpdb;
		return $wpdb->prefix . 'steady_lc_instances';
	}

	/**
	 * Create or upgrade the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$links     = self::links_table();
		$instances = self::instances_table();

		dbDelta(
			"CREATE TABLE {$links} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url text NOT NULL,
			url_hash char(32) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			http_code int(11) NOT NULL DEFAULT 0,
			final_url text NULL,
			message varchar(255) NOT NULL DEFAULT '',
			fail_count smallint(5) unsigned NOT NULL DEFAULT 0,
			last_checked datetime NULL DEFAULT NULL,
			next_check datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			dismissed tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY status (status),
			KEY next_check (next_check)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$instances} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			link_id bigint(20) unsigned NOT NULL,
			source_type varchar(30) NOT NULL,
			source_id bigint(20) unsigned NOT NULL,
			element varchar(10) NOT NULL DEFAULT 'a',
			anchor_text varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY link_id (link_id),
			KEY source (source_type, source_id)
			) {$charset};"
		);

		update_option( 'steady_lc_db_version', self::DB_VERSION, false );
	}

	/**
	 * Drop both tables (uninstall only).
	 */
	public static function drop() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing our own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i, %i', self::links_table(), self::instances_table() ) );
	}

	/**
	 * Hash used for the unique key.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function hash( $url ) {
		return md5( $url );
	}

	/**
	 * Get or create a link row and return its id.
	 *
	 * @param string $url Normalized URL.
	 * @return int
	 */
	public static function link_id( $url ) {
		global $wpdb;
		$hash = self::hash( $url );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE url_hash = %s', self::links_table(), $hash ) );
		if ( $id ) {
			return $id;
		}
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (url, url_hash, status, next_check) VALUES (%s, %s, %s, %s)',
				self::links_table(),
				$url,
				$hash,
				'pending',
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE url_hash = %s', self::links_table(), $hash ) );
	}

	/**
	 * Replace all instances found in one source item.
	 *
	 * @param string $source_type Source type.
	 * @param int    $source_id   Source item id.
	 * @param array  $found       List of [url, element, text].
	 */
	public static function set_instances( $source_type, $source_id, array $found ) {
		global $wpdb;
		self::delete_instances( $source_type, $source_id );
		foreach ( $found as $item ) {
			$wpdb->insert(
				self::instances_table(),
				array(
					'link_id'     => self::link_id( $item['url'] ),
					'source_type' => $source_type,
					'source_id'   => (int) $source_id,
					'element'     => $item['element'],
					'anchor_text' => mb_substr( $item['text'], 0, 250 ),
				),
				array( '%d', '%s', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Delete instances of one source item.
	 *
	 * @param string $source_type Source type.
	 * @param int    $source_id   Source item id.
	 */
	public static function delete_instances( $source_type, $source_id ) {
		global $wpdb;
		$wpdb->delete(
			self::instances_table(),
			array(
				'source_type' => $source_type,
				'source_id'   => (int) $source_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Remove links that no longer appear anywhere.
	 */
	public static function delete_orphans() {
		global $wpdb;
		$links     = self::links_table();
		$instances = self::instances_table();
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE NOT EXISTS ( SELECT 1 FROM %i WHERE %i.link_id = %i.id )',
				$links,
				$instances,
				$instances,
				$links
			)
		);
	}

	/**
	 * One link row.
	 *
	 * @param int $id Link id.
	 * @return object|null
	 */
	public static function get_link( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::links_table(), $id ) );
	}

	/**
	 * Instances of one link.
	 *
	 * @param int $link_id Link id.
	 * @return array
	 */
	public static function get_instances( $link_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE link_id = %d ORDER BY id', self::instances_table(), $link_id ) );
	}

	/**
	 * Links due for a check.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function due_links( $limit ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE dismissed = 0 AND next_check <= %s ORDER BY next_check ASC, id ASC LIMIT %d',
				self::links_table(),
				gmdate( 'Y-m-d H:i:s' ),
				$limit
			)
		);
	}

	/**
	 * Number of links still waiting for a check.
	 *
	 * @return int
	 */
	public static function count_due() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE dismissed = 0 AND next_check <= %s',
				self::links_table(),
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Save a check result.
	 *
	 * @param int   $id     Link id.
	 * @param array $fields Column => value.
	 */
	public static function update_link( $id, array $fields ) {
		global $wpdb;
		$wpdb->update( self::links_table(), $fields, array( 'id' => (int) $id ) );
	}

	/**
	 * Counts per status, plus "dismissed" and "all".
	 *
	 * @return array
	 */
	public static function counts() {
		global $wpdb;
		$counts = array(
			'all'       => 0,
			'broken'    => 0,
			'review'    => 0,
			'redirect'  => 0,
			'ok'        => 0,
			'pending'   => 0,
			'dismissed' => 0,
		);
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT status, dismissed, COUNT(*) AS n FROM %i GROUP BY status, dismissed', self::links_table() ) );
		foreach ( (array) $rows as $row ) {
			$n              = (int) $row->n;
			$counts['all'] += $n;
			if ( (int) $row->dismissed ) {
				$counts['dismissed'] += $n;
			} elseif ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] += $n;
			}
		}
		return $counts;
	}

	/**
	 * Page of links for the admin table.
	 *
	 * @param string $view    Status filter.
	 * @param string $search  Search string.
	 * @param int    $per_page Rows per page.
	 * @param int    $offset  Offset.
	 * @param string $orderby Column.
	 * @param string $order   ASC or DESC.
	 * @return array [rows, total]
	 */
	public static function query_links( $view, $search, $per_page, $offset, $orderby, $order ) {
		global $wpdb;

		$dismissed = -1;
		$status    = '';
		$problems  = 0;
		if ( 'dismissed' === $view ) {
			$dismissed = 1;
		} elseif ( in_array( $view, array( 'broken', 'review', 'redirect', 'ok', 'pending' ), true ) ) {
			$dismissed = 0;
			$status    = $view;
		} elseif ( 'problems' === $view ) {
			$dismissed = 0;
			$problems  = 1;
		}
		$like    = '%' . $wpdb->esc_like( $search ) . '%';
		$allowed = array( 'url', 'status', 'http_code', 'last_checked' );
		$column  = in_array( $orderby, $allowed, true ) ? $orderby : 'id';
		$table   = self::links_table();

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %d < 0 OR dismissed = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR status IN ('broken','review') ) AND url LIKE %s",
				$table,
				$dismissed,
				$dismissed,
				$status,
				$status,
				$problems,
				$like
			)
		);

		if ( 'ASC' === strtoupper( $order ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %d < 0 OR dismissed = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR status IN ('broken','review') ) AND url LIKE %s ORDER BY %i ASC, id DESC LIMIT %d OFFSET %d",
					$table,
					$dismissed,
					$dismissed,
					$status,
					$status,
					$problems,
					$like,
					$column,
					$per_page,
					$offset
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %d < 0 OR dismissed = %d ) AND ( %s = '' OR status = %s ) AND ( %d = 0 OR status IN ('broken','review') ) AND url LIKE %s ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d",
					$table,
					$dismissed,
					$dismissed,
					$status,
					$status,
					$problems,
					$like,
					$column,
					$per_page,
					$offset
				)
			);
		}

		return array( $rows, $total );
	}

	/**
	 * Reset all links so they are checked again on the next run.
	 */
	public static function mark_all_due() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_check = %s WHERE dismissed = 0', self::links_table(), gmdate( 'Y-m-d H:i:s' ) ) );
	}
}
