<?php
/**
 * How the tool reads the official WordPress when the connection is slow, breaks off, or when the server lies.
 *
 * tests/run.sh starts it in a container without a network. In there, a small server answers in the name of WordPress.org. It
 * offers a small WordPress: the first files of the real one, and a big file of random numbers.
 *
 *   php connection.php            everything
 *   php connection.php serve      the server
 *   php connection.php steps 1    one look in steps of one second, each by a program that starts anew: like the screen in a browser
 *
 * Like in site.php, nothing here is a hack or an imitation of one: the changed file only has one more comment.
 */
error_reporting( E_ALL );

const SITE = '/tmp/site';
const ZIP  = '/tmp/wordpress.zip';
const URL  = '/release/wordpress-9.9.zip';

/* ------------------------------------------------------------------ the server */

if ( isset( $argv[1] ) && 'serve' === $argv[1] ) {
	$tls    = stream_context_create( array( 'ssl' => array( 'local_cert' => '/tmp/server.pem' ) ) );
	$server = stream_socket_server( 'ssl://127.0.0.1:443', $no, $why, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $tls );
	file_put_contents( '/tmp/awake', $server ? 'yes' : $why );
	while ( true ) {
		$c = @stream_socket_accept( $server, 60 ); // the tool hangs up when it has had enough: no reason to complain
		if ( ! $c ) {
			continue;
		}
		$ask = '';
		while ( false === strpos( $ask, "\r\n\r\n" ) && '' !== ( $s = (string) @fread( $c, 4096 ) ) ) {
			$ask .= $s;
		}
		$mood = json_decode( file_get_contents( '/tmp/mood' ), true );
		$path = preg_match( '~^GET (\S+)~', $ask, $m ) ? $m[1] : '';
		$file = isset( $mood['files'][ $path ] ) ? $mood['files'][ $path ] : '';
		$body = '' === $file ? '' : file_get_contents( $file );
		$all  = strlen( $body );
		$from = 0;
		$code = '' === $file ? '404 Not Found' : '200 OK';
		$more = '';
		if ( $all && empty( $mood['whole'] ) && preg_match( '~^Range: bytes=(\d*)-(\d*)~mi', $ask, $m ) ) {
			$from = '' === $m[1] ? max( 0, $all - $m[2] ) : (int) $m[1];
			$to   = '' === $m[1] || '' === $m[2] ? $all - 1 : min( $all - 1, (int) $m[2] );
			$body = substr( $body, $from, $to - $from + 1 );
			$code = '206 Partial Content';
			$more = "Content-Range: bytes $from-$to/$all\r\n";
		}
		file_put_contents( '/tmp/asked', "$path " . substr( $code, 0, 3 ) . " $from " . strlen( $body ) . "\n", FILE_APPEND );
		if ( isset( $mood['damage'] ) && $file === ZIP && $from <= $mood['damage'] && $from + strlen( $body ) > $mood['damage'] ) {
			$body[ $mood['damage'] - $from ] = chr( 255 - ord( $body[ $mood['damage'] - $from ] ) );
		}
		if ( ! empty( $mood['silent'] ) && $file === ZIP ) {
			$waiting[] = $c; // no word, and no goodbye either
			continue;
		}
		@fwrite( $c, "HTTP/1.1 $code\r\nContent-Length: " . strlen( $body ) . "\r\n{$more}Connection: close\r\n\r\n" );
		$cut = $file === ZIP && isset( $mood['cut'] ) ? $mood['cut'] : PHP_INT_MAX;
		for ( $i = 0; $i < strlen( $body ) && $i < $cut; $i += 16384 ) {
			if ( ! @fwrite( $c, substr( $body, $i, 16384 ) ) ) {
				break;
			}
			if ( isset( $mood['speed'] ) && $file === ZIP ) {
				usleep( (int) ( 16384e6 / $mood['speed'] ) );
			}
		}
		@fclose( $c );
	}
}

if ( isset( $argv[1] ) && 'steps' === $argv[1] ) {
	require '/w/lib/engine.php';
	do {
		$e = new VigilWP_Rescue_Engine( array( 'root' => SITE . '/', 'prefix' => 'wp_', 'base_prefix' => 'wp_' ), '/tmp/work/' );
		$r = $e->step( 'scan', (int) $argv[2] );
		$share[] = $r['share'];
	} while ( ! $r['done'] && count( $share ) < 25 );
	echo json_encode( array( 'share' => $share ) + $r );
	exit;
}

/* ------------------------------------------------------------------ tools */

ini_set( 'display_errors', 'stderr' );
$short = is_dir( '/ready' ); // broken.sh has no time for the tests that only wait
$wrong = 0;

function check( $what, $good, $more = '' ) {
	global $wrong;
	$wrong += $good ? 0 : 1;
	echo $good ? 'ok     ' : 'WRONG  ', $what, $good || '' === $more ? '' : "\n         $more", "\n";
}

function run( array $words, $out = '/tmp/out' ) {
	return proc_close( proc_open( implode( ' ', array_map( 'escapeshellarg', $words ) ), array( 1 => array( 'file', $out, 'w' ), 2 => array( 'file', '/tmp/err', 'w' ) ), $pipes ) );
}

/** One look at the site, by a tool that has never seen it. The server is in this mood, and PHP has these settings. */
function look( array $mood, array $settings = array(), $fresh = true, $cache = '', $steps = 0, $killed = 0 ) {
	if ( $fresh ) {
		run( array( 'rm', '-rf', '/tmp/work' ) );
	}
	file_put_contents( '/tmp/mood', json_encode( $mood + array( 'files' => array( URL => ZIP, '/core/checksums/1.0/?version=9.9&locale=en_US' => '/tmp/list.json' ) ) ) );
	file_put_contents( '/tmp/asked', '' );
	$words = array( PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'auto_prepend_file=/tmp/memory.php' );
	foreach ( $settings + array( 'curl.cainfo' => '/tmp/ca.pem', 'openssl.cafile' => '/tmp/ca.pem' ) as $k => $v ) {
		array_push( $words, '-d', "$k=$v" );
	}
	for ( ; $killed; $killed-- ) {
		run( array_merge( array( 'timeout', '-s', 'KILL', '2' ), $words, array( __FILE__, 'steps', $steps ) ) );
	}
	$t = microtime( true );
	$x = run( $steps ? array_merge( $words, array( __FILE__, 'steps', $steps ) ) : array_merge( $words, array( '/w/cli.php', SITE, '--json', '--work=/tmp/work' ), $cache ? array( "--cache=$cache" ) : array() ) );
	$t = microtime( true ) - $t;
	$r = json_decode( file_get_contents( '/tmp/out' ), true );
	$r = is_array( $r ) ? $r : array( 'found' => array(), 'notes' => array( array( 'no answer' ) ) );
	$n = array_diff( array_column( $r['notes'], 0 ), array( 'no_database' ) ); // this small site has none
	$f = array();
	foreach ( $r['found'] as $x ) {
		$f[] = "$x[a]/$x[k] $x[n]";
	}
	$asked = array_filter( file( '/tmp/asked' ), function ( $l ) {
		return 0 === strpos( $l, '/release/' );
	} );
	return array( 'found' => $f, 'notes' => array_values( $n ), 'share' => isset( $r['share'] ) ? $r['share'] : array(), 'time' => $t, 'asked' => count( $asked ), 'err' => trim( file_get_contents( '/tmp/err' ) ), 'memory' => (int) @file_get_contents( '/tmp/peak' ) );
}

function told( array $r ) {
	return 'found ' . json_encode( $r['found'] ) . ', notes ' . json_encode( $r['notes'] ) . sprintf( ', %.1f s, %d requests ', $r['time'], $r['asked'] ) . substr( $r['err'], 0, 400 );
}

/** The package is read whole: strong fingerprints, and exactly the changed file is found. */
function strong( array $r ) {
	return array( 'core/original wp-includes/changed.php' ) === $r['found'] && ! $r['notes'] && '' === $r['err'];
}

/** The package could not be read: the older list helps out, and the tool says so. */
function older( array $r ) {
	return ! $r['found'] && array( 'old_list' ) === $r['notes'] && '' === $r['err'];
}

/* ------------------------------------------------------------------ a small WordPress, its package, and an older list that is wrong about one file */

mkdir( SITE . '/wp-includes', 0755, true );
mkdir( SITE . '/wp-admin' );
mkdir( SITE . '/wp-content/plugins', 0755, true );
foreach ( array_merge( glob( '/usr/src/wordpress/wp-[!c]*.php' ), glob( '/usr/src/wordpress/wp-includes/class-wp-[a-m]*.php' ), glob( '/usr/src/wordpress/wp-admin/[a-e]*.php' ) ) as $f ) {
	copy( $f, SITE . substr( $f, 18 ) );
}
copy( '/usr/src/wordpress/index.php', SITE . '/index.php' );
file_put_contents( SITE . '/wp-includes/version.php', "<?php\n\$wp_version = '9.9';\n" );
file_put_contents( SITE . '/wp-includes/changed.php', "<?php\n// A small program.\n" );
file_put_contents( SITE . '/wp-includes/big.js', '// ' . bin2hex( random_bytes( 3000000 ) ) );
file_put_contents( SITE . '/wp-includes/empty.php', '' );
$z = new ZipArchive();
$z->open( ZIP, ZipArchive::CREATE );
$z->addEmptyDir( 'wordpress' );
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SITE, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	$z->addFile( $f->getPathname(), 'wordpress' . substr( $f->getPathname(), strlen( SITE ) ) );
	if ( 40 === $z->numFiles ) {
		$z->addFromString( 'wordpress/wp-content/plugins/not-needed.php', random_bytes( 900000 ) ); // the tool jumps over this
	}
}
$z->close();
file_put_contents( SITE . '/wp-includes/changed.php', "// One harmless line that the original does not have.\n", FILE_APPEND );
$list = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SITE, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	$list[ substr( $f->getPathname(), strlen( SITE ) + 1 ) ] = md5_file( $f->getPathname() ); // so MD5 calls the changed file "the same", as for a twin
}
file_put_contents( '/tmp/list.json', json_encode( array( 'checksums' => $list ) ) );
file_put_contents( '/tmp/memory.php', '<?php register_shutdown_function( function () { file_put_contents( "/tmp/peak", memory_get_peak_usage( true ) ); } );' );

$key  = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
$cert = openssl_csr_sign( openssl_csr_new( array( 'commonName' => '*.wordpress.org' ), $key ), null, $key, 2, array( 'digest_alg' => 'sha256' ) );
openssl_x509_export( $cert, $a );
openssl_pkey_export( $key, $b );
file_put_contents( '/tmp/ca.pem', $a );
file_put_contents( '/tmp/server.pem', $a . $b );
$server = proc_open( 'exec ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' serve', array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/tmp/server.log', 'w' ) ), $pipes );
for ( $i = 0; $i < 100 && ! is_file( '/tmp/awake' ); $i++ ) {
	usleep( 50000 );
}
if ( ! is_file( '/tmp/awake' ) || 'yes' !== file_get_contents( '/tmp/awake' ) ) {
	exit( "WRONG  the small server did not start\n" . @file_get_contents( '/tmp/awake' ) . @file_get_contents( '/tmp/server.log' ) );
}
$size = filesize( ZIP );
printf( "PHP %s, a package of %.1f MB with %d files\n", PHP_VERSION, $size / 1e6, count( $list ) );

/* ------------------------------------------------------------------ the tests */

// Damaged packages, read from memory. The tool may refuse one, but it may never give a wrong fingerprint, and never go on for ever.
require '/w/lib/package.php';
function whole( $zip ) {
	$p = new VigilWP_Rescue_Package();
	for ( $i = 0; ! $p->broken && ( $r = $p->next() ); $i++ ) {
		if ( $i > 300 ) {
			return 'for ever';
		}
		list( $a, $b ) = '-' === $r[0] ? array( max( 0, strlen( $zip ) - (int) substr( $r, 1 ) ), strlen( $zip ) ) : explode( '-', $r );
		$s = (string) substr( $zip, (int) $a, $b - $a + 1 );
		if ( '' === $s ) {
			return null;
		}
		foreach ( str_split( $s, mt_rand( 1, 9000 ) ) as $piece ) {
			$p = new VigilWP_Rescue_Package( $p->export() ); // as if every piece came in another step
			if ( ! $p->feed( $piece, strlen( $zip ) ) ) {
				break;
			}
		}
	}
	return $p->broken ? null : array_map( 'current', $p->result() );
}
$true = array();
$z    = new ZipArchive();
$z->open( '/tmp/small.zip', ZipArchive::CREATE );
for ( $i = 0; $i < 20; $i++ ) {
	$s = str_repeat( "Line $i of a small file. " . mt_rand() . "\n", mt_rand( 0, 400 ) );
	$z->addFromString( "wordpress/file-$i.php", $s );
	$true[ "wordpress/file-$i.php" ] = hash( 'sha256', $s );
}
$z->close();
$zip = file_get_contents( '/tmp/small.zip' );
check( 'a package in pieces of any size: every fingerprint is right', whole( $zip ) == $true );
$bad = array();
for ( $k = 0; $k < 1500; $k++ ) {
	$s = $zip;
	for ( $n = mt_rand( 1, 3 ); $n; $n-- ) {
		$s[ mt_rand( $k % 2 ? 0 : strlen( $s ) - 1700, strlen( $s ) - 1 ) ] = chr( mt_rand( 0, 255 ) );
	}
	$s = $k % 7 ? $s : substr( $s, 0, mt_rand( 1, strlen( $s ) ) );
	$r = whole( $s );
	if ( is_string( $r ) || $r && array_diff_assoc( array_intersect_key( $r, $true ), $true ) ) {
		$bad[] = $k;
	}
}
check( '1500 damaged packages: refused or right, never wrong', ! $bad, json_encode( array_slice( $bad, 0, 20 ) ) );

$r = look( array() );
check( 'a good connection: SHA-256 finds the changed file that MD5 calls the same', strong( $r ), told( $r ) );
check( 'it asks only for what it needs: 3 requests, not one for each file', 3 === $r['asked'], told( $r ) );
$r = look( array(), array(), false );
check( 'a second look does not read the package again', strong( $r ) && 0 === $r['asked'], told( $r ) );

$r = look( array( 'cut' => 300000 ) );
check( 'the connection breaks off again and again: it goes on where it stopped', strong( $r ) && $r['asked'] > 9 && $r['asked'] < 30, told( $r ) );

$r = look( array( 'damage' => (int) ( $size / 2 ) ) );
check( 'one damaged byte on the way: nothing of it counts, and it says so', older( $r ) && 4 === $r['asked'], told( $r ) );

$r = look( array( 'whole' => 1 ) );
check( 'a server that can only send everything: it hangs up, and says so', older( $r ) && $r['time'] < 15, told( $r ) );

$r = look( array( 'files' => array( '/core/checksums/1.0/?version=9.9&locale=en_US' => '/tmp/list.json' ) ) );
check( 'no package: the older list helps out, and it says so', older( $r ) && 1 === $r['asked'], told( $r ) );

if ( ! $short ) {
	$r = look( array( 'speed' => 15000 ) );
	check( 'far too slow: it gives up after a few seconds, and says so', older( $r ) && $r['time'] < 20, told( $r ) );

	$r = look( array( 'silent' => 1 ) );
	check( 'a server that never answers: it gives up after twenty seconds, and says so', older( $r ) && $r['time'] < 40, told( $r ) );
}

$r = look( array( 'speed' => 700000 ), array( 'memory_limit' => '40M', 'disable_functions' => 'ini_set,set_time_limit' ), true, '', 1 );
$s = array_filter( $r['share'] );
$u = $s;
sort( $u );
check( sprintf( 'slow, and in short steps with 40 MB, as in a browser: it arrives after %d seconds and %d steps (%d MB)', $r['time'], count( $s ), $r['memory'] / 1048576 ), strong( $r ) && count( $s ) > 3, told( $r ) );
check( 'meanwhile, the percentage only grows', $s && $u === array_values( $s ) && end( $u ) <= 1, json_encode( $s ) );

if ( ! $short ) {
	$r = look( array( 'speed' => 300000 ), array(), true, '', 5, 2 );
	check( 'a server that twice stopped the program in the middle: it goes on without the package, and says so', older( $r ) && $r['time'] < 5, told( $r ) );
}

$r = look( array(), array( 'memory_limit' => '32M', 'disable_functions' => 'ini_set,set_time_limit' ) );
check( sprintf( 'a server that gives PHP 32 MB, and forbids it to ask for more: %d MB are enough', $r['memory'] / 1048576 ), strong( $r ), told( $r ) );

$r = look( array( 'cut' => 900000 ), array( 'disable_functions' => 'curl_init,curl_multi_init' ) );
check( 'PHP without cURL, on a bad connection', strong( $r ), told( $r ) );

// Two sites share the folder with the originals. The second one speaks a language of its own.
$fr = '/core/checksums/1.0/?version=9.9&locale=fr_CA';
$en = array( URL => ZIP, '/core/checksums/1.0/?version=9.9&locale=en_US' => '/tmp/list.json' );
run( array( 'mkdir', '/tmp/originals' ) );
look( array(), array(), true, '/tmp/originals' );
file_put_contents( SITE . '/wp-includes/version.php', "<?php\n\$wp_version = '9.9';\n\$wp_local_package = 'fr_CA';\n" );
$list['wp-includes/version.php'] = md5_file( SITE . '/wp-includes/version.php' );
file_put_contents( '/tmp/list-fr.json', json_encode( array( 'checksums' => $list ) ) );
$r = look( array( 'files' => $en + array( $fr => '/tmp/list-fr.json' ) ), array(), true, '/tmp/originals' );
check( 'a site in another language is never compared with the English files', older( $r ), told( $r ) );
file_put_contents( '/tmp/none.json', '{"checksums":false}' );
$r = look( array( 'files' => $en + array( $fr => '/tmp/none.json' ) ) );
check( 'unless WordPress.org has nothing in that language', array( 'core/original wp-includes/changed.php', 'core/original wp-includes/version.php' ) === $r['found'] && ! $r['notes'], told( $r ) );

proc_terminate( $server );
echo $wrong ? "$wrong WRONG\n" : "everything is right\n";
exit( $wrong ? 1 : 0 );
