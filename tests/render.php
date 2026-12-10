<?php
// Renders each admin screen and fails on PHP notices.
define( 'WP_ADMIN', true );
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
set_error_handler( function ( $no, $str, $file, $line ) { if ( false !== strpos( $file, 'steady-link-checker' ) ) { echo "PHP NOTICE: $str in $file:$line\n"; } return false; } );
activate_plugin( 'steady-link-checker/steady-link-checker.php' );
Steady_LC_Plugin::instance();
wp_set_current_user( 1 );
$id = wp_insert_post( array( 'post_title' => 'Render test', 'post_status' => 'publish', 'post_content' => '<a href="https://example.com/x-missing-404-page">x</a> <a href="https://example.com/">ok</a>' ) );
Steady_LC_Scanner::run( 30 );
$admin = new Steady_LC_Admin();
set_current_screen( 'toplevel_page_steady-link-checker' );
foreach ( array( 'problems', 'all', 'ok', 'dismissed' ) as $view ) {
	$_GET = array( 'page' => 'steady-link-checker', 'view' => $view, 'orderby' => 'url', 'order' => 'asc' );
	ob_start(); $admin->render_links(); $html = ob_get_clean();
	preg_match_all( '#<tr[^>]*>#', $html, $m );
	echo "view $view: ", strlen( $html ), " bytes, rows ", substr_count( $html, 'class="steady-lc-url"' ), "\n";
}
$link = Steady_LC_DB::get_link( Steady_LC_DB::link_id( 'https://example.com/x-missing-404-page' ) );
echo "404 link status: {$link->status} {$link->http_code}\n";
$_GET = array( 'page' => 'steady-link-checker', 'action' => 'edit', 'link' => $link->id );
ob_start(); $admin->render_links(); $html = ob_get_clean();
echo 'edit screen: ', false !== strpos( $html, 'Replace everywhere' ) ? 'ok' : 'MISSING', "\n";
$_GET = array( 'steady_lc_msg' => 'edit:2' );
set_current_screen( 'link-checker_page_steady-link-checker-settings' );
ob_start(); $admin->render_settings(); $html = ob_get_clean();
echo 'settings: ', false !== strpos( $html, 'skip_patterns' ) ? 'ok' : 'MISSING', ' pro box ', false !== strpos( $html, 'steady-lc-pro-box' ) ? 'yes' : 'no', "\n";
ob_start(); $admin->render_widget(); echo 'widget: ', wp_strip_all_tags( ob_get_clean() ), "\n";
echo 'dismiss: ', $admin->apply_action( 'dismiss', array( $link->id ) ), "\n";
print_r( Steady_LC_DB::counts() );
$s = Steady_LC_Settings::sanitize( array( 'post_types' => array( 'post', 'evil<script>' ), 'recheck_days' => '999', 'timeout' => '-5', 'batch_size' => 'abc', 'skip_patterns' => "linkedin.com\n<b>x</b>" ) );
echo 'sanitize: ', json_encode( $s ), "\n";
echo 'normalize: ', json_encode( array(
	Steady_LC_Html::normalize( '../a/b.html', 'https://site.test/blog/post/' ),
	Steady_LC_Html::normalize( '//cdn.example.com/x.png' ),
	Steady_LC_Html::normalize( 'javascript:alert(1)' ),
	Steady_LC_Html::normalize( 'https://e.com/page#sec' ),
) ), "\n";
// Uninstall.
define( 'WP_UNINSTALL_PLUGIN', 'steady-link-checker/steady-link-checker.php' );
include WP_PLUGIN_DIR . '/steady-link-checker/uninstall.php';
global $wpdb;
echo 'after uninstall tables: ', (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM sqlite_master WHERE name LIKE %s', '%steady_lc%' ) ), ' option: ', var_export( get_option( 'steady_lc_settings' ), true ), "\n";
