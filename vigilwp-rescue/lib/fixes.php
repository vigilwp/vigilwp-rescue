<?php
/**
 * VigilWP Rescue: takes things out, changes the locks, and puts everything back on request.
 * Nothing is destroyed: every change first leaves a copy in the private folder and a line in the log.
 *
 * @license GPL-2.0-or-later
 */
trait VigilWP_Rescue_Fixes {

	private $doors = array(); // the rights that folders get back at the end

	/* ------------------------------------------------------------------ cleaning */

	private function clean_start() {
		$list = array();
		foreach ( $this->state['found'] as $i => $f ) {
			$yes = isset( $f['d'] ) ? 1 === $f['d'] : 2 === $f['s'];
			if ( $yes && 'me' !== $f['k'] && empty( $f['ok'] ) ) {
				$list[] = $i;
			}
		}
		$this->state['cleaning'] = $list;
		$this->state['done_ids'] = array();
		$this->log( array( 't' => 'mark' ) );
		// Visitors see WordPress's own "back in a minute" page, and nothing planted can put itself back meanwhile.
		$this->closed( true );
		return true;
	}

	private function clean_each() {
		$c = &$this->state['cur'];
		$i = isset( $c['i'] ) ? $c['i'] : 0;
		for ( $n = count( $this->state['cleaning'] ); $i < $n; $i++ ) {
			if ( $this->left() <= 0 ) {
				$c['i'] = $i;
				$this->closed( true );
				return false;
			}
			$at = $this->state['cleaning'][ $i ];
			$f  = $this->state['found'][ $at ];
			$do = 'fix_' . $f['k'];
			$ok = method_exists( $this, $do ) && $this->still( $f ) ? $this->$do( $f ) : false;
			if ( null === $ok ) { // not finished: go on at the next step
				$c['i'] = $i;
				$this->closed( true );
				return false;
			}
			if ( $ok ) {
				$this->state['found'][ $at ]['ok'] = 1;
				$this->state['done_ids'][]         = $f['id'];
			} else {
				$this->state['failed'][] = $f['id'];
			}
		}
		return true;
	}

	/** Is it still what we looked at? Days may lie in between, and somebody may have repaired it meanwhile. */
	private function still( $f ) {
		$at = 'plugin' === $f['k'] ? $this->env['plugins'] . '/' . $f['n'] . ( empty( $f['x']['at'] ) ? '' : '/' . $f['x']['at'] ) : $this->abs( $f['n'] );
		if ( ! in_array( $f['k'], array( 'file', 'plugin' ), true ) || ! isset( $f['x']['time'] ) || ! is_file( $at ) || filesize( $at ) === $f['x']['size'] && filemtime( $at ) === $f['x']['time'] || array_intersect( $f['w'], array( 'known_family', 'never_in_wordpress', 'runs_first' ) ) ) {
			return true;
		}
		list( $score ) = VigilWP_Rescue_Judge::code( $this->read( $at ) );
		if ( $score >= VigilWP_Rescue_Judge::ASK ) {
			return true;
		}
		$this->note( 'changed_since', $f['n'] );
		return false;
	}

	private function clean_after() {
		// Copies of pages kept to go faster may still show the casino.
		foreach ( array( 'supercache', 'wp-rocket', 'page_enhanced', 'all', 'wp-fastest-cache', 'comet-cache', 'cache-enabler', 'swift-performance', 'hummingbird/page_cache', 'breeze', 'wp-optimize/page-cache', 'siteground-optimizer', 'litespeed' ) as $d ) {
			$this->forget_folder( $this->env['content'] . '/cache/' . $d );
		}
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore
		}
		$this->closed( false );
		return true;
	}

	/** Looks again: did something put it back? */
	private function clean_end() {
		foreach ( $this->state['found'] as &$f ) {
			if ( empty( $f['ok'] ) || ! in_array( $f['k'], array( 'file', 'plugin', 'folder', 'rules' ), true ) ) {
				continue;
			}
			$path = 'plugin' === $f['k'] ? $this->env['plugins'] . '/' . $f['n'] : $this->abs( $f['n'] );
			clearstatcache();
			if ( 'rules' === $f['k'] ) {
				list( , $why ) = VigilWP_Rescue_Judge::rules( $this->read( $path, self::RULES ), $this->env['host'], isset( $f['x']['at'] ) ? $f['x']['at'] : '' );
				if ( $why ) {
					$f['back'] = 1;
					$this->note( 'came_back', $f['n'] );
				}
				continue;
			}
			if ( is_dir( $path ) || is_file( $path ) && ! VigilWP_Rescue_Judge::is_silent( $this->read( $path ) ) ) {
				$f['back'] = 1;
				$this->note( 'came_back', $f['n'] );
			}
		}
		unset( $f );
		return true;
	}

	/** Takes a planted file away. When something still calls it, an empty file stays in its place, so that the site does not stop. */
	private function fix_file( $f ) {
		$path = $this->abs( $f['n'] );
		if ( in_array( 'runs_first', $f['w'], true ) ) {
			return $this->write( $path, "<?php\n// Emptied by VigilWP Rescue.\n" );
		}
		if ( ! is_file( $path ) ) {
			return $this->take( $path );
		}
		$alien = array_intersect( $f['w'], array( 'never_in_plugin', 'never_in_theme', 'never_in_wordpress' ) ) && ! $this->changed_beside( $f ); // the official program never calls it
		$main  = 'themes' === $f['a'] && dirname( dirname( $path ) ) === $this->env['themes'] && 'functions.php' === basename( $path ); // the other files of the theme call what it declares
		return $main || ! $alien && $this->called( $path, $f['a'] ) ? $this->write( $path, '<?php' . VigilWP_Rescue_Judge::shell( $this->read( $path ) ) ) : $this->take( $path );
	}

	/** Did somebody also change an official file of the same plugin or theme, and is that change still there? Then it may call this one. */
	private function changed_beside( $f ) {
		$home = function ( $g ) {
			return array( $g['a'], array_slice( explode( '/', $g['n'] ), 0, 3 ) ); // wp-content/themes/name
		};
		foreach ( $this->state['found'] as $g ) {
			if ( ( 'original' === $g['k'] && empty( $g['ok'] ) || 'cut' === $g['k'] ) && $home( $g ) === $home( $f ) ) { // after a cut, the owner's own lines are still there
				return true;
			}
		}
		return false;
	}

	/** Was this file read to its end? Never write back what was not: the rest would be lost. */
	private function whole( $path, $most ) {
		return (int) @filesize( $path ) <= $most; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/** Is this file named in the programs around it? */
	private function called( $path, $area ) {
		if ( ! in_array( $area, array( 'themes', 'plugins', 'alone', 'folders' ), true ) || ! is_file( $path ) ) {
			return false;
		}
		$top  = 'themes' === $area ? $this->env['themes'] : ( 'plugins' === $area ? $this->env['plugins'] : dirname( $path ) );
		$top  = str_replace( '\\', '/', $top );
		$part = explode( '/', substr( str_replace( '\\', '/', $path ), strlen( $top ) + 1 ) );
		$top .= count( $part ) > 1 ? '/' . $part[0] : '';
		$name = preg_replace( '/\.php$/i', '', basename( $path ) );
		$n    = 0;
		if ( str_replace( '\\', '/', $this->env['content'] ) === $top ) { // right inside wp-content: only a program that starts with the site can call it
			$list = array( $this->env['config'] ? $this->env['config'] : $this->root . 'wp-config.php' );
			foreach ( array( $this->env['content'] . '/*.php', $this->env['mu'] . '/*.php', $this->env['themes'] . '/*/functions.php', $this->env['plugins'] . '/*.php', $this->env['plugins'] . '/*/*.php' ) as $where ) {
				$list = array_merge( $list, (array) glob( $where ) );
			}
		} else {
			$list = $this->inside( $top );
		}
		foreach ( $list as $f ) {
			$f = str_replace( '\\', '/', (string) $f );
			if ( ! preg_match( self::PHP, basename( $f ) ) || $f === $path || ! is_file( $f ) ) {
				continue;
			}
			if ( ++$n > 400 ) {
				return true;
			}
			if ( preg_match( '/(?:include|require|get_template_part|locate_template)[^;\n]{0,200}' . preg_quote( $name, '/' ) . '/i', $this->read( $f ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Puts the official original back. */
	private function fix_original( $f ) {
		$path = $this->abs( $f['n'] );
		if ( ! is_file( $path ) ) {
			return true;
		}
		$x = $f['x'];
		if ( 'door' === $x['from'] ) {
			return $this->write( $path, "<?php\n/** Leads to WordPress, which lives in a folder of its own. */\ndefine( 'WP_USE_THEMES', true );\nrequire __DIR__ . '" . addcslashes( substr( rtrim( $this->root, '/' ), strlen( dirname( $path ) ) ), "'\\" ) . "/wp-blog-header.php';\n" );
		}
		if ( 'core' === $x['from'] ) {
			$sums = $this->core();
			$x['in'] = $f['n'];
			$md5  = isset( $sums[ $f['n'] ] ) ? array( $sums[ $f['n'] ] ) : array();
		} elseif ( 'plugin' === $x['from'] ) {
			$sums = json_decode( (string) $this->get( $this->sums_url( $x['slug'], $x['version'] ) ), true );
			$md5  = isset( $sums['files'][ $x['in'] ] ) ? self::prints( $sums['files'][ $x['in'] ] ) : array();
		} else {
			$z    = $this->zip( $this->theme_url( $x['slug'], $x['version'] ) );
			$good = $z ? $z->getFromName( $x['slug'] . '/' . $x['in'] ) : false;
			return is_string( $good ) ? $this->write( $path, $good ) : false;
		}
		$good = $this->original( $x, $md5 );
		return null === $good ? false : $this->write( $path, $good );
	}

	/** Takes only the planted sentences out of a program. */
	private function fix_cut( $f ) {
		$path = $this->abs( $f['n'] );
		$new  = $this->whole( $path, self::MOST ) ? VigilWP_Rescue_Judge::cut( $this->read( $path ), isset( $f['x']['least'] ) ? $f['x']['least'] : VigilWP_Rescue_Judge::SURE ) : null;
		if ( null === $new && is_file( $path ) && $this->whole( $path, self::MOST ) ) { // the server stopped us after this one: it is healed already
			list( $score ) = VigilWP_Rescue_Judge::code( $this->read( $path ) );
			return $score < VigilWP_Rescue_Judge::ASK;
		}
		return null === $new ? false : $this->write( $path, $new );
	}

	private function fix_rules( $f ) {
		$path = $this->abs( $f['n'] );
		if ( ! is_file( $path ) ) {
			return true;
		}
		if ( ! $this->whole( $path, self::RULES ) ) {
			return false;
		}
		list( $new ) = VigilWP_Rescue_Judge::rules( $this->read( $path, self::RULES ), $this->env['host'], isset( $f['x']['at'] ) ? $f['x']['at'] : '' );
		$home = (string) $this->option( 'home' );
		if ( dirname( $path ) . '/' === $this->root && in_array( 'locks_owner_out', $f['w'], true ) && false === strpos( $new, 'index.php [L]' ) && $home === (string) $this->option( 'siteurl' ) && $this->option( 'permalink_structure' ) ) {
			// Some burglars replace all the rules: the addresses of the pages need WordPress's own part back.
			$base = rtrim( (string) parse_url( $home, PHP_URL_PATH ), '/' ) . '/'; // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$new  = rtrim( $new ) . ( '' === trim( $new ) ? '' : "\n\n" ) . "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\nRewriteBase $base\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . {$base}index.php [L]\n</IfModule>\n\n# END WordPress\n";
		}
		return '' === trim( $new ) ? $this->take( $path ) : $this->write( $path, $new );
	}

	/** The line that starts a hidden program before every page. */
	private function fix_unload( $f ) {
		$path = $this->abs( $f['n'] );
		if ( ! is_file( $path ) ) {
			return true;
		}
		if ( ! $this->whole( $path, self::RULES ) ) {
			return false;
		}
		$new = preg_replace_callback( '/^[^\n]*auto_(?:prepend|append)_file\s*[= ]?\s*["\']?([^"\'\r\n]*)[^\n]*\n?/mi', function ( $m ) use ( $path ) {
			return null === $this->starter( $path, $m[1] ) ? $m[0] : ''; // the line of a security plugin stays
		}, $this->read( $path, self::RULES ) );
		$new = preg_replace( '/<IfModule[^>]*>\s*<\/IfModule>\s*/i', '', $new );
		return '' === trim( preg_replace( '/^\s*[;#][^\n]*$/m', '', $new ) ) && '.htaccess' !== basename( $path ) ? $this->take( $path ) : $this->write( $path, $new );
	}

	/** A plugin that does not belong here: switched off, then taken away whole. */
	private function fix_plugin( $f ) {
		$path = $this->env['plugins'] . '/' . $f['n'];
		$this->switch_off( $f['n'] );
		if ( is_file( $path ) ) {
			return $this->take( $path );
		}
		return is_dir( $path ) ? $this->take_folder( $path ) : true;
	}

	private function fix_off( $f ) {
		$this->switch_off( $f['n'] );
		return true;
	}

	private function fix_folder( $f ) {
		$path = $this->abs( $f['n'] );
		return is_dir( $path ) ? $this->take_folder( $path ) : true;
	}

	/** Takes the keys back: no rights, no sessions, and a password that nobody knows. */
	private function fix_user( $f ) {
		$id = (int) $f['x']['uid'];
		if ( ! $id || $id === (int) $this->env['me'] ) {
			return false;
		}
		$users = $this->env['base_prefix'] . 'users';
		$meta  = $this->env['base_prefix'] . 'usermeta';
		$p     = $this->env['prefix'];
		if ( ! (int) $this->one( "SELECT COUNT(*) FROM `$meta` m JOIN `$users` u ON u.ID=m.user_id WHERE m.user_id<>$id AND m.meta_key=" . $this->q( $p . 'capabilities' ) . " AND m.meta_value LIKE '%\"administrator\"%'" ) ) {
			return false; // a site must keep at least one administrator
		}
		$this->change( $users, 'ID', $id, array( 'user_pass' => '!' . $this->random( 40 ), 'user_activation_key' => '' ) );
		foreach ( (array) $this->rows( "SELECT umeta_id, meta_key FROM `$meta` WHERE user_id=$id AND meta_key IN (" . $this->q( $p . 'capabilities' ) . "," . $this->q( $p . 'user_level' ) . ",'session_tokens','_application_passwords')" ) as $r ) {
			$this->change( $meta, 'umeta_id', (int) $r['umeta_id'], array( 'meta_value' => $p . 'user_level' === $r['meta_key'] ? '0' : 'a:0:{}' ) );
		}
		return false === strpos( (string) $this->one( "SELECT meta_value FROM `$meta` WHERE user_id=$id AND meta_key=" . $this->q( $p . 'capabilities' ) ), 'administrator' );
	}

	/** A simple member must not hold an administrator's rights. */
	private function fix_role( $f ) {
		$name  = $this->env['prefix'] . 'user_roles';
		$roles = $this->unpack( $this->option( $name ) );
		if ( ! is_array( $roles ) || ! isset( $roles[ $f['n'] ]['capabilities'] ) ) {
			return false;
		}
		$roles[ $f['n'] ]['capabilities'] = array_diff_key( $roles[ $f['n'] ]['capabilities'], array_flip( self::POWER ) );
		return $this->set_option( $name, serialize( $roles ) ); // phpcs:ignore
	}

	/** Pages go to WordPress's own trash, where the owner can still find them. */
	private function fix_pages( $f ) {
		$t    = $this->env['prefix'] . 'posts';
		$m    = $this->env['prefix'] . 'postmeta';
		$ids  = array_map( 'intval', $f['x']['ids'] );
		$from = isset( $this->state['cur']['page'] ) ? $this->state['cur']['page'] : 0;
		$now  = time();
		for ( $n = count( $ids ); $from < $n; $from += 200 ) {
			if ( $this->left() <= 0 ) {
				$this->state['cur']['page'] = $from;
				return null;
			}
			$in  = implode( ',', array_slice( $ids, $from, 200 ) );
			$old = array();
			$add = array();
			foreach ( (array) $this->rows( "SELECT ID, post_status, post_name FROM `$t` WHERE ID IN ($in) AND post_status<>'trash'" ) as $r ) {
				$old[] = array( (int) $r['ID'], $r['post_status'], base64_encode( $r['post_name'] ) ); // phpcs:ignore
				$add[] = "({$r['ID']},'_wp_trash_meta_status'," . $this->q( $r['post_status'] ) . "),({$r['ID']},'_wp_trash_meta_time','$now'),({$r['ID']},'_wp_desired_post_slug'," . $this->q( $r['post_name'] ) . "),({$r['ID']},'_vigilwp_rescue','$now')";
			}
			if ( ! $old ) {
				continue;
			}
			$this->log( array( 't' => 'pages', 'old' => $old ) );
			$this->rows( "INSERT INTO `$m` (post_id, meta_key, meta_value) VALUES " . implode( ',', $add ) );
			$this->rows( "UPDATE `$t` SET post_name=" . ( $this->lite() ? "SUBSTR(post_name,1,190)||'__trashed'" : "CONCAT(SUBSTR(post_name,1,190),'__trashed')" ) . ", post_status='trash' WHERE ID IN ($in) AND post_status<>'trash'" );
		}
		unset( $this->state['cur']['page'] );
		return '0' === (string) $this->one( "SELECT COUNT(*) FROM `$t` WHERE post_status IN ('publish','future','private') AND ID IN (" . implode( ',', $ids ? $ids : array( 0 ) ) . ')' );
	}

	private function fix_wash( $f ) {
		$t           = $this->env['prefix'] . 'posts';
		$id          = (int) $f['x']['pid'];
		list( $new ) = $this->wash( (string) $this->one( "SELECT post_content FROM `$t` WHERE ID=$id" ) );
		return $this->change( $t, 'ID', $id, array( 'post_content' => $new ) );
	}

	private function fix_washopt( $f ) {
		$raw = $this->option( $f['n'] );
		$v   = $this->unpack( $raw );
		$why = array();
		$new = $this->wash_all( null === $v ? $raw : $v, $why );
		return $this->set_option( $f['n'], null === $v ? $new : serialize( $new ) ); // phpcs:ignore
	}

	private function fix_set( $f ) {
		return $this->set_option( $f['n'], $f['x']['to'] );
	}

	private function fix_forget( $f ) {
		if ( ! empty( $f['x']['keys'] ) ) { // a list with honest entries beside the planted one
			$v = $this->unpack( $this->option( $f['n'] ) );
			return is_array( $v ) && $this->set_option( $f['n'], serialize( array_diff_key( $v, array_flip( $f['x']['keys'] ) ) ) ); // phpcs:ignore
		}
		$t = $this->env['prefix'] . 'options';
		foreach ( (array) $this->rows( "SELECT * FROM `$t` WHERE option_name IN (" . $this->q( $f['n'] ) . "," . $this->q( str_replace( '_transient_', '_transient_timeout_', $f['n'] ) ) . ")" ) as $r ) {
			$this->log( array( 't' => 'row', 'in' => $t, 'row' => array_map( 'base64_encode', $r ) ) );
			$this->rows( "DELETE FROM `$t` WHERE option_id=" . (int) $r['option_id'] );
		}
		return null === $this->option( $f['n'] );
	}

	private function fix_snippet( $f ) {
		return $this->change( $this->env['prefix'] . 'snippets', 'id', (int) $f['x']['sid'], array( 'active' => '0' ) );
	}

	private function fix_timer( $f ) {
		$cron = $this->unpack( $this->option( 'cron' ) );
		if ( ! is_array( $cron ) ) {
			return false;
		}
		foreach ( $cron as $when => $hooks ) {
			if ( is_array( $hooks ) ) {
				unset( $cron[ $when ][ $f['n'] ] );
				if ( ! $cron[ $when ] ) {
					unset( $cron[ $when ] );
				}
			}
		}
		return $this->set_option( 'cron', serialize( $cron ) ); // phpcs:ignore
	}

	private function fix_trigger( $f ) {
		$name = str_replace( '`', '``', $f['n'] );
		$r    = $this->rows( "SHOW CREATE TRIGGER `$name`", true );
		if ( ! $r || empty( $r[0]['SQL Original Statement'] ) ) {
			return false;
		}
		$this->log( array( 't' => 'sql', 'sql' => base64_encode( $r[0]['SQL Original Statement'] ), 'mode' => isset( $r[0]['sql_mode'] ) ? $r[0]['sql_mode'] : '' ) ); // phpcs:ignore
		return null !== $this->rows( "DROP TRIGGER `$name`" );
	}

	/* ------------------------------------------------------------------ new locks */

	private function locks_start() {
		return true;
	}

	/** New secret keys: every open session ends, the hackers' too. */
	private function locks_keys() {
		$path = $this->env['config'] ? $this->env['config'] : $this->root . 'wp-config.php';
		$code = $this->read( $path );
		list( $new, $done ) = $this->new_keys( $code );
		if ( $new && ! preg_match( '/[\'"]DISALLOW_FILE_EDIT[\'"]/', $new ) ) { // nobody edits programs from the dashboard
			$try = preg_replace( '/^([ \t]*(?:\/\*\s*That\'s all, stop editing|\/\*\s*C\'est tout, ne touchez pas|require_once\b[^\n]*wp-settings\.php))/m', "define( 'DISALLOW_FILE_EDIT', true );\n$1", $new, 1 );
			$new = $try ? $try : $new;
		}
		if ( $new === $code || ! VigilWP_Rescue_Judge::parses( $new ) || ! $this->write( $path, $new ) ) {
			$done = 0;
		}
		$old = 0;
		// WordPress keeps spare keys in the database when wp-config.php has none.
		foreach ( array( 'auth_key', 'secure_auth_key', 'logged_in_key', 'nonce_key', 'auth_salt', 'secure_auth_salt', 'logged_in_salt', 'nonce_salt' ) as $o ) {
			if ( null !== $this->option( $o ) ) {
				$this->fix_forget( array( 'n' => $o ) );
				$old++;
			}
		}
		if ( ! $done && ! $old ) {
			$this->note( 'keys_by_hand' );
		}
		// Programs cannot run among the pictures any more.
		$ht = $this->env['uploads'] . '/.htaccess';
		if ( is_dir( $this->env['uploads'] ) && ! is_file( $ht ) ) {
			$this->write( $ht, "# VigilWP Rescue: pictures and documents only, no programs.\n<FilesMatch \"\\.(php\\d?|phtml|phar|pht)$\">\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n</FilesMatch>\n" );
		}
		return true;
	}

	/** Rewrites the eight secret keys, wherever they came from. Read as a program, so that comments and strange values fool nobody. */
	private function new_keys( $code ) {
		$names = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
		$done  = 0;
		if ( ! function_exists( 'token_get_all' ) ) {
			foreach ( $names as $k ) {
				$line = "define( '$k', '" . $this->random( 64 ) . "' );";
				$try  = preg_replace_callback( '/^([ \t]*)define\s*\(\s*([\'"])' . $k . '\2\s*,[^\n]*\)\s*;/m', function ( $m ) use ( $line ) {
					return $m[1] . $line;
				}, $code, 1, $n );
				$code  = null === $try ? $code : $try;
				$done += $n;
			}
			return array( $code, $done );
		}
		$t   = @token_get_all( $code ); // phpcs:ignore
		$out = '';
		for ( $i = 0, $all = count( $t ); $i < $all; $i++ ) {
			$word = is_array( $t[ $i ] ) ? $t[ $i ][1] : $t[ $i ];
			if ( is_array( $t[ $i ] ) && 'define' === strtolower( ltrim( $word, '\\' ) ) && T_INLINE_HTML !== $t[ $i ][0] ) {
				$j    = $i + 1;
				$deep = 0;
				$name = '';
				for ( ; $j < $all; $j++ ) {
					$w = is_array( $t[ $j ] ) ? $t[ $j ][1] : $t[ $j ];
					if ( '' === $name && 1 === $deep && is_array( $t[ $j ] ) && T_CONSTANT_ENCAPSED_STRING === $t[ $j ][0] ) {
						$name = substr( $w, 1, -1 );
					}
					$deep += '(' === $w ? 1 : ( ')' === $w ? -1 : 0 );
					if ( ')' === $w && 0 === $deep || ';' === $w ) {
						break;
					}
				}
				if ( in_array( $name, $names, true ) && $j < $all && ')' === $t[ $j ] ) {
					$out .= "define( '$name', '" . $this->random( 64 ) . "' )";
					$i    = $j;
					$done++;
					continue;
				}
			}
			$out .= $word;
		}
		return array( $out, $done );
	}

	/** Every open session ends, every spare password goes, and the other administrators choose a new one. */
	private function locks_people() {
		$users = $this->env['base_prefix'] . 'users';
		$meta  = $this->env['base_prefix'] . 'usermeta';
		$c     = &$this->state['cur'];
		$from  = isset( $c['from'] ) ? $c['from'] : 0;
		$n     = 0;
		do {
			if ( $this->left() <= 0 ) {
				$c['from'] = $from;
				return false;
			}
			$rows = (array) $this->rows( "SELECT umeta_id FROM `$meta` WHERE umeta_id>$from AND ( (meta_key='session_tokens' AND meta_value<>'') OR (meta_key='_application_passwords' AND meta_value<>'a:0:{}') ) ORDER BY umeta_id LIMIT 500" );
			$ids  = array();
			foreach ( $rows as $r ) {
				$ids[] = (int) $r['umeta_id'];
				$from  = (int) $r['umeta_id'];
			}
			if ( $ids ) {
				foreach ( (array) $this->rows( "SELECT * FROM `$meta` WHERE meta_key='_application_passwords' AND umeta_id IN (" . implode( ',', $ids ) . ')' ) as $r ) {
					$this->log( array( 't' => 'row', 'in' => $meta, 'row' => array_map( 'base64_encode', $r ) ) );
				}
				$this->rows( "DELETE FROM `$meta` WHERE umeta_id IN (" . implode( ',', $ids ) . ')' );
				$n += count( $ids );
			}
		} while ( count( $rows ) === 500 );
		foreach ( $this->state['found'] as $f ) {
			if ( 'user' === $f['k'] && empty( $f['ok'] ) && (int) $f['x']['uid'] !== (int) $this->env['me'] ) {
				$this->change( $users, 'ID', (int) $f['x']['uid'], array( 'user_pass' => '!' . $this->random( 40 ) ) );
				$this->note( 'new_password', $f['n'] );
			}
		}
		$this->state['count']['sessions'] = $n;
		return true;
	}

	private function locks_end() {
		return true;
	}

	/**
	 * For an owner who cannot sign in any more and who proved that the hosting is theirs: a new password for their
	 * account, or a new account. Not written in the log: putting everything back must not lock them out again.
	 */
	public function let_in( $id ) {
		$users = $this->env['base_prefix'] . 'users';
		$meta  = $this->env['base_prefix'] . 'usermeta';
		$id    = $id ? (int) $id : (int) $this->env['me']; // asked twice: the same new account
		$pass  = '';
		for ( $i = 0; $i < 20; $i++ ) {
			$set   = $i % 2 ? 'aeiou' : 'bdfgkmnprstvz';
			$pass .= ( $i && 0 === $i % 4 ? '-' : '' ) . $set[ random_int( 0, strlen( $set ) - 1 ) ];
		}
		$pass .= '-' . random_int( 1000, 9999 );
		$hash  = $this->esc( password_hash( $pass, PASSWORD_BCRYPT ) );
		$login = $id ? $this->one( "SELECT user_login FROM `$users` WHERE ID=$id" ) : null;
		if ( null === $login ) {
			do {
				$login = 'owner-' . random_int( 1000, 9999 );
			} while ( $this->one( "SELECT ID FROM `$users` WHERE user_login='$login'" ) );
			$this->rows( "INSERT INTO `$users` (user_login, user_pass, user_nicename, user_email, user_url, user_registered, user_activation_key, user_status, display_name) VALUES ('$login', '$hash', '$login', '', '', '" . gmdate( 'Y-m-d H:i:s' ) . "', '', 0, '$login')" );
			$id = (int) $this->one( "SELECT ID FROM `$users` WHERE user_login='$login'" );
		} else {
			$this->rows( "UPDATE `$users` SET user_pass='$hash', user_activation_key='' WHERE ID=$id" );
		}
		if ( ! $id ) {
			return array( 'error' => 'db' );
		}
		foreach ( array( 'capabilities' => 'a:1:{s:13:"administrator";b:1;}', 'user_level' => '10' ) as $k => $v ) {
			$k   = $this->esc( $this->env['prefix'] . $k );
			$old = $this->one( "SELECT meta_value FROM `$meta` WHERE user_id=$id AND meta_key='$k'" );
			if ( null === $old ) {
				$this->rows( "INSERT INTO `$meta` (user_id, meta_key, meta_value) VALUES ($id, '$k', " . $this->q( $v ) . ")" );
			} elseif ( false === strpos( $old, '10' === $v ? '10' : '"administrator"' ) ) {
				$this->rows( "UPDATE `$meta` SET meta_value=" . $this->q( $v ) . " WHERE user_id=$id AND meta_key='$k'" );
			}
		}
		$this->env['me']   = $id;
		$this->state['me'] = $id;
		$this->save( 'state', $this->state );
		return array( 'login' => $login, 'pass' => $pass );
	}

	/* ------------------------------------------------------------------ putting everything back */

	private function undo_start() {
		return true;
	}

	private function back_start() {
		return true;
	}

	private function back_each() {
		return $this->undo_each( true );
	}

	private function back_end() {
		return true;
	}

	private function undo_each( $last = false ) {
		$this->doors = isset( $this->state['cur']['doors'] ) ? $this->state['cur']['doors'] : array();
		$file  = $this->dir . 'log.php';
		$lines = is_file( $file ) ? array_slice( file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ), 1 ) : array(); // phpcs:ignore
		$floor = 0;
		foreach ( $last ? $lines : array() as $i => $line ) { // only what came after the last mark
			$floor = false !== strpos( $line, '{"t":"mark"' ) ? $i + 1 : $floor;
		}
		// What cannot be put back stays in the log, right after the mark, so that a person can try again later.
		$c    = &$this->state['cur'];
		$stay = array_splice( $lines, $floor, isset( $c['stay'] ) ? $c['stay'] : 0 );
		$what = function ( $line ) { // the file or the row that a line is about
			$d = json_decode( $line, true );
			return isset( $d['p'] ) ? $d['p'] : ( isset( $d['id'] ) ? $d['in'] . ' ' . $d['id'] : '' );
		};
		while ( count( $lines ) > $floor ) {
			if ( $this->left() <= 0 ) {
				$c['stay']  = count( $stay );
				$c['doors'] = $this->doors;
				array_splice( $lines, $floor, 0, $stay );
				$this->relog( $file, $lines );
				return false;
			}
			$line = array_pop( $lines );
			$d    = $this->exact( json_decode( $line, true ), true );
			if ( ! $d || 'mark' === $d['t'] ) {
				continue;
			}
			$ok = true;
			if ( 'file' === $d['t'] ) {
				$path = $this->abs( $d['p'] );
				$body = $this->unpacked( $d['q'] );
				if ( null === $body ) {
					$ok = false;
				} else {
					$this->folder( dirname( $path ) );
					$ok = $this->fill( $path, $body );
					if ( $ok ) {
						@chmod( $path, $d['m'] ); // phpcs:ignore
						@touch( $path, $d['w'] ); // phpcs:ignore
					}
					$this->fresh( $path );
				}
			} elseif ( 'new' === $d['t'] ) {
				$ok = ! is_file( $this->abs( $d['p'] ) ) || @unlink( $this->abs( $d['p'] ) ); // phpcs:ignore
			} elseif ( 'dir' === $d['t'] ) {
				$ok = $this->folder( $this->abs( $d['p'] ) );
				$this->doors[ $this->abs( $d['p'] ) ] = $d['m']; // its own rights come last: what was inside must get in first
			} elseif ( 'link' === $d['t'] ) {
				$ok = is_link( $this->abs( $d['p'] ) ) || function_exists( 'symlink' ) && @symlink( $d['to'], $this->abs( $d['p'] ) ); // phpcs:ignore
			} elseif ( 'pages' === $d['t'] ) {
				foreach ( $d['old'] as $o ) {
					$ok = $ok && null !== $this->rows( "UPDATE `{$this->env['prefix']}posts` SET post_status=" . $this->q( $o[1] ) . ", post_name=" . $this->q( base64_decode( $o[2] ) ) . " WHERE ID=" . (int) $o[0] ); // phpcs:ignore
				}
				$ok = $ok && null !== $this->rows( "DELETE FROM `{$this->env['prefix']}postmeta` WHERE meta_key IN ('_wp_trash_meta_status','_wp_trash_meta_time','_wp_desired_post_slug','_vigilwp_rescue') AND post_id IN (" . implode( ',', array_map( 'intval', array_column( $d['old'], 0 ) ) ) . ')' );
			} elseif ( 'cell' === $d['t'] ) {
				$set = array();
				foreach ( $d['old'] as $k => $v ) {
					$set[] = "`$k`=" . $this->q( base64_decode( $v ) ); // phpcs:ignore
				}
				$ok = null !== $this->rows( "UPDATE `{$d['in']}` SET " . implode( ',', $set ) . " WHERE `{$d['by']}`=" . (int) $d['id'] );
			} elseif ( 'row' === $d['t'] ) {
				$v = array();
				foreach ( $d['row'] as $x ) {
					$v[] = $this->q( base64_decode( $x ) ); // phpcs:ignore
				}
				$ok = null !== $this->rows( "REPLACE INTO `{$d['in']}` (`" . implode( '`,`', array_keys( $d['row'] ) ) . '`) VALUES (' . implode( ',', $v ) . ')' );
			} elseif ( 'sql' === $d['t'] ) {
				$this->rows( 'SET SESSION sql_mode=' . $this->q( isset( $d['mode'] ) ? $d['mode'] : '' ), true );
				$ok = null !== $this->rows( base64_decode( $d['sql'] ) ); // phpcs:ignore
				$this->rows( "SET SESSION sql_mode=''", true );
			}
			if ( ! $ok ) {
				$this->state['failed'][] = isset( $d['p'] ) ? $d['p'] : $d['t'];
				array_unshift( $stay, $line );
			} elseif ( $stay && '' !== $what( $line ) ) { // an older copy is back in place: the newer one that failed is not wanted any more
				$stay = array_values( array_filter( $stay, function ( $s ) use ( $what, $line ) {
					return $what( $s ) !== $what( $line );
				} ) );
				$this->state['failed'] = isset( $d['p'] ) ? array_values( array_diff( $this->state['failed'], array( $d['p'] ) ) ) : $this->state['failed'];
			}
		}
		foreach ( $this->doors as $path => $mode ) {
			@chmod( $path, $mode ); // phpcs:ignore
		}
		if ( $last && $floor && ! $stay ) {
			array_pop( $lines ); // the mark
		}
		$lines = array_merge( $lines, $stay );
		if ( $lines ) {
			$this->relog( $file, $lines );
		} else {
			@unlink( $file ); // phpcs:ignore
		}
		foreach ( $this->state['found'] as &$f ) {
			if ( ! $last || in_array( $f['id'], (array) $this->state['done_ids'], true ) ) {
				unset( $f['ok'], $f['back'] );
			}
		}
		unset( $f );
		$this->closed( false );
		return true;
	}

	private function undo_end() {
		return true;
	}

	/* ------------------------------------------------------------------ the hands */

	/** Keeps a copy of a file and a line in the log. Without a copy, nothing is touched. */
	private function keep_copy( $path ) {
		if ( (int) @filesize( $path ) > 33554432 ) { // too big to hold in memory
			return false;
		}
		$body = @file_get_contents( $path ); // phpcs:ignore
		if ( false === $body ) {
			return false;
		}
		static $n = null;
		if ( null === $n ) {
			$n = 0;
			foreach ( (array) @scandir( $this->dir . 'q' ) as $f ) { // phpcs:ignore
				$n = max( $n, (int) $f );
			}
		}
		$n++;
		$packed = $this->veil( ( function_exists( 'gzcompress' ) ? 'z' . gzcompress( $body ) : 'r' . $body ), $n );
		if ( strlen( $packed ) !== @file_put_contents( $this->dir . 'q/' . $n . '.bin', $packed ) ) { // phpcs:ignore
			@unlink( $this->dir . 'q/' . $n . '.bin' ); // phpcs:ignore
			$this->halt();
		}
		$this->log( array( 't' => 'file', 'p' => $this->rel( $path ), 'q' => $n . '.bin', 'm' => @fileperms( $path ) & 0777, 'w' => @filemtime( $path ) ) ); // phpcs:ignore
		return true;
	}

	/** Copies can hold passwords (wp-config.php) or planted programs: without the private key they are only noise. */
	private function veil( $s, $n ) {
		static $key = null;
		if ( null === $key ) {
			$k = $this->load( 'veil' );
			if ( ! $k ) {
				$k = array( bin2hex( random_bytes( 32 ) ) );
				if ( ! $this->save( 'veil', $k ) ) { // copies whose key is lost are only noise
					$this->halt();
				}
			}
			$key = hex2bin( $k[0] );
		}
		return VigilWP_Rescue_Session::cover( $s, $key, $n );
	}

	private function unpacked( $name ) {
		$s = @file_get_contents( $this->dir . 'q/' . $name ); // phpcs:ignore
		if ( ! is_string( $s ) || '' === $s ) {
			return null;
		}
		$s = $this->veil( $s, (int) $name );
		$b = 'z' === $s[0] ? @gzuncompress( substr( $s, 1 ) ) : ( 'r' === $s[0] ? substr( $s, 1 ) : false ); // phpcs:ignore
		return false === $b ? null : $b;
	}

	private function take( $path ) {
		if ( ! is_file( $path ) ) {
			return true;
		}
		if ( ! $this->keep_copy( $path ) ) {
			return false;
		}
		if ( ! @unlink( $path ) ) { // phpcs:ignore
			$mode = @fileperms( dirname( $path ) ) & 0777; // phpcs:ignore
			@chmod( dirname( $path ), 0755 ); // phpcs:ignore
			@chmod( $path, 0644 ); // phpcs:ignore
			@unlink( $path ); // phpcs:ignore
			@chmod( dirname( $path ), $mode ); // phpcs:ignore
		}
		$this->fresh( $path );
		clearstatcache();
		return ! file_exists( $path );
	}

	/** A whole folder, file by file, so that nothing in the quarantine can run. Null means "not finished yet". */
	private function take_folder( $path ) {
		$n   = 0;
		$bad = 0;
		foreach ( $this->inside( $path, true ) as $f ) {
			if ( 0 === ++$n % 20 && $this->left() <= 0 ) {
				return null;
			}
			if ( is_link( $f ) ) {
				$to = function_exists( 'readlink' ) ? @readlink( $f ) : false; // phpcs:ignore
				if ( false === $to ) {
					return false; // nobody could put it back
				}
				$this->log( array( 't' => 'link', 'p' => $this->rel( $f ), 'to' => $to ) );
				@unlink( $f ); // phpcs:ignore
			} elseif ( is_dir( $f ) ) {
				$this->take_dir( $f );
			} elseif ( ! $this->take( $f ) && ++$bad > 50 ) { // one that stays does not save the others, but a whole folder that nobody can change is not tried for ever
				return false;
			}
		}
		$this->take_dir( $path );
		clearstatcache();
		return ! file_exists( $path );
	}

	/** A folder that is empty now. */
	private function take_dir( $path ) {
		$this->note_dir( $path );
		@rmdir( $path ); // phpcs:ignore
	}

	/** A folder and its rights, in the log. */
	private function note_dir( $path ) {
		$this->log( array( 't' => 'dir', 'p' => $this->rel( $path ), 'm' => @fileperms( $path ) & 0777 ) ); // phpcs:ignore
	}

	/** Everything in a folder, the deepest first. $open: a folder that is closed is opened first. When that is impossible, it is passed over. */
	private function inside( $path, $open = false ) {
		if ( $open && ! ( is_readable( $path ) && is_writable( $path ) ) ) { // phpcs:ignore
			$this->note_dir( $path );
			@chmod( $path, 0755 ); // phpcs:ignore
		}
		foreach ( array_diff( (array) @scandir( $path ), array( '.', '..', false ) ) as $f ) { // phpcs:ignore
			if ( is_dir( "$path/$f" ) && ! is_link( "$path/$f" ) ) {
				foreach ( $this->inside( "$path/$f", $open ) as $x ) {
					yield $x;
				}
			}
			yield "$path/$f";
		}
	}

	private function write( $path, $body ) {
		$old = is_file( $path );
		if ( $old && ! $this->keep_copy( $path ) ) {
			return false;
		}
		if ( ! $old ) {
			$this->log( array( 't' => 'new', 'p' => $this->rel( $path ) ) );
		}
		$ok = $this->fill( $path, $body );
		$this->fresh( $path );
		return $ok;
	}

	/** Writes a whole file, also a read-only one, or one of somebody else in a folder that is ours. When that is impossible, what was there stays. */
	private function fill( $path, $body ) {
		clearstatcache();
		$old  = is_file( $path ) ? @file_get_contents( $path ) : null; // phpcs:ignore
		$mode = null === $old ? 0644 : @fileperms( $path ) & 0777; // phpcs:ignore
		if ( null !== $old && ! is_writable( $path ) ) { // phpcs:ignore
			@chmod( $path, 0644 ); // phpcs:ignore
		}
		$ok = strlen( $body ) === @file_put_contents( $path, $body ); // phpcs:ignore
		if ( ! $ok && null !== $old && @unlink( $path ) ) { // phpcs:ignore -- a file that belongs to somebody else, in a folder that is ours
			$ok = strlen( $body ) === @file_put_contents( $path, $body ); // phpcs:ignore
		}
		if ( ! $ok && is_string( $old ) ) { // a full disk: half a program would stop the site, and the old one did fit
			@file_put_contents( $path, $old ); // phpcs:ignore
		} elseif ( ! $ok && null === $old ) {
			@unlink( $path ); // phpcs:ignore
		}
		@chmod( $path, $mode ); // phpcs:ignore
		return $ok;
	}

	/** The server must not go on using the old copy that it keeps in memory. */
	private function fresh( $path ) {
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $path, true ); // phpcs:ignore
		}
	}

	private function folder( $path ) {
		return is_dir( $path ) || @mkdir( $path, 0755, true ); // phpcs:ignore
	}

	private function forget_folder( $path ) {
		if ( ! is_dir( $path ) || is_link( $path ) ) {
			return;
		}
		foreach ( $this->inside( $path ) as $f ) {
			if ( is_file( $f ) && preg_match( '/\.(?:html?|gz|br|php|xml|json|meta)(?:_gzip)?$/i', $f ) ) {
				@unlink( $f ); // phpcs:ignore
			}
		}
	}

	private function switch_off( $name ) {
		foreach ( array( 'active_plugins' ) as $o ) {
			$on = $this->unpack( $this->option( $o ) );
			if ( ! is_array( $on ) ) {
				continue;
			}
			$new = array_values( array_filter( $on, function ( $p ) use ( $name ) {
				return $p !== $name && 0 !== strpos( (string) $p, $name . '/' );
			} ) );
			if ( count( $new ) !== count( $on ) ) {
				$this->set_option( $o, serialize( $new ) ); // phpcs:ignore
			}
		}
	}

	private function change( $table, $by, $id, array $new ) {
		$cols = array_keys( $new );
		$r    = $this->rows( 'SELECT `' . implode( '`,`', $cols ) . "` FROM `$table` WHERE `$by`=" . (int) $id );
		if ( ! $r ) {
			return false;
		}
		$this->log( array( 't' => 'cell', 'in' => $table, 'by' => $by, 'id' => (int) $id, 'old' => array_map( 'base64_encode', $r[0] ) ) );
		$set = array();
		foreach ( $new as $k => $v ) {
			$set[] = "`$k`=" . $this->q( $v );
		}
		return null !== $this->rows( "UPDATE `$table` SET " . implode( ',', $set ) . " WHERE `$by`=" . (int) $id );
	}

	private function set_option( $name, $value ) {
		$t  = $this->env['prefix'] . 'options';
		$id = $this->one( "SELECT option_id FROM `$t` WHERE option_name=" . $this->q( $name ) );
		return $id ? $this->change( $t, 'option_id', (int) $id, array( 'option_value' => $value ) ) : false;
	}

	/** The log without the lines that are done. The old one is replaced only when the new one is complete. */
	private function relog( $file, array $lines ) {
		$s = self::SHUT . implode( "\n", $lines ) . "\n";
		if ( strlen( $s ) !== @file_put_contents( $file . '.new.php', $s ) || ! @rename( $file . '.new.php', $file ) ) { // phpcs:ignore
			@unlink( $file . '.new.php' ); // phpcs:ignore
			file_put_contents( $file, $s ); // phpcs:ignore
		}
	}

	/** Without its line in the log, a change could not be put back: when the line cannot be written, the work stops there. */
	private function log( array $line ) {
		$f = $this->dir . 'log.php';
		foreach ( array( FILE_APPEND | LOCK_EX, FILE_APPEND ) as $how ) { // some servers cannot lock a file
			clearstatcache();
			$s = ( is_file( $f ) && filesize( $f ) ? '' : self::SHUT ) . json_encode( $this->exact( $line ), JSON_UNESCAPED_SLASHES ) . "\n";
			if ( strlen( $s ) === @file_put_contents( $f, $s, $how ) ) { // phpcs:ignore
				return;
			}
		}
		$this->halt();
	}

	/** No copy, no change. */
	private function halt() {
		$this->closed( false );
		throw new RuntimeException( 'VigilWP: nothing more was changed, because no copy could be kept. Is the disk full?' );
	}

	private function closed( $yes ) {
		$f = $this->root . '.maintenance';
		if ( $yes ) {
			@file_put_contents( $f, '<?php $upgrading = ' . time() . ';' ); // phpcs:ignore
		} elseif ( is_file( $f ) ) {
			@unlink( $f ); // phpcs:ignore
		}
	}

	private function random( $n, $plain = false ) {
		$set = $plain ? 'abcdefghijklmnopqrstuvwxyz0123456789' : 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#%^&*()-_=+[]{}|;:,.<>/?~';
		$s   = '';
		for ( $i = 0; $i < $n; $i++ ) {
			$s .= $set[ random_int( 0, strlen( $set ) - 1 ) ];
		}
		return $s;
	}
}
