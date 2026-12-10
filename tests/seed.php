<?php
// Demo content for screenshots.
require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
activate_plugin( 'steady-link-checker/steady-link-checker.php' );
Steady_LC_Plugin::instance();
update_option( 'blogname', 'Riverside Garden Club' );
$posts = array(
	'Spring planting guide' => '<p>Start with the <a href="https://www.rhs.org.uk/advice/this-guide-was-moved-404">RHS sowing guide</a> and the <a href="https://en.wikipedia.org/wiki/Companion_planting">companion planting</a> basics. Seeds from <a href="http://example.com/">our usual supplier</a>.</p>',
	'Members directory'     => '<p>Find us on <a href="https://www.linkedin.com/company/riverside-garden-club-demo">LinkedIn</a> and read the <a href="https://www.gardenclub-demo-closed-site-xyz.com/rules">old club rules</a>.</p><img src="https://upload.wikimedia.org/wikipedia/commons/missing-demo-image-xyz.jpg" alt="Club photo">',
	'Composting 101'        => '<p>See the <a href="http://github.com/">tool list</a>, the <a href="https://www.epa.gov/recycle/composting-at-home">EPA composting page</a> and our <a href="https://example.com/old-newsletter-2019.pdf">2019 newsletter</a>.</p>',
	'Events'                => '<p>Tickets on <a href="https://httpbin.org/status/403">the ticket site</a>. Map: <a href="https://www.openstreetmap.org/">OpenStreetMap</a>.</p>',
);
foreach ( $posts as $title => $content ) {
	wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish', 'post_type' => 'page' === $title ? 'page' : 'post', 'post_content' => $content ) );
}
Steady_LC_Scanner::start_full_scan();
for ( $i = 0; $i < 5; $i++ ) {
	delete_transient( Steady_LC_Scanner::LOCK );
	$p = Steady_LC_Scanner::run( 60 );
	if ( ! $p['running'] && ! $p['due'] ) { break; }
}
