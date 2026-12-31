<?php
/**
 * VigilWP Rescue: the key of the clean room.
 *
 * The key exists only in the browser of the person who pressed the button. The server keeps its fingerprint, and keeps
 * the database settings locked with that key, so that a stolen file or a guessed address opens nothing.
 *
 * @license GPL-2.0-or-later
 */
class VigilWP_Rescue_Session {

	const SHUT = "<?php exit; ?>\n";
	const LIFE = 7200;

	/** The folder that holds the private folder: always wp-content, seen from this plugin. */
	public static function home() {
		return str_replace( '\\', '/', dirname( dirname( dirname( __DIR__ ) ) ) );
	}

	/** The private folder of this site, if there is one. */
	public static function dir( $id = null ) {
		if ( null !== $id ) {
			$d = self::home() . '/vigilwp-rescue-' . $id . '/';
			return preg_match( '/^[0-9a-f]{16}$/', (string) $id ) && is_dir( $d ) ? $d : null;
		}
		foreach ( (array) glob( self::home() . '/vigilwp-rescue-*', GLOB_ONLYDIR | GLOB_NOSORT ) as $d ) {
			if ( preg_match( '/vigilwp-rescue-[0-9a-f]{16}$/', $d ) ) {
				return $d . '/';
			}
		}
		return null;
	}

	/** Opens a new session. Returns the address part and the key, or null when the host does not let us write. */
	public static function create( array $env ) {
		$dir = self::dir();
		if ( ! $dir ) {
			$dir = self::home() . '/vigilwp-rescue-' . bin2hex( random_bytes( 8 ) ) . '/';
			if ( ! @mkdir( $dir, 0755 ) ) { // phpcs:ignore
				return null;
			}
		}
		$key  = bin2hex( random_bytes( 32 ) );
		$salt = bin2hex( random_bytes( 16 ) );
		$body = self::cover( serialize( $env ), hex2bin( $key ), $salt ); // phpcs:ignore -- JSON holds clean text only, and a hacker chooses the names of the plugins that are in here.
		$ok   = @file_put_contents( $dir . 'session.php', self::SHUT . json_encode( array( // phpcs:ignore
			'hash'  => hash( 'sha256', $key ),
			'until' => time() + self::LIFE,
			'salt'  => $salt,
			'mac'   => hash_hmac( 'sha256', $body, $key ),
			'env'   => base64_encode( $body ), // phpcs:ignore
		) ) );
		return $ok ? array( substr( rtrim( $dir, '/' ), -16 ), $key ) : null;
	}

	/** Checks the key and gives the settings back: an array, or a word that says why not. */
	public static function open( $id, $key ) {
		$dir = self::dir( $id );
		$s   = $dir && is_file( $dir . 'session.php' ) ? json_decode( substr( (string) file_get_contents( $dir . 'session.php' ), strlen( self::SHUT ) ), true ) : null; // phpcs:ignore
		if ( ! $s || ! is_string( $key ) || ! hash_equals( $s['hash'], hash( 'sha256', $key ) ) ) {
			return 'key';
		}
		if ( $s['until'] < time() ) {
			@unlink( $dir . 'session.php' ); // phpcs:ignore
			return 'late';
		}
		$body = base64_decode( $s['env'] ); // phpcs:ignore
		if ( ! hash_equals( $s['mac'], hash_hmac( 'sha256', $body, $key ) ) ) {
			return 'key';
		}
		if ( $s['until'] < time() + self::LIFE - 300 ) { // still in use: stays open
			$s['until'] = time() + self::LIFE;
			@file_put_contents( $dir . 'session.php', self::SHUT . json_encode( $s ) ); // phpcs:ignore
		}
		$env = @unserialize( self::cover( $body, hex2bin( $key ), $s['salt'] ), array( 'allowed_classes' => false ) ); // phpcs:ignore -- ours: the seal was checked above.
		return is_array( $env ) ? $env : 'key';
	}

	/** Locks or unlocks a text: the same operation both ways. */
	public static function cover( $s, $key, $n ) {
		if ( function_exists( 'openssl_encrypt' ) ) {
			return openssl_encrypt( $s, 'aes-256-ctr', $key, OPENSSL_RAW_DATA, substr( hash( 'sha256', $key . $n, true ), 0, 16 ) );
		}
		$out = '';
		for ( $i = 0, $l = strlen( $s ); $i < $l; $i += 8192 ) {
			$pad = '';
			for ( $j = 0; $j < 128; $j++ ) {
				$pad .= hash_hmac( 'sha512', $n . ':' . $i . ':' . $j, $key, true );
			}
			$out .= substr( $s, $i, 8192 ) ^ $pad;
		}
		return $out;
	}

	/** Forgets everything: copies, answers and keys. */
	public static function erase( $dir ) {
		if ( ! $dir || ! preg_match( '/vigilwp-rescue-[0-9a-f]{16}\/$/', $dir ) || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $f ) {
			$f->isDir() && ! $f->isLink() ? @rmdir( $f->getPathname() ) : @unlink( $f->getPathname() ); // phpcs:ignore
		}
		@rmdir( $dir ); // phpcs:ignore
	}
}
