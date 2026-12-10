<?php
/**
 * Admin screens.
 *
 * @package SteadyLinkChecker
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu, links screen, edit screen, settings and dashboard widget.
 */
class Steady_LC_Admin {

	const CAP          = 'edit_others_posts';
	const PAGE         = 'steady-link-checker';
	const SETTINGS     = 'steady-link-checker-settings';
	const PRO_PAGE_URL = 'https://kuraihinote.github.io/steady-link-checker/';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_steady_lc_link', array( $this, 'handle_link_action' ) );
		add_action( 'admin_post_steady_lc_edit_url', array( $this, 'handle_edit_url' ) );
		add_action( 'wp_ajax_steady_lc_run', array( $this, 'ajax_run' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );
		add_action( 'update_option_' . Steady_LC_Settings::OPTION, array( 'Steady_LC_Scanner', 'start_full_scan' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STEADY_LC_FILE ), array( $this, 'plugin_links' ) );
	}

	/**
	 * Menu entries.
	 */
	public function menu() {
		$counts = Steady_LC_DB::counts();
		$badge  = $counts['broken'] ? sprintf( ' <span class="awaiting-mod"><span class="pending-count">%s</span></span>', esc_html( number_format_i18n( $counts['broken'] ) ) ) : '';

		add_menu_page(
			__( 'Steady Link Checker', 'steady-link-checker' ),
			__( 'Link Checker', 'steady-link-checker' ) . $badge,
			self::CAP,
			self::PAGE,
			array( $this, 'render_links' ),
			'dashicons-admin-links',
			76
		);
		add_submenu_page( self::PAGE, __( 'Links', 'steady-link-checker' ), __( 'Links', 'steady-link-checker' ), self::CAP, self::PAGE, array( $this, 'render_links' ) );
		add_submenu_page( self::PAGE, __( 'Link Checker Settings', 'steady-link-checker' ), __( 'Settings', 'steady-link-checker' ), 'manage_options', self::SETTINGS, array( $this, 'render_settings' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function plugin_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::SETTINGS );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'steady-link-checker' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the option.
	 */
	public function register_settings() {
		register_setting(
			'steady_lc',
			Steady_LC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Steady_LC_Settings', 'sanitize' ),
				'default'           => Steady_LC_Settings::defaults(),
			)
		);
	}

	/**
	 * CSS and JS on our screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public function assets( $hook ) {
		if ( false === strpos( $hook, 'steady-link-checker' ) ) {
			return;
		}
		wp_enqueue_style( 'steady-lc-admin', STEADY_LC_URL . 'assets/admin.css', array(), STEADY_LC_VERSION );
		wp_enqueue_script( 'steady-lc-admin', STEADY_LC_URL . 'assets/admin.js', array(), STEADY_LC_VERSION, true );
		wp_localize_script(
			'steady-lc-admin',
			'steadyLC',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'steady_lc_run' ),
				'i18n'    => array(
					/* translators: 1: links waiting for a check. */
					'progress' => __( 'Scanning… %1$s links waiting for a check.', 'steady-link-checker' ),
					'indexing' => __( 'Reading your content…', 'steady-link-checker' ),
					'done'     => __( 'Scan finished. Reloading…', 'steady-link-checker' ),
					'error'    => __( 'The scan stopped because of an error. It will continue in the background.', 'steady-link-checker' ),
				),
			)
		);
	}

	/**
	 * Run one batch from the "Scan now" button.
	 */
	public function ajax_run() {
		check_ajax_referer( 'steady_lc_run', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! empty( $_POST['restart'] ) ) {
			Steady_LC_Scanner::start_full_scan();
			Steady_LC_DB::mark_all_due();
		}
		wp_send_json_success( Steady_LC_Scanner::run( 15 ) );
	}

	/**
	 * Recheck, dismiss, undismiss or unlink one link.
	 */
	public function handle_link_action() {
		$id = isset( $_GET['link'] ) ? absint( $_GET['link'] ) : 0;
		check_admin_referer( 'steady_lc_link_' . $id );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'steady-link-checker' ), 403 );
		}
		$do      = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$message = $this->apply_action( $do, array( $id ) );
		$this->redirect( $message );
	}

	/**
	 * Apply an action to links.
	 *
	 * @param string $action Action.
	 * @param int[]  $ids    Link ids.
	 * @return string Message key.
	 */
	public function apply_action( $action, array $ids ) {
		$changed = 0;
		foreach ( $ids as $id ) {
			$link = Steady_LC_DB::get_link( $id );
			if ( ! $link ) {
				continue;
			}
			switch ( $action ) {
				case 'recheck':
					Steady_LC_Scanner::check_link( $link );
					++$changed;
					break;
				case 'dismiss':
					Steady_LC_DB::update_link( $id, array( 'dismissed' => 1 ) );
					++$changed;
					break;
				case 'undismiss':
					Steady_LC_DB::update_link(
						$id,
						array(
							'dismissed'  => 0,
							'next_check' => gmdate( 'Y-m-d H:i:s' ),
						)
					);
					++$changed;
					break;
				case 'unlink':
					$changed += $this->for_each_instance(
						$link,
						static function ( $source, $instance ) use ( $link ) {
							return 'a' === $instance->element && $source->unlink( $instance->source_id, $link->url );
						}
					);
					Steady_LC_DB::delete_orphans();
					break;
				default:
					/**
					 * Handle a custom bulk or row action.
					 *
					 * @param string $action Action key.
					 * @param object $link   Link row.
					 */
					do_action( 'steady_lc_handle_action', $action, $link );
					++$changed;
			}
		}
		return $action . ':' . $changed;
	}

	/**
	 * Run a callback on every editable place a link appears.
	 *
	 * @param object   $link     Link row.
	 * @param callable $callback Receives (source, instance), returns bool.
	 * @return int Places changed.
	 */
	private function for_each_instance( $link, $callback ) {
		$changed = 0;
		foreach ( Steady_LC_DB::get_instances( $link->id ) as $instance ) {
			$source = Steady_LC_Scanner::source( $instance->source_type );
			if ( $source && $source->can_edit( $instance->source_id ) && $callback( $source, $instance ) ) {
				++$changed;
			}
		}
		return $changed;
	}

	/**
	 * Save a new URL everywhere the old one appears.
	 */
	public function handle_edit_url() {
		$id = isset( $_POST['link'] ) ? absint( $_POST['link'] ) : 0;
		check_admin_referer( 'steady_lc_edit_' . $id );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'steady-link-checker' ), 403 );
		}
		$link    = Steady_LC_DB::get_link( $id );
		$new_url = isset( $_POST['new_url'] ) ? esc_url_raw( wp_unslash( $_POST['new_url'] ) ) : '';
		if ( ! $link || '' === $new_url ) {
			$this->redirect( 'edit:0' );
		}
		$changed = $this->for_each_instance(
			$link,
			static function ( $source, $instance ) use ( $link, $new_url ) {
				return $source->replace_url( $instance->source_id, $link->url, $new_url );
			}
		);
		Steady_LC_DB::delete_orphans();
		$this->redirect( 'edit:' . $changed );
	}

	/**
	 * Redirect back to the links screen with a message.
	 *
	 * @param string $message Message key.
	 */
	private function redirect( $message ) {
		$back = wp_get_referer();
		if ( ! $back || false !== strpos( $back, 'action=edit' ) ) {
			$back = admin_url( 'admin.php?page=' . self::PAGE );
		}
		wp_safe_redirect( add_query_arg( 'steady_lc_msg', rawurlencode( $message ), remove_query_arg( array( 'steady_lc_msg', 'action', 'link', '_wpnonce' ), $back ) ) );
		exit;
	}

	/**
	 * Notice after an action.
	 */
	private function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$raw = isset( $_GET['steady_lc_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['steady_lc_msg'] ) ) : '';
		if ( '' === $raw || false === strpos( $raw, ':' ) ) {
			return;
		}
		list( $action, $count ) = explode( ':', $raw, 2 );
		$count                  = absint( $count );
		switch ( $action ) {
			case 'recheck':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link checked again.', '%d links checked again.', $count, 'steady-link-checker' ), $count );
				break;
			case 'dismiss':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link dismissed.', '%d links dismissed.', $count, 'steady-link-checker' ), $count );
				break;
			case 'undismiss':
				/* translators: %d: number of links. */
				$text = sprintf( _n( '%d link restored.', '%d links restored.', $count, 'steady-link-checker' ), $count );
				break;
			case 'unlink':
			case 'edit':
				/* translators: %d: number of posts or other places. */
				$text = sprintf( _n( 'Updated %d place.', 'Updated %d places.', $count, 'steady-link-checker' ), $count );
				break;
			default:
				return;
		}
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $text ) );
	}

	/**
	 * Links screen (or the edit form).
	 */
	public function render_links() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Routing only; actions verify nonces.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['link'] ) ? absint( $_GET['link'] ) : 0;
		// phpcs:enable
		if ( 'edit' === $action && $id ) {
			$this->render_edit( $id );
			return;
		}

		require_once STEADY_LC_DIR . 'includes/class-steady-lc-list-table.php';
		$table = new Steady_LC_List_Table();
		$this->process_bulk( $table );
		$table->prepare_items();
		$progress = Steady_LC_Scanner::progress();
		?>
		<div class="wrap steady-lc">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Steady Link Checker', 'steady-link-checker' ); ?></h1>
			<button type="button" class="page-title-action" id="steady-lc-scan"><?php esc_html_e( 'Scan now', 'steady-link-checker' ); ?></button>
			<hr class="wp-header-end" />
			<?php $this->render_notice(); ?>
			<p id="steady-lc-status" class="steady-lc-status" aria-live="polite">
				<?php
				if ( $progress['running'] || $progress['due'] ) {
					/* translators: %s: number of links. */
					echo esc_html( sprintf( __( 'Background scan in progress: %s links waiting for a check. Click "Scan now" to speed it up.', 'steady-link-checker' ), number_format_i18n( $progress['due'] ) ) );
				} else {
					esc_html_e( 'All links are up to date. They are checked again in the background.', 'steady-link-checker' );
				}
				?>
			</p>
			<?php $table->views(); ?>
			<form method="post">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>" />
				<?php
				$table->search_box( __( 'Search URLs', 'steady-link-checker' ), 'steady-lc-search' );
				$table->display();
				?>
			</form>
			<?php
			/**
			 * Fires below the links table.
			 */
			do_action( 'steady_lc_after_table' );
			?>
		</div>
		<?php
	}

	/**
	 * Handle bulk actions posted from the table.
	 *
	 * @param Steady_LC_List_Table $table Table.
	 */
	private function process_bulk( $table ) {
		$action = $table->current_action();
		if ( ! $action || empty( $_POST['link'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-links' );
		$ids                   = array_map( 'absint', (array) wp_unslash( $_POST['link'] ) );
		$_GET['steady_lc_msg'] = $this->apply_action( sanitize_key( $action ), $ids );
	}

	/**
	 * Edit URL form.
	 *
	 * @param int $id Link id.
	 */
	private function render_edit( $id ) {
		$link = Steady_LC_DB::get_link( $id );
		if ( ! $link ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Link not found.', 'steady-link-checker' ) . '</p></div>';
			return;
		}
		$suggest = 'redirect' === $link->status && $link->final_url ? $link->final_url : $link->url;
		/**
		 * Filters the address suggested on the Edit URL screen.
		 *
		 * @param string $suggest Suggested URL.
		 * @param object $link    Link row.
		 */
		$suggest = (string) apply_filters( 'steady_lc_edit_suggestion', $suggest, $link );
		?>
		<div class="wrap steady-lc">
			<h1><?php esc_html_e( 'Edit URL', 'steady-link-checker' ); ?></h1>
			<p><?php esc_html_e( 'The new address replaces the old one in every place you are allowed to edit. Each changed post gets a normal revision, so you can undo it.', 'steady-link-checker' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="steady_lc_edit_url" />
				<input type="hidden" name="link" value="<?php echo esc_attr( (string) (int) $link->id ); ?>" />
				<?php wp_nonce_field( 'steady_lc_edit_' . (int) $link->id ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Current URL', 'steady-link-checker' ); ?></th>
						<td><code><?php echo esc_html( $link->url ); ?></code></td>
					</tr>
					<tr>
						<th scope="row"><label for="steady-lc-new-url"><?php esc_html_e( 'New URL', 'steady-link-checker' ); ?></label></th>
						<td><input type="url" class="large-text" id="steady-lc-new-url" name="new_url" value="<?php echo esc_attr( $suggest ); ?>" required /></td>
					</tr>
				</table>
				<?php submit_button( __( 'Replace everywhere', 'steady-link-checker' ) ); ?>
			</form>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>">&larr; <?php esc_html_e( 'Back to links', 'steady-link-checker' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Settings screen.
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Steady_LC_Settings::all();
		$name  = Steady_LC_Settings::OPTION;
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		?>
		<div class="wrap steady-lc">
			<h1><?php esc_html_e( 'Link Checker Settings', 'steady-link-checker' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'steady_lc' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Content to scan', 'steady-link-checker' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $types as $type ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?> /> <?php echo esc_html( $type->labels->name ); ?></label><br />
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Published content of these types is scanned.', 'steady-link-checker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Images', 'steady-link-checker' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[check_images]" value="1" <?php checked( 1, (int) $s['check_images'] ); ?> /> <?php esc_html_e( 'Also check image addresses', 'steady-link-checker' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="steady-lc-recheck"><?php esc_html_e( 'Check working links again every', 'steady-link-checker' ); ?></label></th>
						<td><input type="number" min="1" max="90" id="steady-lc-recheck" name="<?php echo esc_attr( $name ); ?>[recheck_days]" value="<?php echo esc_attr( (string) (int) $s['recheck_days'] ); ?>" class="small-text" /> <?php esc_html_e( 'days', 'steady-link-checker' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="steady-lc-timeout"><?php esc_html_e( 'Timeout', 'steady-link-checker' ); ?></label></th>
						<td><input type="number" min="3" max="30" id="steady-lc-timeout" name="<?php echo esc_attr( $name ); ?>[timeout]" value="<?php echo esc_attr( (string) (int) $s['timeout'] ); ?>" class="small-text" /> <?php esc_html_e( 'seconds', 'steady-link-checker' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="steady-lc-batch"><?php esc_html_e( 'Links per background run', 'steady-link-checker' ); ?></label></th>
						<td>
							<input type="number" min="5" max="100" id="steady-lc-batch" name="<?php echo esc_attr( $name ); ?>[batch_size]" value="<?php echo esc_attr( (string) (int) $s['batch_size'] ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'A run happens every 15 minutes and never takes more than 25 seconds. At most 3 requests go to the same outside site per run.', 'steady-link-checker' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="steady-lc-exclude"><?php esc_html_e( 'Skip URLs containing', 'steady-link-checker' ); ?></label></th>
						<td>
							<textarea id="steady-lc-exclude" name="<?php echo esc_attr( $name ); ?>[skip_patterns]" rows="5" class="large-text code"><?php echo esc_textarea( $s['skip_patterns'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line, for example: linkedin.com', 'steady-link-checker' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php if ( ! class_exists( 'Steady_LC_Pro' ) ) : ?>
				<div class="steady-lc-pro-box">
					<h2><?php esc_html_e( 'Steady Link Checker Pro', 'steady-link-checker' ); ?></h2>
					<p><?php esc_html_e( 'An optional add-on: weekly email reports, links in menus and custom fields, one-click "update all redirected links", Wayback Machine suggestions for dead pages, and CSV export. Everything on this screen stays free.', 'steady-link-checker' ); ?></p>
					<p><a href="<?php echo esc_url( self::PRO_PAGE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'steady-link-checker' ); ?></a></p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Small dashboard widget.
	 */
	public function dashboard_widget() {
		if ( current_user_can( self::CAP ) ) {
			wp_add_dashboard_widget( 'steady_lc_widget', __( 'Link Checker', 'steady-link-checker' ), array( $this, 'render_widget' ) );
		}
	}

	/**
	 * Widget body.
	 */
	public function render_widget() {
		$c = Steady_LC_DB::counts();
		printf(
			'<p>%s</p><p>%s</p><p><a href="%s">%s</a></p>',
			/* translators: %s: number of links. */
			esc_html( sprintf( _n( '%s broken link', '%s broken links', $c['broken'], 'steady-link-checker' ), number_format_i18n( $c['broken'] ) ) ),
			/* translators: %s: number of links. */
			esc_html( sprintf( _n( '%s link needs review', '%s links need review', $c['review'], 'steady-link-checker' ), number_format_i18n( $c['review'] ) ) ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ),
			esc_html__( 'View links', 'steady-link-checker' )
		);
	}
}
