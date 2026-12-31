<?php
/**
 * Builds a healthy WordPress, changes it in harmless ways, and checks what the tool sees, repairs and puts back.
 *
 * tests/run.sh starts it inside one of WordPress's own Docker images. Nothing here is a hack, not even an imitation of one:
 * the lines and files that we add are a comment and a shopping list.
 *
 *   php site.php mysql|sqlite
 *   php site.php prepare          does the same, then writes the healthy site and the originals to its output, as an archive: broken.sh
 *                                 starts from there, without a network
 *
 * /w is the plugin, /t this folder, both read-only. Everything else happens in /tmp and disappears with the container.
 */
error_reporting( E_ALL );
ini_set( 'display_errors', 'stderr' );
set_error_handler( function ( $no, $text, $file, $line ) { // a test that stumbles has not passed
	if ( error_reporting() & $no ) {
		throw new ErrorException( $text, 0, $no, $file, $line );
	}
	return false;
} );

const SITE  = '/tmp/site';
const WORK  = '/tmp/work';
const CACHE = '/tmp/originals';

/* ------------------------------------------------------------------ two small programs that run on their own */

if ( 'install' === $argv[1] || 'start' === $argv[1] ) { // WordPress brings its own warnings on a PHP newer than itself: not our subject
	restore_error_handler();
	error_reporting( 0 );
	$_SERVER += array( 'HTTP_HOST' => 'practice-site.example', 'REQUEST_URI' => '/', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'REQUEST_METHOD' => 'GET' );
	if ( 'install' === $argv[1] ) {
		define( 'WP_INSTALLING', true );
		function wp_new_blog_notification() {} // no mail
	}
	require SITE . '/wp-load.php';
	if ( 'install' === $argv[1] ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		wp_install( 'Practice site', 'owner', 'owner@practice-site.example', true, '', wp_generate_password( 24 ) );
	}
	echo get_option( 'blogname' ), "\n";
	exit;
}

/* ------------------------------------------------------------------ tools */

$ready  = '/ready/site.tar'; // a healthy site from an earlier "prepare"
$sqlite = 'mysql' !== $argv[1];
$wrong  = 0;

function check( $what, $good, $more = '' ) {
	global $wrong;
	$wrong += $good ? 0 : 1;
	say( ( $good ? 'ok     ' : 'WRONG  ' ) . $what . ( $good || '' === $more ? '' : "\n         " . $more ) );
}

function say( $line ) {
	fwrite( 'prepare' === $GLOBALS['argv'][1] ? STDERR : STDOUT, $line . "\n" );
}

function stop( $why ) {
	say( "WRONG  $why" );
	exit( 1 );
}

/** How long has this taken? For whoever wants to make the tests faster: TIMES=1 */
function clock( $what ) {
	static $t = null;
	if ( null !== $t && getenv( 'TIMES' ) ) {
		say( sprintf( '       %5.1f s  %s', microtime( true ) - $t, $what ) );
	}
	$t = microtime( true );
}

/** Runs a program. Gives its exit code, its answer and its complaints. */
function program( array $words ) {
	$p = proc_open( implode( ' ', array_map( 'escapeshellarg', $words ) ), array( 1 => array( 'file', '/tmp/out', 'w' ), 2 => array( 'file', '/tmp/err', 'w' ) ), $pipes, '/tmp' );
	$x = proc_close( $p );
	return array( $x, (string) file_get_contents( '/tmp/out' ), trim( (string) file_get_contents( '/tmp/err' ) ) );
}

/** The tool, as a hosting company runs it, with every warning of PHP switched on. */
function rescue() {
	$words = array_merge( array( PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'zend.assertions=1', '/w/cli.php', SITE ), func_get_args(), array( '--json', '--work=' . WORK, '--cache=' . CACHE ) );
	list( $exit, $out, $err ) = program( $words );
	$r = json_decode( $out, true );
	clock( func_get_args() ? func_get_arg( 0 ) : 'scan' );
	return array( 'exit' => $exit, 'err' => $err ) + ( is_array( $r ) ? $r : array( 'found' => array(), 'notes' => array(), 'failed' => array(), 'count' => array() ) );
}

/** Can this computer reach the places where the originals are? */
function online() {
	foreach ( array( 'api', 'downloads', 'core.svn', 'plugins.svn' ) as $host ) {
		if ( 0 !== program( array( 'curl', '-sS', '-m', '20', '-o', '/dev/null', "https://$host.wordpress.org/" ) )[0] ) {
			return false;
		}
	}
	return true;
}

/**
 * Cleans. The network can cough on any day: when an original did not come, it tries again, in the open. A broken tool fails three times,
 * and a computer that is offline proves nothing about the tool.
 */
function clean() {
	for ( $i = 0; $i < 3; $i++ ) {
		$r = rescue( 'clean' );
		if ( ! $r['failed'] || is_dir( '/ready' ) ) {
			return $r;
		}
		say( 'again  ' . count( $r['failed'] ) . ' could not be repaired. Did WordPress.org answer?' );
		sleep( 5 );
	}
	if ( ! online() ) {
		stop( 'This computer cannot reach WordPress.org, so the test stopped. That says nothing about the tool.' );
	}
	return $r;
}

/** The findings with this weight: 2 is certain, 1 is a question. "area/kind name" => number of the finding. */
function found( array $r, $weight ) {
	$out = array();
	foreach ( $r['found'] as $f ) {
		if ( $weight === $f['s'] ) {
			$out[ "$f[a]/$f[k] $f[n]" ] = $f['id'];
		}
	}
	ksort( $out );
	return $out;
}

/** Asks the database, without WordPress and without the tool. */
function rows( $sql ) {
	global $sqlite;
	static $db = null;
	if ( null === $db && $sqlite ) {
		$db = new PDO( 'sqlite:' . glob( SITE . '/wp-content/database/{,.ht.*/}.ht.sqlite', GLOB_BRACE )[0] ); // in a folder with a secret name
		$db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	} elseif ( null === $db ) {
		mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
		$db = new mysqli( getenv( 'DB' ), 'wp', 'wp', 'wp' );
		$db->set_charset( 'utf8mb4' );
	}
	return $sqlite ? $db->query( $sql )->fetchAll( PDO::FETCH_NUM ) : $db->query( $sql )->fetch_all( MYSQLI_NUM );
}

/** Every file (content, rights, date) and every row of the site. Two pictures are the same only when nothing at all has changed. */
function picture() {
	global $sqlite;
	clearstatcache();
	$all = array();
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SITE, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $f ) {
		$name = substr( $f->getPathname(), strlen( SITE ) + 1 );
		if ( 0 === strpos( $name, 'wp-content/database/' ) ) { // the file of SQLite: its rows are compared below
			continue;
		}
		$all[ $name ] = sprintf( '%o', $f->getPerms() ) . ( $f->isDir() ? '' : ' ' . $f->getMTime() . ' ' . hash_file( 'sha256', $f->getPathname() ) );
	}
	$tables = $sqlite ? "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'wp!_%' ESCAPE '!'" : 'SHOW TABLES';
	foreach ( array_column( rows( $tables ), 0 ) as $t ) {
		$rows = array_map( 'serialize', rows( "SELECT * FROM `$t`" ) );
		sort( $rows );
		$all[ "table $t" ] = count( $rows ) . ' ' . hash( 'sha256', implode( "\n", $rows ) );
	}
	ksort( $all );
	return $all;
}

/** What is different between two pictures, by name. */
function differences( array $a, array $b ) {
	$out = array();
	foreach ( $a + $b as $name => $x ) {
		if ( ! isset( $a[ $name ], $b[ $name ] ) || $a[ $name ] !== $b[ $name ] ) {
			$out[] = $name;
		}
	}
	sort( $out );
	return $out;
}

function words( $list ) {
	return $list ? implode( ', ', $list ) : 'nothing';
}

/** Adds one harmless line at the end of a program, as somebody did last week. */
function add_line( $name ) {
	file_put_contents( SITE . '/' . $name, "\n// One harmless line that the original does not have.\n", FILE_APPEND );
	touch( SITE . '/' . $name, time() - 7 * 86400 );
}

/** Installs WordPress, as its own setup page does. */
function make_site( array $keys, $sqlite ) {
	foreach ( array( WORK, CACHE ) as $d ) {
		mkdir( $d, 0700 );
	}
	list( $x, , $err ) = program( array( 'cp', '-a', '/usr/src/wordpress', SITE ) );
	if ( $x ) {
		stop( "WordPress could not be copied: $err" );
	}
	if ( is_file( SITE . '/wp-config-docker.php' ) ) {
		unlink( SITE . '/wp-config-docker.php' ); // Docker's own file: WordPress does not have it
	}
	if ( $sqlite ) { // WordPress's own plugin for it, and the small file that it asks to put into wp-content
		program( array( 'curl', '-fsS', '--retry', '5', '--retry-all-errors', '-o', '/tmp/sqlite.zip', 'https://downloads.wordpress.org/plugin/sqlite-database-integration.3.2.1.zip' ) );
		$z = new ZipArchive();
		if ( true !== $z->open( '/tmp/sqlite.zip' ) || ! $z->extractTo( SITE . '/wp-content/plugins' ) ) {
			stop( 'The SQLite plugin could not be downloaded from WordPress.org.' );
		}
		copy( SITE . '/wp-content/plugins/sqlite-database-integration/db.copy', SITE . '/wp-content/db.php' );
	}
	$conf = "<?php\n";
	foreach ( array( 'DB_NAME' => 'wp', 'DB_USER' => 'wp', 'DB_PASSWORD' => 'wp', 'DB_HOST' => (string) getenv( 'DB' ), 'DB_CHARSET' => 'utf8mb4', 'DB_COLLATE' => '' ) as $k => $v ) {
		$conf .= "define( '$k', '$v' );\n";
	}
	foreach ( $keys as $k ) {
		$conf .= "define( '$k', '" . bin2hex( random_bytes( 32 ) ) . "' );\n";
	}
	$conf .= "\$table_prefix = 'wp_';\n\n/* That's all, stop editing! Happy publishing. */\nif ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}\nrequire_once ABSPATH . 'wp-settings.php';\n";
	file_put_contents( SITE . '/wp-config.php', $conf );
	mkdir( SITE . '/wp-content/uploads' );
	for ( $i = 0; ! $sqlite; $i++ ) { // the database needs a few seconds to wake up
		try {
			rows( 'SELECT 1' );
			break;
		} catch ( Exception $e ) { // our own error handler makes the warnings of mysqli into exceptions too
			if ( $i > 60 ) {
				stop( 'The database does not answer: ' . $e->getMessage() );
			}
			sleep( 1 );
		}
	}
	list( , $out, $err ) = program( array( PHP_BINARY, __FILE__, 'install' ) );
	if ( "Practice site\n" !== $out ) {
		stop( "WordPress could not be installed: $out $err" );
	}
}

/* ------------------------------------------------------------------ a healthy site */

clock( '' );
$keys = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
if ( is_file( $ready ) ) {
	list( $x, , $err ) = program( array( 'tar', 'xf', $ready, '-C', '/tmp' ) );
	if ( $x ) {
		stop( "The healthy site could not be unpacked: $err" );
	}
} else {
	make_site( $keys, $sqlite );
}
if ( 'prepare' === $argv[1] ) {
	program( array( 'tar', 'cf', '/tmp/site.tar', '-C', '/tmp', basename( SITE ), basename( WORK ) ) );
}
$conf    = (string) file_get_contents( SITE . '/wp-config.php' );
$version = preg_match( "/^\\\$wp_version = '([^']+)'/m", file_get_contents( SITE . '/wp-includes/version.php' ), $m ) ? $m[1] : '?';
clock( 'installing WordPress' );
say( "WordPress $version, PHP " . PHP_VERSION . ', ' . ( $sqlite ? 'SQLite' : 'MySQL or MariaDB' ) );

/* ------------------------------------------------------------------ 1. nothing is accused on a healthy site */

$healthy = picture();
$r       = rescue();
$said    = $r['err'];
if ( ! empty( $r['notes'] ) ) { // without the official lists or the database, "nothing found" would prove nothing
	stop( 'The look was not complete: ' . json_encode( $r['notes'] ) . ( is_dir( '/ready' ) || online() ? '' : '. This computer cannot reach WordPress.org. That says nothing about the tool.' ) );
}
check( 'a healthy site: 0 certain', array() === found( $r, 2 ) && 0 === $r['exit'], words( array_keys( found( $r, 2 ) ) ) . ', exit code ' . $r['exit'] );
$n = isset( $r['count']['compared'] ) ? $r['count']['compared'] : 0;
check( "a healthy site: $n files were really compared with the originals", $n > 1500 );
$d = differences( $healthy, picture() );
check( 'looking changes nothing: not one file, not one row', ! $d, words( $d ) );

/* ------------------------------------------------------------------ 2. one harmless line, and one file that WordPress never had */

$changed  = 'wp-includes/pluggable.php';
$stranger = 'wp-includes/sitemaps/shopping-list.php';
add_line( $changed );
file_put_contents( SITE . '/' . $stranger, "<?php\n\$shopping_list = array( 'bread', 'milk', 'apples' );\n" );
chmod( SITE . '/' . $stranger, 0640 );
touch( SITE . '/' . $stranger, time() - 3 * 86400 );
$before  = picture();
$r       = rescue();
$said   .= $r['err'];
$asked   = found( $r, 1 );
$shop    = "core/file $stranger";
check( 'one changed line and one strange file: both are found, the harmless file as a question, and nothing else is certain', array( "core/original $changed" ) === array_keys( found( $r, 2 ) ) && isset( $asked[ $shop ] ) && 1 === $r['exit'], 'certain: ' . words( array_keys( found( $r, 2 ) ) ) . '; questions: ' . words( array_keys( $asked ) ) . ', exit code ' . $r['exit'] );

mkdir( glob( WORK . '/*' )[0] . '/log.php' ); // the list of changes cannot be written, as on a full disk
$r = rescue( 'clean' );
$d = differences( $before, picture() );
check( 'no copy, no change: it stops, and not one file or row is different', ! $d && 2 === $r['exit'], words( $d ) . ', exit code ' . $r['exit'] );
rmdir( glob( WORK . '/*' )[0] . '/log.php' );

$r       = clean();
$said   .= $r['err'];
$after   = picture();
check( 'cleaning: it says that nothing certain is left', 0 === $r['exit'] && ! $r['failed'], 'exit code ' . $r['exit'] . ', failed: ' . json_encode( $r['failed'] ) );
$same = hash_file( 'sha256', SITE . '/' . $changed ) === hash_file( 'sha256', '/usr/src/wordpress/' . $changed );
check( 'cleaning: the changed file is the original again, byte for byte', $same );
$d = differences( $before, $after );
check( 'cleaning: the strange file waits for an answer, and nothing else was touched', array( $changed ) === $d, words( $d ) );
rescue( 'clean', '--yes=' . ( isset( $asked[ $shop ] ) ? $asked[ $shop ] : 0 ) );
$after = picture();
$d     = differences( $before, $after );
check( 'cleaning, after a yes: the strange file is gone, and nothing else was touched', array( $changed, $stranger ) === $d && ! isset( $after[ $stranger ] ), words( $d ) );

chmod( SITE . '/' . dirname( $stranger ), 0555 ); // a folder that refuses its file
$r = rescue( 'undo' );
chmod( SITE . '/' . dirname( $stranger ), 0755 );
$d = differences( $before, picture() );
check( 'putting back into a locked folder: it says which file did not come back', array( $stranger ) === $r['failed'] && array( $stranger ) === $d, 'said ' . words( $r['failed'] ) . ', missing ' . words( $d ) );
$r       = rescue( 'undo' );
$said   .= $r['err'];
$d       = differences( $before, picture() );
check( 'putting back, once the folder is open: every file, right, date and row is as before', ! $r['failed'] && ! $d, words( $d ) );

/* ------------------------------------------------------------------ 3. a clue is a question */

clean();
add_line( 'wp-content/plugins/akismet/akismet.php' );
$before = picture();
$r      = rescue();
$name   = 'plugins/original wp-content/plugins/akismet/akismet.php';
$ask    = found( $r, 1 );
check( 'one harmless line in a plugin: a question, not a verdict', isset( $ask[ $name ] ) && ! found( $r, 2 ), 'certain: ' . words( array_keys( found( $r, 2 ) ) ) . '; questions: ' . words( array_keys( $ask ) ) );
rescue( 'clean' );
$d = differences( $before, picture() );
check( 'without an answer, cleaning leaves it alone', ! $d, words( $d ) );
rescue( 'clean', '--yes=' . ( isset( $ask[ $name ] ) ? $ask[ $name ] : 0 ) );
clean(); // the answer is remembered
$same = hash_file( 'sha256', SITE . '/wp-content/plugins/akismet/akismet.php' ) === hash_file( 'sha256', '/usr/src/wordpress/wp-content/plugins/akismet/akismet.php' );
check( 'with a yes, the original comes back', $same );

/* ------------------------------------------------------------------ 4. new locks */

$before = picture();
$r      = rescue( 'locks' );
$new    = (string) file_get_contents( SITE . '/wp-config.php' );
preg_match_all( "/^define\( '(\w+_(?:KEY|SALT))', '(.+)' \);$/m", $new, $m );
$fresh = 8 === count( array_unique( $m[2] ) ) && $keys === $m[1] && 64 === min( array_map( 'strlen', $m[2] ) );
foreach ( $m[2] as $k ) {
	$fresh = $fresh && false === strpos( $conf, $k ) && count( array_unique( str_split( $k ) ) ) > 20;
}
check( 'new locks: eight new keys, all different, 64 signs each', $fresh, words( $m[1] ) );
list( , $out ) = program( array( PHP_BINARY, __FILE__, 'start' ) );
check( 'the repaired site, with its new keys, still starts', "Practice site\n" === $out, $out );
$r = rescue( 'undo' );
$d = array_filter( differences( $healthy, picture() ), function ( $name ) { // WordPress writes a few rows of its own when it starts
	return ! in_array( $name, array( 'table wp_options', $GLOBALS['changed'], $GLOBALS['stranger'], 'wp-content/plugins/akismet/akismet.php' ), true );
} );
check( 'everything put back: also the old keys', ! $r['failed'] && ! $d && file_get_contents( SITE . '/wp-config.php' ) === $conf, words( $d ) );
check( 'no warning from PHP on the way', '' === trim( $said ), substr( $said, 0, 600 ) );

$name = "wp-includes/list\x1b[31m\r\u{202e}.php"; // signs that make a terminal change its color, or write over a line
file_put_contents( SITE . '/' . $name, "<?php\n\$shopping_list = array( 'bread' );\n" );
list( , $out ) = program( array( PHP_BINARY, '/w/cli.php', SITE, '--work=' . WORK, '--cache=' . CACHE ) );
check( 'strange signs in the name of a file are written out, they never reach the terminal', false !== strpos( $out, 'list\x1b[31m' ) && ! preg_match( '/[^\P{C}\n]/u', $out ), json_encode( $out ) );
unlink( SITE . '/' . $name );

say( $wrong ? "$wrong WRONG" : 'everything is right' );
if ( 'prepare' === $argv[1] && ! $wrong ) {
	program( array( 'tar', 'rf', '/tmp/site.tar', '-C', '/tmp', basename( CACHE ) ) );
	readfile( '/tmp/site.tar' );
}
exit( $wrong ? 1 : 0 );
