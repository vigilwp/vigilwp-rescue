<?php
/**
 * VigilWP Rescue: reads the official package of WordPress at its own address, piece by piece.
 *
 * WordPress.org's list of WordPress's files only holds old fingerprints (MD5). So the tool reads the package itself, over
 * HTTPS, and makes strong fingerprints (SHA-256) of what is in it. The package is never kept, a slow connection goes on
 * where it stopped, and a small server needs only a few megabytes of memory.
 *
 * @license GPL-2.0-or-later
 */
class VigilWP_Rescue_Package {

	const GAP = 131072; // fewer bytes than this between two wanted files are read and dropped: cheaper than asking again
	const END = 655360; // the table of contents stands in here, at the end

	/** Did the package say something that cannot be true? Then nothing of it counts. */
	public $broken = false;

	/** The content of the last file, when only one was asked for. */
	public $text = null;

	private $s;
	private $keep = false;

	/** @param array $state What export() gave. Without it, the reading starts at the beginning. */
	public function __construct( array $state = array() ) {
		$this->s = $state + array( 'whole' => 0, 'want' => null, 'from' => 0, 'i' => 0, 'at' => 0, 'sums' => array(), 'held' => '' );
	}

	/** Reads only one file, whose place result() has told before. */
	public static function one( $name, array $x ) {
		$p       = new self( array( 'want' => array( array( $name, $x[1], $x[2], $x[3], $x[4], $x[5] ) ), 'at' => $x[1] ) );
		$p->keep = true;
		return $p;
	}

	/** Everything that must be remembered until the next step. */
	public function export() {
		return $this->s;
	}

	/** The files that the tool compares: WordPress itself, and the programs of the themes that come with it. */
	private static function wanted( array $list ) {
		$list = array_values( array_filter( $list, function ( $x ) {
			return '/' !== substr( $x[0], -1 ) && 0 === strpos( $x[0], 'wordpress/' ) && ( 0 !== strpos( $x[0], 'wordpress/wp-content/' ) || preg_match( '~^wordpress/wp-content/themes/.*\.(?:php|js)$~i', $x[0] ) );
		} ) );
		usort( $list, function ( $a, $b ) {
			return $a[1] - $b[1];
		} );
		return $list;
	}

	/**
	 * The table of contents, which stands at the end of a zip.
	 *
	 * @param string $end   The last bytes of the package.
	 * @param int    $whole The size of the whole package.
	 * @return array|int|null The files: name, place, packed size, size, check, method. A number: the table begins before
	 *                        these bytes, there. null: this is not a zip that we understand.
	 */
	private static function contents( $end, $whole ) {
		$k = strrpos( $end, "PK\5\6" );
		if ( false === $k || strlen( $end ) < $k + 22 ) {
			return null;
		}
		$t = unpack( 'vfiles/Vlong/Vplace', substr( $end, $k + 10, 10 ) );
		$p = $t['place'] - ( $whole - strlen( $end ) );
		if ( $p < 0 ) {
			return $t['place'] < 0 ? null : $t['place'];
		}
		$list = array();
		for ( $n = 0; $n < $t['files']; $n++ ) {
			if ( "PK\1\2" !== substr( $end, $p, 4 ) || strlen( $end ) < $p + 46 ) {
				return null;
			}
			$h      = unpack( 'vmethod/x4/Vcheck/Vpacked/Vsize/vname/vextra/vnote/x8/Vplace', substr( $end, $p + 10, 36 ) );
			$name   = substr( $end, $p + 46, $h['name'] );
			$p     += 46 + $h['name'] + $h['extra'] + $h['note'];
			$list[] = array( $name, $h['place'], $h['packed'], $h['size'], sprintf( '%08x', $h['check'] ), $h['method'] );
		}
		return $list;
	}

	/** Which bytes to ask for next, as HTTP says it: "0-99", or "-50" for the end. null when everything is read. */
	public function next() {
		$whole = $this->s['whole'];
		$want  = $this->s['want'];
		$held  = strlen( $this->s['held'] );
		$i     = $this->s['i'];
		if ( null === $want ) {
			return $whole ? ( $this->s['from'] + $held ) . '-' . ( $whole - 1 ) : '-' . self::END;
		}
		if ( $this->broken || ! isset( $want[ $i ] ) ) {
			return null;
		}
		if ( $want[ $i ][1] - $this->s['at'] - $held > self::GAP ) { // far away: jump
			$this->s['held'] = '';
			$this->s['at']   = $want[ $i ][1];
			$held            = 0;
		}
		$from = $this->s['at'] + $held;
		$to   = 0;
		for ( $n = count( $want ); $i < $n && ( ! $to || $want[ $i ][1] - $to <= self::GAP ); $i++ ) {
			$to = $want[ $i ][1] + 30 + strlen( $want[ $i ][0] ) + $want[ $i ][2] + 512; // room for the few words that stand before a file
		}
		return $from . '-' . max( $to, $from + 65536 );
	}

	/** The next bytes, in their order, and the size of the whole package. Says whether it wants more of them. */
	public function feed( $data, $whole ) {
		if ( ! $this->s['whole'] ) {
			$this->s['whole'] = $whole;
			$this->s['from']  = max( 0, $whole - self::END );
		}
		if ( $this->s['whole'] !== $whole ) { // replaced meanwhile
			$this->broken = true;
			return false;
		}
		$this->s['held'] .= $data;
		if ( null === $this->s['want'] ) {
			return $this->table();
		}
		while ( isset( $this->s['want'][ $this->s['i'] ] ) ) {
			list( $name, $place, $packed, $size, $check, $method ) = $this->s['want'][ $this->s['i'] ];
			$skip = min( $place - $this->s['at'], strlen( $this->s['held'] ) );
			if ( $skip > 0 ) {
				$this->s['held'] = (string) substr( $this->s['held'], $skip );
				$this->s['at']  += $skip;
			}
			if ( $place > $this->s['at'] || strlen( $this->s['held'] ) < 30 ) {
				return true;
			}
			$h = unpack( 'vname/vextra', substr( $this->s['held'], 26, 4 ) );
			$b = 30 + $h['name'] + $h['extra'];
			if ( $place < $this->s['at'] || "PK\3\4" !== substr( $this->s['held'], 0, 4 ) ) {
				$this->broken = true;
				return false;
			}
			if ( strlen( $this->s['held'] ) < $b + $packed ) {
				return true;
			}
			$sum = $this->sum( $b, $packed, $size, $check, $method );
			if ( null === $sum || substr( $this->s['held'], 30, $h['name'] ) !== $name ) {
				$this->broken = true;
				return false;
			}
			$this->s['sums'][ $name ] = $sum;
			$this->s['i']++;
			$this->s['held'] = (string) substr( $this->s['held'], $b + $packed );
			$this->s['at']  += $b + $packed;
		}
		$this->s['held'] = '';
		return false;
	}

	/** The end of the package has arrived, or a part of it: which files are where? */
	private function table() {
		if ( $this->s['from'] + strlen( $this->s['held'] ) < $this->s['whole'] ) {
			return true;
		}
		$list            = self::contents( $this->s['held'], $this->s['whole'] );
		$this->s['held'] = '';
		if ( is_int( $list ) && $list < $this->s['from'] ) { // an unusually long one: read it from its beginning
			$this->s['from'] = $list;
			return false;
		}
		$list         = is_array( $list ) ? self::wanted( $list ) : array();
		$this->broken = ! $list;
		if ( $list ) {
			$this->s['want'] = $list;
			$this->s['at']   = $list[0][1];
		}
		return false;
	}

	/** How many bytes are still to come. Before the table of contents is there, a guess: a WordPress of today needs 27 MB. */
	public function left() {
		if ( null === $this->s['want'] ) {
			return $this->s['whole'] ? (int) ( 0.7 * $this->s['whole'] ) : 27000000;
		}
		$n = -strlen( $this->s['held'] );
		for ( $i = $this->s['i'], $all = count( $this->s['want'] ); $i < $all; $i++ ) {
			$n += $this->s['want'][ $i ][2];
		}
		return max( 0, $n );
	}

	/** The files with their strong fingerprints, once everything is read: name => fingerprint, place, packed size, size, check, method. */
	public function result() {
		$out = array();
		foreach ( $this->s['want'] as $w ) {
			$out[ $w[0] ] = array( isset( $this->s['sums'][ $w[0] ] ) ? $this->s['sums'][ $w[0] ] : '', $w[1], $w[2], $w[3], $w[4], $w[5] );
		}
		return $out;
	}

	/** Unpacks a file in small portions, so that a big one never stands in memory whole. null when it is not what the table promised. */
	private function sum( $from, $packed, $size, $check, $method ) {
		$z    = 8 === $method ? inflate_init( ZLIB_ENCODING_RAW ) : null;
		$sha  = hash_init( 'sha256' );
		$crc  = hash_init( 'crc32b' );
		$got  = 0;
		$text = '';
		if ( 8 !== $method && 0 !== $method || 8 === $method && ! $z ) {
			return null;
		}
		for ( $i = 0; $i < $packed; $i += 32768 ) {
			$s = substr( $this->s['held'], $from + $i, min( 32768, $packed - $i ) );
			$s = $z ? @inflate_add( $z, $s, $i + 32768 >= $packed ? ZLIB_FINISH : ZLIB_SYNC_FLUSH ) : $s; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a damaged piece gives a warning; the next lines look at the answer.
			if ( false === $s ) {
				return null;
			}
			$got += strlen( $s );
			if ( $got > $size ) {
				return null;
			}
			hash_update( $sha, $s );
			hash_update( $crc, $s );
			$text .= $this->keep ? $s : '';
		}
		if ( $got !== $size || hash_final( $crc ) !== $check ) {
			return null;
		}
		$this->text = $this->keep ? $text : null;
		return hash_final( $sha );
	}
}
