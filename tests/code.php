<?php
/**
 * Reads the plugin without running it: can this PHP read every file, is the version the same everywhere, and does every
 * sentence exist in both languages? tests/run.sh starts it on the oldest and on the newest PHP.
 */
error_reporting( E_ALL );
$wrong = 0;
function check( $what, $good, $more = '' ) {
	global $wrong;
	$wrong += $good ? 0 : 1;
	echo $good ? 'ok     ' : 'WRONG  ', $what, $good || '' === $more ? '' : "\n         " . $more, "\n";
}

$known = include __DIR__ . '/known.php';
$bad   = array();
$n     = 0;
foreach ( array( '/w', '/t' ) as $top ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $top, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		if ( preg_match( '/\.php$/', $f->getFilename() ) ) {
			$n++;
			$out = array();
			exec( escapeshellarg( PHP_BINARY ) . ' -d error_reporting=-1 -d display_errors=1 -d log_errors=0 -l ' . escapeshellarg( $f->getPathname() ) . ' 2>&1', $out, $x );
			$out = preg_replace( $known, '', trim( implode( ' ', $out ) ), 1, $k );
			echo $k ? "known  a line in lib/engine.php that PHP 8.6 does not like any more, but still reads\n" : '';
			if ( $x || 0 !== strpos( $out, 'No syntax errors detected' ) ) { // also the warnings of a newer PHP
				$bad[] = $out;
			}
		}
	}
}
check( 'PHP ' . PHP_VERSION . " can read all $n programs, without a warning", $n > 15 && ! $bad, implode( "\n         ", $bad ) );

$say = array();
foreach ( array( 'vigilwp-rescue.php' => '/^ \* Version:\s+(\S+)/m', 'readme.txt' => '/^Stable tag: (\S+)/m', 'lib/engine.php' => "/const VERSION\s*=\s*'([^']+)'/" ) as $file => $where ) {
	$say[ $file ] = preg_match( $where, file_get_contents( '/w/' . $file ), $m ) ? $m[1] : 'none';
}
check( 'the version is the same everywhere: ' . $say['readme.txt'], 1 === count( array_unique( $say ) ) && 'none' !== $say['readme.txt'], json_encode( $say ) );

$keys = function ( $list, $at = '' ) use ( &$keys ) {
	$out = array();
	foreach ( $list as $k => $v ) {
		$out = array_merge( $out, is_array( $v ) ? $keys( $v, $at . $k . '.' ) : array( $at . $k ) );
	}
	return $out;
};
$texts = include '/w/lib/texts.php';
$alone = array_merge( array_diff( $keys( $texts['en'] ), $keys( $texts['fr'] ) ), array_diff( $keys( $texts['fr'] ), $keys( $texts['en'] ) ) );
check( count( $keys( $texts['en'] ) ) . ' sentences, all of them in English and in French', ! $alone, implode( ', ', $alone ) );

exit( $wrong ? 1 : 0 );
