<?php
/**
 * Ways to break the tool on purpose. tests/broken.sh breaks a copy in each of these ways, and the tests must notice every one.
 *
 * name => file, the words that are there (exactly once), the words that replace them, the test that must notice it, and its part of
 * run.sh (sqlite when none is named)
 */
return array(
	'does not see a changed file' => array(
		'lib/engine.php',
		'! self::official( $this->root . $rel, array( $sums[ $rel ] ), true ) &&', 'false &&',
		'one changed line and one strange file: both are found',
	),
	'does not see a file that WordPress never had' => array(
		'lib/engine.php',
		"\$this->find( 'core', 'file', \$score >= VigilWP_Rescue_Judge::ASK || ! \$php ? 2 : 1, \$rel, \$why,", "\$this->find( 'core', 'file', 0, \$rel, \$why,",
		'one changed line and one strange file: both are found',
	),
	'accuses honest files' => array(
		'lib/engine.php',
		'! self::official( $this->root . $rel, array( $sums[ $rel ] ), true ) && ! self::official( str_replace( "\r\n", "\n", $this->read( $this->root . $rel ) ), array( $sums[ $rel ] ) ) &&', '1 === strlen( $rel ) % 7 &&',
		'a healthy site: 0 certain',
	),
	'calls a guess a certainty' => array(
		'lib/engine.php',
		"\$this->find( \$area, 'original', \$sure ? 2 : 1,", "\$this->find( \$area, 'original', 2,",
		'one harmless line in a plugin: a question, not a verdict',
	),
	'repairs a file almost right' => array(
		'lib/fixes.php',
		'return null === $good ? false : $this->write( $path, $good );', 'return null === $good ? false : $this->write( $path, $good . "\n" );',
		'cleaning: the changed file is the original again, byte for byte',
	),
	'forgets the date of a file' => array(
		'lib/fixes.php',
		'@touch( $path, $d[\'w\'] );', '',
		'putting back, once the folder is open: every file, right, date and row is as before',
	),
	'forgets the rights of a file' => array(
		'lib/fixes.php',
		'@chmod( $path, $d[\'m\'] );', '',
		'putting back, once the folder is open: every file, right, date and row is as before',
	),
	'does not say what it could not put back' => array(
		'lib/fixes.php',
		'$this->state[\'failed\'][] = isset( $d[\'p\'] ) ? $d[\'p\'] : $d[\'t\'];', '',
		'putting back into a locked folder: it says which file did not come back',
	),
	'goes on when it cannot keep a copy' => array(
		'lib/fixes.php',
		"throw new RuntimeException( 'VigilWP: nothing more was changed, because no copy could be kept. Is the disk full?' );", '',
		'no copy, no change: it stops',
	),
	'makes weak keys' => array(
		'lib/fixes.php',
		'$s .= $set[ random_int( 0, strlen( $set ) - 1 ) ];', '$s .= $set[ $i % 9 ];',
		'new locks: eight new keys',
	),
	'needs a PHP that old servers do not have' => array(
		'lib/config.php',
		'function vigilwp_rescue_config( $path, $root = \'\' ) {', 'function vigilwp_rescue_config( $path, $root = \'\' ) { $new = fn() => 1;',
		'PHP 7.2', 'code',
	),
	'lets a file name play with the terminal' => array(
		'cli.php',
		"str_pad( \$f['a'] . '/' . \$f['k'], 20 ) . \$plain( \$f['n'] )", "str_pad( \$f['a'] . '/' . \$f['k'], 20 ) . \$f['n']",
		'strange signs in the name of a file are written out',
	),
	'only looks at the old list of WordPress' => array(
		'lib/engine.php',
		'foreach ( $this->package() as $name => $x ) {', 'foreach ( array() as $name => $x ) {',
		'a good connection: SHA-256 finds the changed file that MD5 calls the same', 'connection',
	),
	'believes a damaged package' => array(
		'lib/package.php',
		'if ( $got !== $size || hash_final( $crc ) !== $check ) {', 'if ( false ) {',
		'1500 damaged packages: refused or right, never wrong', 'connection',
	),
	'does not say that it could only use the old list' => array(
		'lib/engine.php',
		"\$this->note( 'old_list' );", '',
		'no package: the older list helps out, and it says so', 'connection',
	),
	'compares a French site with the English files' => array(
		'lib/engine.php',
		'( $l === $locale || array() === $this->old_list( $v, $locale ) )', 'true',
		'a site in another language is never compared with the English files', 'connection',
	),
	'begins the package again at every step' => array(
		'lib/engine.php',
		"\$this->save( 'package', \$stop ? array() : \$p->export() );", "\$this->save( 'package', array() );",
		'slow, and in short steps with 40 MB, as in a browser', 'connection',
	),
);
