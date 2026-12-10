<?php
// Runs "wp plugin check" through the WP-CLI phar that the blueprint downloaded.
$phar = null;
foreach ( array( '/tmp/wp-cli.phar', '/wordpress/wp-cli.phar', '/internal/shared/wp-cli.phar' ) as $candidate ) {
	if ( file_exists( $candidate ) ) { $phar = $candidate; break; }
}
if ( ! $phar ) { echo "wp-cli.phar not found\n"; foreach ( glob( '/tmp/*' ) as $f ) echo $f, "\n"; exit; }
$slug = getenv( 'CHECK_SLUG' ) ?: 'steady-link-checker';
$GLOBALS['argv'] = $_SERVER['argv'] = array( 'wp', 'plugin', 'check', $slug, '--path=/wordpress', '--format=table', '--include-experimental', '--severity=1' );
$_SERVER['argc'] = count( $_SERVER['argv'] );
// PHP-WASM streams do not support LOCK_EX; drop it from PHPCS's temp report writes.
foreach ( glob( '/wordpress/wp-content/plugins/plugin-check/vendor/squizlabs/php_codesniffer/src/*.php' ) as $f ) {
	$c = file_get_contents( $f );
	$n = preg_replace( '/\s*\|\s*LOCK_EX/', '', $c );
	if ( $n !== $c ) { file_put_contents( $f, $n ); }
}
include 'phar://' . $phar . '/php/boot-phar.php';
