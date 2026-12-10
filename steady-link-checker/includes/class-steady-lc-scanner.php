<?php
/**
 * Background scanning in small batches.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Indexes links from sources and checks them a few at a time.
 */
class Steady_LC_Scanner {

	const STATE = 'steady_lc_scan';
	const HOOK  = 'steady_lc_tick';
	const LOCK  = 'steady_lc_lock';

	/**
	 * Registered sources.
	 *
	 * @return Steady_LC_Source[]
	 */
	public static function sources() {
		/**
		 * Filters the places scanned for links.
		 *
		 * @param Steady_LC_Source[] $sources Source objects.
		 */
		$sources = apply_filters( 'steady_lc_sources', array( new Steady_LC_Source_Posts() ) );
		$valid   = array();
		foreach ( (array) $sources as $source ) {
			if ( $source instanceof Steady_LC_Source ) {
				$valid[ $source->type() ] = $source;
			}
		}
		return $valid;
	}

	/**
	 * One source by type.
	 *
	 * @param string $type Type key.
	 * @return Steady_LC_Source|null
	 */
	public static function source( $type ) {
		$sources = self::sources();
		return isset( $sources[ $type ] ) ? $sources[ $type ] : null;
	}

	/**
	 * Scan state.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::STATE, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'running'  => false,
				'index'    => 0,
				'cursor'   => 0,
				'started'  => 0,
				'finished' => 0,
			)
		);
	}

	/**
	 * Start indexing all sources from the beginning.
	 */
	public static function start_full_scan() {
		update_option(
			self::STATE,
			array(
				'running'  => true,
				'index'    => 0,
				'cursor'   => 0,
				'started'  => time(),
				'finished' => 0,
			),
			false
		);
	}

	/**
	 * Do one batch of work within a time budget.
	 *
	 * @param int $seconds Time budget.
	 * @return array Progress.
	 */
	public static function run( $seconds = 20 ) {
		if ( get_transient( self::LOCK ) ) {
			return self::progress();
		}
		set_transient( self::LOCK, 1, $seconds + 30 );

		$deadline = microtime( true ) + $seconds;
		self::index_batch( 25, $deadline );
		self::check_batch( $deadline );
		self::maybe_restart();

		delete_transient( self::LOCK );
		return self::progress();
	}

	/**
	 * Index the next items of the current source.
	 *
	 * @param int   $limit    Max items.
	 * @param float $deadline Stop time.
	 */
	private static function index_batch( $limit, $deadline ) {
		$state = self::state();
		if ( ! $state['running'] ) {
			return;
		}
		$sources = array_values( self::sources() );
		$done    = 0;

		while ( $done < $limit && microtime( true ) < $deadline ) {
			if ( ! isset( $sources[ $state['index'] ] ) ) {
				$state['running']  = false;
				$state['finished'] = time();
				Steady_LC_DB::delete_orphans();
				break;
			}
			$source = $sources[ $state['index'] ];
			$ids    = $source->next_batch( $state['cursor'], $limit - $done );
			if ( empty( $ids ) ) {
				++$state['index'];
				$state['cursor'] = 0;
				continue;
			}
			foreach ( $ids as $id ) {
				self::index_item( $source, $id );
				$state['cursor'] = $id;
				++$done;
			}
		}
		update_option( self::STATE, $state, false );
	}

	/**
	 * Store the links of one item.
	 *
	 * @param Steady_LC_Source $source Source.
	 * @param int              $id     Item id.
	 */
	public static function index_item( Steady_LC_Source $source, $id ) {
		Steady_LC_DB::set_instances( $source->type(), $id, $source->extract( $id ) );
	}

	/**
	 * Check links that are due, a few per host.
	 *
	 * @param float $deadline Stop time.
	 * @return int Number checked.
	 */
	private static function check_batch( $deadline ) {
		$limit    = (int) Steady_LC_Settings::get( 'batch_size' );
		$links    = Steady_LC_DB::due_links( $limit * 3 );
		$own_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$per_host = array();
		$checked  = 0;

		foreach ( $links as $link ) {
			if ( $checked >= $limit || microtime( true ) >= $deadline ) {
				break;
			}
			$host = (string) wp_parse_url( $link->url, PHP_URL_HOST );
			$cap  = $host === $own_host ? 10 : 3;
			if ( isset( $per_host[ $host ] ) && $per_host[ $host ] >= $cap ) {
				continue;
			}
			$per_host[ $host ] = isset( $per_host[ $host ] ) ? $per_host[ $host ] + 1 : 1;
			self::check_link( $link );
			++$checked;
		}
		return $checked;
	}

	/**
	 * Check one link now and save the result.
	 *
	 * @param object $link Link row.
	 * @return array Saved fields.
	 */
	public static function check_link( $link ) {
		$fields                 = Steady_LC_Checker::classify( $link, Steady_LC_Checker::request( $link->url ) );
		$fields['last_checked'] = gmdate( 'Y-m-d H:i:s' );
		Steady_LC_DB::update_link( $link->id, $fields );

		/**
		 * Fires after a link was checked.
		 *
		 * @param int    $link_id    Link id.
		 * @param array  $fields     Saved fields (status, http_code, message...).
		 * @param string $old_status Status before this check.
		 */
		do_action( 'steady_lc_link_checked', (int) $link->id, $fields, $link->status );
		return $fields;
	}

	/**
	 * Re-index everything once per recheck period.
	 */
	private static function maybe_restart() {
		$state  = self::state();
		$period = max( 1, (int) Steady_LC_Settings::get( 'recheck_days' ) ) * DAY_IN_SECONDS;
		if ( ! $state['running'] && $state['finished'] && $state['finished'] < time() - $period ) {
			self::start_full_scan();
		}
	}

	/**
	 * Progress numbers for the admin screen.
	 *
	 * @return array
	 */
	public static function progress() {
		$state = self::state();
		return array(
			'running' => (bool) $state['running'],
			'due'     => Steady_LC_DB::count_due(),
			'counts'  => Steady_LC_DB::counts(),
		);
	}

	/**
	 * Re-index a post when it is saved.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof WP_Post ) {
			return;
		}
		$source = self::source( 'post' );
		if ( ! $source ) {
			return;
		}
		if ( 'publish' === $post->post_status && in_array( $post->post_type, Steady_LC_Source_Posts::post_types(), true ) ) {
			self::index_item( $source, $post_id );
		} else {
			Steady_LC_DB::delete_instances( 'post', $post_id );
		}
	}

	/**
	 * Forget a deleted post.
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_delete_post( $post_id ) {
		Steady_LC_DB::delete_instances( 'post', $post_id );
	}
}
