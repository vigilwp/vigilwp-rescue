<?php
/**
 * VigilWP Rescue for hosting companies and agencies: the same engine, from the command line.
 *
 *   php cli.php /home/client/public_html            looks, changes nothing
 *   php cli.php /home/client/public_html clean      takes out what is certain, keeps a copy
 *   php cli.php /home/client/public_html undo       puts everything back
 *
 *   --json            one line of JSON per site, for your own tools
 *   --work=/folder    where the copies are kept (default: .vigilwp-rescue in the home folder of the user who runs this)
 *   --content=/folder the site's wp-content, when it was moved and wp-config.php does not say where
 *   --cache=/folder   official originals, shared between all your sites
 *   --yes=12,14       also takes out these findings (the number is on each line)
 *   --no=3            keeps these ones
 *
 * Run it as the user who owns the site, not as root:   sudo -u client php cli.php /home/client/public_html
 * Answers with 0 when nothing certain is left, 1 when something is, 2 when it could not run.
 *
 * @license GPL-2.0-or-later
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
require_once __DIR__ . '/lib/engine.php';
require_once __DIR__ . '/lib/config.php';

$flags = array();
$words = array();
foreach ( array_slice( $argv, 1 ) as $a ) {
	if ( preg_match( '/^--(\w+)(?:=(.*))?$/', $a, $m ) ) {
		$flags[ $m[1] ] = isset( $m[2] ) ? $m[2] : true;
	} else {
		$words[] = $a;
	}
}
$root = isset( $words[0] ) ? realpath( $words[0] ) : false;
$job  = isset( $words[1] ) ? $words[1] : 'scan';
if ( ! $root || ! is_file( $root . '/wp-includes/version.php' ) || ! in_array( $job, array( 'scan', 'clean', 'undo', 'locks' ), true ) ) {
	fwrite( STDERR, "Usage: php cli.php /path/to/wordpress [scan|clean|undo|locks] [--json] [--work=/folder] [--cache=/folder] [--yes=1,2] [--no=3]\n" );
	exit( 2 );
}
// A hacked site can plant links that lead outside its folder: with root's powers, following one would be dangerous.
if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() && 0 !== fileowner( $root . '/wp-includes/version.php' ) ) {
	$who = posix_getpwuid( fileowner( $root . '/wp-includes/version.php' ) );
	fwrite( STDERR, 'Please run this as the owner of the site: sudo -u ' . ( $who ? $who['name'] : '#' . fileowner( $root . '/wp-includes/version.php' ) ) . ' php ' . $argv[0] . ' ' . $root . " $job\n" );
	exit( 2 );
}
$conf = is_file( $root . '/wp-config.php' ) ? $root . '/wp-config.php' : dirname( $root ) . '/wp-config.php';
$c    = vigilwp_rescue_config( $conf, $root );
if ( $c['multisite'] ) {
	fwrite( STDERR, "Networks of sites (multisite) are not supported yet.\n" );
	exit( 2 );
}
if ( isset( $flags['content'] ) ) {
	$c['dirs'] = array( 'content' => rtrim( (string) realpath( $flags['content'] ), '/' ) );
}
if ( ! is_dir( isset( $c['dirs']['content'] ) ? $c['dirs']['content'] : $root . '/wp-content' ) ) {
	fwrite( STDERR, "Where is wp-content? Say it with --content=/folder\n" );
	exit( 2 );
}
$home = rtrim( (string) getenv( 'HOME' ), '/' );
$home = '' !== $home && is_dir( $home ) && is_writable( $home ) && 0 !== strpos( $home . '/', $root . '/' ) ? $home . '/.vigilwp-rescue' : sys_get_temp_dir() . '/vigilwp-rescue';
$work = ( isset( $flags['work'] ) ? rtrim( $flags['work'], '/' ) : $home ) . '/' . substr( hash( 'sha256', $root ), 0, 16 );
if ( isset( $flags['cache'] ) && ! is_dir( $flags['cache'] ) ) {
	mkdir( $flags['cache'], 0700, true );
}
$env = array( 'root' => $root, 'config' => $conf, 'db' => $c['db'], 'prefix' => $c['prefix'], 'base_prefix' => $c['prefix'] ) + $c['dirs'] + ( isset( $flags['cache'] ) ? array( 'cache' => $flags['cache'] ) : array() );
if ( ! is_dir( $work ) && ! mkdir( $work, 0700, true ) ) {
	fwrite( STDERR, "Cannot write in $work. Choose another folder with --work=/folder\n" );
	exit( 2 );
}
$run = function ( $job, $before = null ) use ( $env, $work ) {
	$first = true;
	do {
		$e = new VigilWP_Rescue_Engine( $env, $work );
		if ( $first ) {
			$e->begin();
			$first = false;
		}
		if ( $before ) {
			$before( $e );
			$before = null;
		}
		$r = $e->step( $job, 20 );
	} while ( empty( $r['done'] ) && empty( $r['error'] ) );
	return $r;
};
if ( 'clean' === $job && ! is_file( $work . '/state.php' ) ) {
	$run( 'scan' );
}
$r = $run( $job, 'clean' === $job && ( isset( $flags['yes'] ) || isset( $flags['no'] ) ) ? function ( $e ) use ( $flags ) {
	$e->answers( array_fill_keys( array_filter( explode( ',', isset( $flags['yes'] ) ? $flags['yes'] : '' ) ), true ) + array_fill_keys( array_filter( explode( ',', isset( $flags['no'] ) ? $flags['no'] : '' ) ), false ) );
} : null );
if ( ! empty( $r['error'] ) ) {
	fwrite( STDERR, "Stopped before the end (" . $r['error'] . "). Nothing more was changed.\n" );
	exit( 2 );
}
$left = count( array_filter( $r['found'], function ( $f ) {
	return 2 === $f['s'] && empty( $f['ok'] );
} ) );
if ( isset( $flags['json'] ) ) {
	echo json_encode( array( 'site' => $root ) + $r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n";
	exit( $left ? 1 : 0 );
}
$n = array( 0, 0, 0 );
// A hacker chooses the names of the files. Signs that give orders to a terminal, or turn the direction of the text, are shown, not obeyed.
$plain = function ( $s ) {
	return preg_replace_callback( '/[\x00-\x1f\x7f]|\xc2[\x80-\x9f]|\xe2\x80[\x8b-\x8f\xa8-\xae]|\xe2\x81[\xa0-\xaf]|\xef\xbb\xbf/', function ( $m ) {
		return '\x' . bin2hex( $m[0] );
	}, (string) $s );
};
foreach ( $r['found'] as $f ) {
	$n[ $f['s'] ]++;
	if ( $f['s'] || isset( $flags['v'] ) ) {
		echo str_pad( '#' . $f['id'], 5 ) . str_pad( empty( $f['ok'] ) ? array( 'note', 'ASK', 'FOUND' )[ $f['s'] ] : 'OUT', 6 ) . str_pad( $f['a'] . '/' . $f['k'], 20 ) . $plain( $f['n'] ) . '  (' . implode( ', ', $f['w'] ) . ")\n";
	}
}
foreach ( $r['cases'] as $id => $s ) {
	echo "CASE  $id: $s\n";
}
foreach ( $r['notes'] as $x ) {
	echo 'NOTE  ' . $plain( implode( ' ', $x ) ) . "\n";
}
echo "$job: {$n[2]} certain, {$n[1]} to decide, " . count( $r['failed'] ) . " failed, {$r['took']} s, " . json_encode( $r['count'] ) . "\n";
exit( $left ? 1 : 0 );
