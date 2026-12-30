<?php
/**
 * VigilWP Rescue: reads wp-config.php as a text, without running it, because a planted line could be inside.
 *
 * @license GPL-2.0-or-later
 */
function vigilwp_rescue_config( $path, $root = '' ) {
	$code = (string) @file_get_contents( $path ); // phpcs:ignore
	$code = preg_replace( array( '#/\*.*?\*/#s', '#^\s*(?://|\#)[^\n]*#m' ), '', $code );
	$get  = function ( $name ) use ( $code ) {
		if ( preg_match( '/define\s*\(\s*[\'"]' . $name . '[\'"]\s*,\s*(?:([\'"])((?:\\\\.|(?!\1).)*)\1|getenv\w*\s*\(\s*[\'"](\w+)[\'"]\s*(?:,\s*[\'"]([^\'"]*)[\'"]\s*)?\)|(\w+))/s', $code, $m ) ) {
			if ( ! empty( $m[3] ) ) {
				$v = getenv( $m[3] );
				return false === $v ? ( isset( $m[4] ) ? $m[4] : '' ) : $v;
			}
			return ! empty( $m[5] ) ? $m[5] : stripslashes( $m[2] );
		}
		return null;
	};
	// A site may keep wp-content somewhere else.
	$dirs = array();
	foreach ( array( 'content' => 'WP_CONTENT_DIR', 'plugins' => 'WP_PLUGIN_DIR', 'mu' => 'WPMU_PLUGIN_DIR' ) as $k => $name ) {
		if ( preg_match( '/define\s*\(\s*[\'"]' . $name . '[\'"]\s*,\s*(?:(ABSPATH|__DIR__|dirname\s*\(\s*__FILE__\s*\))\s*\.\s*)?[\'"]([^\'"]+)[\'"]\s*\)/', $code, $m ) ) {
			$d = ( '' === $m[1] ? '' : ( 'ABSPATH' === $m[1] ? rtrim( $root, '/' ) . '/' : dirname( $path ) ) ) . $m[2];
			$dirs += is_dir( $d ) ? array( $k => rtrim( (string) realpath( $d ), '/' ) ) : array();
		}
	}
	// SQLite: the official plugin leaves its own db.php, and the whole database is one file.
	$there = ( isset( $dirs['content'] ) ? $dirs['content'] : rtrim( $root, '/' ) . '/wp-content' ) . '/';
	$lite  = '';
	if ( is_file( $there . 'db.php' ) && false !== strpos( (string) file_get_contents( $there . 'db.php' ), 'SQLITE_DB_DROPIN_VERSION' ) ) { // phpcs:ignore
		$all = array_filter( array_merge( array( (string) $get( 'DB_PATH' ) ), (array) glob( $there . 'database/.ht.sqlite' ), (array) glob( $there . 'database/.ht.*/.ht.sqlite' ) ), 'is_file' );
		usort( $all, function ( $a, $b ) {
			return filemtime( $b ) - filemtime( $a );
		} );
		$lite = $all ? $all[0] : '';
	}
	$prefix = preg_match( '/\$table_prefix\s*=\s*(?:[\'"]([\w]+)[\'"]|getenv\w*\s*\(\s*[\'"](\w+)[\'"]\s*,\s*[\'"](\w+)[\'"])/', $code, $m ) ? ( $m[1] ? $m[1] : ( getenv( $m[2] ) ? getenv( $m[2] ) : $m[3] ) ) : 'wp_';
	return array(
		'db'        => array( 'host' => $get( 'DB_HOST' ), 'user' => $get( 'DB_USER' ), 'pass' => $get( 'DB_PASSWORD' ), 'name' => $get( 'DB_NAME' ), 'charset' => $get( 'DB_CHARSET' ), 'file' => $lite ),
		'dirs'      => $dirs,
		'prefix'    => $prefix,
		'multisite' => null !== $get( 'MULTISITE' ) && 'false' !== strtolower( $get( 'MULTISITE' ) ),
	);
}
