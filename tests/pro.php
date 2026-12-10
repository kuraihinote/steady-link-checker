<?php
define( 'WP_ADMIN', true );
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
set_error_handler( function ( $no, $str, $file, $line ) { if ( false !== strpos( $file, 'steady-link' ) ) { echo "PHP NOTICE: $str in $file:$line\n"; } return false; } );
echo 'free: ', var_export( activate_plugin( 'steady-link-checker/steady-link-checker.php' ), true ), "\n";
echo 'pro: ', var_export( activate_plugin( 'steady-link-checker-pro/steady-link-checker-pro.php' ), true ), "\n";
Steady_LC_Plugin::instance();
Steady_LC_Pro::boot();
wp_set_current_user( 1 );
update_option( Steady_LC_Pro::OPTION, Steady_LC_Pro::sanitize( array( 'report' => 'weekly', 'recipients' => 'a@example.com, bad', 'only_new' => '', 'menus' => '1', 'meta_keys' => 'website_url, resources' ) ) );
echo 'pro settings: ', json_encode( Steady_LC_Pro::settings() ), "\n";
$menu = wp_create_nav_menu( 'Main' );
$item = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'GitHub', 'menu-item-url' => 'http://github.com/', 'menu-item-status' => 'publish', 'menu-item-type' => 'custom' ) );
$p = wp_insert_post( array( 'post_title' => 'Meta post', 'post_status' => 'publish', 'post_content' => 'x' ) );
update_post_meta( $p, 'website_url', 'https://example.com/missing-meta-404-page' );
update_post_meta( $p, 'resources', '<a href="http://github.com/">gh</a>' );
echo 'sources: ', implode( ',', array_keys( Steady_LC_Scanner::sources() ) ), "\n";
Steady_LC_Scanner::start_full_scan();
for ( $i = 0; $i < 4; $i++ ) { delete_transient( Steady_LC_Scanner::LOCK ); $pr = Steady_LC_Scanner::run( 40 ); if ( ! $pr['running'] && ! $pr['due'] ) break; }
global $wpdb;
foreach ( $wpdb->get_results( 'SELECT l.url,l.status,i.source_type,i.source_id FROM ' . Steady_LC_DB::links_table() . ' l JOIN ' . Steady_LC_DB::instances_table() . ' i ON i.link_id=l.id ORDER BY l.id' ) as $r ) {
	echo str_pad( $r->status, 9 ), str_pad( $r->source_type, 6 ), $r->url, "\n";
}
$gh = Steady_LC_DB::get_link( Steady_LC_DB::link_id( 'http://github.com/' ) );
echo 'fix_redirect changed: ', Steady_LC_Pro::fix_redirect( $gh ), "\n";
echo 'menu url now: ', get_post_meta( $item, '_menu_item_url', true ), "\n";
echo 'meta now: ', get_post_meta( $p, 'resources', true ), "\n";
$ref = new ReflectionMethod( 'Steady_LC_Pro', 'csv_safe' ); $ref->setAccessible( true );
echo 'csv_safe: ', $ref->invoke( null, '=HYPERLINK("x")' ), "\n";
update_option( 'steady_lc_pro_last_problems', 0 );
echo 'report sent: ', var_export( Steady_LC_Pro::send_report(), true ), "\n";
echo 'report scheduled: ', wp_next_scheduled( Steady_LC_Pro::REPORT ) ? 'yes' : 'no', "\n";
set_current_screen( 'link-checker_page_steady-link-checker-pro' );
ob_start(); Steady_LC_Pro::render_settings(); echo 'pro settings page: ', strlen( ob_get_clean() ) > 500 ? 'ok' : 'EMPTY', "\n";
ob_start(); Steady_LC_Pro::after_table(); echo 'after table: ', false !== strpos( ob_get_clean(), 'Export CSV' ) ? 'ok' : 'MISSING', "\n";
