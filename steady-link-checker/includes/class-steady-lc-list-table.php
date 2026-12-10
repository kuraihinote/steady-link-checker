<?php
/**
 * Links table on the admin screen.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists checked links with filters and actions.
 */
class Steady_LC_List_Table extends WP_List_Table {

	/**
	 * Current view.
	 *
	 * @var string
	 */
	private $view = 'problems';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'link',
				'plural'   => 'links',
				'ajax'     => false,
			)
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$view       = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'problems';
		$this->view = in_array( $view, array_keys( self::view_labels() ), true ) ? $view : 'problems';
	}

	/**
	 * View names.
	 *
	 * @return array
	 */
	public static function view_labels() {
		return array(
			'problems'  => __( 'Problems', 'steady-link-checker' ),
			'broken'    => __( 'Broken', 'steady-link-checker' ),
			'review'    => __( 'Needs review', 'steady-link-checker' ),
			'redirect'  => __( 'Redirects', 'steady-link-checker' ),
			'ok'        => __( 'Working', 'steady-link-checker' ),
			'pending'   => __( 'Not checked yet', 'steady-link-checker' ),
			'dismissed' => __( 'Dismissed', 'steady-link-checker' ),
			'all'       => __( 'All', 'steady-link-checker' ),
		);
	}

	/**
	 * Status label.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'broken'   => __( 'Broken', 'steady-link-checker' ),
			'review'   => __( 'Needs review', 'steady-link-checker' ),
			'redirect' => __( 'Redirect', 'steady-link-checker' ),
			'ok'       => __( 'Working', 'steady-link-checker' ),
			'pending'  => __( 'Not checked yet', 'steady-link-checker' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Views above the table.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts             = Steady_LC_DB::counts();
		$counts['problems'] = $counts['broken'] + $counts['review'];
		$views              = array();
		foreach ( self::view_labels() as $key => $label ) {
			$url           = add_query_arg(
				array(
					'page' => 'steady-link-checker',
					'view' => $key,
				),
				admin_url( 'admin.php' )
			);
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$key === $this->view ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 ) )
			);
		}
		return $views;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'           => '<input type="checkbox" />',
			'url'          => __( 'URL', 'steady-link-checker' ),
			'status'       => __( 'Status', 'steady-link-checker' ),
			'found_in'     => __( 'Found in', 'steady-link-checker' ),
			'last_checked' => __( 'Last checked', 'steady-link-checker' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'url'          => array( 'url', false ),
			'status'       => array( 'status', false ),
			'last_checked' => array( 'last_checked', true ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		$actions = array(
			'recheck'   => __( 'Check again', 'steady-link-checker' ),
			'dismiss'   => __( 'Dismiss (not broken)', 'steady-link-checker' ),
			'undismiss' => __( 'Undismiss', 'steady-link-checker' ),
		);
		/**
		 * Filters the bulk actions of the links table.
		 *
		 * @param array $actions Action key => label.
		 */
		return apply_filters( 'steady_lc_bulk_actions', $actions );
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$per_page = $this->get_items_per_page( 'steady_lc_per_page', 50 );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only sorting and search.
		$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		// phpcs:enable

		list( $rows, $total ) = Steady_LC_DB::query_links( $this->view, $search, $per_page, ( $this->get_pagenum() - 1 ) * $per_page, $orderby, $order );

		$this->items           = $rows;
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'url' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Message when empty.
	 */
	public function no_items() {
		if ( 'problems' === $this->view ) {
			esc_html_e( 'No problems found. Links that fail a check will appear here.', 'steady-link-checker' );
		} else {
			esc_html_e( 'No links here.', 'steady-link-checker' );
		}
	}

	/**
	 * Checkbox.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="link[]" value="%d" />', (int) $item->id );
	}

	/**
	 * URL with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_url( $item ) {
		$out = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="steady-lc-url">%2$s</a>',
			esc_url( $item->url ),
			esc_html( $item->url )
		);
		return $out . $this->row_actions( $this->actions_for( $item ) );
	}

	/**
	 * Row actions for one link.
	 *
	 * @param object $item Row.
	 * @return array
	 */
	private function actions_for( $item ) {
		$actions = array(
			'edit'    => sprintf(
				'<a href="%s">%s</a>',
				esc_url(
					add_query_arg(
						array(
							'page'   => 'steady-link-checker',
							'action' => 'edit',
							'link'   => (int) $item->id,
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Edit URL', 'steady-link-checker' )
			),
			'recheck' => $this->action_link( $item, 'recheck', __( 'Check again', 'steady-link-checker' ) ),
		);
		if ( (int) $item->dismissed ) {
			$actions['undismiss'] = $this->action_link( $item, 'undismiss', __( 'Undismiss', 'steady-link-checker' ) );
		} else {
			$actions['dismiss'] = $this->action_link( $item, 'dismiss', __( 'Not broken', 'steady-link-checker' ) );
		}
		$actions['unlink'] = $this->action_link( $item, 'unlink', __( 'Unlink', 'steady-link-checker' ), true );

		/**
		 * Filters the row actions of one link.
		 *
		 * @param array  $actions Action key => HTML.
		 * @param object $item    Link row.
		 */
		return apply_filters( 'steady_lc_row_actions', $actions, $item );
	}

	/**
	 * A nonce-protected action link.
	 *
	 * @param object $item    Row.
	 * @param string $action  Action key.
	 * @param string $label   Label.
	 * @param bool   $confirm Ask before running.
	 * @return string
	 */
	private function action_link( $item, $action, $label, $confirm = false ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'steady_lc_link',
					'do'     => $action,
					'link'   => (int) $item->id,
				),
				admin_url( 'admin-post.php' )
			),
			'steady_lc_link_' . (int) $item->id
		);
		return sprintf(
			'<a href="%1$s"%2$s>%3$s</a>',
			esc_url( $url ),
			$confirm ? ' class="steady-lc-confirm" data-confirm="' . esc_attr__( 'Remove this link from every place it appears? The link text stays.', 'steady-link-checker' ) . '"' : '',
			esc_html( $label )
		);
	}

	/**
	 * Status badge and reason.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$status = (int) $item->dismissed ? 'dismissed' : $item->status;
		$label  = (int) $item->dismissed ? __( 'Dismissed', 'steady-link-checker' ) : self::status_label( $item->status );
		$out    = sprintf( '<span class="steady-lc-badge steady-lc-%1$s">%2$s</span>', esc_attr( $status ), esc_html( $label ) );
		if ( (int) $item->http_code ) {
			$out .= ' <code>' . esc_html( (string) (int) $item->http_code ) . '</code>';
		}
		if ( '' !== $item->message ) {
			$out .= '<p class="description">' . esc_html( $item->message ) . '</p>';
		}
		return $out;
	}

	/**
	 * Where the link appears.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_found_in( $item ) {
		$instances = Steady_LC_DB::get_instances( $item->id );
		$parts     = array();
		foreach ( array_slice( $instances, 0, 3 ) as $instance ) {
			$source = Steady_LC_Scanner::source( $instance->source_type );
			if ( ! $source ) {
				continue;
			}
			$label = $source->label( $instance->source_id );
			$edit  = $source->can_edit( $instance->source_id ) ? $source->edit_url( $instance->source_id ) : '';
			$html  = '' !== $edit ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $edit ), esc_html( $label ) ) : esc_html( $label );
			if ( '' !== $instance->anchor_text ) {
				$html .= ' <span class="description">&ldquo;' . esc_html( $instance->anchor_text ) . '&rdquo;</span>';
			}
			if ( 'img' === $instance->element ) {
				$html .= ' <span class="description">(' . esc_html__( 'image', 'steady-link-checker' ) . ')</span>';
			}
			$parts[] = $html;
		}
		$more = count( $instances ) - 3;
		if ( $more > 0 ) {
			/* translators: %d: number of other places. */
			$parts[] = esc_html( sprintf( _n( 'and %d more place', 'and %d more places', $more, 'steady-link-checker' ), $more ) );
		}
		return implode( '<br />', $parts );
	}

	/**
	 * Last check time.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_last_checked( $item ) {
		if ( empty( $item->last_checked ) ) {
			return '&mdash;';
		}
		$time = strtotime( $item->last_checked . ' UTC' );
		/* translators: %s: human time difference, such as "5 mins". */
		return esc_html( sprintf( __( '%s ago', 'steady-link-checker' ), human_time_diff( $time ) ) );
	}
}
