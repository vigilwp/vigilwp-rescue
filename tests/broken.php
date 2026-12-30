<?php
/**
 * Ways to break the tool on purpose. tests/broken.sh breaks a copy in each of these ways, and the tests must notice every one.
 *
 * name => file, the words that are there (exactly once), the words that replace them, and the test that must notice it
 */
return array(
	'does not see a changed file' => array(
		'lib/engine.php',
		'@md5_file( $this->root . $rel ) !== $sums[ $rel ] &&', 'false &&',
		'one changed line and one strange file: both are found',
	),
	'does not see a file that WordPress never had' => array(
		'lib/engine.php',
		"\$this->find( 'core', 'file', 2, \$rel, \$why,", "\$this->find( 'core', 'file', 0, \$rel, \$why,",
		'one changed line and one strange file: both are found',
	),
	'accuses honest files' => array(
		'lib/engine.php',
		'@md5_file( $this->root . $rel ) !== $sums[ $rel ] &&', '1 === strlen( $rel ) % 7 &&',
		'a healthy site: 0 certain',
	),
	'calls a guess a certainty' => array(
		'lib/engine.php',
		"\$this->find( \$area, 'original', \$score >= VigilWP_Rescue_Judge::ASK ? 2 : 1,", "\$this->find( \$area, 'original', 2,",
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
		"throw new RuntimeException( 'VigilWP: nothing more was changed, because the log cannot be written. Is the disk full?' );", '',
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
		'PHP 7.2',
	),
	'lets a file name play with the terminal' => array(
		'cli.php',
		"str_pad( \$f['a'] . '/' . \$f['k'], 20 ) . \$plain( \$f['n'] )", "str_pad( \$f['a'] . '/' . \$f['k'], 20 ) . \$f['n']",
		'strange signs in the name of a file are written out',
	),
);
