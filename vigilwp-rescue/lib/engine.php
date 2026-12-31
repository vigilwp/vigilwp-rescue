<?php
/**
 * VigilWP Rescue: the engine.
 *
 * It never loads WordPress. While it works, nothing that a hacker planted in the site can run, hide or lie.
 * It compares files with the official originals, reads the database directly, works in small steps so that a small
 * server is never overloaded, and keeps a copy of everything it touches so that one click puts everything back.
 *
 * @license GPL-2.0-or-later
 */

require_once __DIR__ . '/judge.php';
require_once __DIR__ . '/fixes.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/package.php';

class VigilWP_Rescue_Engine {

	use VigilWP_Rescue_Fixes;

	const VERSION = '1.2.6';
	const SHUT    = VigilWP_Rescue_Session::SHUT; // first line of our private files: asked for from outside, they answer nothing
	const MOST    = 3145728; // more of one program is not read, and what was not read whole is never written back
	const RULES   = 262144; // the same for the rules of the web server
	const PHP     = '/\.(?:php\d?|phtml|phar|pht)$/i';
	const PACKED  = '/\.(?:log|zip|tar|t?gz|bz2|rar|7z|xz|sql|wpress)$/i'; // backups and journals can quote programs
	const OWN     = '/^(?:index|wp-(?:activate|blog-header|comments-post|config-sample|cron|links-opml|load|login|mail|settings|signup|trackback)|xmlrpc)\.php$/'; // WordPress's own programs in the first folder

	/** After a yes, every doubtful line goes, not only the certain ones. */
	const CAREFUL = array( 'least' => VigilWP_Rescue_Judge::ASK );

	/** What is said about the lines that guides teach to an owner who lost the password. */
	const GUIDE = array( 'makes_admin', 'changed', 'never_in_theme', 'never_in_plugin', 'secret_password', 'agency_maybe' );

	/** Rights that let a person take over a site. */
	const POWER = array( 'manage_options', 'install_plugins', 'activate_plugins', 'edit_plugins', 'edit_themes', 'edit_files', 'update_core' );

	/** Plugins that hosting companies start by themselves. A name alone proves nothing: their code is read too. */
	const HOSTS = '/^(?:wpengine|mu-plugin\.php|slt-force|force-strong|stop-long|wpe-|kinsta|gd-system|wp-paas|wpaas|endurance|bluehost|hostgator|sso\.php|pantheon|wpcomsh|sg-|siteground|hostinger|nexcess|liquidweb|cloudways|breeze|flywheel|pressable|0-worker\.php|wp-toolkit|wpmudev|wp-umbrella|burst_|elementor-safe-mode|health-check-trouble|wp-migrate-db|object-cache-pro|redis-cache|nginx-helper|pagely|pressidium|servebolt|dreamhost|ovh|infomaniak|o2switch|index\.php)/i';

	/** Paid plugins and themes that are not on WordPress.org: normal to find, impossible to compare. */
	const PAID = '/^(?:elementor-pro|advanced-custom-fields-pro|wp-rocket|gravityforms|gravityforms.*|sitepress-multilingual-cms|wpml-.*|js_composer|revslider|LayerSlider|woocommerce-.*|wp-all-import-pro|wp-all-export-pro|wordpress-seo-premium|seo-by-rank-math-pro|updraftplus-premium|bb-plugin|bb-theme.*|Divi.*|divi-.*|et-.*|monarch|bloom|avada.*|fusion-.*|oxygen|perfmatters|wpforms|mailpoet-premium|dokan-pro|essential-addons-elementor-pro|jet-.*|wp-mail-smtp-pro|learndash.*|sfwd-lms|memberpress|affiliate-wp|easy-digital-downloads-pro|ninja-forms-.*|facetwp|searchwp|admin-columns-pro|wp-smush-pro|wp-hummingbird-pro|vigilwp-.*|site-care|clavigil.*)$/i';

	private $env;
	private $dir;
	private $root;
	private $state;
	private $db;
	private $t0;
	private $budget = 5;
	private $now    = '';
	private $core;
	private $package;

	/**
	 * @param array  $env What the engine needs to know about the site.
	 * @param string $dir Private folder of this tool.
	 */
	public function __construct( array $env, $dir ) {
		$this->t0   = microtime( true );
		$this->env  = $env + array(
			'before'  => array(),
			'visible' => array(),
			'me'      => 0,
			'self'    => '',
			'config'  => '',
			'host'    => '',
			'locale'  => 'en_US',
			'content' => rtrim( $env['root'], '/\\' ) . '/wp-content',
		);
		$this->env += array(
			'plugins' => $this->env['content'] . '/plugins',
			'mu'      => $this->env['content'] . '/mu-plugins',
			'uploads' => $this->env['content'] . '/uploads',
			'themes'  => $this->env['content'] . '/themes',
		);
		$this->root = rtrim( str_replace( '\\', '/', $env['root'] ), '/' ) . '/';
		$this->dir  = rtrim( str_replace( '\\', '/', $dir ), '/' ) . '/';
		foreach ( array( 'c', 'q' ) as $d ) {
			if ( ! is_dir( $this->dir . $d ) ) {
				@mkdir( $this->dir . $d, 0700, true ); // phpcs:ignore
			}
		}
		if ( function_exists( 'ini_set' ) ) { // some hosts switch these two off, and PHP 8 then stops at the first word
			@ini_set( 'memory_limit', '256M' ); // phpcs:ignore -- the limit WordPress itself allows its administrators.
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore
		}
		if ( ! is_file( $this->dir . 'index.php' ) ) {
			@file_put_contents( $this->dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
			@file_put_contents( $this->dir . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore
			@file_put_contents( $this->dir . 'web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' ); // phpcs:ignore
		}
		VigilWP_Rescue_Judge::$home = preg_replace( '/^www\./', '', strtolower( (string) $this->env['host'] ) );
		$this->state = $this->load( 'state' );
		if ( ! $this->env['me'] && ! empty( $this->state['me'] ) ) { // the owner came back in through the door
			$this->env['me'] = $this->state['me'];
		}
		register_shutdown_function( array( $this, 'stumbled' ) );
	}

	/** If one file stops the program, the next step passes over it instead of stopping again. */
	public function stumbled() {
		$e = error_get_last();
		if ( '' !== $this->now && $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			$this->save( 'skip', array( $this->now => $this->mark( $this->now ) ) + $this->load( 'skip' ) );
		}
	}

	/** This file, as it is now, for this version of the tool. */
	private function mark( $path ) {
		return self::VERSION . ' ' . (int) @filesize( $path ) . ' ' . (int) @filemtime( $path ); // phpcs:ignore
	}

	/** Works for a few seconds, then says where it stands. */
	public function step( $job, $seconds = 5 ) {
		$this->budget = $seconds;
		if ( 'clean' === $job && ( ! empty( $this->state['half'] ) || $this->looking() ) ) { // the look before was not finished: nobody knows yet what is certain
			$this->state['job'] = 'scan';
			unset( $this->state['half'] );
			return array( 'done' => false ) + $this->step( 'scan', $seconds );
		}
		$tasks        = array(
			'scan'  => array( 'start', 'people', 'package', 'root', 'config', 'alone', 'core', 'strays', 'plugins', 'themes', 'uploads', 'folders', 'pages', 'settings', 'end' ),
			'clean' => array( 'start', 'each', 'after', 'end' ),
			'locks' => array( 'start', 'keys', 'people', 'end' ),
			'undo'  => array( 'start', 'each', 'end' ),
			'back'  => array( 'start', 'each', 'end' ), // the same, but only for the last cleaning
		);
		if ( ! isset( $tasks[ $job ] ) ) {
			return array( 'error' => 'job' );
		}
		if ( empty( $this->state['job'] ) || $this->state['job'] !== $job ) {
			$keep        = 'scan' === $job ? array_intersect_key( $this->state, array( 'me' => 1, 'last' => 1 ) ) : array_intersect_key( $this->state, array_flip( array( 'found', 'count', 'cases', 'notes', 'last', 'done_ids', 'spent', 'locked', 'me', 'topic' ) ) );
			$this->state = $keep + array(
				'found' => array(),
				'count' => array(),
				'cases' => array(),
				'notes' => array(),
			);
			$this->state = array_merge( $this->state, array( 'job' => $job, 'todo' => $tasks[ $job ], 'all' => count( $tasks[ $job ] ), 'cur' => array(), 'took' => 0, 'walk' => array(), 'failed' => array() ) );
		}
		while ( $this->state['todo'] && $this->left() > 0 ) {
			$task = $job . '_' . $this->state['todo'][0];
			try {
				$ok = $this->$task();
			} catch ( RuntimeException $e ) { // only halt() stops like this: no copy, no change
				$this->save( 'state', $this->state ); // what is done is done
				return array( 'error' => 'disk' );
			}
			if ( $ok ) {
				array_shift( $this->state['todo'] );
				$this->state['cur']  = array();
				$this->state['walk'] = array();
				if ( 'scan' !== $job ) { // if the server stops us now, the next request goes on from here
					$this->save( 'state', $this->state );
				}
			}
		}
		$this->now            = '';
		$this->state['took'] += microtime( true ) - $this->t0;
		if ( 'clean' === $job ) { // every cleaning since the last look
			$this->state['spent'] = ( isset( $this->state['spent'] ) ? $this->state['spent'] : 0 ) + microtime( true ) - $this->t0;
		} elseif ( 'undo' === $job ) {
			unset( $this->state['spent'], $this->state['locked'] );
		} elseif ( 'locks' === $job && ! $this->state['todo'] ) {
			$this->state['locked'] = 1;
		}
		if ( ! $this->save( 'state', $this->state ) ) { // without it, the next request would begin again, and again
			return array( 'error' => 'disk' );
		}
		return $this->report();
	}

	/** The next step starts its job from the beginning. */
	public function begin() {
		if ( $this->looking() ) {
			$this->state['half'] = 1;
		}
		$this->state['job'] = '';
	}

	/** Is a look under way? */
	private function looking() {
		return ! empty( $this->state['todo'] ) && isset( $this->state['job'] ) && 'scan' === $this->state['job'];
	}

	/** What the screen needs to know. */
	public function report() {
		$s    = $this->state;
		$done = empty( $s['todo'] );
		$some = ! $done && isset( $s['cur']['share'] ) ? $s['cur']['share'] : 0; // how much of a long reading is behind us
		return array(
			'job'    => isset( $s['job'] ) ? $s['job'] : '',
			'done'   => $done,
			'at'     => $done ? '' : $s['todo'][0],
			'part'   => isset( $s['all'] ) ? round( ( $s['all'] - count( $s['todo'] ) + $some ) / $s['all'], 2 ) : 0,
			'share'  => $some,
			'took'   => round( isset( $s['took'] ) ? $s['took'] : 0, 1 ),
			'spent'  => max( 0.1, round( isset( $s['spent'] ) ? $s['spent'] : 0, 1 ) ),
			'locked' => ! empty( $s['locked'] ),
			'count'  => isset( $s['count'] ) ? $s['count'] : array(),
			'found'  => $done && isset( $s['found'] ) ? $s['found'] : array(),
			'cases'  => $done && isset( $s['cases'] ) ? $s['cases'] : array(),
			'notes'  => isset( $s['notes'] ) ? $s['notes'] : array(),
			'failed' => isset( $s['failed'] ) ? $s['failed'] : array(),
			'undo'   => is_file( $this->dir . 'log.php' ),
			'door'   => ! empty( $this->env['door'] ),
		);
	}

	/** Where the site says it lives. Two empty words mean that its database does not answer. */
	public function addresses() {
		return array( (string) $this->option( 'home' ), (string) $this->option( 'siteurl' ) );
	}

	/** The owner's answers: finding number => true (take it out) or false (keep it). */
	public function answers( array $answers ) {
		if ( empty( $this->state['found'] ) ) {
			return;
		}
		foreach ( $this->state['found'] as &$f ) {
			if ( array_key_exists( $f['id'], $answers ) ) {
				$f['d'] = $answers[ $f['id'] ] ? 1 : 0;
			}
		}
		unset( $f );
		$this->save( 'state', $this->state );
	}

	/** Lets the owner keep some of the pages of a group. */
	public function keep_pages( array $ids ) {
		foreach ( $this->state['found'] as &$f ) {
			if ( 'pages' === $f['k'] ) {
				$f['x']['ids'] = array_values( array_diff( $f['x']['ids'], array_map( 'intval', $ids ) ) );
			}
		}
		unset( $f );
		$this->save( 'state', $this->state );
	}

	/* ------------------------------------------------------------------ the search */

	private function scan_start() {
		$chief = ''; // who started all the others
		foreach ( (array) $this->env['before'] as $f ) {
			$f     = str_replace( '\\', '/', $f );
			$guard = $this->is_guard( $f );
			if ( $guard || '' !== $chief && $this->started_by( $f, $chief ) ) {
				$chief = $guard ? $f : $chief;
				continue;
			}
			$chief = '' === $chief ? $f : $chief;
			$sure  = $this->first( $f );
			if ( 0 !== strpos( $f, $this->root ) && $this->calm( $f ) ) { // calm and outside the site: it belongs to the host
				continue;
			}
			$this->find( 'rules', 'file', $sure, $this->rel( $f ), array( 'runs_first' ), $this->facts( $f ) );
		}
		if ( ! function_exists( 'token_get_all' ) ) {
			$this->note( 'no_tokenizer' );
		}
		if ( isset( $this->env['visible']['mustuse'] ) && ! $this->env['visible']['mustuse'] ) {
			$this->note( 'hides_mustuse' );
		}
		return true;
	}

	/** Who holds the keys, straight from the database. */
	private function scan_people() {
		$p      = $this->env['prefix'];
		$users  = $this->env['base_prefix'] . 'users';
		$meta   = $this->env['base_prefix'] . 'usermeta';
		$roles  = $this->unpack( $this->option( $p . 'user_roles' ) );
		$strong = array( 'administrator' );
		foreach ( is_array( $roles ) ? $roles : array() as $role => $r ) {
			$has = array_intersect( self::POWER, array_keys( array_filter( isset( $r['capabilities'] ) ? (array) $r['capabilities'] : array() ) ) );
			if ( ! $has || 'administrator' === $role ) {
				continue;
			}
			if ( in_array( $role, array( 'subscriber', 'customer', 'contributor', 'pending' ), true ) ) {
				$free = '1' === (string) $this->option( 'users_can_register' ) && $role === $this->option( 'default_role' ) || in_array( $role, array( 'customer', 'subscriber' ), true ); // who signs up, or buys something, gets it
				$this->find( 'people', 'role', $free ? 2 : 1, $role, array( 'role_upgraded' ), array( 'caps' => array_values( $has ) ) );
			}
			$strong[] = $role;
		}
		$like = array();
		foreach ( array_merge( $strong, self::POWER ) as $word ) {
			$like[] = "meta_value LIKE '%\"" . $this->esc( $word ) . "\"%'";
		}
		$list = $this->rows( "SELECT user_id, meta_value FROM `$meta` WHERE meta_key=" . $this->q( $p . 'capabilities' ) . " AND (" . implode( ' OR ', $like ) . ') ORDER BY user_id LIMIT 500' );
		if ( null === $list ) {
			$this->note( 'no_database' );
			return true;
		}
		$people = array();
		foreach ( $list as $row ) {
			$caps = array_keys( array_filter( (array) $this->unpack( $row['meta_value'] ) ) );
			if ( array_intersect( $caps, $strong ) || array_intersect( $caps, self::POWER ) ) {
				$people[ (int) $row['user_id'] ] = $caps;
			}
		}
		$born  = strtotime( (string) $this->one( "SELECT user_registered FROM `$users` ORDER BY ID LIMIT 1" ) . ' UTC' );
		$seen  = isset( $this->env['visible']['admins'] ) ? array_map( 'intval', (array) $this->env['visible']['admins'] ) : null;
		$rows  = $people ? $this->rows( "SELECT ID, user_login, user_email, user_registered, display_name FROM `$users` WHERE ID IN (" . implode( ',', array_keys( $people ) ) . ') ORDER BY ID' ) : array();
		$times = array();
		foreach ( $rows as $u ) {
			$times[ $u['ID'] ] = strtotime( $u['user_registered'] . ' UTC' );
		}
		$held = $this->held();
		foreach ( $rows as $u ) {
			$id    = (int) $u['ID'];
			$me    = $id === (int) $this->env['me'];
			$why   = array();
			$login = strtolower( $u['user_login'] );
			$mail  = strtolower( $u['user_email'] );
			$info  = array();
			foreach ( $this->rows( "SELECT meta_key, SUBSTR(meta_value,1,200) v FROM `$meta` WHERE user_id=$id AND meta_key IN ('first_name','session_tokens','_application_passwords')" ) as $m ) {
				$info[ $m['meta_key'] ] = $m['v'];
			}
			$posts = (int) $this->one( "SELECT COUNT(*) FROM `{$p}posts` WHERE post_author=$id AND post_status='publish'" );
			// Written by hand: a site gives its numbers in order, so an account cannot be older than the one before it.
			$prior = $id > 1 ? strtotime( (string) $this->one( "SELECT MAX(user_registered) FROM `$users` WHERE ID<$id" ) . ' UTC' ) : 0;
			if ( null !== $seen && ! in_array( $id, $seen, true ) && in_array( 'administrator', $people[ $id ], true ) ) {
				$why[] = 'hidden_from_you';
			}
			if ( $prior && $times[ $id ] > 0 && $times[ $id ] < $prior - 86400 ) { // "0000-00-00" is what the database writes when nobody gives a date
				$why[] = 'false_date';
			}
			if ( preg_match( '/@(?:wordpress\.org|wp-mail\.org|site-admin\.net|example\.(?:com|org|net)|localhost|[^@]+\.(?:invalid|local|test))$/', $mail ) ) {
				$why[] = 'false_mail';
			}
			if ( preg_match( '/^[a-z]{6,9}$/', $login ) && preg_match( '/^' . preg_quote( $login, '/' ) . '\d{2}@(?:gmail|outlook|yahoo|icloud)\.com$/', $mail ) ) {
				$why[] = 'robot_name';
			}
			if ( preg_match( '/^(?:handler|support|maintenance|backup|repair|service|system|sysadmin|updater?|cron|cache)\d*$|^sys[_\-.](?:maint|admin|support|backup|update|check|cron|user)\w*$|^(?:wp|wordpress|wc|woo)[_\-.]?(?:support|update|admin|sys|cache|security|backup|user|core|cron|telemetry|service|maint|system)[\w\-.]*$/', $login ) ) {
				$why[] = 'service_name';
			}
			foreach ( $times as $other => $t ) {
				if ( $other !== $id && $t && abs( $t - $times[ $id ] ) < 120 && abs( $t - $born ) > 172800 ) { // not the day the site was born
					$why[] = 'same_minute';
					break;
				}
			}
			$case = $this->case_user( $login, $mail );
			if ( ! $case && isset( $held[ $id ] ) ) {
				if ( preg_match( '/^sys[_\-.]\w+$/', $login ) && ( preg_match( '/@(?:local\.com|localhost\.local)$/', $mail ) || in_array( 'hidden_from_you', $why, true ) ) ) { // the technician of a school is called "sys.tech" too
					$case = $held[ $id ];
				} else {
					$why[] = 'names_family'; // an old number, which may be somebody else's today
				}
			}
			if ( 'kubio' === $case && preg_match( '/@example\.com$/', $mail ) && ! in_array( 'hidden_from_you', $why, true ) ) { // guides and trainers write such an address too: see connect()
				$case  = null;
				$why[] = 'names_family';
			}
			if ( $case ) {
				$this->hit( $case );
				$why[] = 'known_family';
			}
			// Real people have odd names, developers use invented addresses and agencies hide their own account: a clue is a question.
			// Certain: the exact account of a known attack, or a hidden one with an address that nobody can have. See connect() for the rest.
			$sure = $case || in_array( 'hidden_from_you', $why, true ) && preg_match( '/@(?:wordpress\.org|wp-mail\.org|site-admin\.net)$/', $mail );
			$x = array( 'uid' => $id, 'mail' => $u['user_email'], 'since' => $u['user_registered'], 'posts' => $posts, 'apps' => ! empty( $info['_application_passwords'] ) && 'a:0:{}' !== $info['_application_passwords'] );
			$this->find( 'people', $me ? 'me' : 'user', $me ? 0 : ( $sure ? 2 : 1 ), $u['user_login'], $me ? array() : $why, $x );
		}
		$this->state['count']['people'] = count( $rows );
		return true;
	}

	/** Some attacks write down the number of the account they made: number => attack. The first account is the owner's. */
	private function held() {
		$held = array();
		foreach ( $this->cases() as $case => $x ) {
			$number = isset( $x['holds'] ) ? (string) $this->option( $x['holds'] ) : '';
			if ( ctype_digit( $number ) && (int) $number > 1 ) {
				$held[ (int) $number ] = $case;
			}
		}
		return $held;
	}

	/** Loose files beside WordPress. */
	/** The folder that visitors reach first, when WordPress lives in a folder of its own ("" when it is the same one). */
	private function web() {
		if ( ! isset( $this->state['web'] ) ) {
			$this->state['web'] = '';
			$url                = isset( $this->env['urls'] ) ? $this->env['urls'] : array( $this->option( 'home' ), $this->option( 'siteurl' ) );
			$home               = rtrim( (string) parse_url( (string) $url[0], PHP_URL_PATH ), '/' ); // phpcs:ignore
			$site               = rtrim( (string) parse_url( (string) $url[1], PHP_URL_PATH ), '/' ); // phpcs:ignore
			$more               = '' === $home || 0 === strpos( $site . '/', $home . '/' ) ? substr( $site, strlen( $home ) ) : '';
			$root               = rtrim( $this->root, '/' );
			if ( '' !== $more && substr( $root, -strlen( $more ) ) === $more ) {
				$web                = substr( $root, 0, -strlen( $more ) );
				$this->state['web'] = '' !== $web && is_dir( $web ) ? $web : '';
			}
		}
		return $this->state['web'];
	}

	private function scan_root() {
		$sums = $this->core();
		if ( ! $sums && empty( $this->state['cur']['again'] ) ) { // the network may only have coughed: one more try, in the next request
			$this->state['cur']['again'] = 1;
			$this->budget                = 0;
			return false;
		}
		$this->look_beside( rtrim( $this->root, '/' ), $sums );
		if ( '' !== $this->web() ) {
			$this->look_beside( $this->web(), array() );
		}
		return true;
	}

	/** The files that lie in the open, in the first folder of the site. */
	private function look_beside( $top, $sums ) {
		foreach ( (array) @scandir( $top ) as $f ) { // phpcs:ignore
			$path = $top . '/' . $f;
			if ( ! is_file( $path ) || is_link( $path ) || isset( $sums[ $f ] ) || 'wp-config.php' === $f || $this->skipped( $path ) ) {
				continue;
			}
			$this->count( 'files' );
			if ( preg_match( '/^\.?(?:user|php)\.ini$|^\.htaccess$/', $f ) ) {
				$this->look_rules( $path );
				continue;
			}
			if ( preg_match( self::PACKED, $f ) ) {
				continue;
			}
			$code = $this->read( $path, 524288 );
			if ( preg_match( self::PHP, $f ) || preg_match( '/<\?php|<\?=/', substr( $code, 0, 4096 ) ) ) {
				if ( $this->is_guard( $path ) || $this->idle( 'root', $f, $code ) ) {
					continue;
				}
				list( $score, $why ) = VigilWP_Rescue_Judge::code( $code );
				$home = rtrim( $this->root, '/' ) === $top;
				if ( 'index.php' === $f && ! $sums && ( $home || preg_match( '/wp-blog-header\.php/', $code ) ) ) { // the small door that leads to WordPress
					if ( $score >= VigilWP_Rescue_Judge::ASK ) {
						$this->find( 'root', 'original', $score >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $this->rel( $path ), $why, array( 'from' => 'door' ) + $this->facts( $path, $code ) );
					}
					continue;
				}
				if ( ! $sums && $home && preg_match( self::OWN, $f ) ) { // no official list today: WordPress does not start without this file, so it is repaired, never taken away
					if ( $score >= VigilWP_Rescue_Judge::ASK ) {
						$this->find( 'core', null !== VigilWP_Rescue_Judge::cut( $code ) ? 'cut' : 'original', $score >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $this->rel( $path ), $why, array( 'from' => 'core' ) + $this->facts( $path, $code ) );
					}
					continue;
				}
				if ( $score < VigilWP_Rescue_Judge::ASK && preg_match( self::PHP, $f ) && $this->only_a_door( $path, $code, 'root' ) ) {
					continue;
				}
				if ( ! preg_match( self::PHP, $f ) ) {
					$score += 60;
					$why[]  = 'disguised';
				}
				if ( preg_match( '/^wp-config[\w\-.]*$/', $f ) ) {
					$why[] = 'config_copy';
				} elseif ( preg_match( '/phpinfo\s*\(/i', $code ) || preg_match( '/^(?:adminer|installer|phpinfo|info|test|searchreplacedb|emergency)/i', $f ) ) {
					$why[] = 'left_tool';
				}
				$calm = array( 'config_copy' ) === $why; // a copy that nobody can read from outside
				$this->find( 'root', 'file', $score >= VigilWP_Rescue_Judge::SURE ? 2 : ( $calm ? 0 : 1 ), $this->rel( $path ), $why ? $why : array( 'unknown' ), $this->facts( $path, $code ) );
			} elseif ( preg_match( '/^(?:index|default|home)\.html?$/i', $f ) ) {
				$bad = preg_match( '/hacked\s+by|pwned|owned\s+by/i', $code );
				$this->find( 'root', 'file', $bad ? 2 : 1, $this->rel( $path ), array( $bad ? 'known_family' : 'replaces_home' ), $this->facts( $path, $code ) );
			} elseif ( preg_match( '/^wp-config.*(?:bak|old|save|orig|txt|~|swp)$/i', $f ) ) {
				$this->find( 'root', 'file', 1, $this->rel( $path ), array( 'config_copy' ), $this->facts( $path ) );
			}
		}
	}

	private function scan_config() {
		$path = $this->env['config'] ? $this->env['config'] : $this->root . 'wp-config.php';
		if ( ! is_file( $path ) ) {
			return true;
		}
		$code                = $this->read( $path );
		list( $score, $why ) = VigilWP_Rescue_Judge::code( $code );
		if ( $score >= VigilWP_Rescue_Judge::ASK ) {
			$sure = 'cut' === $this->how( $code, true );
			$this->find( 'config', 'cut', $sure ? 2 : 1, $this->rel( $path ), $why, ( $sure ? array() : self::CAREFUL ) + $this->facts( $path ) );
		}
		return true;
	}

	/** Programs that start by themselves, without appearing among the plugins. */
	private function scan_alone() {
		$mu = $this->env['mu'];
		$go = $this->walk( 'mu', $mu, function ( $path, $name ) {
			if ( ! preg_match( self::PHP, $name ) && ! $this->carries_php( $path ) ) {
				return;
			}
			$code = $this->read( $path );
			if ( $this->idle( 'mu', $name, $code ) || $this->quotes( $path, $code ) ) {
				return;
			}
			list( $score, $why ) = $this->judge( 'mu', $name, $code );
			$in   = $this->rel( $path );
			$part = explode( '/', substr( str_replace( '\\', '/', $path ), strlen( str_replace( '\\', '/', $this->env['mu'] ) ) + 1 ) );
			if ( $score < VigilWP_Rescue_Judge::ASK && ( preg_match( self::HOSTS, $part[0] ) || count( $part ) > 1 || $this->only_a_door( $path, $code, 'alone' ) ) ) {
				return;
			}
			$this->twin( $code, $score );
			$this->find( 'alone', 'file', $this->sure( $score, $why ) ? 2 : 1, $in, $why ? $why : array( 'starts_alone' ), $this->facts( $path, $code ) );
		} );
		if ( ! $go ) {
			return false;
		}
		foreach ( (array) @scandir( $this->env['content'] ) as $f ) { // phpcs:ignore
			$path = $this->env['content'] . '/' . $f;
			if ( ! is_file( $path ) || is_link( $path ) ) {
				continue;
			}
			if ( '.htaccess' === $f || '.user.ini' === $f ) {
				$this->look_rules( $path );
				continue;
			}
			if ( ! preg_match( self::PHP, $f ) && ! $this->carries_php( $path ) ) {
				continue;
			}
			$code = $this->read( $path );
			if ( $this->idle( 'alone', $f, $code ) || $this->quotes( $path, $code ) || $this->is_guard( $path ) ) {
				continue;
			}
			list( $score, $why ) = $this->judge( 'alone', $f, $code );
			if ( $score < VigilWP_Rescue_Judge::ASK && $this->only_a_door( $path, $code, 'alone' ) ) {
				continue;
			}
			$dropin              = preg_match( '/^(?:advanced-cache|object-cache|db|db-error|install|maintenance|php-error|fatal-error-handler|sunrise|blog-deleted|blog-inactive|blog-suspended|wp-cache-config)\.php$/', $f );
			if ( $score >= VigilWP_Rescue_Judge::ASK || ! $dropin ) {
				$this->twin( $code, $score );
				$this->find( 'alone', 'file', $this->sure( $score, $why ) ? 2 : 1, $this->rel( $path ), $why ? $why : array( 'unknown' ), $this->facts( $path, $code ) );
			}
		}
		return true;
	}

	/** WordPress itself: every file against the official list of this version. */
	private function scan_core() {
		$sums = $this->core();
		if ( ! $sums ) {
			$this->note( 'no_core_list' );
			return true;
		}
		if ( ! $this->package() ) { // a difference is still a proof, but "the same" is less sure
			$this->note( 'old_list' );
		}
		$names = array_keys( $sums );
		for ( $i = isset( $this->state['cur']['i'] ) ? $this->state['cur']['i'] : 0, $n = count( $names ); $i < $n; $i++ ) {
			if ( 0 === $i % 40 && $this->left() <= 0 ) {
				$this->state['cur']['i'] = $i;
				return false;
			}
			$rel = $names[ $i ];
			if ( 0 === strpos( $rel, 'wp-content/' ) || ! is_file( $this->root . $rel ) ) {
				continue;
			}
			$this->count( 'files' );
			$this->count( 'compared' );
			if ( ! self::official( $this->root . $rel, array( $sums[ $rel ] ), true ) && ! self::official( str_replace( "\r\n", "\n", $this->read( $this->root . $rel ) ), array( $sums[ $rel ] ) ) && ! preg_match( '/^(?:readme\.html|license\.txt|licence\.txt|wp-config-sample\.php)$/', $rel ) ) { // phpcs:ignore
				$this->find( 'core', 'original', 2, $rel, array( 'core_changed' ), array( 'from' => 'core' ) + $this->facts( $this->root . $rel ) );
			}
		}
		return true;
	}

	/** Files that WordPress never had, inside its own folders. */
	private function scan_strays() {
		$sums = $this->core();
		if ( ! $sums ) {
			return true;
		}
		static $old = null;
		if ( null === $old ) {
			preg_match_all( "/'(wp-(?:admin|includes)\\/[^']+)'/", $this->read( $this->root . 'wp-admin/includes/update-core.php' ), $m );
			$old = array_flip( $m[1] );
		}
		foreach ( array( 'wp-admin', 'wp-includes' ) as $top ) {
			$go = $this->walk( $top, $this->root . $top, function ( $path, $name ) use ( $sums, $old ) {
				$rel = $this->rel( $path );
				if ( isset( $sums[ $rel ] ) ) {
					return;
				}
				$this->count( 'files' );
				if ( '.htaccess' === $name || '.user.ini' === $name || 'php.ini' === $name ) {
					$this->look_rules( $path );
					return;
				}
				$kit = $this->case_match( 'inside', $rel );
				if ( $kit ) { // the whole program of a known attack: its pages and scripts too
					$this->hit( $kit );
					$this->find( 'core', 'file', 2, $rel, array( 'known_family', 'never_in_wordpress' ), $this->facts( $path, $this->read( $path ) ) );
					return;
				}
				$php = preg_match( self::PHP, $name );
				if ( ! $php && ! $this->carries_php( $path ) ) {
					return;
				}
				$code = $this->read( $path );
				if ( VigilWP_Rescue_Judge::is_silent( $code ) || $this->quotes( $path, $code ) ) {
					return;
				}
				list( $score, $why ) = VigilWP_Rescue_Judge::code( $code );
				foreach ( array_keys( $old ) as $gone ) { // left behind by an old update: harmless
					if ( $score < VigilWP_Rescue_Judge::ASK && 0 === strpos( $rel, $gone ) ) {
						return;
					}
				}
				$why[] = $php ? 'never_in_wordpress' : 'disguised';
				$this->find( 'core', 'file', $score >= VigilWP_Rescue_Judge::ASK || ! $php ? 2 : 1, $rel, $why, $this->facts( $path, $code ) );
			} );
			if ( ! $go ) {
				return false;
			}
		}
		return true;
	}

	private function scan_plugins() {
		$c = &$this->state['cur'];
		if ( ! isset( $c['list'] ) ) {
			$c = array( 'list' => array(), 'i' => 0 );
			foreach ( (array) @scandir( $this->env['plugins'] ) as $d ) { // phpcs:ignore
				if ( '.' !== $d[0] || ( '.' !== $d && '..' !== $d && ( is_dir( $this->env['plugins'] . '/' . $d ) || preg_match( '/php|^\.htaccess$/i', $d ) ) ) ) {
					$c['list'][] = $d;
				}
			}
			$urls = array();
			foreach ( $c['list'] as $d ) {
				$h = is_dir( $this->env['plugins'] . '/' . $d ) ? $this->header( $this->env['plugins'] . '/' . $d ) : null;
				if ( $h && '' !== $h['version'] ) {
					$urls[] = $this->sums_url( $d, $h['version'] );
				}
			}
			$this->fetch( $urls );
			return false;
		}
		while ( $c['i'] < count( $c['list'] ) ) {
			if ( $this->left() <= 0 || ! $this->look_plugin( $c['list'][ $c['i'] ] ) ) {
				return false;
			}
			$c['i']++;
			unset( $c['p'] );
		}
		return true;
	}

	/** One plugin: against its official copy when there is one, by reading it otherwise. */
	private function look_plugin( $name ) {
		$c    = &$this->state['cur'];
		$path = $this->env['plugins'] . '/' . $name;
		if ( '' !== $this->env['self'] && str_replace( '\\', '/', $path ) === $this->env['self'] ) {
			return true;
		}
		if ( is_link( $path ) ) {
			return true;
		}
		if ( is_file( $path ) ) {
			if ( '.htaccess' === $name ) {
				$this->look_rules( $path );
			} elseif ( preg_match( self::PHP, $name ) || $this->carries_php( $path ) ) {
				$code = $this->read( $path );
				if ( ! VigilWP_Rescue_Judge::is_silent( $code ) && ! ( 'hello.php' === $name && strlen( $code ) < 4000 && false !== strpos( $code, 'hello_dolly' ) ) ) {
					list( $score, $why ) = VigilWP_Rescue_Judge::code( $code );
					$hidden              = preg_match( self::PHP, $name ) && $this->unlisted( $name );
					if ( ! $why && ! $hidden && $this->quotes( $path, $code ) ) {
						return true;
					}
					$this->find( 'plugins', 'plugin', $this->proven( $score, $why, $hidden ) ? 2 : 1, $name, $hidden ? array_merge( $why, array( 'hidden_from_you' ) ) : ( $why ? $why : array( 'unknown' ) ), array( 'title' => $this->title( $code, $name ) ) + $this->facts( $path, $code ) );
				}
			}
			return true;
		}
		if ( ! isset( $c['p'] ) ) {
			$h    = $this->header( $path );
			$sums = null;
			$here = 'unknown';
			if ( $h && '' !== $h['version'] ) {
				$sums = json_decode( (string) $this->get( $this->sums_url( $name, $h['version'] ) ), true );
				$sums = empty( $sums['files'] ) ? null : $sums['files'];
			}
			if ( ! $sums ) {
				$info = $this->get( 'https://api.wordpress.org/plugins/info/1.0/' . rawurlencode( $name ) . '.json' );
				$here = false === $info ? 'offline' : ( $info && preg_match( '/"slug":"/', $info ) ? 'other_version' : 'unknown' );
			}
			foreach ( $sums && ! empty( $this->state['twins'] ) ? $sums : array() as $in => $x ) {
				foreach ( preg_match( self::PHP, $in ) ? self::prints( $x ) : array() as $print ) {
					if ( isset( $this->state['twins'][ 'm' . $print ] ) ) {
						$this->state['twins'][ 'm' . $print ] = 1; // the plugin itself put this copy there
					}
				}
			}
			$c['p'] = array( 'h' => $h, 'same' => $sums ? 1 : 0, 'here' => $here, 'n' => 0, 'worst' => 0, 'why' => array(), 'bad' => array(), 'at' => '', 'case' => null );
			$this->count( 'plugins' );
			$case = $this->case_plugin( $name, $h ? $h['name'] : '' );
			if ( $case && ! $sums ) {
				$all = $this->cases();
				if ( empty( $all[ $case ]['names'] ) ) {
					$this->hit( $case );
					$c['p']['worst'] = 200;
					$c['p']['why'][] = 'known_family';
				} else {
					$c['p']['case']  = $case;
					$c['p']['why'][] = 'known_name';
				}
			}
			if ( $h && '' !== $h['version'] ) {
				$this->exposed( $name, $h['version'], $h['name'] );
			}
		}
		$p = &$c['p'];
		$sums = null;
		if ( $p['same'] ) {
			$sums = json_decode( (string) $this->get( $this->sums_url( $name, $p['h']['version'] ) ), true );
			$sums = $sums['files'];
		}
		$go = $this->walk( 'plugin/' . $name, $path, function ( $file, $base ) use ( &$p, $sums, $path, $name ) {
			$this->count( 'files' );
			$in = substr( str_replace( '\\', '/', $file ), strlen( str_replace( '\\', '/', $path ) ) + 1 );
			if ( '.htaccess' === $base || '.user.ini' === $base ) {
				if ( ! isset( $sums[ $in ] ) ) {
					$this->look_rules( $file );
				}
				return;
			}
			$php = preg_match( self::PHP, $base );
			if ( $sums ) {
				if ( isset( $sums[ $in ] ) ) {
					$this->count( 'compared' );
					if ( ! preg_match( '/\.(?:php\d?|js|phtml)$/i', $base ) || self::official( $file, self::prints( $sums[ $in ] ), true ) ) {
						return;
					}
					$this->look_changed( 'plugins', $file, array( 'from' => 'plugin', 'slug' => $name, 'version' => $p['h']['version'], 'in' => $in ), self::prints( $sums[ $in ] ) );
					return;
				}
				if ( ! $php && ! $this->carries_php( $file ) ) {
					return;
				}
				$code = $this->read( $file );
				if ( $this->idle( 'strays', $base, $code ) || $this->quotes( $file, $code ) || preg_match( '/\.l10n\.php$/', $base ) && preg_match( '/^<\?php\s*return\s*[\[a]/', $code ) ) {
					return;
				}
				list( $score, $why ) = $this->judge( 'strays', $base, $code );
				$why[]               = $php ? 'never_in_plugin' : 'disguised';
				$this->find( 'plugins', 'file', $this->sure( $score, $why ) || $this->poses( $base ) ? 2 : 1, $this->rel( $file ), $why, array( 'title' => $p['h']['name'] ) + $this->facts( $file, $code ) );
				return;
			}
			if ( ! $php && ! $this->carries_php( $file ) ) {
				return;
			}
			$p['n']++;
			$code = $this->read( $file );
			list( $score, $why ) = $this->judge( 'files', $base, $code );
			if ( $score > $p['worst'] ) {
				$p['worst'] = $score;
				$p['at']    = $in;
			}
			if ( $score >= VigilWP_Rescue_Judge::ASK ) {
				$p['why'] = array_values( array_unique( array_merge( $p['why'], $why ) ) );
				if ( $score >= VigilWP_Rescue_Judge::SURE && count( $p['bad'] ) < 200 ) {
					$p['bad'][] = $in;
				}
			}
		} );
		if ( ! $go ) {
			return false;
		}
		if ( $p['same'] ) {
			return true;
		}
		$hidden = $p['h'] && $this->unlisted( $name . '/' . $p['h']['file'] );
		$paid   = $p['h'] && preg_match( self::PAID, $name ) && ! preg_match( '/-\d{1,3}$/', $name ); // fakes borrow the name of a paid plugin and add a number: divi-builder-54
		$x      = array( 'title' => $p['h'] ? $p['h']['name'] : $name, 'version' => $p['h'] ? $p['h']['version'] : '', 'files' => $p['n'], 'here' => $p['here'], 'at' => $p['at'], 'on' => $this->active( $name ) ) + $this->facts( $p['at'] ? $path . '/' . $p['at'] : $path );
		$why    = $p['why'];
		if ( $hidden ) {
			$why[] = 'hidden_from_you';
		}
		if ( ! $p['n'] ) {
			return true; // a folder without a single program
		}
		if ( $p['case'] && $p['worst'] >= VigilWP_Rescue_Judge::ASK && array_diff( $why, array( 'known_name', 'names_family', 'hides_person', 'hides_plugin', 'hidden_from_you' ), ! $hidden && ! array_intersect( array( 'hides_person', 'hides_plugin' ), $why ) ? array( 'visitors_only' ) : array() ) ) { // the name of a known fake, and a program that behaves like one
			$this->hit( $p['case'] );
			$p['worst'] = 200;
		}
		if ( $this->proven( $p['worst'], $why, $hidden ) ) {
			if ( $p['worst'] < 200 && ! $hidden && $p['bad'] && count( $p['bad'] ) <= 5 ) {
				$cuts = array();
				foreach ( $p['bad'] as $in ) {
					$code = $this->read( $path . '/' . $in );
					if ( $this->remains( $code, VigilWP_Rescue_Judge::cut( $code ) ) ) {
						$cuts[] = array( 'cut', 2, $in, array() );
					} elseif ( $p['h'] && ( $p['n'] > 3 && count( $p['bad'] ) * 3 <= $p['n'] || ! function_exists( 'token_get_all' ) ) ) { // mostly honest: the owner decides
						$how    = $this->how( $code, true );
						$cuts[] = array( 'file' === $how ? 'file' : 'cut', 1, $in, 'careful' === $how ? self::CAREFUL : array() );
					}
				}
				if ( count( $cuts ) === count( $p['bad'] ) ) {
					foreach ( $cuts as $c2 ) {
						$this->find( 'plugins', $c2[0], $c2[1], $this->rel( $path . '/' . $c2[2] ), $why, $c2[3] + $x );
					}
					if ( ! $paid ) {
						$this->find( 'plugins', 'plugin', 1, $name, array( 'not_public' ), $x );
					}
					return true;
				}
			}
			$this->find( 'plugins', 'plugin', 2, $name, $why, $x );
		} elseif ( ! $p['h'] ) {
			$this->find( 'plugins', 'plugin', 1, $name, array_merge( $why, array( 'not_a_plugin' ) ), $x );
		} else {
			$this->find( 'plugins', 'plugin', ( $paid || 'offline' === $p['here'] ) && ! $hidden && $p['worst'] < VigilWP_Rescue_Judge::ASK ? 0 : 1, $name, $why ? $why : array( 'other_version' === $p['here'] ? 'other_version' : ( 'offline' === $p['here'] ? 'offline' : 'not_public' ) ), $x );
		}
		return true;
	}

	private function scan_themes() {
		$c = &$this->state['cur'];
		if ( ! isset( $c['list'] ) ) {
			$c = array( 'list' => array(), 'i' => 0 );
			foreach ( (array) @scandir( $this->env['themes'] ) as $d ) { // phpcs:ignore
				if ( '.' !== $d && '..' !== $d ) {
					$c['list'][] = $d;
				}
			}
		}
		while ( $c['i'] < count( $c['list'] ) ) {
			$name = $c['list'][ $c['i'] ];
			$path = $this->env['themes'] . '/' . $name;
			if ( $this->left() <= 0 ) {
				return false;
			}
			if ( is_file( $path ) ) {
				if ( preg_match( self::PHP, $name ) || $this->carries_php( $path ) ) {
					$code = $this->read( $path );
					if ( ! VigilWP_Rescue_Judge::is_silent( $code ) ) {
						list( $score, $why ) = VigilWP_Rescue_Judge::code( $code );
						$this->find( 'themes', 'file', $this->sure( $score, $why ) ? 2 : 1, $this->rel( $path ), $why ? $why : array( 'unknown' ), $this->facts( $path, $code ) );
					}
				} elseif ( '.htaccess' === $name ) {
					$this->look_rules( $path );
				}
			} elseif ( ! is_link( $path ) && ! $this->look_theme( $name, $path ) ) {
				return false;
			}
			$c['i']++;
			unset( $c['v'] );
		}
		return true;
	}

	private function look_theme( $name, $path ) {
		$c = &$this->state['cur'];
		if ( ! isset( $c['v'] ) ) {
			$css    = $this->read( $path . '/style.css', 8192 );
			$c['v'] = preg_match( '/^[ \t\/*#@]*Version:\s*([\w.\-]+)/mi', $css, $m ) ? $m[1] : '';
			$c['t'] = preg_match( '/^[ \t\/*#@]*Theme Name:\s*(.+)$/mi', $css, $m ) ? trim( $m[1] ) : $name;
			$c['z'] = '' !== $c['v'] && $this->get( $this->theme_url( $name, $c['v'] ) ) ? 1 : 0;
			$this->count( 'themes' );
		}
		$zip   = $c['z'] ? $this->zip( $this->theme_url( $name, $c['v'] ) ) : null;
		$ver   = $c['v'];
		$title = $c['t'];
		return $this->walk( 'theme/' . $name, $path, function ( $file, $base ) use ( $zip, $name, $path, $ver, $title ) {
			$this->count( 'files' );
			if ( '.htaccess' === $base || '.user.ini' === $base ) {
				$this->look_rules( $file );
				return;
			}
			$php = preg_match( self::PHP, $base );
			if ( ! $php && ! ( $zip && preg_match( '/\.js$/i', $base ) ) && ! $this->carries_php( $file ) ) {
				return;
			}
			$in   = substr( str_replace( '\\', '/', $file ), strlen( str_replace( '\\', '/', $path ) ) + 1 );
			$code = $this->read( $file );
			if ( $zip ) {
				$good = $zip->getFromName( $name . '/' . $in );
				if ( false !== $good ) {
					$this->count( 'compared' );
					$sum = $this->core(); // the themes that come with WordPress are on its own list
					$sum = isset( $sum[ 'wp-content/themes/' . $name . '/' . $in ] ) ? array( $sum[ 'wp-content/themes/' . $name . '/' . $in ] ) : array();
					if ( ! self::official( $file, array_merge( array( hash( 'sha256', $good ) ), $sum ), true ) ) {
						$this->look_changed( 'themes', $file, array( 'from' => 'theme', 'slug' => $name, 'version' => $ver, 'in' => $in, 'title' => $title ), array(), $good );
					}
					return;
				}
				if ( ! $php && ! $this->carries_php( $file ) ) {
					return;
				}
			}
			if ( $this->idle( 'themes', $base, $code ) || $this->quotes( $file, $code ) ) {
				return;
			}
			list( $score, $why ) = $this->judge( 'themes', $base, $code );
			if ( $zip ) {
				$why[] = $php ? 'never_in_theme' : 'disguised';
				$this->find( 'themes', 'file', $this->sure( $score, $why ) || $this->poses( $base ) ? 2 : 1, $this->rel( $file ), $why, array( 'title' => $title ) + $this->facts( $file, $code ) );
				return;
			}
			$main = preg_match( '/^(?:functions|header|footer|index|single|page|sidebar|archive|search|404)\.php$/', $in ); // the theme does not open without it
			// A rights check somewhere else in a long file excuses nothing: a program that makes administrators is also judged line by line.
			$how = $score >= VigilWP_Rescue_Judge::ASK || in_array( 'makes_admin', $why, true ) ? $this->how( $code, $main ) : 'file';
			if ( 'cut' === $how ) {
				$score = max( $score, VigilWP_Rescue_Judge::SURE );
			} elseif ( ! $php ) {
				$how = 'file'; // a picture that is a program goes whole
			} elseif ( $score < VigilWP_Rescue_Judge::ASK && 'careful' !== $how ) {
				return;
			}
			$sure = $this->poses( $base ) || $this->sure( $score, $why ) && filesize( $file ) <= self::MOST && ( 'cut' === $how || 'file' === $how && ! $main );
			if ( 'file' === $how && $main ) {
				$why[] = 'whole_file';
			}
			$this->find( 'themes', 'file' === $how ? 'file' : 'cut', $sure ? 2 : 1, $this->rel( $file ), $why ? $why : array( 'disguised' ), array( 'title' => $title ) + ( 'careful' === $how ? self::CAREFUL : array() ) + $this->facts( $file, $code ) );
		} );
	}

	/**
	 * How can this program be healed? 'cut': the planted lines can go alone. 'careful': the doubtful lines too, but only after a yes, because
	 * they stand among honest ones. 'file': nobody can take them out alone.
	 *
	 * @param string $code The program.
	 * @param bool   $main The site needs this file, so whatever a careful cut leaves is worth keeping.
	 */
	private function how( $code, $main ) {
		if ( null !== VigilWP_Rescue_Judge::cut( $code ) ) {
			return 'cut';
		}
		$new = VigilWP_Rescue_Judge::cut( $code, VigilWP_Rescue_Judge::ASK );
		return null !== $new && ( $main || $this->remains( $code, $new ) || VigilWP_Rescue_Judge::works( preg_replace( '/^\s*<\?php/', '', $new ), true ) ) ? 'careful' : 'file';
	}

	/** Does a cut leave an honest program, and not only the crumbs of a planted one? */
	private function remains( $code, $new ) {
		$size = function ( $code ) {
			list( $does ) = VigilWP_Rescue_Judge::read( (string) $code );
			return strlen( preg_replace( '/\s+/', '', $does ) );
		};
		$left = $size( $new );
		return $left > 400 && $left > $size( $code ) * 0.4;
	}

	/** Pictures and documents live there. Programs do not. */
	private function scan_uploads() {
		return $this->walk( 'uploads', $this->env['uploads'], function ( $file, $base ) {
			$this->count( 'files' );
			if ( '.htaccess' === $base || '.user.ini' === $base || 'php.ini' === $base ) {
				$this->look_rules( $file );
				return;
			}
			$php = preg_match( self::PHP, $base ) || preg_match( '/\.php\.\w{1,10}$/i', $base );
			if ( ! $php && ! $this->carries_php( $file ) ) {
				return;
			}
			$code = $this->read( $file );
			if ( $this->idle( 'uploads', $base, $code ) || ! preg_match( '/\.php\.\w{1,10}$/i', $base ) && $this->quotes( $file, $code ) ) {
				return;
			}
			list( $score, $why ) = $this->judge( 'uploads', $base, $code );
			$rel  = $this->rel( $file );
			$tool = preg_match( '#/(?:mailpoet|wpallimport|wpallexport|wp-import-export|smile_fonts|cache|twig|fluent-snippet|wpcf7_uploads|siteorigin|bb-plugin|oxygen)/#i', $rel );
			if ( $score < VigilWP_Rescue_Judge::ASK && $tool ) {
				return;
			}
			$why[] = $php ? 'among_pictures' : 'disguised';
			$this->find( 'uploads', 'file', $score >= VigilWP_Rescue_Judge::SURE || $this->poses( $base ) ? 2 : 1, $rel, $why, $this->facts( $file, $code ) );
		} );
	}

	/** WP Rocket keeps copies of pages, styles and fonts in these folders, and its own settings in the last one. No other program has a reason to be there. */
	private function only_copies( $file, $code ) {
		$in = substr( str_replace( '\\', '/', $file ), strlen( str_replace( '\\', '/', $this->env['content'] ) ) );
		return preg_match( '#^/cache/(?:background-css|fonts|min|used-css|critical-css|busting|wp-rocket)/#', $in ) || preg_match( '#^/wp-rocket-config/#', $in ) && false === strpos( $code, '$rocket_cookie_hash' );
	}

	/** Folders that are not part of WordPress. */
	private function scan_folders() {
		$c = &$this->state['cur'];
		if ( ! isset( $c['list'] ) ) {
			$c     = array( 'list' => array(), 'i' => 0 );
			$known = array_map( function ( $p ) {
				return str_replace( '\\', '/', $p );
			}, array( $this->root . 'wp-admin', $this->root . 'wp-includes', $this->env['content'], $this->env['plugins'], $this->env['mu'], $this->env['uploads'], $this->env['themes'], rtrim( $this->dir, '/' ), rtrim( $this->root, '/' ) ) );
			foreach ( array_filter( array_unique( array( rtrim( $this->root, '/' ), str_replace( '\\', '/', $this->env['content'] ), $this->web() ) ) ) as $top ) {
				foreach ( (array) @scandir( $top ) as $d ) { // phpcs:ignore
					$p = $top . '/' . $d;
					if ( '.' !== $d && '..' !== $d && is_dir( $p ) && ! is_link( $p ) && ! in_array( $p, $known, true ) && ! preg_match( '/^(?:cgi-bin|\.well-known|\.git|\.svn|node_modules|\.tmb|\.quarantine|vigilwp-rescue-[0-9a-f]{16})$/', $d ) ) {
						$c['list'][] = $p;
					}
				}
			}
		}
		while ( $c['i'] < count( $c['list'] ) ) {
			if ( $this->left() <= 0 ) {
				return false;
			}
			$top = $c['list'][ $c['i'] ];
			if ( ! isset( $c['p'] ) ) {
				$c['p'] = array( 'html' => 0, 'spam' => 0, 'eg' => array(), 'wp' => is_file( $top . '/wp-config.php' ) || is_file( $top . '/wp-includes/version.php' ) );
			}
			$p  = &$c['p'];
			$go = $this->walk( 'folder/' . md5( $top ), $top, function ( $file, $base ) use ( &$p ) {
				$this->count( 'files' );
				if ( '.htaccess' === $base || '.user.ini' === $base ) {
					$this->look_rules( $file );
					return;
				}
				if ( preg_match( '/\.html?$/i', $base ) ) {
					$p['html']++;
					if ( preg_match( self::SPAM_SLUG, $base ) || ( $p['html'] <= 40 && preg_match_all( VigilWP_Rescue_Judge::SPAM, strip_tags( $this->read( $file, 65536 ) ) ) >= 8 ) ) { // phpcs:ignore
						$p['spam']++;
						if ( count( $p['eg'] ) < 5 ) {
							$p['eg'][] = $base;
						}
					}
					return;
				}
				if ( preg_match( '/\.js$/i', $base ) && preg_match( '#/cache/(?:min|wpfc-minified|autoptimize)/#', str_replace( '\\', '/', $file ) ) ) { // a cache plugin copies programs from other addresses to the site: also the planted ones
					list( $score, $why ) = VigilWP_Rescue_Judge::copy( $base, $this->read( $file ) );
					if ( $score >= VigilWP_Rescue_Judge::ASK ) {
						$this->find( 'folders', 'file', $score >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $this->rel( $file ), $why, $this->facts( $file ) );
					}
					return;
				}
				if ( ! preg_match( self::PHP, $base ) && ! $this->carries_php( $file ) ) {
					return;
				}
				$code = $this->read( $file );
				if ( preg_match( "/^<\\?php exit\\('Access denied'\\)/", $code ) || $this->is_guard( $file ) || $this->quotes( $file, $code ) ) {
					return;
				}
				list( $score, $why ) = $this->judge( 'folders', $base, $code );
				if ( ! VigilWP_Rescue_Judge::is_silent( $code ) && $this->only_copies( $file, $code ) ) {
					$why[] = 'among_copies';
					$this->find( 'folders', 'file', $score >= VigilWP_Rescue_Judge::ASK ? 2 : 1, $this->rel( $file ), $why, $this->facts( $file, $code ) );
				} elseif ( $score >= VigilWP_Rescue_Judge::ASK || ! preg_match( self::PHP, $base ) ) {
					$this->find( 'folders', 'file', $score >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $this->rel( $file ), $why ? $why : array( 'disguised' ), $this->facts( $file, $code ) );
				}
			}, 6 );
			if ( ! $go ) {
				return false;
			}
			if ( $p['spam'] >= 5 && $p['spam'] >= min( 20, $p['html'] / 2 ) ) {
				$in = $this->rel( $top ) . '/';
				$this->state['found'] = array_values( array_filter( $this->state['found'], function ( $f ) use ( $in ) { // what is inside goes with it
					return 0 !== strpos( $f['n'], $in );
				} ) );
				$this->find( 'folders', 'folder', $p['wp'] || $this->topic() ? 1 : 2, $this->rel( $top ), array( 'casino_folder' ), array( 'files' => $p['html'], 'eg' => $p['eg'] ) );
			}
			if ( $p['wp'] ) {
				$this->note( 'other_wordpress', $this->rel( $top ) );
			}
			unset( $c['p'], $p );
			$c['i']++;
		}
		return true;
	}

	const SPAM_SLUG = '/online-casino|casinos?-online|casinos?-en-ligne|no-deposit|nodeposit|free-spins|freispiele|casino-bonus|bonus-casino|bonus-senza|slots?-gacor|slots?-online|online-slots?|real-money|casino-review|mostbet|1xbet|(?<![a-z0-9])1win|pin-?up-(?:casino|bet)|vavada|pokies|welkomstbonus|gokkast|tragaperras|tragamonedas|juegos-de-casino|bahis|deneme-bonus|togel|sbobet|(?<![a-z])judi-|gacor|buy-(?:viagra|cialis|levitra)|(?<![a-z])(?:viagra|cialis)-(?:online|generi|price|pills|kaufen|sans)|kamagra|sildenafil|tadalafil|plinko|aviator-(?:game|bet)|chicken-road|betting-(?:site|app|bonus)|jackpot-city|casino-(?:app|login|game|spiel|jeux|site|play|slots?)|(?:best|top|beste|melhores|mejores|meilleurs?)-[a-z0-9-]{0,25}casinos?/i';

	/** Are games or pills the business of this site? Its name says so, or its very first pages do. */
	private function topic() {
		if ( ! isset( $this->state['topic'] ) ) {
			$t    = $this->env['prefix'] . 'posts';
			$name = $this->option( 'blogname' ) . ' ' . $this->option( 'blogdescription' ) . ' ' . $this->env['host'];
			$n    = 0;
			foreach ( (array) $this->rows( "SELECT post_name, post_title FROM `$t` WHERE post_status='publish' AND post_type IN ('post','page','product') ORDER BY ID LIMIT 20" ) as $r ) {
				$n += $this->is_spam_name( $r['post_name'], $r['post_title'] ) ? 1 : 0;
			}
			$many                 = (int) $this->one( "SELECT COUNT(*) FROM `$t` WHERE post_status='publish' AND post_type IN ('post','page','product')" ) > 40;
			$this->state['topic'] = preg_match( '/casino|poker|bingo|lotter|gambl|gaming|\bbet(?:s|ting)?\b|jackpot|roulette|pharm|drugstore|viagra/i', $name ) || $many && $n >= 5 ? 1 : 0;
		}
		return 1 === $this->state['topic'];
	}

	/** Remembers a calm program that nobody can place yet: it may be the exact copy of a file of an official plugin. */
	private function twin( $code, $score ) {
		if ( $score < VigilWP_Rescue_Judge::ASK ) {
			$this->state['twins'][ 'm' . hash( 'sha256', $code ) ] = 0;
		}
	}

	/** A small program that only starts others, each of which is looked at in its own place: it is what they are. See settle(). */
	private function only_a_door( $path, $code, $area ) {
		$to = VigilWP_Rescue_Judge::plain( $code );
		if ( ! $to ) {
			return false;
		}
		$put  = array( '{dir}' => dirname( $path ), '{ABSPATH}' => rtrim( $this->root, '/' ) . '/', '{WP_PLUGIN_DIR}' => $this->env['plugins'], '{WP_CONTENT_DIR}' => $this->env['content'], '{WPMU_PLUGIN_DIR}' => $this->env['mu'] );
		$core = (array) $this->core();
		$list = array();
		foreach ( $to as $p ) {
			$full = realpath( strtr( $p, $put ) );
			if ( false === $full || ! is_file( $full ) ) {
				return false;
			}
			$full = str_replace( '\\', '/', $full );
			$in   = $this->rel( $full );
			if ( ! $this->is_guard( $full ) && ! isset( $core[ $in ] ) && ! $this->in_plugin( $full ) ) {
				return false;
			}
			$list[] = $in;
		}
		$this->state['doors'][] = array( $this->rel( $path ), $area, $list, $this->facts( $path, $code ) );
		return true;
	}

	/** Is this file in the folder of a plugin? It is looked at there, against the original when there is one. */
	private function in_plugin( $full ) {
		foreach ( array_unique( array( $this->env['plugins'], (string) @realpath( $this->env['plugins'] ) ) ) as $d ) { // phpcs:ignore
			if ( '' !== $d && preg_match( '#^' . preg_quote( str_replace( '\\', '/', $d ), '#' ) . '/[^/]+/#', $full ) ) {
				return true;
			}
		}
		return false;
	}

	/** Now that every program was looked at: what were the small starters and the unplaced copies? */
	private function settle() {
		foreach ( isset( $this->state['doors'] ) ? $this->state['doors'] : array() as $d ) {
			$s = 0;
			foreach ( $this->state['found'] as $f ) {
				foreach ( in_array( $f['k'], array( 'file', 'plugin', 'original', 'cut' ), true ) ? $d[2] : array() as $to ) {
					$s = $f['n'] === $to || 'plugin' === $f['k'] && 0 === strpos( $to, $this->rel( $this->env['plugins'] ) . '/' . $f['n'] . '/' ) ? max( $s, 'original' === $f['k'] || 'cut' === $f['k'] ? 0 : $f['s'] ) : $s;
				}
			}
			if ( $s ) {
				$this->find( $d[1], 'file', $s, $d[0], array( 'starts_alone' ), $d[3] );
			}
		}
		$ok = array_filter( isset( $this->state['twins'] ) ? $this->state['twins'] : array() );
		if ( $ok ) {
			$found = array();
			foreach ( $this->state['found'] as $f ) {
				if ( 'alone' !== $f['a'] || 'file' !== $f['k'] || ! isset( $ok[ 'm' . hash( 'sha256', $this->read( $this->abs( $f['n'] ) ) ) ] ) ) {
					$found[] = $f;
				}
			}
			$this->state['found'] = $found;
		}
		unset( $this->state['doors'], $this->state['twins'] );
	}

	/**
	 * What the programs say about the people, and the other way round.
	 * An account that arrived in the same minutes as a planted program, or that a planted program hides, was not made by the owner.
	 */
	private function connect() {
		$this->settle();
		$calm = array(); // when the honest files arrived: after a move or a restore, every file has the same age, and age proves nothing
		foreach ( array_merge( array( 'index.php', 'wp-settings.php', 'wp-includes/version.php' ), array_map( array( $this, 'rel' ), array( $this->env['plugins'] . '/index.php', $this->env['themes'] . '/index.php', $this->env['content'] . '/index.php' ) ) ) as $f ) {
			$calm[] = (int) @filemtime( $this->abs( $f ) ); // phpcs:ignore
		}
		$made  = $this->makers();
		$born  = array(); // when the planted programs arrived
		$names = array(); // people that are certain
		$veil  = 0; // programs that hide somebody
		$gone  = 0; // people that are certain and hidden
		foreach ( $this->state['found'] as $f ) {
			$veil += $f['s'] && 'people' !== $f['a'] && in_array( 'hides_person', $f['w'], true ) ? 1 : 0;
			if ( 2 === $f['s'] && in_array( $f['k'], array( 'file', 'plugin' ), true ) && ! empty( $f['x']['time'] ) && ( ! in_array( 'makes_admin', $f['w'], true ) || array_diff( $f['w'], self::GUIDE ) ) ) { // a program that only makes the account says nothing more about it
				$t = (int) $f['x']['time'];
				foreach ( $calm as $q ) {
					if ( abs( $q - $t ) < 3600 ) {
						continue 2;
					}
				}
				$born[] = $t;
			}
		}
		foreach ( $this->state['found'] as &$f ) {
			if ( 'user' !== $f['k'] ) {
				continue;
			}
			if ( 1 === $f['s'] && isset( $this->state['cases']['kubio'] ) && 'kubio' === $this->case_user( strtolower( $f['n'] ), strtolower( $f['x']['mail'] ) ) ) { // the rest of that attack is there
				$f['s']   = 2;
				$f['w'][] = 'known_family';
			}
			$t = (int) strtotime( $f['x']['since'] . ' UTC' );
			$said = '/[\'"]' . preg_quote( $f['n'], '/' ) . '[\'"]/i';
			$mail = '/[\'"]' . preg_quote( $f['x']['mail'], '/' ) . '[\'"]/i';
			if ( '' !== $f['x']['mail'] && preg_match( $said, $made ) && preg_match( $mail, $made ) ) {
				$f['w'][] = 'made_by_plant'; // owners copy such lines from a guide to get back in, with the address of the guide: a question
			}
			foreach ( $born as $q ) {
				if ( $t && abs( $t - $q ) < 600 ) {
					$f['w'][] = 'with_plant';
					if ( array_intersect( array( 'hidden_from_you', 'false_mail' ), $f['w'] ) ) { // a technical name is not enough: that quarter of an hour, the agency may have made its account "support"
						$f['s'] = 2;
					}
					break;
				}
			}
			if ( 2 === $f['s'] ) {
				$names[] = $f['n'];
				$gone   += in_array( 'hidden_from_you', $f['w'], true ) ? 1 : 0;
			}
		}
		unset( $f );
		// A program that hides a planted account is planted. An account that a planted program names is planted too.
		$open = 0;
		$text = '';
		foreach ( $this->state['found'] as &$f ) {
			if ( ! in_array( 'hides_person', $f['w'], true ) || 'people' === $f['a'] ) {
				continue;
			}
			$code = $this->code_of( $f );
			if ( in_array( 'whole_file', $f['w'], true ) ) { // the site needs the rest of it
				$open++;
				continue;
			}
			if ( 1 === $f['s'] && $gone && 1 === $veil ) { // nobody else could be hiding them
				$f['s'] = 2;
			}
			foreach ( $names as $n ) {
				if ( 1 === $f['s'] && $this->veils( $code, $n ) ) {
					$f['s'] = 2;
				}
			}
			if ( 2 === $f['s'] ) {
				$text .= $code;
			} elseif ( $f['s'] ) {
				$open++;
			}
		}
		unset( $f );
		foreach ( $this->state['found'] as &$f ) {
			if ( 1 !== $f['s'] ) {
				continue;
			}
			if ( 'user' === $f['k'] && '' !== $text && ( $this->veils( $text, $f['n'] ) || ! $open && in_array( 'hidden_from_you', $f['w'], true ) ) ) {
				$f['s'] = 2;
			} elseif ( array_intersect( array( 'hidden_from_you', 'hides_person', 'hides_plugin' ), $f['w'] ) ) {
				$f['w'][] = 'agency_maybe';
			}
		}
		unset( $f );
	}

	/** The program that a finding is about. */
	private function code_of( $f ) {
		$at = 'plugin' === $f['k'] ? $this->env['plugins'] . '/' . $f['n'] . ( empty( $f['x']['at'] ) ? '' : '/' . $f['x']['at'] ) : $this->abs( $f['n'] );
		return is_file( $at ) ? $this->read( $at ) : '';
	}

	/** The certain programs that make administrators, as one text. One that writes out the account of a known attack belongs to that attack. */
	private function makers() {
		$made = '';
		foreach ( $this->state['found'] as &$f ) {
			if ( 'people' === $f['a'] || ! in_array( 'makes_admin', $f['w'], true ) ) {
				continue;
			}
			$code  = $this->code_of( $f );
			$made .= 2 === $f['s'] ? $code : '';
			$case  = $this->case_maker( $code );
			if ( $case ) {
				$this->hit( $case );
				$f['w'][] = 'known_family';
			}
		}
		return $made;
	}

	/** Does this program take that very name out of the list of users? */
	private function veils( $code, $login ) {
		return 1 === preg_match( '/user_login[^;]{0,60}(?:!=|<>|NOT\s+IN)[^;]{0,200}[\'"]' . preg_quote( $login, '/' ) . '[\'"]/i', $code );
	}

	/** Pages that somebody else wrote. */
	private function scan_pages() {
		$c = &$this->state['cur'];
		$t = $this->env['prefix'] . 'posts';
		if ( ! isset( $c['maybe'] ) ) {
			$this->connect();
			$none = array( 'ids' => array(), 'eg' => array() );
			$c    = array( 'last' => 0, 'theirs' => $none, 'yours' => $none, 'maybe' => $none, 'topic' => $this->topic() ? 1 : 0, 'strangers' => array() );
			foreach ( $this->state['found'] as $f ) {
				if ( 'user' === $f['k'] && 2 === $f['s'] ) {
					$c['strangers'][] = (int) $f['x']['uid'];
				}
			}
			$this->state['count']['pages'] = (int) $this->one( "SELECT COUNT(*) FROM `$t` WHERE post_status='publish' AND post_type NOT IN ('revision','attachment','nav_menu_item','customize_changeset','oembed_cache','wp_global_styles','wp_navigation')" );
		}
		$words = array( 'casino', 'kasino', 'cassino', 'slot', 'bet', 'bonus', 'spin', 'gacor', 'togel', 'bahis', 'viagra', 'cialis', 'kamagra', 'sildenafil', 'tadalafil', 'poker', 'pokies', 'jackpot', 'roulette', 'gokk', 'tragap', 'tragam', 'plinko', 'vavada', '1win', 'pin-up', 'pinup', 'judi', 'casibom', 'chicken-road', 'aviator', 'no-deposit', 'real-money', 'казино', '카지노', 'カジノ' );
		$like  = array();
		foreach ( $words as $w ) {
			$like[] = "post_name LIKE '%$w%' OR post_title LIKE '%" . str_replace( '-', ' ', $w ) . "%'";
		}
		if ( $c['strangers'] ) {
			$like[] = 'post_author IN (' . implode( ',', $c['strangers'] ) . ')';
		}
		while ( null !== $c['last'] ) {
			if ( $this->left() <= 0 ) {
				return false;
			}
			$rows = $this->rows( "SELECT ID, post_author, post_date, post_name, post_title, post_type, SUBSTR(post_content,1,30000) c FROM `$t` WHERE ID>{$c['last']} AND post_status IN ('publish','future','private') AND post_type NOT IN ('revision','attachment','nav_menu_item','customize_changeset','oembed_cache','wp_global_styles','wp_navigation') AND (" . implode( ' OR ', $like ) . ') ORDER BY ID LIMIT 200' );
			foreach ( (array) $rows as $r ) {
				$c['last'] = (int) $r['ID'];
				$text      = html_entity_decode( strip_tags( $r['c'] ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore
				$hits      = (int) preg_match_all( VigilWP_Rescue_Judge::SPAM, $r['post_title'] . ' ' . $text );
				$name      = $this->is_spam_name( $r['post_name'], $r['post_title'] );
				$stranger  = in_array( (int) $r['post_author'], $c['strangers'], true );
				$eg        = array( (int) $r['ID'], $r['post_title'], substr( $r['post_date'], 0, 10 ) );
				if ( $stranger && ( $hits >= 2 || $name ) ) {
					$in = 'theirs'; // written by somebody who is certain
				} elseif ( $name && $hits >= 3 ) {
					$in = 'yours'; // the same words, by one of your own authors
				} elseif ( $stranger || $name || ( $hits >= 12 && preg_match( '/<a\s[^>]*href=/i', $r['c'] ) ) ) {
					$in = 'maybe';
				} else {
					continue;
				}
				$c[ $in ]['ids'][] = (int) $r['ID'];
				if ( count( $c[ $in ]['eg'] ) < 200 ) {
					$c[ $in ]['eg'][] = $eg;
				}
			}
			if ( ! $rows || count( $rows ) < 200 ) {
				$c['last'] = null;
			}
		}
		if ( ! isset( $c['own'] ) ) {
			$c['own'] = 0;
			$n        = count( $c['yours']['ids'] );
			$many     = $n >= 30 && $n * 10 >= $this->state['count']['pages']; // a newspaper writes about casinos too, and a clinic about pills
			foreach ( array( 'theirs' => true, 'yours' => $many, 'maybe' => false ) as $in => $sure ) {
				if ( $c[ $in ]['ids'] && ! ( $c['topic'] && 'maybe' === $in ) ) {
					$this->find( 'pages', 'pages', $sure && ! $c['topic'] ? 2 : 1, (string) count( $c[ $in ]['ids'] ), array( $c['topic'] ? 'maybe_topic' : ( 'maybe' === $in ? 'maybe_casino' : 'casino_pages' ) ), $c[ $in ] );
				}
			}
			if ( ! $c['topic'] && ( $many || count( $c['theirs']['ids'] ) >= 5 ) ) {
				$this->hit( 'casino' );
			}
		}
		// Your own pages, with something slipped inside.
		$few = $this->few( "SELECT ID, post_title, post_type, post_content c FROM `$t` WHERE ID>{from} AND post_status IN ('publish','future','private') AND post_type<>'revision' AND (post_content LIKE '%<script%' OR post_content LIKE '%display:%none%<a %' OR post_content LIKE '%left:-%<a %' OR post_type IN ('wpcode','elementor_snippet','custom-css-js')) ORDER BY ID LIMIT 20", 'ID', $c['own'] );
		foreach ( $few as $r ) {
			if ( in_array( (int) $r['ID'], array_merge( $c['yours']['ids'], $c['theirs']['ids'] ), true ) ) {
				continue;
			}
			if ( in_array( $r['post_type'], array( 'wpcode', 'elementor_snippet', 'custom-css-js' ), true ) ) {
				list( $a, $why )  = VigilWP_Rescue_Judge::code( '<?php ' . preg_replace( '/^\s*<\?(?:php)?/', '', $r['c'] ) );
				list( $b, $why2 ) = VigilWP_Rescue_Judge::script( $r['c'] );
				if ( max( $a, $b ) >= VigilWP_Rescue_Judge::ASK ) {
					$this->find( 'pages', 'pages', max( $a, $b ) >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $r['post_title'], array_merge( $why, $why2 ), array( 'ids' => array( (int) $r['ID'] ), 'eg' => array( array( (int) $r['ID'], $r['post_title'], '' ) ), 'snippet' => 1 ) );
				}
				continue;
			}
			list( $new, $why ) = $this->wash( $r['c'] );
			if ( $new !== $r['c'] ) {
				$this->find( 'pages', 'wash', 2, $r['post_title'] ? $r['post_title'] : '#' . $r['ID'], $why, array( 'pid' => (int) $r['ID'] ) );
			}
		}
		return $few->getReturn();
	}

	/** The rows of a long answer, twenty at a time: together they may not fit into the memory. $at: the last number, to go on from there. Returns false when the time is up, true at the end. */
	private function few( $ask, $id, &$at ) {
		do {
			if ( $this->left() <= 0 ) {
				return false;
			}
			$rows = (array) $this->rows( str_replace( '{from}', (string) (int) $at, $ask ) );
			foreach ( $rows as $r ) {
				$at = (int) $r[ $id ];
				yield $r;
			}
		} while ( 20 === count( $rows ) );
		return true;
	}

	/** The settings that say who may come in, and what starts. */
	private function look_settings() {
		// Anybody who signs up becomes an administrator.
		if ( 'administrator' === $this->option( 'default_role' ) ) {
			$this->find( 'settings', 'set', '1' === (string) $this->option( 'users_can_register' ) ? 2 : 1, 'default_role', array( 'everyone_admin' ), array( 'to' => 'subscriber' ) );
		}
		foreach ( array( 'siteurl', 'home' ) as $o ) {
			$h = strtolower( (string) parse_url( (string) $this->option( $o ), PHP_URL_HOST ) ); // phpcs:ignore
			if ( $h && $this->env['host'] && preg_replace( '/^www\./', '', $h ) !== preg_replace( '/^www\./', '', strtolower( $this->env['host'] ) ) ) {
				$this->note( 'other_address', $h );
				break;
			}
		}
		$on = $this->unpack( $this->option( 'active_plugins' ) );
		foreach ( is_array( $on ) ? $on : array() as $p ) {
			if ( false !== strpos( $p, '..' ) || preg_match( '/(?:^|\/)uploads\/|\.(?:ico|png|jpe?g|gif|txt)$/i', $p ) ) {
				$this->find( 'settings', 'off', 2, $p, array( 'disguised' ), array() );
			}
		}
	}

	/** Settings, timers and the database itself. */
	private function scan_settings() {
		$t = $this->env['prefix'] . 'options';
		$c = &$this->state['cur'];
		if ( ! isset( $c['opt'] ) ) {
			$c['opt'] = 0;
			$this->look_settings();
		}
		$few = $this->few( "SELECT option_id, option_name, LENGTH(option_value) n, SUBSTR(option_value,1,300000) v FROM `$t` WHERE option_id>{from} AND (option_value LIKE '%<script%' OR option_value LIKE '%base64_decode%' OR option_value LIKE '%eval(%' OR option_value LIKE '%<?php%' OR option_name LIKE '%wp%hd' OR option_name LIKE 'xjox%' OR option_name LIKE '%notifications' OR option_name LIKE '%pum%plugin%notices%' OR option_name LIKE '%sys%integrity%') ORDER BY option_id LIMIT 20", 'option_id', $c['opt'] );
		foreach ( $few as $r ) {
			$name = $r['option_name'];
			if ( $r['n'] > 300000 && $r['n'] < 8000000 && ! preg_match( '/^_(?:site_)?transient_/', $name ) ) { // half a list cannot be opened, and then all of it would go
				$r['v'] = (string) $this->option( $name );
			}
			$case = $this->case_option( $name, $r['v'] );
			if ( $case ) {
				$all  = $this->cases();
				$wait = $this->asks_about( $case );
				$sure = ! $wait && ( empty( $all[ $case ]['names'] ) || isset( $this->state['cases'][ $case ] ) ); // when a name is not enough, the rest of that attack must be there too
				if ( $sure ) {
					$this->hit( $case );
				}
				$this->find( 'settings', 'forget', $sure ? 2 : 1, $name, $sure ? array( 'known_family' ) : ( $wait ? array( 'names_family', 'with_plugin' ) : array( 'names_family' ) ), array( 'transient' => 0 === strpos( $name, '_transient_' ) ) );
				continue;
			}
			if ( preg_match( '/^_(?:site_)?transient_|^(?:wordfence|wf_|itsec|aiowps|sucuriscan|vigilwp_|clavigil_|rewrite_rules|cron$|recovery_keys)/', $name ) ) {
				continue;
			}
			$v     = $this->unpack( $r['v'] );
			$why   = array();
			$clean = $this->wash_all( null === $v ? $r['v'] : $v, $why );
			if ( $why ) {
				$this->find( 'settings', 'washopt', 2, $name, $why, array() );
				continue;
			}
			if ( is_string( $r['v'] ) && preg_match( '/<\?php|ev[a]l\s*\(/i', $r['v'] ) ) {
				list( $score, $why ) = VigilWP_Rescue_Judge::code( ( false === strpos( $r['v'], '<?' ) ? '<?php ' : '' ) . $r['v'] );
				if ( $score >= VigilWP_Rescue_Judge::ASK ) {
					$this->find( 'settings', 'forget', $score >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $name, $why, $this->guilty_keys( $v ) );
				}
			}
		}
		if ( ! $few->getReturn() ) {
			return false;
		}
		// Code kept by the "Code Snippets" plugin.
		foreach ( (array) $this->rows( "SELECT id, name, code FROM `{$this->env['prefix']}snippets` WHERE active=1 LIMIT 500", true ) as $r ) {
			list( $score, $why ) = VigilWP_Rescue_Judge::code( '<?php ' . $r['code'] );
			if ( $score >= VigilWP_Rescue_Judge::ASK ) {
				$this->find( 'settings', 'snippet', $score >= VigilWP_Rescue_Judge::SURE ? 2 : 1, $r['name'] ? $r['name'] : '#' . $r['id'], $why, array( 'sid' => (int) $r['id'] ) );
			}
		}
		// Timers.
		$cron = $this->unpack( $this->option( 'cron' ) );
		$free = isset( $this->env['visible']['orphans'] ) ? (array) $this->env['visible']['orphans'] : array();
		$seen = array();
		foreach ( is_array( $cron ) ? $cron : array() as $hooks ) {
			foreach ( is_array( $hooks ) ? array_keys( $hooks ) : array() as $hook ) {
				if ( isset( $seen[ $hook ] ) ) {
					continue;
				}
				$seen[ $hook ] = 1;
				$case          = $this->case_cron( $hook );
				if ( $case ) {
					$this->hit( $case );
				}
				if ( $case || ( in_array( $hook, $free, true ) && preg_match( '/^wp_/', $hook ) && ! preg_match( '/^wp_(?:version_check|update_|scheduled_|privacy_|site_health|https|delete_temp|force_|notify|cron|split_|automatic|rest_|personal|import|batch|sudo|mail|smtp|rocket|schedule_|statistics|optimize|cache|super)/', $hook ) ) ) {
					$this->find( 'settings', 'timer', 2, $hook, array( $case ? 'known_family' : 'timer_alone' ), array() );
				}
			}
		}
		// Orders left inside the database itself: WordPress never uses any.
		foreach ( $this->lite() ? array() : (array) $this->rows( 'SHOW TRIGGERS', true ) as $r ) {
			$bad = preg_match( '/(?:insert\s+(?:\w+\s+)*into|update|replace\s+into)\s+[`\w.]*' . preg_quote( $this->env['base_prefix'], '/' ) . '(?:users|usermeta|options)\b/i', $r['Statement'] );
			$this->find( 'settings', 'trigger', $bad ? 2 : 1, $r['Trigger'], array( 'db_trigger' ), array( 'on' => $r['Table'], 'eg' => substr( $r['Statement'], 0, 300 ) ) );
		}
		return true;
	}

	private function scan_end() {
		$this->doubt();
		// A timer that nobody recognizes is often what an honest plugin left behind. It only counts beside something certain.
		$sick = array_filter( $this->state['found'], function ( $f ) {
			return 2 === $f['s'] && array( 'timer_alone' ) !== $f['w'];
		} );
		if ( ! $sick ) {
			$this->state['found'] = array_values( array_filter( $this->state['found'], function ( $f ) {
				return array( 'timer_alone' ) !== $f['w'];
			} ) );
		}
		foreach ( $this->load( 'skip' ) as $path => $mark ) { // a program that stopped us: the owner must hear about it
			if ( is_string( $path ) && $mark === $this->mark( $path ) ) {
				$this->note( 'passed_over', $this->rel( $path ) );
			}
		}
		$order = array( 'rules' => 0, 'config' => 1, 'alone' => 2, 'plugins' => 3, 'root' => 4, 'core' => 5, 'themes' => 6, 'uploads' => 7, 'folders' => 8, 'people' => 9, 'settings' => 10, 'pages' => 11 );
		usort( $this->state['found'], function ( $a, $b ) use ( $order ) {
			return $order[ $a['a'] ] === $order[ $b['a'] ] ? $a['id'] - $b['id'] : $order[ $a['a'] ] - $order[ $b['a'] ];
		} );
		$this->state['scan_took'] = round( $this->state['took'] + microtime( true ) - $this->t0, 1 );
		return true;
	}

	/**
	 * A program that only makes an administrator is also what guides teach to owners who lost their password, and what some agencies do.
	 * Some owners close their sign-in page themselves. When nothing stronger is certain on this site, both are a question, and so are the
	 * people whom only clues accuse.
	 */
	private function doubt() {
		$weak = array();
		foreach ( $this->state['found'] as $i => $f ) {
			if ( 2 !== $f['s'] || array( 'timer_alone' ) === $f['w'] ) {
				continue;
			}
			if ( 'user' === $f['k'] ? array_intersect( array( 'known_family', 'hidden_from_you' ), $f['w'] )
				: empty( $f['x']['own'] ) && ( ! in_array( 'makes_admin', $f['w'], true ) || array_diff( $f['w'], self::GUIDE ) || in_array( $f['a'], array( 'uploads', 'folders' ), true ) ) ) {
				return; // something stronger
			}
			$weak[] = $i;
		}
		foreach ( $weak as $i ) {
			$this->state['found'][ $i ]['s']   = 1;
			$this->state['found'][ $i ]['w'][] = 'agency_maybe';
		}
	}

	/** In a list such as the widgets, only the guilty entries go. Nothing: the whole setting goes. */
	private function guilty_keys( $list ) {
		$keys = array();
		foreach ( is_array( $list ) ? $list : array() as $k => $one ) {
			list( $score ) = VigilWP_Rescue_Judge::code( '<?php ?>' . serialize( $one ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			if ( $score >= VigilWP_Rescue_Judge::ASK ) {
				$keys[] = $k;
			}
		}
		return $keys && array_diff_key( $list, array_flip( $keys ), array( '_multiwidget' => 1 ) ) ? array( 'keys' => $keys ) : array();
	}

	/** Is a plugin with the name of this attack still a question? Then its settings are one too: they go together, or not at all. */
	private function asks_about( $case ) {
		foreach ( $this->state['found'] as $f ) {
			if ( 1 === $f['s'] && 'plugin' === $f['k'] && $case === $this->case_plugin( $f['n'], isset( $f['x']['title'] ) ? $f['x']['title'] : '' ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ how it reads things */

	/** A changed file: judge only what was added to the original. */
	private function look_changed( $area, $file, $x, array $prints, $good = null ) {
		$code = $this->read( $file, 16777216 );
		$good = null === $good ? $this->original( $x, $prints ) : $good;
		$why  = array();
		if ( null === $good ) {
			list( $score, $why ) = preg_match( '/\.js$/i', $file ) ? VigilWP_Rescue_Judge::script( $code ) : VigilWP_Rescue_Judge::code( $code );
			if ( $score >= VigilWP_Rescue_Judge::ASK ) {
				$how = $this->how( $code, true );
				$this->find( $area, 'file' === $how ? 'file' : 'cut', 1, $this->rel( $file ), $why, $x + ( 'careful' === $how ? self::CAREFUL : array() ) + $this->facts( $file ) );
			}
			return;
		}
		$norm = function ( $s ) {
			return array_map( 'trim', explode( "\n", str_replace( "\r", '', $s ) ) );
		};
		$added = array_diff( $norm( $code ), $norm( $good ) );
		if ( '' === trim( implode( '', $added ) ) ) {
			return; // same words, other spaces
		}
		$new = implode( "\n", $added );
		if ( preg_match( '/\.js$/i', $file ) ) {
			list( $score, $why ) = VigilWP_Rescue_Judge::script( $new );
		} else {
			list( $score, $why ) = VigilWP_Rescue_Judge::code( ( preg_match( '/^\s*<\?/', $new ) ? '' : '<?php ' ) . $new );
			list( $all, $w2 )    = VigilWP_Rescue_Judge::code( $code );
			list( $base )        = VigilWP_Rescue_Judge::code( $good );
			if ( $all > $base && $all - $base > $score ) {
				$score = $all - $base;
				$why   = $w2;
			}
		}
		$why[] = 'changed';
		$sure  = $score >= VigilWP_Rescue_Judge::SURE;
		$x    += array( 'eg' => substr( trim( $new ), 0, 400 ) ) + $this->facts( $file );
		if ( $score >= VigilWP_Rescue_Judge::ASK && ! preg_match( '/\.js$/i', $file ) && strlen( $code ) <= self::MOST ) { // the lines that the owner wrote into this file must stay
			$rest = VigilWP_Rescue_Judge::cut( $code, $sure ? VigilWP_Rescue_Judge::SURE : VigilWP_Rescue_Judge::ASK );
			if ( null !== $rest && '' !== trim( implode( '', array_diff( $norm( $rest ), $norm( $good ) ) ) ) && ! array_diff( array_intersect( $norm( $good ), $norm( $code ) ), $norm( $rest ) ) ) {
				$this->find( $area, 'cut', $sure ? 2 : 1, $this->rel( $file ), $why, ( $sure ? array() : self::CAREFUL ) + $x );
				return;
			}
		}
		$this->find( $area, 'original', $sure ? 2 : 1, $this->rel( $file ), $why, $x );
	}

	/** Which program does this line start before the site? null when it is none, or a security plugin's own. */
	private function starter( $rules, $target ) {
		$target = trim( $target );
		$full   = preg_match( '/^(?:\/|[a-z]:)/i', $target ) ? $target : dirname( $rules ) . '/' . $target;
		return 'none' === strtolower( $target ) || $this->is_guard( $full ) ? null : $full;
	}

	/** Rules of the web server and of PHP. */
	private function look_rules( $path ) {
		$text = $this->read( $path, self::RULES );
		$rel  = $this->rel( $path );
		if ( preg_match_all( '/auto_(?:prepend|append)_file\s*[= ]\s*["\']?([^"\'\r\n]+)/i', $text, $m ) ) {
			foreach ( $m[1] as $target ) {
				$full = $this->starter( $path, $target );
				if ( null === $full ) {
					continue;
				}
				$sure = $this->first( $full );
				$this->find( 'rules', 'unload', $sure, $rel, array( 'runs_first' ), array( 'target' => $this->rel( $full ) ) + $this->facts( $path ) );
				if ( is_file( $full ) && ! $this->skipped( $full ) && ! $this->in_plugin( $full ) && ! $this->untouched( $full ) ) {
					$this->find( 'rules', 'file', $sure, $this->rel( $full ), array( 'runs_first' ), $this->facts( $full, $this->read( $full ) ) );
				}
			}
		}
		if ( '.htaccess' !== basename( $path ) ) {
			return;
		}
		$at   = $this->place( $path );
		$same = md5( preg_replace( '/\s+/', '', $text ) );
		$at   = '' === $at && ! empty( $this->state['shut'][ $same ] ) ? 'copy' : $at;
		list( , $why ) = VigilWP_Rescue_Judge::rules( $text, $this->env['host'], $at );
		if ( $why ) {
			if ( in_array( 'locks_owner_out', $why, true ) ) {
				$this->state['shut'][ $same ] = 1; // the burglar puts the same rules in many folders
			}
			$own = array( 'locks_owner_out' ) === $why && ! VigilWP_Rescue_Judge::rules( $text, $this->env['host'] )[1]; // closed, but not in the words of a known attack: see doubt()
			$this->find( 'rules', 'rules', 2, $rel, $why, array( 'at' => $at ) + ( $own ? array( 'own' => 1 ) : array() ) + $this->facts( $path ) );
		}
	}

	/** Is this one of WordPress's own files, exactly as WordPress.org gives it? */
	private function untouched( $full ) {
		$sums = (array) $this->core();
		$in   = $this->rel( $full );
		return isset( $sums[ $in ] ) && self::official( $full, array( $sums[ $in ] ), true );
	}

	/** Whose programs do these server rules govern? */
	private function place( $path ) {
		$in = str_replace( '\\', '/', dirname( $path ) ) . '/';
		if ( $in === $this->root . 'wp-admin/' ) {
			return 'admin';
		}
		if ( 0 !== strpos( $this->root, $in ) ) {
			return '';
		}
		return VigilWP_Rescue_Judge::opens( $this->read( $this->root . 'wp-admin/.htaccess', self::RULES ) ) ? 'front' : 'root';
	}

	/** Takes planted programs and hidden links out of a text, and leaves the text. */
	private function wash( $html ) {
		return VigilWP_Rescue_Judge::wash( $html, ! $this->topic() );
	}

	/** The same through a list of settings. */
	private function wash_all( $v, &$why ) {
		if ( is_string( $v ) ) {
			if ( false === stripos( $v, '<' ) ) {
				return $v;
			}
			if ( preg_match( '/^(?:[aOCE]:\d+:|s:\d+:")/', $v ) ) { // some plugins pack a list themselves before they save it: a word less inside, and nobody can open it any more
				$in  = $this->unpack( $v );
				$w   = array();
				$in  = null === $in ? null : $this->wash_all( $in, $w );
				$why = array_values( array_unique( array_merge( $why, $w ) ) );
				return $w ? serialize( $in ) : $v; // phpcs:ignore
			}
			list( $new, $w ) = $this->wash( $v );
			$why             = array_values( array_unique( array_merge( $why, $w ) ) );
			return $new;
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $x ) {
				$v[ $k ] = $this->wash_all( $x, $why );
			}
		}
		return $v;
	}

	private function is_spam_name( $slug, $title ) {
		$slug = strtolower( rawurldecode( (string) $slug ) );
		return preg_match( self::SPAM_SLUG, $slug ) || preg_match( self::SPAM_SLUG, preg_replace( '/[^\p{L}\p{N}]+/u', '-', function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $title, 'UTF-8' ) : strtolower( (string) $title ) ) );
	}

	/**
	 * A security plugin that starts before the site brings dozens of its own files along. One question about each would say nothing:
	 * a file in the folder of a plugin is looked at with that plugin, where it is compared with the original, and what a firewall
	 * writes for itself is judged in its own folder. Anything else that starts there is still asked about.
	 */
	private function started_by( $f, $chief ) {
		if ( $this->in_plugin( $f ) ) {
			return true;
		}
		$own = array(
			'wordfence-waf.php'  => '#/wflogs/[\w-]+\.php$#',
			'aios-bootstrap.php' => '#/uploads/aios/firewall-rules/settings\.php$#',
			'ninjafirewall.php'  => '#/nfwlog/(?:[\w-]+/)*[\w.-]+\.php$#',
		);
		$is = basename( $chief );
		return isset( $own[ $is ] ) && preg_match( $own[ $is ], $f ) && $this->is_guard( $chief );
	}

	/** A program that starts before the whole site: certain when it hides or looks planted, a question when it is calm. */
	private function first( $path ) {
		$name          = str_replace( '\\', '/', $path );
		list( $score ) = VigilWP_Rescue_Judge::code( $this->read( $path ) );
		return $score >= VigilWP_Rescue_Judge::ASK || ! preg_match( '/\.(?:php\d?|phtml|inc)$/i', $name ) || preg_match( '#/\.|/uploads/|/cache/|/te?mp/|/fonts?/|/images?/#i', $name ) ? 2 : 1;
	}

	/** Security plugins that also start before the site. */
	private function is_guard( $path ) {
		$names = array(
			'bootstrap.php'          => '/Jetpack|WebARX|patchstack/i',
			'firewall.php'           => '/NinjaFirewall|NFW_|nfw_|rsssl/i',
			'astra-inc.php'          => '/getastra|Astra/i',
			'advanced-headers.php'   => '/really.simple|rsssl/i',
			'waf.php'                => '/Shield|Jetpack|Virusdie|Imunify/i',
			'wordfence-waf.php'      => '/wf[W]AF|WFWAF/',
			'malcare-waf.php'        => '/MalCare|BlogVault|BVWAF|bv_/i',
			'aios-bootstrap.php'     => '/AIOWPS|AIOS|simba/i',
			'aiowps-bootstrap.php'   => '/AIOWPS|AIOS/i',
			'ninjafirewall.php'      => '/NinjaFirewall|NFW_/i',
			'patchstack-prepend.php' => '/patchstack/i',
			'autoptimize_404_handler.php' => '/autoptimize/i',
		);
		$base = basename( $path );
		if ( ! isset( $names[ $base ] ) || ! is_file( $path ) ) {
			return false;
		}
		$code = $this->read( $path, 65536 );
		list( $score ) = VigilWP_Rescue_Judge::code( $code );
		return preg_match( $names[ $base ], $code ) && $score < VigilWP_Rescue_Judge::SURE;
	}

	/** Nothing in this program looks planted. */
	private function calm( $path ) {
		list( $score ) = VigilWP_Rescue_Judge::code( $this->read( $path ) );
		return $score < VigilWP_Rescue_Judge::ASK;
	}

	/** Certain? A program that is only hard to read may be a paid one that protects its licence. */
	private function sure( $score, array $why ) {
		return $score >= VigilWP_Rescue_Judge::SURE && array( 'scrambled' ) !== array_values( array_diff( $why, array( 'never_in_plugin', 'never_in_theme' ) ) );
	}

	/** Is it proven? Hiding alone is not: some agencies hide their own plugin. Hiding and something else is. */
	private function proven( $score, $why, $hidden ) {
		return $this->sure( $score, $why ) || $hidden && $score >= VigilWP_Rescue_Judge::ASK && array_diff( $why, array( 'hides_person', 'hides_plugin', 'visitors_only', 'hidden_from_you', 'known_name', 'names_family' ) );
	}

	/** Does this program pose as a picture, or hide behind a dot? Nobody honest does that. ".inc" and ".bak" are honest habits. */
	private function poses( $name ) {
		return 1 === preg_match( '/\.(?:ico|jpe?g|png|gif|bmp|webp|suspected)$|^\./i', $name );
	}

	/** A calm program under another kind of name: ".inc" is an honest habit, and a ".txt" can quote a program. A picture never does. */
	private function quotes( $path, $code ) {
		$name = basename( $path );
		if ( preg_match( self::PHP, $name ) || preg_match( '/\.(?:ico|jpe?g|png|gif|bmp|webp)$|^\./i', $name ) ) {
			return false;
		}
		list( $score ) = VigilWP_Rescue_Judge::code( $code );
		return $score < VigilWP_Rescue_Judge::ASK;
	}

	/** A picture or a text that is really a program. */
	private function carries_php( $path ) {
		$name = basename( $path );
		if ( $this->is_data( $path ) || '.' !== $name[0] && ! preg_match( '/\.(?:ico|jpe?g|png|gif|bmp|webp|txt|log|dat|tmp|bak|suspected|css|zip|inc|module)$|^[^.]+$/i', $name ) ) {
			return false;
		}
		$size = @filesize( $path ); // phpcs:ignore
		if ( ! $size || preg_match( self::PACKED, $name ) || ( $size > self::MOST && ! preg_match( '/\.ico$/i', $name ) ) ) {
			return false;
		}
		$head = $this->read( $path, preg_match( '/\.(?:ico|suspected)$|^\./i', $name ) ? 262144 : 2048 );
		if ( preg_match( '/<\?php\s/i', $head ) ) {
			return true;
		}
		return (bool) preg_match( '/<\?=\s*[$@`][\x09\x0A\x0D\x20-\x7E]{24}/', $head ); // the numbers of a photo can form "<?=" by chance: words must follow
	}

	private function find( $area, $kind, $sure, $name, $why = array(), $x = array() ) {
		if ( in_array( 'hackers_address', $why, true ) ) {
			$this->hit( 'hostile' );
		}
		foreach ( $this->state['found'] as &$f ) {
			if ( $f['n'] === $name && $f['k'] === $kind && 'wash' !== $kind && 'pages' !== $kind ) { // the same thing, seen from another side
				$f['s'] = max( $f['s'], $sure );
				$f['w'] = array_values( array_unique( array_merge( $f['w'], $why ) ) );
				return;
			}
		}
		unset( $f );
		$this->state['last'] = ( isset( $this->state['last'] ) ? $this->state['last'] : 0 ) + 1;
		$this->state['found'][] = array(
			'id' => $this->state['last'],
			'a'  => $area,
			'k'  => $kind,
			's'  => $sure,
			'n'  => $name,
			'w'  => array_values( array_unique( $why ) ),
			'x'  => $x,
		);
	}

	private function note( $code, $value = '' ) {
		$this->state['notes'][] = array( $code, $value );
	}

	private function count( $what ) {
		$this->state['count'][ $what ] = ( isset( $this->state['count'][ $what ] ) ? $this->state['count'][ $what ] : 0 ) + 1;
	}

	private function facts( $path, $code = null ) {
		$x = array( 'size' => (int) @filesize( $path ), 'time' => (int) @filemtime( $path ) ); // phpcs:ignore
		if ( null !== $code ) {
			$x['eg'] = substr( preg_replace( '/\s+/', ' ', $code ), 0, 300 );
		}
		return $x;
	}

	/** Goes through a folder a little at a time. */
	private function walk( $key, $top, $each, $deep = 30 ) {
		$w = isset( $this->state['walk'][ $key ] ) ? $this->state['walk'][ $key ] : array( 'dirs' => array( array( $this->rel( rtrim( str_replace( '\\', '/', $top ), '/' ) ), 0 ) ), 'cur' => null, 'at' => 0 );
		if ( ! empty( $w['done'] ) ) {
			return true;
		}
		$skip = $this->load( 'skip' );
		$mine = rtrim( $this->dir, '/' );
		while ( null !== $w['cur'] || $w['dirs'] ) {
			if ( null === $w['cur'] ) {
				$w['cur'] = array_pop( $w['dirs'] );
				$w['at']  = 0;
			}
			$dir  = $this->abs( $w['cur'][0] );
			$list = @scandir( $dir ); // phpcs:ignore
			$n    = $list ? count( $list ) : 0;
			for ( $i = $w['at']; $i < $n; $i++ ) {
				if ( 0 === $i % 20 && $this->left() <= 0 ) {
					$w['at']                       = $i;
					$this->state['walk'][ $key ] = $w;
					return false;
				}
				if ( '.' === $list[ $i ] || '..' === $list[ $i ] ) {
					continue;
				}
				$path = $dir . '/' . $list[ $i ];
				if ( is_link( $path ) || $this->is_data( $path ) ) {
					continue;
				}
				if ( is_dir( $path ) ) {
					if ( $path !== $mine && $w['cur'][1] < $deep && 'node_modules' !== $list[ $i ] ) {
						$w['dirs'][] = array( $this->rel( $path ), $w['cur'][1] + 1 );
					}
					continue;
				}
				$this->now = $path;
				if ( ! isset( $skip[ $path ] ) || $skip[ $path ] !== $this->mark( $path ) ) {
					$each( $path, $list[ $i ] );
				}
			}
			$w['cur'] = null;
		}
		$this->now                   = '';
		$this->state['walk'][ $key ] = array( 'done' => 1 );
		return true;
	}

	private function skipped( $path ) {
		$skip = $this->load( 'skip' );
		return isset( $skip[ $path ] ) && $skip[ $path ] === $this->mark( $path ) || ( '' !== $this->env['self'] && 0 === strpos( $path, $this->env['self'] . '/' ) );
	}

	/** The name and version that a plugin gives itself. */
	private function header( $path ) {
		foreach ( (array) @scandir( $path ) as $f ) { // phpcs:ignore
			if ( ! preg_match( '/\.php$/i', $f ) || ! is_file( $path . '/' . $f ) ) {
				continue;
			}
			$h = $this->read( $path . '/' . $f, 8192 );
			if ( preg_match( '/^[ \t\/*#@]*Plugin Name:\s*(.+)$/mi', $h, $m ) ) {
				return array( 'file' => $f, 'name' => trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $m[1] ) ), 'version' => preg_match( '/^[ \t\/*#@]*Version:\s*([\w.\-+]+)/mi', $h, $v ) ? $v[1] : '' );
			}
		}
		return null;
	}

	private function title( $code, $name ) {
		return preg_match( '/^[ \t\/*#@]*Plugin Name:\s*(.+)$/mi', $code, $m ) ? trim( $m[1] ) : $name;
	}

	/** Is this plugin missing from the list that the dashboard shows? */
	private function unlisted( $file ) {
		return isset( $this->env['visible']['plugins'] ) && ! in_array( $file, (array) $this->env['visible']['plugins'], true );
	}

	private function active( $slug ) {
		static $on = null;
		if ( null === $on ) {
			$on = (array) $this->unpack( $this->option( 'active_plugins' ) );
		}
		foreach ( $on as $p ) {
			if ( 0 === strpos( (string) $p, $slug . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ known attacks */

	private function cases() {
		static $c = null;
		if ( null === $c ) {
			$c = include __DIR__ . '/cases.php';
		}
		return $c;
	}

	private function hit( $case ) {
		$this->state['cases'][ $case ] = 'found';
	}

	/** What a program does, and what its name says: some attacks always name their files the same way. */
	private function judge( $where, $name, $code ) {
		list( $score, $why ) = VigilWP_Rescue_Judge::code( $code );
		$case                = $this->case_file( $where, $name );
		if ( $case ) {
			$this->hit( $case );
			$score += 200;
			$why[]  = 'known_family';
		}
		return array( $score, array_values( array_unique( $why ) ) );
	}

	/** This version lets attackers in. Some plugins only do when a setting is on: say which one, unless they are all off. */
	private function exposed( $slug, $version, $title ) {
		foreach ( $this->cases() as $id => $c ) {
			if ( isset( $c['plugins'][ $slug ] ) && version_compare( $version, $c['plugins'][ $slug ][0], '>=' ) && version_compare( $version, $c['plugins'][ $slug ][1], '<=' ) ) {
				if ( ! isset( $this->state['cases'][ $id ] ) ) {
					$this->state['cases'][ $id ] = 'exposed';
				}
				$this->note( 'update', ( '' !== $title ? $title : $slug ) . ' ' . $version );
				if ( isset( $c['doors'] ) && $this->active( $slug ) ) {
					$set = $this->unpack( $this->option( $c['doors'][0] ) );
					$on  = is_array( $set ) ? array_keys( array_filter( array_intersect_key( $set, array_flip( $c['doors'][1] ) ) ) ) : $c['doors'][1];
					if ( $on ) {
						$this->note( 'open_door', implode( ', ', $on ) );
					}
				}
			}
		}
	}

	private function case_match( $field, $value ) {
		foreach ( $this->cases() as $id => $c ) {
			if ( isset( $c[ $field ] ) && preg_match( $c[ $field ], $value ) ) {
				return $id;
			}
		}
		return null;
	}

	/** Nothing can happen in this file. A name that a known attack leaves behind still counts, unless the file is really empty. */
	private function idle( $where, $name, $code ) {
		return VigilWP_Rescue_Judge::is_silent( $code ) || VigilWP_Rescue_Judge::is_idle( $code ) && ! $this->case_file( $where, $name );
	}

	private function case_file( $where, $name ) {
		$id = $this->case_match( $where, $name );
		return $id ? $id : $this->case_match( 'anywhere', $name );
	}

	private function case_plugin( $slug, $title ) {
		$id = $this->case_match( 'folders', $slug );
		return $id || '' === $title ? $id : $this->case_match( 'titles', $title );
	}

	private function case_cron( $hook ) {
		return $this->case_match( 'timers', $hook );
	}

	private function case_user( $login, $mail ) {
		return $this->case_match( 'people', $login . ' ' . $mail );
	}

	/** The attack whose exact account stands in this program. Addresses with a number don't count: an honest one can look like them by chance. */
	private function case_maker( $code ) {
		preg_match_all( '/[\'"]([^\'"\s]{3,60})[\'"]/', $code, $m );
		$words = array_slice( array_unique( array_map( 'strtolower', $m[1] ) ), 0, 2000 );
		foreach ( array_slice( preg_grep( '/^[^@\d]+@[^@]+$/', $words ), 0, 50 ) as $mail ) {
			foreach ( $words as $login ) {
				$case = $this->case_user( $login, $mail );
				if ( $case ) {
					return $case;
				}
			}
		}
		return null;
	}

	private function case_option( $name, $value ) {
		$id = $this->case_match( 'options', $name );
		if ( $id ) {
			return $id;
		}
		foreach ( $this->cases() as $id => $c ) {
			if ( isset( $c['cached'] ) && preg_match( $c['cached'][0], $name ) && preg_match( $c['cached'][1], $value ) ) {
				return $id;
			}
		}
		return null;
	}

	/* ------------------------------------------------------------------ official originals */

	private function wp_version() {
		$v = $this->read( $this->root . 'wp-includes/version.php', 8192 );
		return array(
			preg_match( '/\$wp_version\s*=\s*[\'"]([^\'"]+)/', $v, $m ) ? $m[1] : '',
			preg_match( '/\$wp_local_package\s*=\s*[\'"]([\w]+)/', $v, $m ) ? $m[1] : 'en_US',
		);
	}

	/** The official list of WordPress files, with the fingerprint of each: SHA-256 from the package, or else WordPress.org's own list, which only has MD5. */
	private function core() {
		if ( null === $this->core ) {
			list( $v, $locale )              = $this->wp_version();
			$this->state['count']['version'] = $v;
			$this->core                      = array();
			foreach ( $this->package() as $name => $x ) {
				$this->core[ substr( $name, 10 ) ] = $x[0]; // without "wordpress/"
			}
			foreach ( $this->core ? array() : array_unique( array( $locale, 'en_US' ) ) as $l ) {
				$this->core = $this->core ? $this->core : (array) $this->old_list( $v, $l );
			}
		}
		return $this->core;
	}

	/** WordPress.org's list of WordPress's files: names and MD5. Empty when it has none for this version and language, null when it does not answer. */
	private function old_list( $v, $locale ) {
		$r = '' === $v ? null : json_decode( (string) $this->get( 'https://api.wordpress.org/core/checksums/1.0/?version=' . rawurlencode( $v ) . '&locale=' . rawurlencode( $locale ) ), true );
		if ( ! is_array( $r ) ) {
			return null;
		}
		$r = isset( $r['checksums'] ) && is_array( $r['checksums'] ) ? $r['checksums'] : array();
		return isset( $r[ $v ] ) && is_array( $r[ $v ] ) ? $r[ $v ] : $r;
	}

	private function package_url( $v, $locale ) {
		return 'https://downloads.wordpress.org/release/' . ( 'en_US' === $locale ? '' : rawurlencode( $locale ) . '/' ) . 'wordpress-' . rawurlencode( $v ) . '.zip';
	}

	/** What was read from the official package of this WordPress. Empty when it could not be read. */
	private function package() {
		if ( null === $this->package ) {
			$this->package      = array();
			list( $v, $locale ) = $this->wp_version();
			foreach ( '' === $v ? array() : array_unique( array( $locale, 'en_US' ) ) as $l ) {
				$f = $this->cached( $this->package_url( $v, $l ) . '#sha256' );
				$r = is_file( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of ours, without WordPress.
				if ( is_array( $r ) && $r && ( $l === $locale || array() === $this->old_list( $v, $locale ) ) ) { // the English files only count when WordPress.org has none in this language
					$this->package = $r;
					break;
				}
			}
		}
		return $this->package;
	}

	/**
	 * Reads WordPress's official package and makes the fingerprint of every file in it. This is the one long download of a
	 * look (13 to 27 MB), so it goes on where it stopped, and gives up when the connection would need more than three minutes.
	 */
	private function scan_package() {
		$c                  = &$this->state['cur'];
		list( $v, $locale ) = $this->wp_version();
		if ( ! isset( $c['url'] ) ) {
			$demo = function_exists( 'php_uname' ) && 'Emscripten' === php_uname( 's' ); // WordPress's demo inside a browser can't ask for a part, and somebody's phone would load all 44 MB
			if ( '' === $v || $demo || $this->package() || ! function_exists( 'inflate_init' ) ) {
				return true;
			}
			$c = array( 'url' => $this->package_url( $v, $locale ), 'bad' => 0, 'read' => 0, 'spent' => 0, 'share' => 0 );
			$this->save( 'package', array() );
		}
		$tried = array_filter( $this->load( 'tried' ), function ( $at ) {
			return $at > time() - 600;
		} );
		$this->save( 'tried', array_merge( $tried, array( time() ) ) );
		$p    = new VigilWP_Rescue_Package( $this->load( 'package' ) );
		$stop = count( $tried ) > 1; // twice, this server stopped the program in the middle of a step: then without the package
		$slow = function () use ( &$c, &$t, &$p ) { // more than three minutes, at the speed so far?
			$spent = $c['spent'] + microtime( true ) - $t;
			return $spent > 6 && $spent + $p->left() * $spent / max( 1, $c['read'] ) > 180;
		};
		while ( ! $stop && $this->left() > 0 ) {
			$t     = microtime( true );
			$n     = $c['read'];
			$whole = $this->part( $c['url'], $p->next(), function ( $d, $whole ) use ( &$c, &$p, $slow ) {
				$c['read'] += strlen( $d );
				return $p->feed( $d, $whole ) && $this->left() > 0 && ! $slow();
			} );
			if ( null === $whole && $c['url'] !== $this->package_url( $v, 'en_US' ) && array() === $this->old_list( $v, $locale ) ) { // WordPress.org does not know this language: then the site has the English files
				$c['url'] = $this->package_url( $v, 'en_US' );
				continue;
			}
			$n    = $n < $c['read'];
			$stop = null === $whole || $slow();
			if ( $p->broken ) { // damaged on the way, or replaced meanwhile: once more from the beginning, but only once
				$c['bad'] += 2;
				$p         = new VigilWP_Rescue_Package();
			}
			$c['bad']            += $n ? 0 : 1;
			$c['spent']          += microtime( true ) - $t;
			$c['share']           = round( $c['read'] / max( 1, $c['read'] + $p->left() ), 2 );
			$this->state['down'] = $n || null === $whole ? 0 : ( isset( $this->state['down'] ) ? $this->state['down'] : 0 ) + 1;
			if ( ! $p->next() ) {
				$f = $this->cached( $c['url'] . '#sha256' );
				$x = $f . '.' . bin2hex( random_bytes( 4 ) ); // several sites may share this folder
				@file_put_contents( $x, json_encode( $p->result() ) ) && @rename( $x, $f ) || @unlink( $x ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- on a full disk the old list helps out.
				$this->package = $p->result();
				$this->core    = null;
				$stop          = true;
			}
			$stop = $stop || $c['bad'] >= 3 || ! $c['read'] && $c['bad'] >= 2;
		}
		$this->save( 'tried', array() );
		$this->save( 'package', $stop ? array() : $p->export() );
		return $stop;
	}

	/** One file out of the official package. */
	private function from_package( $name ) {
		$all  = $this->package();
		$name = 'wordpress/' . $name;
		if ( isset( $all[ $name ] ) ) {
			list( $v, $locale ) = $this->wp_version();
			foreach ( array_unique( array( $locale, 'en_US' ) ) as $l ) {
				$p = VigilWP_Rescue_Package::one( $name, $all[ $name ] );
				if ( null !== $this->part( $this->package_url( $v, $l ), $p->next(), array( $p, 'feed' ) ) ) {
					return $p->text;
				}
			}
		}
		return null;
	}

	private function sums_url( $slug, $version ) {
		return 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $version ) . '.json';
	}

	private function theme_url( $slug, $version ) {
		return 'https://downloads.wordpress.org/theme/' . rawurlencode( $slug ) . '.' . rawurlencode( $version ) . '.zip';
	}

	private function zip( $url ) {
		if ( ! class_exists( 'ZipArchive' ) || ! $this->get( $url ) ) {
			return null;
		}
		$z = new ZipArchive();
		return true === $z->open( $this->cached( $url ) ) ? $z : null;
	}

	/** The official fingerprints of a plugin's file: SHA-256. MD5 only if WordPress.org gave nothing better. */
	private static function prints( array $x ) {
		return array_map( 'strval', array_values( (array) ( empty( $x['sha256'] ) ? $x['md5'] : $x['sha256'] ) ) );
	}

	/** Does a text, or a file, have one of these fingerprints? MD5 only counts when WordPress.org gave nothing better that day: see SECURITY.md. */
	private static function official( $what, array $prints, $file = false ) {
		foreach ( $prints as $p ) {
			$how = 64 === strlen( $p ) ? 'sha256' : 'md5';
			if ( '' !== $p && hash_equals( $p, (string) ( $file ? @hash_file( $how, $what ) : hash( $how, $what ) ) ) ) { // phpcs:ignore
				return true;
			}
		}
		return false;
	}

	/** The official original of a file, only if its fingerprint is right. */
	private function original( $x, array $prints ) {
		$ok = function ( $s ) use ( $prints ) {
			return is_string( $s ) && '' !== $s && self::official( $s, $prints );
		};
		$path = implode( '/', array_map( 'rawurlencode', explode( '/', $x['in'] ) ) );
		if ( 'plugin' === $x['from'] ) {
			$s = $this->get( 'https://plugins.svn.wordpress.org/' . rawurlencode( $x['slug'] ) . '/tags/' . rawurlencode( $x['version'] ) . '/' . $path );
			if ( $ok( $s ) ) {
				return $s;
			}
			$z = $this->zip( 'https://downloads.wordpress.org/plugin/' . rawurlencode( $x['slug'] ) . '.' . rawurlencode( $x['version'] ) . '.zip' );
			$s = $z ? $z->getFromName( $x['slug'] . '/' . $x['in'] ) : null;
			return $ok( $s ) ? $s : null;
		}
		if ( 'theme' === $x['from'] ) {
			$z = $this->zip( $this->theme_url( $x['slug'], $x['version'] ) );
			$s = $z ? $z->getFromName( $x['slug'] . '/' . $x['in'] ) : null;
			return $ok( $s ) ? $s : null;
		}
		list( $v, $locale ) = $this->wp_version();
		if ( isset( $x['version'] ) ) {
			$v = $x['version'];
		}
		$s = $this->get( 'https://core.svn.wordpress.org/tags/' . rawurlencode( $v ) . '/' . $path );
		if ( $ok( $s ) ) {
			return $s;
		}
		$s = $this->from_package( $x['in'] );
		if ( $ok( $s ) ) {
			return $s;
		}
		$z = $this->package() ? null : $this->zip( $this->package_url( $v, $locale ) );
		$s = $z ? $z->getFromName( 'wordpress/' . $x['in'] ) : null;
		return $ok( $s ) ? $s : null;
	}

	private function cached( $url ) {
		return ( isset( $this->env['cache'] ) ? rtrim( $this->env['cache'], '/' ) . '/' : $this->dir . 'c/' ) . md5( $url );
	}

	/** Reads an official address: text when it exists, null when it does not, false when the network fails. */
	private function get( $url ) {
		$file = $this->cached( $url );
		if ( is_file( $file ) ) {
			$s = file_get_contents( $file ); // phpcs:ignore
			return '' === $s ? null : $s;
		}
		$got = $this->fetch( array( $url ) );
		return $got[ $url ];
	}

	private function fetch( array $urls ) {
		$out = array();
		foreach ( array_chunk( $urls, 8 ) as $group ) {
			$down = isset( $this->state['down'] ) ? $this->state['down'] : 0;
			if ( $down >= 3 ) { // nobody answers today: not another minute of waiting
				$out += array_fill_keys( $group, false );
				continue;
			}
			$this->state['down'] = $down + 1; // back to zero with the first answer
			if ( function_exists( 'curl_multi_init' ) ) {
				$all = curl_multi_init(); // phpcs:disable WordPress.WP.AlternativeFunctions
				$h   = array();
				foreach ( $group as $u ) {
					$c = $this->curl( $u, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_ENCODING => '' ) );
					curl_multi_add_handle( $all, $c );
					$h[ $u ] = $c;
				}
				do {
					$s = curl_multi_exec( $all, $on );
					if ( $on ) {
						curl_multi_select( $all, 0.5 );
					}
				} while ( $on && CURLM_OK === $s );
				foreach ( $h as $u => $c ) {
					$out[ $u ] = $this->keep( $u, (int) curl_getinfo( $c, CURLINFO_RESPONSE_CODE ), curl_multi_getcontent( $c ) );
					curl_multi_remove_handle( $all, $c );
				}
				curl_multi_close( $all ); // phpcs:enable
				continue;
			}
			foreach ( $group as $u ) {
				$h         = @fopen( $u, 'r', false, stream_context_create( array( 'http' => array( 'timeout' => 30, 'ignore_errors' => true, 'user_agent' => 'VigilWP-Rescue/' . self::VERSION ) ) ) ); // phpcs:ignore
				$s         = $h ? stream_get_contents( $h ) : false;
				$head      = $h ? (array) stream_get_meta_data( $h )['wrapper_data'] : array();
				$code      = $head && preg_match_all( '/^HTTP\/\S+\s+(\d{3})/m', implode( "\n", $head ), $m ) ? (int) end( $m[1] ) : 0;
				$out[ $u ] = $this->keep( $u, $code, $s );
			}
		}
		return $out;
	}

	private function curl( $url, array $more ) {
		$ca = $this->root . 'wp-includes/certificates/ca-bundle.crt';
		$c  = curl_init( $url ); // phpcs:disable WordPress.WP.AlternativeFunctions -- WordPress is not loaded here.
		curl_setopt_array( $c, $more + array( CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'VigilWP-Rescue/' . self::VERSION ) );
		if ( ! ini_get( 'curl.cainfo' ) && ! ini_get( 'openssl.cafile' ) && is_file( $ca ) ) {
			curl_setopt( $c, CURLOPT_CAINFO, $ca );
		} // phpcs:enable
		return $c;
	}

	/**
	 * Reads a part of an official address and hands it over as it arrives. What has arrived counts, even when the
	 * connection breaks or $eat has had enough.
	 *
	 * @param string   $range As in HTTP: "0-99", "100-" or "-50" for the end.
	 * @param callable $eat   Gets every piece, and the size of the whole. Answers false when it wants no more.
	 * @return int|null|false The size of the whole. null: it does not exist. false: no answer, or a server that only gives everything.
	 */
	private function part( $url, $range, $eat ) {
		$code  = 0;
		$whole = 0;
		$head  = function ( $line ) use ( &$code, &$whole, $range ) {
			if ( preg_match( '/^HTTP\/\S+\s+(\d{3})/', $line, $m ) ) {
				$code  = (int) $m[1];
				$whole = 0;
			} elseif ( preg_match( '/^Content-Range:\s*bytes\s+(\d+)-\d+\/(\d+)/i', $line, $m ) && ( '-' === $range[0] || (int) $range === (int) $m[1] ) ) {
				$whole = (int) $m[2];
			}
		};
		if ( function_exists( 'curl_init' ) ) {
			$c = $this->curl( $url, array(
				CURLOPT_RANGE           => $range,
				CURLOPT_TIMEOUT         => 12 + (int) max( 0, $this->left() ),
				CURLOPT_LOW_SPEED_LIMIT => 1000, // ten seconds with next to nothing: that is no connection
				CURLOPT_LOW_SPEED_TIME  => 10,
				CURLOPT_HEADERFUNCTION  => function ( $c, $line ) use ( $head ) {
					$head( $line );
					return strlen( $line );
				},
				CURLOPT_WRITEFUNCTION   => function ( $c, $d ) use ( &$code, &$whole, $eat ) {
					return 206 === $code && $whole && $eat( $d, $whole ) ? strlen( $d ) : 0; // 0 hangs up
				},
			) );
			curl_exec( $c ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec
		} else {
			$h = @fopen( $url, 'r', false, stream_context_create( array( 'http' => array( 'timeout' => 10, 'ignore_errors' => true, 'user_agent' => 'VigilWP-Rescue/' . self::VERSION, 'header' => "Range: bytes=$range\r\n" ) ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- no connection is an answer too.
			array_map( $head, $h ? (array) stream_get_meta_data( $h )['wrapper_data'] : array() );
			while ( $h && 206 === $code && $whole && '' !== ( $d = (string) fread( $h, 32768 ) ) && $eat( $d, $whole ) ); // phpcs:ignore
		}
		return 404 === $code || 410 === $code ? null : ( 206 === $code && $whole ? $whole : false );
	}

	private function keep( $url, $code, $body ) {
		if ( $code && $code < 429 ) {
			$this->state['down'] = 0;
		}
		if ( 200 === $code && is_string( $body ) && '' !== $body ) {
			file_put_contents( $this->cached( $url ), $body ); // phpcs:ignore
			return $body;
		}
		if ( 404 === $code || 410 === $code ) {
			file_put_contents( $this->cached( $url ), '' ); // phpcs:ignore
			return null;
		}
		return false;
	}

	/* ------------------------------------------------------------------ small tools */

	private function left() {
		return $this->budget - ( microtime( true ) - $this->t0 );
	}

	private function rel( $p ) {
		$p = str_replace( '\\', '/', $p );
		return 0 === strpos( $p, $this->root ) ? substr( $p, strlen( $this->root ) ) : $p;
	}

	private function abs( $r ) {
		return '' !== $r && ( '/' === $r[0] || preg_match( '/^[a-z]:\//i', $r ) ) ? $r : $this->root . $r;
	}

	private function read( $path, $max = self::MOST ) {
		$s = @file_get_contents( $path, false, null, 0, $max ); // phpcs:ignore
		return false === $s ? '' : $s;
	}

	private function load( $name ) {
		$f = $this->dir . $name . '.php';
		$v = is_file( $f ) ? json_decode( substr( (string) file_get_contents( $f ), strlen( self::SHUT ) ), true ) : null; // phpcs:ignore
		return is_array( $v ) ? $this->exact( $v, true ) : array();
	}

	/** Answers false when the disk does not take it. The old one is still there then. */
	private function save( $name, $value ) {
		$f = $this->dir . $name . '.php';
		$s = self::SHUT . json_encode( $this->exact( $value ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		if ( strlen( $s ) === @file_put_contents( $f . '.new.php', $s ) && @rename( $f . '.new.php', $f ) ) { // phpcs:ignore
			return true;
		}
		@unlink( $f . '.new.php' ); // phpcs:ignore
		return false;
	}

	/** JSON holds clean text only, and a hacker can give a file a name that isn't: such a name is kept byte for byte. */
	private function exact( $v, $back = false ) {
		if ( is_array( $v ) ) {
			$out = array();
			foreach ( $v as $k => $x ) {
				$out[ is_string( $k ) ? $this->exact( $k, $back ) : $k ] = $this->exact( $x, $back );
			}
			return $out;
		}
		if ( ! is_string( $v ) ) {
			return $v;
		}
		if ( $back ) {
			return 0 === strncmp( $v, "\1b64:", 5 ) ? base64_decode( substr( $v, 5 ) ) : $v; // phpcs:ignore
		}
		return preg_match( '//u', $v ) && 0 !== strncmp( $v, "\1b64:", 5 ) ? $v : "\1b64:" . base64_encode( $v ); // phpcs:ignore
	}

	private function unpack( $s ) {
		if ( ! is_string( $s ) || ! preg_match( '/^(?:a|s|i|b|d|O):|^N;/', $s ) ) {
			return null;
		}
		$v = @unserialize( $s, array( 'allowed_classes' => false ) ); // phpcs:ignore
		return false === $v && 'b:0;' !== $s ? null : $v;
	}

	/* ------------------------------------------------------------------ the database, without WordPress in between */

	private function db() {
		if ( null !== $this->db ) {
			return $this->db;
		}
		$this->db = false;
		if ( $this->lite() ) {
			if ( is_file( $this->env['db']['file'] ) && class_exists( 'PDO' ) && in_array( 'sqlite', PDO::getAvailableDrivers(), true ) ) {
				try {
					$this->db = new PDO( 'sqlite:' . $this->env['db']['file'], null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT, PDO::ATTR_TIMEOUT => 8, PDO::ATTR_STRINGIFY_FETCHES => true ) );
				} catch ( Exception $x ) {
					$this->db = false;
				}
			}
			return $this->db;
		}
		if ( ! function_exists( 'mysqli_init' ) || empty( $this->env['db'] ) ) {
			return false;
		}
		$d    = $this->env['db'];
		$host = (string) $d['host'];
		$port = null;
		$sock = null;
		if ( preg_match( '/^([^:]*):(\/.+)$/', $host, $m ) ) {
			list( , $host, $sock ) = $m;
		} elseif ( preg_match( '/^\[([^\]]+)\](?::(\d+))?$/', $host, $m ) ) {
			$host = $m[1];
			$port = isset( $m[2] ) ? (int) $m[2] : null;
		} elseif ( preg_match( '/^([^:]*):(\d+)$/', $host, $m ) ) {
			$host = $m[1];
			$port = (int) $m[2];
		}
		mysqli_report( MYSQLI_REPORT_OFF );
		$c = mysqli_init();
		$c->options( MYSQLI_OPT_CONNECT_TIMEOUT, 8 );
		if ( @$c->real_connect( '' === $host ? 'localhost' : $host, $d['user'], $d['pass'], $d['name'], $port ? $port : 3306, $sock, isset( $d['flags'] ) ? (int) $d['flags'] : 0 ) ) { // phpcs:ignore
			$set = empty( $d['charset'] ) || preg_match( '/^utf8(?:mb3)?$/i', $d['charset'] ) ? 'utf8mb4' : $d['charset']; // for MySQL, "utf8" has no emoji: they would come back as "?", and be written like that
			@$c->set_charset( $set ) || @$c->set_charset( $d['charset'] ); // phpcs:ignore
			$c->query( "SET SESSION sql_mode=''" );
			$this->db = $c;
		}
		return $this->db;
	}

	/** Is this the file that holds the whole database (SQLite), or one of the notes beside it? A page that speaks of "<?php" makes no program of it. */
	private function is_data( $path ) {
		return $this->lite() && preg_match( '/^' . preg_quote( str_replace( '\\', '/', $this->env['db']['file'] ), '/' ) . '(?:-(?:wal|shm|journal))?$/', str_replace( '\\', '/', $path ) );
	}

	/** Does this site keep its whole database in one file (SQLite)? */
	private function lite() {
		return ! empty( $this->env['db']['file'] );
	}

	/** A value inside quotes. */
	private function esc( $s ) {
		if ( $this->lite() ) {
			return str_replace( "'", "''", (string) $s );
		}
		return $this->db() ? $this->db()->real_escape_string( (string) $s ) : addslashes( (string) $s );
	}

	/** A value with its quotes. SQLite would stop reading a question at a byte zero, and saved objects are full of them. */
	private function q( $s ) {
		return $this->lite() && false !== strpos( (string) $s, "\0" ) ? "CAST(X'" . bin2hex( (string) $s ) . "' AS TEXT)" : "'" . $this->esc( $s ) . "'";
	}

	/** Rows, or null when the question failed. */
	private function rows( $sql, $quiet = false ) {
		$c = $this->db();
		$r = $c ? $c->query( $sql ) : false;
		if ( false === $r ) {
			$why = $c ? ( $this->lite() ? implode( ' ', array_slice( $c->errorInfo(), 2 ) ) : $c->error ) : '';
			if ( $c && ! $quiet && ! in_array( array( 'database', $why ), $this->state['notes'], true ) ) {
				$this->note( 'database', $why );
			}
			return null;
		}
		if ( $this->lite() ) {
			return $r->columnCount() ? $r->fetchAll( PDO::FETCH_ASSOC ) : array();
		}
		$out = array();
		while ( true !== $r && $row = $r->fetch_assoc() ) { // phpcs:ignore
			$out[] = $row;
		}
		return $out;
	}

	private function one( $sql ) {
		$r = $this->rows( $sql );
		return $r ? reset( $r[0] ) : null;
	}

	private function option( $name ) {
		return $this->one( "SELECT option_value FROM `{$this->env['prefix']}options` WHERE option_name=" . $this->q( $name ) . " LIMIT 1" );
	}
}
