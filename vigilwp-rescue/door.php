<?php
/**
 * VigilWP Rescue: the door, for owners who cannot sign in to WordPress any more.
 *
 * It opens only for somebody who can create a file in this folder, which proves that the hosting is theirs: that person
 * could already read the database password and change every program of the site. The page makes a secret and shows only
 * its fingerprint, as a file name, so that somebody who sees the list of files learns nothing useful.
 *
 * @license GPL-2.0-or-later
 */

require_once __DIR__ . '/lib/session.php';

// phpcs:disable WordPress -- WordPress is not loaded here: no nonce, no escaping functions, no translations.
$vigilwp_root = ( function () {
	for ( $d = str_replace( '\\', '/', __DIR__ ), $i = 0; $i < 8; $i++, $d = dirname( $d ) ) {
		foreach ( array( '', '/wp', '/wordpress', '/core', '/cms' ) as $in ) {
			if ( is_file( $d . $in . '/wp-includes/version.php' ) ) {
				return rtrim( $d . $in, '/' );
			}
		}
	}
	return '';
} )();

// After the work, WordPress starts once and empties its own old copies. In the open, because WordPress expects it there.
if ( '' !== $vigilwp_root && isset( $_GET['s'] ) && is_string( $_GET['s'] ) ) {
	if ( ! isset( $_GET['alive'] ) && ! is_array( VigilWP_Rescue_Session::open( $_GET['s'], isset( $_POST['k'] ) ? $_POST['k'] : null ) ) ) {
		http_response_code( 403 );
		exit;
	}
	require $vigilwp_root . '/wp-load.php';
	require_once __DIR__ . '/vigilwp-rescue.php';
	VigilWP_Rescue::done();
	exit;
}

( function ( $root ) {
	function_exists( 'ini_set' ) && @ini_set( 'display_errors', '0' );
	while ( ob_get_level() && @ob_end_clean() );
	header( 'Cache-Control: no-store' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Content-Type-Options: nosniff' );
	$lang = isset( $_GET['l'] ) ? $_GET['l'] : ( preg_match( '/^\s*fr/i', isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '' ) ? 'fr' : 'en' );
	$lang = 'fr' === $lang ? 'fr' : 'en';
	$name = function ( $secret ) {
		return 'vigilwp-' . substr( hash( 'sha256', $secret ), 0, 20 );
	};

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		$no     = function ( $why ) {
			echo json_encode( array( 'error' => $why ) );
		};
		$secret = isset( $_POST['k'] ) && is_string( $_POST['k'] ) && preg_match( '/^[0-9a-f]{64}$/', $_POST['k'] ) ? $_POST['k'] : '';
		$proof  = $secret ? (array) glob( __DIR__ . '/' . $name( $secret ) . '*', GLOB_NOSORT ) : array();
		if ( ! $proof ) {
			$no( 'gate_no' );
			return;
		}
		require_once __DIR__ . '/lib/engine.php';
		require_once __DIR__ . '/lib/config.php';
		if ( '' === $root ) {
			$no( 'gate_lost' );
			return;
		}
		$conf = is_file( $root . '/wp-config.php' ) ? $root . '/wp-config.php' : dirname( $root ) . '/wp-config.php';
		$c    = vigilwp_rescue_config( $conf, $root );
		if ( $c['multisite'] ) {
			$no( 'menu_multi' );
			return;
		}
		$env = array(
			'door'        => 1,
			'root'        => $root,
			'content'     => VigilWP_Rescue_Session::home(),
			'plugins'     => str_replace( '\\', '/', dirname( __DIR__ ) ),
			'config'      => $conf,
			'self'        => str_replace( '\\', '/', __DIR__ ),
			'prefix'      => $c['prefix'],
			'base_prefix' => $c['prefix'],
			'db'          => $c['db'],
		) + $c['dirs'];
		$new = VigilWP_Rescue_Session::create( $env );
		if ( ! $new ) {
			$no( 'menu_write' );
			return;
		}
		$e = new VigilWP_Rescue_Engine( $env, VigilWP_Rescue_Session::dir( $new[0] ) );
		list( $home, $site ) = $e->addresses();
		if ( '' === $home . $site ) {
			$no( 'gate_db' );
			return;
		}
		foreach ( $proof as $p ) { // used once
			is_dir( $p ) ? @rmdir( $p ) : @unlink( $p );
		}
		// The paths that the site gives, at the address that the owner opened. A hacked site may lie about the rest.
		$here = strtolower( preg_replace( '/^www\.|:\d+$/', '', isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '' ) );
		$base = (string) preg_replace( '~/[^/]+/[^/]+/[^/]+/[^/]*$~', '', (string) strtok( $_SERVER['REQUEST_URI'], '?' ) );
		$path = function ( $url ) use ( $here, $base ) {
			$h = strtolower( preg_replace( '/^www\./', '', (string) parse_url( $url, PHP_URL_HOST ) ) );
			return $h === $here ? rtrim( (string) parse_url( $url, PHP_URL_PATH ), '/' ) : $base;
		};
		echo json_encode( array( 's' => $new[0], 'k' => $new[1], 'home' => $path( $home ), 'site' => $path( $site ) ) );
		return;
	}

	$texts  = include __DIR__ . '/lib/texts.php';
	$t      = $texts[ $lang ];
	$say    = function ( $s ) {
		echo htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
	};
	$nonce  = bin2hex( random_bytes( 16 ) );
	$secret = bin2hex( random_bytes( 32 ) );
	$folder = str_replace( '\\', '/', __DIR__ );
	$folder = '' !== $root && 0 === strpos( $folder, $root . '/' ) ? substr( $folder, strlen( $root ) + 1 ) : $folder;
	$no     = array_intersect_key( $t, array_flip( array( 'gate_no', 'gate_lost', 'gate_db', 'menu_multi', 'menu_write', 'menu_fail' ) ) );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( "Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
	?><!DOCTYPE html>
<html lang="<?php echo $lang; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php $say( $t['title'] ); ?></title>
<style nonce="<?php echo $nonce; ?>">
<?php readfile( __DIR__ . '/lib/look.css' ); ?>
</style>
</head>
<body>
<main>
<header><strong>VigilWP Rescue</strong><button class="link" id="lang" type="button"><?php echo 'fr' === $lang ? 'English' : 'Français'; ?></button></header>
<h1><?php $say( $t['gate_h'] ); ?></h1>
<p class="soft"><?php $say( $t['gate_p'] ); ?></p>
<section><h2><?php $say( $t['gate_1'] ); ?></h2><div class="card"><code id="folder"><?php $say( $folder ); ?></code></div></section>
<section><h2><?php $say( $t['gate_2'] ); ?></h2><div class="card row"><code id="name"><?php $say( $name( $secret ) . '.txt' ); ?></code><button class="link" id="copy" type="button"><?php $say( $t['gate_copy'] ); ?></button></div></section>
<div class="big"><button id="go" type="button"><?php $say( $t['gate_go'] ); ?></button><p id="no" class="card ask" role="alert" hidden></p></div>
<p class="room"><?php $say( $t['gate_safe'] ); ?></p>
</main>
<script nonce="<?php echo $nonce; ?>">
(function () {
	'use strict';
	var L = <?php echo json_encode( $lang ); ?>, K = <?php echo json_encode( $secret ); ?>, no = <?php echo json_encode( $no, JSON_HEX_TAG | JSON_HEX_AMP ); ?>, done = <?php echo json_encode( $t['report_ok'], JSON_HEX_TAG ); ?>;
	var at = function (id) { return document.getElementById(id); }, here = location.origin + location.pathname, go = at('go'), box = at('no');
	at('lang').addEventListener('click', function () { location.href = here + '?l=' + (L === 'fr' ? 'en' : 'fr'); });
	at('copy').addEventListener('click', function () {
		var name = at('name'), said = function () { at('copy').textContent = done; };
		if (navigator.clipboard) { navigator.clipboard.writeText(name.textContent).then(said, function () {}); return; }
		getSelection().selectAllChildren(name); /* an address without https has no clipboard: the name is selected, ready to copy */
	});
	go.addEventListener('click', function () {
		go.disabled = true;
		box.hidden = true;
		fetch(here, { method: 'POST', credentials: 'omit', cache: 'no-store', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'k=' + K }).then(function (r) { return r.json(); }).then(function (r) {
			if (r.error) { throw r.error; }
			var site = { home: location.origin + r.home + '/', admin: location.origin + r.site + '/wp-admin/', login: location.origin + r.site + '/wp-login.php', done: here + '?s=' + r.s, door: here };
			location.href = here.replace(/[^\/]*$/, 'run.php') + '?s=' + r.s + '&l=' + L + '#k=' + r.k + '&u=' + encodeURIComponent(JSON.stringify(site));
		}).catch(function (e) {
			go.disabled = false;
			box.textContent = no[e] || no.menu_fail;
			box.hidden = false;
		});
	});
})();
</script>
</body>
</html>
	<?php
} )( $vigilwp_root );
