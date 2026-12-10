<?php
// Smoke test for Steady Link Checker inside WordPress Playground.
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );
$r = activate_plugin( 'steady-link-checker/steady-link-checker.php' );
echo 'activate: ', is_wp_error( $r ) ? $r->get_error_message() : 'ok', "\n";
Steady_LC_Plugin::instance();
wp_set_current_user( 1 );
$home = home_url( '/' );
$p1 = wp_insert_post( array( 'post_title' => 'Links test', 'post_status' => 'publish', 'post_content' =>
	'<p><a href="https://example.com/">Example works</a> '
	. '<a href="https://www.google.com/this-page-does-not-exist-steady-test">Google 404</a> '
	. '<a href="https://no-such-domain-steady-test-12345.com/">Bad domain</a> '
	. '<a href="http://github.com/">GitHub redirect</a> '
	. '<a href="/?p=1">Internal relative</a> '
	. '<a href="mailto:a@b.c">mail</a> <a href="#top">anchor</a> '
	. '<img src="https://www.wordpress.org/missing-image-steady.png" alt="missing img"></p>' ) );
echo "post $p1\n";
$t = microtime( true );
for ( $i = 0; $i < 6; $i++ ) {
	delete_transient( Steady_LC_Scanner::LOCK );
	$p = Steady_LC_Scanner::run( 40 );
	echo "run $i due={$p['due']} running=", (int) $p['running'], ' ', json_encode( $p['counts'] ), "\n";
	if ( ! $p['running'] && ! $p['due'] ) { break; }
}
printf( "took %.1fs\n", microtime( true ) - $t );
global $wpdb;
foreach ( $wpdb->get_results( 'SELECT url,status,http_code,message,fail_count FROM ' . Steady_LC_DB::links_table() ) as $row ) {
	echo str_pad( $row->status, 9 ), str_pad( $row->http_code, 5 ), $row->url, ' | ', $row->message, "\n";
}
echo "instances: ", $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Steady_LC_DB::instances_table() ), "\n";
// Edit + unlink.
$bad = Steady_LC_DB::get_link( Steady_LC_DB::link_id( 'https://www.google.com/this-page-does-not-exist-steady-test' ) );
$admin = new Steady_LC_Admin();
echo 'unlink: ', $admin->apply_action( 'unlink', array( (int) $bad->id ) ), "\n";
$src = new Steady_LC_Source_Posts();
echo 'replace: ', var_export( $src->replace_url( $p1, 'http://github.com/', 'https://github.com/' ), true ), "\n";
echo "content now: ", get_post( $p1 )->post_content, "\n";
Steady_LC_DB::delete_orphans();
echo 'links after: ', $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Steady_LC_DB::links_table() ), "\n";
list( $rows, $total ) = Steady_LC_DB::query_links( 'problems', '', 10, 0, 'url', 'asc' );
echo "problems total $total\n";
echo 'cron: ', wp_next_scheduled( Steady_LC_Scanner::HOOK ) ? 'scheduled' : 'MISSING', "\n";
