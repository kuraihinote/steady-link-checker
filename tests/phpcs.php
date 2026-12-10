<?php
// Runs PHPCS / PHPCBF (WordPress standard) using the copy bundled with Plugin Check.
$v = '/wordpress/wp-content/plugins/plugin-check/vendor';
foreach ( glob( $v . '/squizlabs/php_codesniffer/src/*.php' ) as $f ) {
	$c = file_get_contents( $f );
	$n = preg_replace( '/\s*\|\s*LOCK_EX/', '', $c );
	if ( $n !== $c ) { file_put_contents( $f, $n ); }
}
$paths = implode( ',', array_filter( array(
	$v . '/wp-coding-standards/wpcs',
	$v . '/phpcsstandards/phpcsutils',
	$v . '/phpcsstandards/phpcsextra',
	is_dir( $v . '/automattic/vipwpcs' ) ? $v . '/automattic/vipwpcs' : '',
	is_dir( $v . '/sirbrillig/phpcs-variable-analysis' ) ? $v . '/sirbrillig/phpcs-variable-analysis' : '',
) ) );
$mode   = getenv( 'PHPCS_MODE' ) ?: 'phpcs';
$target = getenv( 'PHPCS_TARGET' ) ?: '/wordpress/wp-content/plugins/steady-link-checker';
require $v . '/squizlabs/php_codesniffer/autoload.php';
$_SERVER['argv'] = array( $mode, '--standard=WordPress', '--exclude=Generic.PHP.Syntax', '--extensions=php', '--ignore=*/vendor/*', '-s', '--report-width=150', '--runtime-set', 'installed_paths', $paths, '--runtime-set', 'testVersion', '7.4-', '--runtime-set', 'minimum_wp_version', '6.4', '--runtime-set', 'text_domain', basename( $target ), $target );
$_SERVER['argc'] = count( $_SERVER['argv'] );
$runner = new PHP_CodeSniffer\Runner();
$code   = 'phpcbf' === $mode ? $runner->runPHPCBF() : $runner->runPHPCS();
echo "\nexit code: $code\n";
