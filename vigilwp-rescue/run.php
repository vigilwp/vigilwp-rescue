<?php
/**
 * VigilWP Rescue: the clean room.
 *
 * This page answers without loading WordPress, so that nothing planted in the site runs while it works. That is why it
 * does not check ABSPATH: it opens only with a key of 64 characters that was made for one administrator, a moment ago,
 * and that exists nowhere but in that person's browser.
 *
 * @license GPL-2.0-or-later
 */

$vigilwp_first = defined( 'ABSPATH' ) ? array() : array_values( array_diff( get_included_files(), array( __FILE__ ) ) ); // who started before us?

require_once __DIR__ . '/lib/session.php';

// phpcs:disable WordPress -- WordPress is not loaded here: no nonce, no escaping functions, no translations.
( function ( $first ) {
	function_exists( 'ini_set' ) && @ini_set( 'display_errors', '0' );
	while ( ob_get_level() && @ob_end_clean() ); // nobody rewrites what we say
	header( 'Cache-Control: no-store' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Content-Type-Options: nosniff' );

	$id = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? $_GET['s'] : '';

	if ( isset( $_GET['ping'] ) ) {
		header( 'Content-Type: application/json' );
		echo '{"vigilwp":1}';
		return;
	}

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		$say = function ( $a ) {
			echo json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		};
		$in  = json_decode( (string) file_get_contents( 'php://input' ), true );
		$env = VigilWP_Rescue_Session::open( $id, isset( $in['key'] ) ? $in['key'] : null );
		if ( ! is_array( $env ) ) {
			http_response_code( 403 );
			$say( array( 'error' => $env ? $env : 'key' ) );
			return;
		}
		$dir  = VigilWP_Rescue_Session::dir( $id );
		$lock = fopen( $dir . 'lock.php', 'c' );
		if ( ! $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			$say( array( 'busy' => 1 ) );
			return;
		}
		require_once __DIR__ . '/lib/engine.php';
		$env['before'] = $first;
		$e             = new VigilWP_Rescue_Engine( $env, $dir );
		if ( isset( $in['answers'] ) && is_array( $in['answers'] ) ) {
			$e->answers( $in['answers'] );
		}
		$do = isset( $in['do'] ) ? $in['do'] : 'report';
		if ( 'erase' === $do ) {
			flock( $lock, LOCK_UN );
			fclose( $lock );
			VigilWP_Rescue_Session::erase( $dir );
			$say( array( 'erased' => 1 ) );
			return;
		}
		if ( 'door' === $do ) {
			$say( empty( $env['door'] ) ? array( 'error' => 'job' ) : $e->let_in( isset( $in['uid'] ) ? (int) $in['uid'] : 0 ) );
			return;
		}
		if ( 'report' !== $do ) {
			if ( ! empty( $in['start'] ) ) {
				$e->begin();
			}
			$say( $e->step( $do, min( 8, max( 1, isset( $in['seconds'] ) ? (int) $in['seconds'] : 5 ) ) ) );
		} else {
			$say( $e->report() );
		}
		return;
	}

	$lang  = isset( $_GET['l'] ) && 'fr' === $_GET['l'] ? 'fr' : 'en';
	$texts = include __DIR__ . '/lib/texts.php';
	$t     = $texts[ $lang ];
	$nonce = bin2hex( random_bytes( 16 ) );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( "Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'" );
	$other = 'fr' === $lang ? 'en' : 'fr';
	?><!DOCTYPE html>
<html lang="<?php echo $lang; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo htmlspecialchars( $t['title'], ENT_QUOTES, 'UTF-8' ); ?></title>
<style nonce="<?php echo $nonce; ?>">
<?php readfile( __DIR__ . '/lib/look.css' ); ?>
</style>
</head>
<body>
<main>
<header><strong>VigilWP Rescue</strong><button class="link" id="lang"><?php echo 'fr' === $lang ? 'English' : 'Français'; ?></button></header>
<div id="app" aria-live="polite"><noscript>JavaScript</noscript></div>
<p class="room"><?php echo htmlspecialchars( defined( 'ABSPATH' ) ? $t['room_not'] : $t['room'], ENT_QUOTES, 'UTF-8' ); ?><br><?php echo htmlspecialchars( $t['made'], ENT_QUOTES, 'UTF-8' ); ?></p>
</main>
<script nonce="<?php echo $nonce; ?>">
var T=<?php echo json_encode( $t, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?>,L=<?php echo json_encode( $lang ); ?>;
<?php readfile( __DIR__ . '/screen.js' ); ?>
</script>
</body>
</html>
	<?php
} )( $vigilwp_first );
