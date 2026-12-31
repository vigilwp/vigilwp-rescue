<?php
/**
 * VigilWP Rescue: reads a program the way an investigator would, and says why it looks planted.
 *
 * Words inside comments never count, and words inside quotes count as words, not as orders. Patterns are written
 * with one letter in brackets, so that another security tool does not mistake this list for the real thing.
 *
 * @license GPL-2.0-or-later
 */
class VigilWP_Rescue_Judge {

	const SURE = 90; // from here, we act
	const ASK  = 40; // from here, we ask the owner

	/** Without at least one of these, a program cannot do what a planted one does. */
	const HINT = '/bsc_s[l]_|bscS[l]|BSC_Script_L[o]ader|sys_integ[r]ity|SYS_I[N]T_|ev[a]l|ass[e]rt|create_f[u]nction|base64_d[e]code|gz(?:inf[l]ate|uncompress|decode)|str_r[o]t13|hex2b[i]n|shell_e[x]ec|passt[h]ru|\bsyst[e]m\b|\bex[e]c\b|p[o]pen|proc_[o]pen|move_uploaded_f[i]le|\$_FILES|pre_user_q[u]ery|pre_get_us[e]rs|all_pl[u]gins|admin[U]serList|wp_(?:cre[a]te|ins[e]rt)_user|wp_set_(?:auth_co[o]kie|current_us[e]r)|\bgoto\s|\\\\x[0-9a-f]{2}\\\\x|\\\\[0-7]{3}\\\\|googleb[o]t|bingb[o]t|impl[o]de|chr\s*\(|\$\{|\$[O0]{5}|file_put_cont[e]nts|curl_ex[e]c|is_user_logged_[i]n|php_un[a]me|`|\$_(?:GET|POST|REQUEST|COOKIE)|HTTP_(?:HOST|USER_AG[E]NT|REF[E]RER)|wp_foot[e]r|wp_he[a]d|authent[i]cate|wp_log[i]n\b|display\s*:\s*none|active_pl[u]gins|INP[U]T_|php:\/\/inp[u]t|get_par[a]m|base_conv[e]rt|curr[e]nt_user_can|(?:include|require)(?:_once)?\b[^;\n]{0,200}(?:\\\\x|\\\\[0-7]{2}|:\/\/|\.(?:ico|png|jpe?g|gif|bmp|webp|log|tmp|dat|woff2?|ttf|zip)\b)/i';

	/** Names that known planted programs carry. */
	const FAMILY = '/(?<![A-Za-z0-9+])(?:Files[M]an|W[S]O\s?[1-5]\.\d|b37[4]k|c99s[h](?:ell)?|r57s[h]ell|Indo[X]ploit(?:er)?|Alfa\s?Te[a]m\s?Shell|sole[v]isible|alfac[g]iapi|wee[v]ely|PHPS[P]Y|0x5a45555[3]|0byt3m[1]n1|Gel4[y]|Mr\.Com[b]et|wp[-_]v[c]d|WP_V_[C]D|div_code_n[a]me|xle[e]t|xm[r]ig|mine[x]mr|cryptoni[g]ht|wp_admin_users_prot[e]ct|_pre_user_[i]d|wp-antymal[w]ary|wp-media-[0-9a-f]{8}\.ph[p])(?![A-Za-z0-9+])|<title>[^<]{0,40}hacked\s+by|Bypass\s+(?:403|WAF)\s+Shell/i';

	/** Pills and gambling, in the languages that spammers use most. */
	const SPAM = '/(?<!\w)(?:casinos?|kasino\w*|cassino\w*|kaszin\w*|kazino\w*|казино|καζίνο\w*|娱乐场|赌场|카지노|カジノ|slots?|gacor|togel|sbobet|jackpots?|pokies|roulette|ruleta|blackjack|baccarat|sportsbook|bookmaker\w*|букмекер\w*|betting|wager\w*|bahis\w*|1xbet|1win|mostbet|pin-?up|vavada|free spins?|freispiele|gokkast\w*|tragaperras|tragamonedas|no deposit|viagra|cialis|kamagra|sildenafil|tadalafil|levitra)(?!\w)/iu';

	/** The address of the site itself: a program that sends visitors there does nothing strange. */
	public static $home = '';

	/** Splits a program into: what it does, the texts it carries, and the page it prints. */
	public static function read( $code ) {
		$does = '';
		$says = array();
		$page = '';
		if ( ! function_exists( 'token_get_all' ) ) {
			$does = preg_replace( array( '#/\*.*?\*/#s', '#(?<!:)//[^\n]*#' ), ' ', $code );
			return array( $does, array( $does ), '' );
		}
		foreach ( @token_get_all( $code ) as $t ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! is_array( $t ) ) {
				$does .= $t;
				continue;
			}
			switch ( $t[0] ) {
				case T_COMMENT:
				case T_DOC_COMMENT:
				case T_WHITESPACE:
					$does .= ' ';
					break;
				case T_INLINE_HTML:
					$page .= $t[1];
					$does .= ' ';
					break;
				case T_CONSTANT_ENCAPSED_STRING:
				case T_ENCAPSED_AND_WHITESPACE:
					$v      = trim( $t[1], "'\"" );
					$says[] = $v;
					$does  .= "'" . preg_replace( '/[^\w\-.\/:@ ]/', '~', substr( $v, 0, 60 ) ) . "'";
					break;
				case T_STRING:
					$does .= 'eval' === strtolower( $t[1] ) ? '_eval_' : $t[1]; // ->eval() of another library is not PHP's
					break;
				default:
					$does .= $t[1];
			}
		}
		return array( $does, $says, $page );
	}

	/**
	 * Gives a program a score and the reasons for it.
	 *
	 * @param string $code The program.
	 * @return array{0:int,1:string[]} Score, reasons.
	 */
	public static function code( $code ) {
		return array_slice( self::weigh( $code ), 0, 2 );
	}

	/** The same, and the points for each reason: reason => points. */
	private static function weigh( $code ) {
		$why   = array();
		$score = 0;
		$each  = array();
		$add   = function ( $points, $reason ) use ( &$why, &$score, &$each ) {
			if ( $points && ! in_array( $reason, $why, true ) ) {
				$why[]           = $reason;
				$score          += $points;
				$each[ $reason ] = $points;
			}
		};
		$top = substr( $code, 0, 1500 );
		if ( preg_match( '/ionCube|SourceGuardian|sg_load\s*\(/i', $top ) && preg_match( '/^<\?php\s*(?:\/\/0|@Zend|if\s*\(\s*!\s*(?:extension_loaded|function_exists))/i', $top ) ) {
			return array( 0, array( 'encoded' ), array() );
		}
		if ( ! preg_match( self::HINT, $code ) && ! self::family( $code ) && ! self::hostile( $code ) ) {
			return array( 0, array(), array() );
		}
		list( $does, $says, $page ) = self::read( $code );
		$text = implode( "\n", $says );
		$in   = function ( $re ) use ( $does ) {
			return 1 === preg_match( $re, $does );
		};
		$no  = '(?<![>:\w$])(?<!function )';
		$dec = '(?:base64_d[e]code|gzinf[l]ate|gzuncompress|gzdecode|str_r[o]t13|strrev|hex2b[i]n|convert_uudecode|rawurldecode|urldecode|pack|chr)';
		$get = '(?:file_get_contents|curl_ex[e]c|wp_remote_retrieve_body|wp_remote_get|get_option|get_transient|implode|join)';
		$run = '(?:ev[a]l|ass[e]rt|create_f[u]nction)';
		$cmd = '(?:syst[e]m|ex[e]c|shell_e[x]ec|passt[h]ru|p[o]pen|proc_[o]pen|pcntl_ex[e]c)';
		$req = '\$_(?:GET|POST|REQUEST|COOKIE|FILES|SERVER)\b';
		$sec = '\$_(?:GET|POST|REQUEST|COOKIE)\b';
		$any = '(?:\$_(?:GET|POST|REQUEST|COOKIE)\b|filter_input\s*\(\s*INPUT_(?:GET|POST|COOKIE)\b|\$_SERVER\s*\[\s*[\'"]HTTP_(?!HOST|REFERER|USER_AGENT|X_FORWARDED|X_REAL|ACCEPT|CLIENT_IP|CF_)|php:\/\/input|->get_(?:param|json_params|body)\s*\()';
		$var = '(?<![\w$>:])\$\w+\s*\('; // calls something whose name is in a variable

		// Runs something that it keeps hidden.
		$small  = strlen( $code ) < 6000;
		$checks = $in( '/current_user_can|check_admin_referer|check_ajax_referer|wp_verify_nonce|wp_authenticate|wp_signon|wp_check_password|check_password_reset_key|hash_equals|openssl_verify/i' );
		$evals = $in( "/$no$run\\s*\\(/i" );
		if ( $evals ) {
			if ( $in( "/$no$run\\s*\\(\\s*@?\\s*(?:'[^']{0,20}'\\s*\\.\\s*)?$dec\\s*\\(/i" ) || $in( "/{$no}create_f[u]nction\\s*\\(\\s*'[^']*'\\s*,\\s*@?$dec\\s*\\(/i" ) ) {
				$add( 100, 'hidden_code' );
			} elseif ( $in( "/{$no}ev[a]l\\s*\\(\\s*@?\\s*(?:'[^']{0,20}'\\s*\\.\\s*)?$get\\s*\\(/i" ) ) {
				$add( $checks && ! $in( "/{$no}ev[a]l\\s*\\([^;]{0,40}(?:file_get_contents|curl_ex[e]c|wp_remote_|implode|join)/i" ) ? 60 : 90, 'remote_code' ); // a developer's own notebook keeps its lines in the settings too
			}
			foreach ( array( array( $dec, 100, 'hidden_code' ), array( $get, $small ? 90 : 60, 'remote_code' ) ) as $r ) {
				preg_match_all( "/(\\$\\w+)\\s*\\.?=\\s*[^;]{0,300}?{$r[0]}\\s*\\(/i", $does, $m );
				foreach ( array_slice( array_unique( $m[1] ), 0, 60 ) as $v ) {
					$v = preg_quote( $v, '/' );
					if ( $in( "/{$no}ev[a]l\\s*\\(\\s*@?(?:'[^']{0,4}'\\s*\\.\\s*)?$v\\b/i" ) || $in( "/{$no}ass[e]rt\\s*\\(\\s*@?$v\\s*[,)]/i" ) || $in( "/{$no}create_f[u]nction\\s*\\([^;]{0,60}$v\\s*\\)/i" ) ) {
						$add( $r[1], $r[2] );
						break;
					}
				}
			}
		}
		if ( $evals && preg_match_all( '/(\$\w+)\s*\.?=\s*[^;]{0,120}\^[^;]{0,120};/', $does, $m ) ) {
			foreach ( array_unique( $m[1] ) as $v ) {
				if ( $in( "/{$no}ev[a]l\\s*\\(\\s*@?" . preg_quote( $v, '/' ) . '\b/i' ) ) {
					$add( 100, 'hidden_code' );
				}
			}
		}
		if ( preg_match_all( '/(\$\w+)\s*=\s*(?:chr\s*\(\s*\d+\s*\)\s*\.\s*){3,}|(\$\w+)\s*=\s*base_conv[e]rt\s*\(\s*\d{5,}\s*,\s*10\s*,\s*36/i', $does, $m ) ) {
			foreach ( array_filter( array_merge( $m[1], $m[2] ) ) as $v ) {
				if ( $in( '/(?<![\w$>:])' . preg_quote( $v, '/' ) . '\s*\(/' ) ) {
					$add( 100, 'broken_words' );
				}
			}
		}
		// Obeys whoever writes to it.
		if ( $in( "/$no(?:$run|$cmd)\\s*\\(\\s*[^;]{0,80}?$any/i" ) || $in( "/$sec\\s*\\[[^\\]]{1,60}\\]\\s*\\(/" ) || $in( "/`[^`]{0,200}$sec/" ) || $in( '/\$\{\s*\$\w+\s*\}\s*\[[^\]]*\]\s*\(/' )
			|| $in( "/$no(?:call_user_func|call_user_func_array|array_map|ob_start|register_shutdown_function)\\s*\\(\\s*@?$sec/i" ) || $in( "/$no(?:array_filter|usort|uasort|array_walk)\\s*\\([^,;()]{1,60},\\s*@?$sec/i" ) || $in( "/\\b(?:include|require)(?:_once)?\\s*\\(?\\s*@?$sec/i" ) ) {
			$add( 100, 'obeys_anyone' );
		} else {
			preg_match_all( "/(\\$\\w+)\\s*=\\s*@?(?:(?:stripslashes|trim|urldecode|rawurldecode|base64_d[e]code|str_r[o]t13|file_get_contents|isset|\\()\\s*\\(?\\s*'?)*@?$any/i", $does, $m );
			foreach ( array_slice( array_unique( $m[1] ), 0, 60 ) as $v ) {
				$v = preg_quote( $v, '/' );
				if ( $in( "/$no(?:$run|$cmd)\\s*\\([^;]{0,80}$v\\b/i" ) || ! $checks && $in( "/(?<![\\w$>:])$v\\s*\\(/" ) || $small && ! $checks && $in( "/$var\\s*@?$v\\s*\\[/" ) ) {
					$add( 100, 'obeys_anyone' );
					break;
				}
				if ( $small && ! $checks && $in( "/$no(?:file_put_cont[e]nts|fopen)\\s*\\(\\s*@?$v\\s*,/i" ) ) {
					$add( 90, 'open_upload' );
				}
			}
			preg_match_all( "/(?<![\\w$>:])(\\$\\w+)\\s*\\([^;]{0,60}$sec/", $does, $m );
			$odd = array_filter( array_unique( $m[1] ), function ( $v ) use ( $in ) { // $clean = function ( $v ) {...}; $clean( $_POST['name'] ) is a small helper
				return ! $in( '/' . preg_quote( $v, '/' ) . '\s*=\s*(?:static\s+)?(?:function|fn)\b/i' );
			} );
			if ( $small && ! $checks && $odd || $in( "/{$no}extract\\s*\\(\\s*$sec/i" ) && $in( "/$var\\s*\\$/" ) ) {
				$add( 90, 'obeys_anyone' );
			}
		}
		if ( ! $checks && $in( "/{$no}file_put_cont[e]nts\\s*\\(\\s*(?:\\w+\\s*\\(\\s*)?$sec/i" ) ) {
			$add( 90, 'open_upload' );
		}
		if ( $small && ! $checks && $in( "/{$no}(?:file_put_cont[e]nts|fwrite|fputs)\\s*\\([^;]{0,120}$any/i" ) && preg_match_all( "/{$no}(?:file_put_cont[e]nts|fopen)\\s*\\(\\s*(\\$\\w+)/i", $does, $m ) ) {
			foreach ( array_unique( $m[1] ) as $v ) { // writes what somebody sends, and starts it. A form that keeps a journal and shows its template does not
				$add( $in( '/\b(?:include|require)(?:_once)?\s*\(?\s*' . preg_quote( $v, '/' ) . '\b/i' ) ? 100 : 0, 'obeys_anyone' );
			}
		}
		// Writes a hidden program somewhere else.
		if ( $small && preg_match( '/\.php/', $text ) && $in( "/{$no}(?:file_put_cont[e]nts|fwrite|fputs)\\s*\\([^;]{0,160}(?:base64_d[e]code|gzinf[l]ate|gzuncompress|str_r[o]t13)\\s*\\(/i" ) ) {
			$add( 90, 'hidden_code' );
		}
		// Asks another computer for orders.
		if ( $in( "/$no$cmd\\s*\\(/i" ) && preg_match( '/(?:curl|wget)\s[^\n]{0,80}https?:\/\/[^\n]{0,200}(?:\|\s*(?:ba|z)?sh\b|\))|(?:ba)?sh\s+-c[^\n]{0,40}\$\((?:curl|wget)/i', $text ) ) {
			$add( 100, 'remote_code' );
		}
		if ( preg_match( '/preg_repl[a]ce\s*\(\s*(["\'])([\/#~|@!]).{0,60}\2[a-zA-Z]*e[a-zA-Z]*\1\s*,\s*(.{0,40})/s', $code, $m ) ) {
			$add( preg_match( '/\\\\x|ev[a]l|\$_/', $m[3] ) ? 100 : 0, 'hidden_code' );
		}
		// Loads a program disguised as something else.
		if ( preg_match( '/\b(?:include|require)(?:_once)?\s*\(?\s*["\'][^"\']{0,200}(?:\\\\x[0-9a-f]{2}|\\\\[0-7]{2,3})/i', $code ) || $in( "/\\b(?:include|require)(?:_once)?\\s*\\(?\\s*'(?:https?|ftp|data|zip|php):/i" ) ) {
			$add( 100, 'hidden_include' );
		} elseif ( $in( "/(?<![\\w\\-\\/.])(?:include|require)(?:_once)?\\b\\s*\\(?\\s*@?(?:'|\\$|\\\\?\\w+\\s*(?:[.(]|::))[^;,=]{0,160}\\.(?:ico|png|jpe?g|gif|bmp|webp|log|tmp|dat|woff2?|ttf|zip)'/i" ) ) { // not the word "include" in a text
			$add( 90, 'hidden_include' );
		}
		// Cuts words into pieces so that nobody finds them.
		$joined = preg_replace( '/([\'"])\s*\.\s*\1/', '', $code );
		if ( $joined !== $code && preg_match_all( '/[\'"](base64_d[e]code|gzinf[l]ate|gzuncompress|str_r[o]t13|create_f[u]nction|ev[a]l|ass[e]rt|shell_e[x]ec|passt[h]ru|syst[e]m|ex[e]c|p[o]pen|proc_[o]pen|file_put_cont[e]nts|curl_ex[e]c|move_uploaded_f[i]le|wp_ins[e]rt_user|wp_cre[a]te_user)[\'"]/i', $joined, $m ) ) {
			foreach ( array_unique( array_map( 'strtolower', $m[1] ) ) as $word ) { // some honest libraries cut "base64" in two, to please a picky checker
				if ( false === stripos( $code, $word ) && ( $evals || ! preg_match( '/^(?:base64_d[e]code|file_put_cont[e]nts|curl_ex[e]c|move_uploaded_f[i]le)$/', $word ) ) ) {
					$add( $evals ? 100 : 60, 'broken_words' );
					break;
				}
			}
		}
		if ( $in( "/(?:implode|join)\\s*\\(\\s*(?:'[^']{0,2}'\\s*,\\s*)?(?:\\[|array\\s*\\()\\s*(?:'[^']'\\s*,\\s*){6,}/i" ) ) {
			$add( 50, 'broken_words' );
		} elseif ( preg_match_all( "/(\\$\\w+)\\s*=\\s*(?:\\[|array\\s*\\()\\s*(?:'[\\w~]'\\s*,\\s*){6,}/i", $does, $m ) ) {
			foreach ( array_slice( array_unique( $m[1] ), 0, 20 ) as $v ) {
				if ( $in( "/(?:implode|join)\\s*\\([^)]{0,20}" . preg_quote( $v, '/' ) . '\s*[,)]/i' ) ) {
					$add( 50, 'broken_words' );
					break;
				}
			}
		}
		if ( preg_match_all( '/\bgoto\s+\w+\s*;/', $does ) >= 15 || preg_match_all( '/\$[O0Il]{5,}\b/', $does ) >= 5 || preg_match( '/\$\{\s*["\']\\\\x/', $code ) ) {
			$add( 90, 'scrambled' );
		} elseif ( ( $evals || $in( "/$no$cmd\\s*\\(/i" ) || $in( '/(?<![\w$>])\$\w+\s*\(/' ) && $small ) && ( preg_match_all( '/\bchr\s*\(\s*\d+\s*\)\s*\./i', $does ) >= 10 || preg_match_all( '/\\\\x[0-9a-f]{2}/i', $text ) >= 120 ) ) {
			$add( 45, 'scrambled' );
		}
		$long = 0;
		foreach ( $says as $v ) {
			if ( strlen( $v ) > 1200 && preg_match( '/^[A-Za-z0-9+\/=\s]{1200,}$/', $v ) ) {
				$long = max( $long, strlen( $v ) );
			}
		}
		if ( $long && $in( "/{$no}(?:ev[a]l|create_f[u]nction)\\s*\\(/i" ) ) {
			$add( 100, 'hidden_code' );
		}
		// Hides somebody or something from the owner.
		$checks = $checks || $in( '/user_can\s*\(|check_admin_referer|check_ajax_referer|wp_verify_nonce|wp_authenticate|wp_signon|wp_check_password|check_password_reset_key|hash_equals|openssl_verify/i' );
		$hooks  = function ( $name ) use ( $in ) { // a name in a list of things to look for is not a hook
			return $in( "/(?<![\\w$])(?!(?:in_)?array\\b|remove_|has_|did_|doing_)[\\w$]+\\s*\\(\\s*(?:'add_(?:action|filter)'\\s*,\\s*)?'$name'\\s*,/i" ) || $in( "/'$name'/i" ) && $in( '/add_(?:action|filter)\s*\(\s*[$@]/i' );
		};
		if ( $hooks( 'pre_user_q[u]ery' ) ) {
			if ( preg_match( '/user_login\s*(?:!=|<>|NOT\s+IN)/i', $text ) || $in( "/'views_users'/" ) && $small ) {
				$add( 90, 'hides_person' );
			} elseif ( preg_match( '/\bID\s*(?:!=|<>|NOT\s+IN)/', $text ) && ( $small || preg_match( '/WHERE 1=1/', $text ) ) ) {
				$add( $checks ? 45 : 90, 'hides_person' );
			}
		} elseif ( $small && $hooks( 'pre_get_us[e]rs' ) && $in( '/exclude|login__not_in/i' ) ) {
			$add( $checks ? 40 : 70, 'hides_person' );
		}
		if ( $in( '/admin[U]serList/' ) && ! preg_match( '/class\s+(?:wf|wordfence)/i', $code ) ) {
			$add( 90, 'hides_person' );
		}
		if ( $in( "/'(?:all_pl[u]gins|show_advanced_plugins)'/i" ) && ( $in( "/unset\\s*\\(\\s*\\$[^)]{1,80}\\[\\s*(?:plugin_basename|'[\\w\\-]+\\/[\\w\\-]+\\.php')/i" ) || $small && $in( '/\bunset\s*\(|__return_false/i' ) ) ) {
			$add( $small ? 70 : 45, 'hides_plugin' );
		}
		// Makes itself a key, or opens the door without one.
		if ( $in( '/wp_(?:cre[a]te|ins[e]rt)_user\s*\(/i' ) && $in( "/'administrator'/i" ) ) {
			$written = $in( "/wp_cre[a]te_user\\s*\\(\\s*'/i" ) || $in( "/'user_(?:login|pass)'\\s*=>\\s*'[^']{3,}'/i" );
			if ( ! $written && preg_match_all( "/wp_cre[a]te_user\\s*\\(\\s*(\\$\\w+)|'user_(?:login|pass)'\\s*=>\\s*(\\$\\w+)/i", $does, $m ) ) {
				foreach ( array_filter( array_merge( $m[1], $m[2] ) ) as $v ) {
					$written = $written || $in( '/' . preg_quote( $v, '/' ) . "\\s*=\\s*'[^']{3,}'\\s*;/" );
				}
			}
			if ( $written || $small ) {
				$add( $checks ? 30 : ( $written ? 90 : 60 ), 'makes_admin' );
			}
		}
		if ( $hooks( 'wp_ajax_(?:nopriv_)?bsc_sl_get_scrip[t]' ) || $in( "/\\bdefine\\s*\\(\\s*'BSC_SL_CONTRAC[T]'|\\bclass\\s+BSC_Script_Loade[r]\\b/" ) ) { // answers visitors with a program that it fetches from a blockchain
			$give = $in( '/wp_send_json_success|wp_remote_|curl_ex[e]c|file_get_contents|\becho\b|BSC_SL_CONTRAC[T]|BSC_Script_Loade[r]/' ); // a guard that closes this door gives nothing back
			$add( $give ? 100 : 60, $give ? 'known_family' : 'names_family' );
		}
		if ( $in( "/\\bdefine\\s*\\(\\s*'SYS_INT_(?:USE[R]|PAS[S])'|(?<![>:])\\bfunction\\s+&?\\s*sys_integrity_(?:ensure_use[r]|hide_use[r]|hide_plugin_from_al[l])\\s*\\(/" ) ) { // the fake "Security Sentinel": its own names, from the public report
			$add( 100, 'known_family' );
		}
		if ( $in( '/wp_set_auth_co[o]kie\s*\(/i' ) && ! $checks && ( $small || $in( "/wp_set_auth_co[o]kie\\s*\\(\\s*1\\b/i" ) ) ) {
			$key   = $in( '/\b(?:hash_hmac|hash|get_user_meta|get_transient)\s*\(/i' ); // a link from an e-mail or from the host's panel: the key is kept somewhere else and changes
			$chief = $in( "/'administrator'/i" ) || $in( "/get_user_by\\s*\\(\\s*'id'\\s*,\\s*1\\b/i" ) || $in( '/wp_set_auth_co[o]kie\s*\(\s*1\b/i' );
			$add( ! $in( "/$sec/" ) ? 45 : ( $chief && ! $key ? 95 : 60 ), 'opens_door' );
		}
		if ( $in( "/md5\\s*\\(\\s*@?$sec\\s*\\[[^\\]]+\\]\\s*\\)\\s*={2,3}\\s*'[0-9a-f]{32}'/i" ) || $in( "/'[0-9a-f]{32}'\\s*={2,3}\\s*md5\\s*\\(\\s*@?$sec/i" ) ) {
			$add( 60, 'secret_password' );
		} elseif ( $in( "/$sec\\s*\\[[^\\]]{1,60}\\]\\s*={2,3}\\s*'[0-9a-f]{32}'/i" ) ) {
			$add( 60, 'secret_password' ); // alone, it is what an accountant's program sends to fetch a list
		} elseif ( $in( "/$sec\\s*\\[[^\\]]{1,60}\\]\\s*={2,3}\\s*'(?=[a-z0-9]*\\d)(?=[a-z0-9]*[a-z])[a-z0-9]{8,64}'/i" ) ) {
			$add( 45, 'secret_password' );
		}
		if ( $small && ( $in( "/'(?:authenticate|wp_authenticate|wp_authenticate_user|wp_login|check_password|wp_login_failed|login_init)'/i" ) || $in( "/\\\$_POST\\s*\\[\\s*'(?:pwd|log)'/i" ) ) ) {
			$sends = $in( '/wp_remote_post|wp_remote_get|curl_ex[e]c|fsockopen/i' ) || $in( "/{$no}(?:mail|wp_mail)\\s*\\(/i" );
			$notes = $in( "/{$no}(?:file_put_cont[e]nts|fwrite|fputs|update_option)\\s*\\(/i" );
			$pwd   = "\\\$_POST\\s*(?:\\[\\s*'pwd'|[,)])"; // the password itself, or everything that was typed
			preg_match_all( "/(\\$\\w+)\\s*\\.?=(?![^;]*(?:wp_signon|wp_authenticate))[^;]*$pwd/i", $does, $m );
			$pwd .= $m[1] ? '|(?:' . implode( '|', array_map( 'preg_quote', array_unique( $m[1] ) ) ) . ')\\b' : '';
			if ( $in( "/\\\$_POST\\s*\\[\\s*'pwd'/i" ) && ( $sends || $notes ) ) {
				$add( $in( "/(?:wp_remote_\\w+|curl_setopt\\w*|mail|file_put_cont[e]nts|fwrite|fputs|update_option)\\s*\\([^;]{0,400}(?:$pwd)/i" ) ? 90 : ( $checks ? 0 : 60 ), 'steals_passwords' );
			} elseif ( $sends && ! $checks && $in( '/\$(?:p|pw|pwd|pass|passwd|password|user_pass)\b/i' ) ) {
				$add( 60, 'steals_passwords' );
			}
		}
		// Shows one thing to Google or to visitors, and another to the owner.
		$spam = preg_match_all( self::SPAM, $text . ' ' . $page );
		if ( $in( '/HTTP_USER_AG[E]NT/' ) && preg_match( '/(?:googleb[o]t|bingb[o]t|yandexb[o]t|baiduspider|slurp).{0,1200}/is', $does, $m ) && $in( '/\b(?:exit|die)\b/i' ) ) {
			$near = $m[0];
			if ( preg_match( '/(?:echo|print|die|exit)\s*\(?\s*@?(?:file_get_contents|curl_ex[e]c)\s*\(/i', $near ) ) {
				$add( $in( '/https?:|curl_ex[e]c/i' ) ? 90 : 60, 'two_faces' ); // a page that lies ready on this server: Google itself advised that for years
			} elseif ( $spam >= 3 ) {
				$add( 100, 'two_faces' );
			} elseif ( $small && ( preg_match( "/header\\s*\\(\\s*'Location/i", $near ) || preg_match( '/file_get_contents|curl_ex[e]c|wp_remote_get/i', $near ) || preg_match( '/<html|<title/i', $text . $page ) ) ) {
				$add( 60, 'two_faces' );
			}
		}
		if ( $small && $in( "/HTTP_REF[E]RER.{0,300}'[^']{0,60}(?:google|bing|yahoo).{0,600}(?:wp_redirect|header\\s*\\(\\s*'Location)/is" ) ) {
			preg_match_all( '/(?:wp_redirect\s*\(\s*[\'"]|Location:\s*)https?:\/\/(?:www\.)?([\w.-]+)/i', $code, $m );
			$away = array_filter( $m[1], function ( $to ) {
				return '' === self::$home || strtolower( $to ) !== self::$home && substr( strtolower( $to ), -strlen( self::$home ) - 1 ) !== '.' . self::$home;
			} );
			$add( $away ? 90 : ( $m[1] ? 40 : 60 ), 'two_faces' ); // to a page of the same site: a campaign
		}
		if ( $small && ! $checks && $in( '/(?:file_get_contents|curl_init|wp_remote_get)\s*\([^;]{0,300}HTTP_HOST/i' ) && $in( '/\becho\b|\bprint\b/' ) && $in( '/\b(?:exit|die)\b/i' ) ) {
			$add( 70, 'two_faces' );
		}
		$links = (int) preg_match_all( '/<a\s[^>]*href[^>]*>[^<]{0,80}/i', $text . $page, $m );
		$bad   = $links ? count( preg_grep( self::SPAM, $m[0] ) ) : 0;
		if ( ( $bad > 1 || $bad && preg_match( '/casino|gacor|togel|sbobet|viagra|cialis|kamagra|казино/iu', implode( ' ', $m[0] ) ) ) && preg_match( '/display\s*:\s*none|(?:left|top|text-indent)\s*:\s*-\d{3,}|font-size\s*:\s*0(?!\.)/i', $text . $page ) ) {
			$add( in_array( 'hidden_links', self::wash( $text . "\n" . $page )[1], true ) ? 90 : ( $bad > 1 ? 60 : 0 ), 'hidden_links' ); // the link itself is hidden, or only something else on the same page?
		} elseif ( $bad >= 3 ) {
			$add( 50, 'hidden_links' );
		}
		$script = preg_match( '/<script[^>]*>|createElement\(.?script/i', $text . $page );
		$known  = preg_match( '/googletagmanager|google-analytics|gtag\(|connect\.facebook\.net|hotjar|clarity\.ms|hs-scripts|matomo|plausible/i', $text . $page );
		if ( $small && $script && $in( "/'wp_(?:head|footer|enqueue_scripts)'/i" ) && ! $known ) {
			if ( $in( '/!\s*(?:is_user_logged_[i]n|curr[e]nt_user_can)\s*\(|is_user_logged_[i]n\s*\(\s*\)\s*\)\s*\{?\s*return/i' ) ) {
				$add( 45, 'visitors_only' );
			}
			if ( $in( '/base64_d[e]code|str_r[o]t13|gzinf[l]ate/i' ) ) {
				$add( self::packs_program( $text ) ? 90 : 60, 'hidden_script' ); // rot13 also hides an honest e-mail address from robots
			}
		}
		if ( preg_match_all( '/<script[^>]*>(.*?)<\/script>/is', $text . "\n" . self::inert( $page ), $m ) ) {
			foreach ( $m[1] as $js ) {
				list( $s ) = self::script( $js );
				if ( $s >= self::SURE ) {
					$add( 90, 'hidden_script' );
					break;
				}
			}
		}
		// Loads something from an address that hackers use.
		$hostile = self::hostile( $does . "\n" . $page . "\n" . $text );
		if ( $hostile ) {
			$live = preg_replace( self::SOUGHT, '$1', $code ); // without the words that the program only looks for, to take them out
			if ( null !== $live && $live !== $code ) {
				list( $does2, $says2 ) = self::read( $live );
				$hostile               = self::hostile( $does2 . "\n" . $page . "\n" . implode( "\n", $says2 ) );
				$add( $hostile ? 0 : 60, 'names_family' );
			} else {
				list( $does2, $says2 ) = array( $does, $says );
			}
		}
		if ( $hostile ) {
			$words = self::inert( $page ) . "\n" . implode( "\n", $says2 );
			$loads = $script || $in( '/\bwp_(?:enqueue|register)_script\s*\(|\bwp_remote_(?:get|post|request)\s*\(|\bcurl_init\s*\(|\bfile_get_contents\s*\(\s*\'?(?:https?|\$)/i' );
			$used  = self::uses( $words, $hostile ) || self::uses( $does2, $hostile );
			preg_match_all( "/(?<!esc_html\\()(?<!esc_attr\\()(?<!esc_html__\\()(?<!__\\()'((?:https?:)?\\/\\/[^' ]*)'/i", preg_replace( '/\s+/', '', $does2 ), $m );
			$loads = $loads && self::hostile( implode( "\n", $m[1] ) ); // an address that stands alone between quotes may be handed on. One in the middle of a sentence is only told
			$add( $used ? 100 : ( count( $hostile ) > 3 || ! $loads ? 60 : 100 ), $used || $loads && count( $hostile ) <= 3 ? 'hackers_address' : 'names_family' ); // a long list of such addresses is a security tool's
		} elseif ( preg_match_all( "/\\bwp_(?:enqueue|register)_script\\s*\\(\\s*'([\\w-]{2,60})'\\s*,\\s*'(?:https?:)?\\/\\//i", $does, $m ) ) {
			foreach ( $m[1] as $name ) {
				$add( self::hostile_name( $name . '-js' ) ? 60 : 0, 'known_script' );
			}
		}
		// Tools of a burglar.
		$wp = $in( '/\bABSPATH\b|add_action|current_user_can|wp_die|\b(?:class|interface|trait|namespace)\s+\w/i' );
		if ( ! $wp && ( $in( '/\bmove_uploaded_f[i]le\s*\(/i' ) || $in( '/\bcopy\s*\(\s*\$_FILES/i' ) ) && strlen( $code ) < 40000 ) {
			$add( strlen( $code ) < 4000 && ! $in( '/pathinfo|in_array|preg_match|getimagesize|finfo|session|mime|allow|extension|basename|\bdate\s*\(|uniqid/i' ) ? 95 : 80, 'open_upload' );
		}
		$tools = 0;
		foreach ( array( 'chmod', 'rename', 'unlink', 'scandir|opendir', 'fileperms', 'posix_getpwuid', 'disk_total_space|disk_free_space', 'php_un[a]me', 'shell_e[x]ec|passt[h]ru|syst[e]m|proc_[o]pen' ) as $f ) {
			$tools += $in( "/$no(?:$f)\\s*\\(/i" ) ? 1 : 0;
		}
		if ( ! $wp && $tools >= 5 && $in( "/$sec/" ) ) {
			preg_match_all( "/$sec\\s*\\[\\s*'([^']+)'/", $does, $m );
			$add( count( array_unique( $m[1] ) ) > 2 ? 90 : 60, 'file_manager' ); // a developer's button "put the new version online" asks for one key
		}
		$guard = "'(?:wordfence\\/wordfence|sucuri-scanner\\/sucuri|better-wp-security\\/better-wp-security|malcare-security\\/malcare|all-in-one-wp-security-and-firewall\\/wp-security|clavigil[\\w\\-]*\\/[\\w\\-]+)\\.php'";
		if ( $in( "/deactivate_plugins\\s*\\(.{0,200}$guard/is" ) || $in( "/unset\\s*\\(.{0,200}$guard/is" ) && ! $in( "/'all_plugins'/i" ) || $small && $in( "/$guard/i" ) && $in( '/deactivate_plugins|active_plugins/i' ) ) {
			$add( 60, 'blinds_guard' );
		}
		if ( preg_match( '/^\s*GIF8[79]a.{0,40}<\?(?:php|=)/is', $code ) ) {
			$add( 100, 'disguised' );
		}
		// Some agencies hide their own account and their own plugin. Hiding alone is a question for the owner, never a proof.
		$calm = ! array_diff( $why, array( 'hides_person', 'hides_plugin', 'visitors_only' ) ); // the chat bubble of an agency is for visitors only
		if ( self::family( $page . "\n" . preg_replace( "/'[^']*'/", "''", $does ) ) ) {
			$add( $score >= 45 ? 100 : 60, 'known_family' );
		} else {
			if ( self::family( $text ) ) {
				$add( $score >= 45 && ! $calm ? 100 : 60, $score >= 45 && ! $calm ? 'known_family' : 'names_family' ); // a name in quotes proves nothing: security tools use it too
			}
			$score = $calm ? min( $score, self::SURE - 1 ) : $score;
		}
		return array( $score, $why, $each );
	}

	/** What a program only looks for, to take it out or to warn: the first words of str_replace(), the second of strpos(). */
	const SOUGHT = '/(\b(?:str_i?replace|preg_replace|explode)\s*\(\s*|\b(?:stri?pos|str_contains|stri?str|substr_count)\s*\(\s*\$\w+(?:\s*\[[^\]]*\])?\s*,\s*)(?:(?:array\s*\(|\[)(?:[^()\[\]\'"]|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")*[)\]]|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/i';

	/** Is there a program, or an address, packed in base64 among these words? */
	private static function packs_program( $text ) {
		preg_match_all( '/(?<![A-Za-z0-9+\/])[A-Za-z0-9+\/]{12,}={0,2}/', $text, $m );
		foreach ( array_slice( $m[0], 0, 200 ) as $s ) {
			$s = (string) base64_decode( $s ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- only read, never run.
			if ( preg_match( '/https?:|^\/\/|<script|<iframe|ev[a]l\s*\(|document\.|\.js\b/i', $s ) && ! preg_match( '/googletagmanager|google-analytics|connect\.facebook\.net|hotjar|clarity\.ms/i', $s ) ) {
				return true;
			}
		}
		return false;
	}

	/** What do these numbers, or a long row of "%3C", say? Hackers spell a program like this. Old sites spell their own e-mail address, so that robots cannot read it. */
	private static function spells_program( $js ) {
		$out = '';
		preg_match_all( '/fromCharCode\s*\(([\d\s,]{30,})\)/', $js, $m );
		foreach ( $m[1] as $row ) {
			foreach ( explode( ',', $row ) as $n ) {
				$out .= (int) $n < 256 ? chr( (int) $n ) : '?';
			}
		}
		preg_match_all( '/(?:%[0-9a-f]{2}){8,}/i', $js, $m );
		$out .= rawurldecode( implode( ' ', $m[0] ) );
		return '' !== $out && ! preg_match( '/^[^<]*(?:<a\s[^>]*mailto:[^>]*>[^<]*(?:<\/a>)?)?[^<]*$/i', $out ) || preg_match( '/https?:|\/\/|ev[a]l|document\.|location|function/i', $out );
	}

	/** A page without the parts that a browser only shows as words, or not at all: a box to copy from, and a comment. $kept: what was there. */
	private static function inert( $html, &$kept = array() ) {
		$new = false !== strpos( $html, "\1" ) ? $html : preg_replace_callback( '/<script\b[^>]*>.*?<\/script\s*>|<(textarea|xmp)\b[^>]*>.*?<\/\1\s*>|<!--(?!-?>).*?--!?>/is', function ( $m ) use ( &$kept ) {
			if ( 0 === stripos( $m[0], '<script' ) || false === strpos( $m[0], '<', 1 ) ) {
				return $m[0];
			}
			$kept[] = $m[0];
			return "\1" . ( count( $kept ) - 1 ) . "\1";
		}, $html );
		return null === $new ? $html : $new;
	}

	/** Does it carry the name of a known planted program? A security tool's own list of names does not count. */
	private static function family( $text ) {
		preg_match_all( self::FAMILY, $text, $m, PREG_OFFSET_CAPTURE );
		foreach ( $m[0] as $x ) {
			$before = $x[1] ? $text[ $x[1] - 1 ] : ' ';
			$after  = substr( $text, $x[1] + strlen( $x[0] ), 1 );
			if ( false === strpos( '|?(', $before . '' ) && '|' !== $after && '\\' !== $after && ! preg_match( '/\\\\.$/', substr( $text, max( 0, $x[1] - 2 ), min( 2, $x[1] ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Addresses and names that hackers' programs use, by fingerprint: a list of names would alarm other security tools. */
	private static function marks( $what ) {
		static $all = null;
		if ( null === $all ) {
			$all = include __DIR__ . '/hostile.php';
			foreach ( array( 'addresses', 'names', 'copies' ) as $k ) {
				$flat = array();
				foreach ( $all[ $k ] as $attack => $marks ) {
					$flat += array_fill_keys( explode( ' ', $marks ), $attack );
				}
				$all[ $k ] = $flat;
			}
		}
		return $all[ $what ];
	}

	private static function hostile_name( $id ) {
		$names = self::marks( 'names' );
		return isset( $names[ substr( hash( 'sha256', 'vigilwp ' . strtolower( $id ) ), 0, 12 ) ] );
	}

	/** The addresses of hackers that this text writes after "//": address as written => attack. */
	public static function hostile( $text ) {
		if ( ! preg_match_all( '~(?://|\\\\/\\\\/)([a-z0-9][a-z0-9.-]{2,252})~i', $text, $m ) ) {
			return array();
		}
		static $known = array(); // the same few addresses stand in thousands of files
		$list = self::marks( 'addresses' );
		$out  = array();
		$known = count( $known ) > 20000 ? array() : $known;
		foreach ( array_slice( array_unique( array_map( 'strtolower', $m[1] ) ), 0, 5000 ) as $host ) {
			if ( ! isset( $known[ $host ] ) ) {
				$known[ $host ] = '';
				$p = explode( '.', rtrim( $host, '.' ) );
				$n = count( $p );
				for ( $i = max( 0, $n - 4 ); $i < $n - 1; $i++ ) {
					$id = substr( hash( 'sha256', 'vigilwp ' . implode( '.', array_slice( $p, $i ) ) ), 0, 12 );
					if ( isset( $list[ $id ] ) ) {
						$known[ $host ] = $list[ $id ];
					}
				}
			}
			if ( '' !== $known[ $host ] ) {
				$out[ $host ] = $known[ $host ];
			}
		}
		return $out;
	}

	/** Is one of these addresses used here, or only talked about? Used: in the attribute of a tag, between script tags, or handed to WordPress as a program. An ordinary link is no program. */
	private static function uses( $text, array $hostile ) {
		$low = ' ' . strtolower( $text ); // a tag right at the beginning counts too
		foreach ( $hostile as $host => $attack ) {
			$at = 0;
			for ( $i = 0; $i < 50 && false !== ( $at = strpos( $low, '/' . $host, $at ) ); $i++, $at++ ) {
				$near = substr( $low, max( 0, $at - 20000 ), min( 20000, $at ) );
				$open = strrpos( $near, '<' );
				$shut = strrpos( $near, '>' );
				if ( false !== $open && ( false === $shut || $shut < $open ) && preg_match( '/^<(?:script|iframe|link|img|embed|object|source|video|form|meta' . ( 'varors' === $attack ? '|a' : '' ) . ')\b/', substr( $near, $open ) ) ) {
					return true;
				}
				if ( (int) strrpos( $near, '<script' ) > (int) strrpos( $near, '</script' ) || preg_match( "/\\bwp_(?:enqueue|register)_script\\s*\\([^;]{0,400}$/", $near ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** A program from another address that a cache plugin has copied to the site: what it does, and the name it came with. */
	public static function copy( $name, $js ) {
		list( $score, $why ) = self::script( $js );
		$names = self::marks( 'copies' );
		if ( isset( $names[ substr( hash( 'sha256', 'vigilwp ' . preg_replace( '/\.js$/', '', strtolower( $name ) ) ), 0, 12 ) ] ) ) {
			$score += 60; // the name alone is a question
			$why[]  = 'known_script';
		}
		return array( $score, $why );
	}

	/** The same for a program that runs in the visitor's browser. */
	public static function script( $js ) {
		$why     = array();
		$score   = 0;
		$hostile = self::hostile( $js );
		$talks   = preg_match( '/\.(?:indexOf|includes|test|match|search)\s*\(/', $js ) && ! preg_match( '/createElement|\.src\b|\.href\b|document\.write|importScripts|\bimport\s*\(|\bfetch\s*\(|XMLHttpRequest|sendBeacon|\blocation\b|getScript|\.ajax\b|innerHTML|insertAdjacentHTML|WebSocket|\bImage\b|\.action\b|setAttribute|\.write(?:ln)?\s*\(|\bappend|\.(?:get|post|load|getJSON)\s*\(|\bopen\s*\(|\bFunction\s*\(|ev[a]l/', $js ); // a small test that compares addresses, and loads nothing
		if ( $hostile && ! $talks && ( self::uses( $js, $hostile ) || count( $hostile ) <= 3 && preg_match( '~["\'`](?:https?:)?(?://|\\\\/\\\\/)(?:' . implode( '|', array_map( 'preg_quote', array_keys( $hostile ) ) ) . ')~i', $js ) && ! preg_match( '/^\s*<(?!script)/i', $js ) ) ) {
			$score = 100;
			$why[] = 'hackers_address';
		}
		foreach ( self::marks( 'code' ) as $c ) { // words that only these programs write
			if ( false !== stripos( $js, $c[0] . $c[1] ) ) {
				$score += 100;
				$why[]  = 'known_family';
			}
		}
		foreach ( array(
			array( '/ev[a]l\s*\(\s*(?:atob|String\.fromCharCode|unescape|decodeURIComponent)\s*\(/i', 100, 'hidden_script' ),
			array( '/String\.fromCharCode\s*\(\s*(?:\d+\s*,\s*){15,}/', self::spells_program( $js ) ? 90 : 0, 'hidden_script' ),
			array( '/document\.write\s*\(\s*unescape\s*\([^)]*(?:%[0-9a-f]{2}){8}/i', self::spells_program( $js ) ? 90 : 0, 'hidden_script' ), // the lines of the old Google Analytics only write "%3Cscript".
			array( '/ev[a]l\s*\(\s*function\s*\(\s*p\s*,\s*a\s*,\s*c\s*,\s*k/i', 60, 'hidden_script' ),
			array( '/atob\s*\([^)]{0,400}\)[\s\S]{0,400}createElement\s*\(\s*.script/i', self::packs_program( $js ) ? 90 : 60, 'hidden_script' ), // a cookie banner keeps programs in base64 until the visitor says yes
			array( '/^(?![\s\S]*(?:stripe|paypal|braintree|squareup|moneris|authorize\.net|adyen|helcim|bambora|elavon|mollie|klarna))[\s\S]*(?:card-?num|cc-?num|card_number|cardnumber|\bcvv\b|billing_card)[\s\S]{0,3000}(?:(?:fetch|sendBeacon|open)\s*\([^)]{0,40}["\'](?:https?:)?\/\/|\.src\s*=\s*["\'](?:https?:)?\/\/|atob\s*\()/i', 90, 'steals_cards' ),
			array( '/\bif\s*\(\s*(?:typeof\s+)?nds[a-z]\s*===?\s*["\']?undefined/', 100, 'known_family' ),
			array( '/\b__bscSlRa[n]\b|\bbscS[l]\.(?:action|nonce)\b/', 100, 'known_family' ),
		) as $r ) {
			if ( $r[1] && preg_match( $r[0], $js ) ) {
				$score += $r[1];
				$why[]  = $r[2];
			}
		}
		if ( preg_match( '/(?<![A-Za-z0-9+])(?:coinh[i]ve|cryptoni[g]ht|minero\.c[c]|webminep[o]ol)(?![A-Za-z0-9+])/i', $js ) ) { // makes the visitor's computer work for them
			$score += 100;
			$why[]  = 'known_family';
		}
		if ( preg_match_all( '/_0x[0-9a-f]{4,}/i', $js ) >= 8 ) {
			$score += 90;
			$why[]  = 'hidden_script';
		}
		return array( $score, array_values( array_unique( $why ) ) );
	}

	/* ------------------------------------------------------------------ taking the planted sentences out */

	/** How a sentence leaves a program: it is planted, it starts something that is gone, or it only holds a value for a planted one. */
	const PLANTED = 1;
	const STARTS  = 2;
	const VALUE   = 3;

	/** What a theme or a plugin does to set itself up or to show a page, and a planted program never does. */
	const SETUP = '/^(?:add_theme_support|register_(?:post_type|taxonomy|nav_menus?|sidebars?|widget|block_\w+|setting)|add_image_size|set_post_thumbnail_size|load_\w*textdomain|add_editor_style|wp_(?:enqueue|register)_style|get_(?:header|footer|sidebar|template_part|search_form)|the_\w+|bloginfo|wp_nav_menu|dynamic_sidebar|wp_localize_script)$/';

	/** What a planted program also does around its work: ask, take a note, set a timer. */
	const QUIET = '/^(?:is|has|get|did|doing|esc|sanitize|wp_get|wp_remote|wp_schedule|wp_clear|wp_cache|__return)_\w+$|^(?:current_user_can|user_can|username_exists|email_exists|(?:update|delete|set|add)_(?:site_)?(?:option|transient)|update_user_meta|clean_user_cache|wp_next_scheduled|wp_generate_password|wp_die|absint|(?:home|site|admin)_url|remove_(?:action|filter)|plugin_basename|apply_filters)$/';

	/** Words with a bracket behind them that every browser knows. */
	const BROWSER = '/^(?:if|for|while|switch|catch|function|return|typeof|eval|fetch|atob|btoa|unescape|escape|require|jQuery|set(?:Timeout|Interval)|clear(?:Timeout|Interval)|(?:de|en)codeURI(?:Component)?|parse(?:Int|Float)|isNaN|addEventListener|requestAnimationFrame|[A-Z]\w*)$/';

	/**
	 * Takes the planted sentences out of a program and leaves the rest as it was.
	 *
	 * @param string $code  The program.
	 * @param int    $least From this score on, a sentence goes: SURE by itself, ASK when the owner said yes to a question.
	 * @return string|null The healthy program, or null when it cannot be separated safely.
	 */
	public static function cut( $code, $least = self::SURE ) {
		if ( ! function_exists( 'token_get_all' ) ) {
			return null;
		}
		self::$file  = self::weigh( $code )[2];
		$parts       = self::split( $code );
		$gone        = self::planted( $parts, $least );
		$out         = $gone ? self::rebuild( $parts, $gone, $least ) : null;
		if ( ! is_string( $out ) ) {
			return null;
		}
		$hollow       = '/<\?php\s*\?>\s*(?=<\?php)/'; // a piece of the program that is empty now
		$out          = preg_match( $hollow, $code ) ? $out : preg_replace( $hollow, '', $out );
		list( $left ) = self::code( $out );
		return $left < self::ASK && self::parses( $out ) ? $out : null;
	}

	/** case 'a':   else:   if ( ... ):   again:   What stands behind the colon is a sentence of its own. */
	const LABEL = '/^\s*(?:case\b.*|\w+|(?:if|elseif|for|foreach|while|switch)\s*(\((?:[^()]++|(?1))*+\)))\s*:$/is';

	/** @var array<string,int> What the whole file says: reason => points. */
	private static $file = array();

	/**
	 * A line can look worse when it stands alone: $clean( $_POST['name'] ) without the function $clean above it. So a sentence only goes when
	 * the whole file says the same about it. After a yes, it also has to be about what the owner was asked. A rights check somewhere else
	 * excuses many things, but never a line that makes an administrator.
	 */
	private static function meant( array $why, $least ) {
		$why  = in_array( 'names_family', $why, true ) ? array_merge( $why, array( 'hackers_address', 'known_family' ) ) : $why; // $url = '...'; only names what another line loads
		$same = array_intersect_key( self::$file, array_flip( $why ) );
		return $least < self::SURE ? (bool) $same : in_array( 'makes_admin', $why, true ) || array_sum( $same ) >= self::SURE;
	}

	/** The sentences of a program, in their order: array( text, 'code', 'page' for a piece of the page or 'tag' for the signs around the code ). */
	private static function split( $code ) {
		$parts = array();
		$now   = '';
		$deep  = 0;
		$quote = array(); // each open "{": does it stand in a quoted text?
		$list  = @token_get_all( $code ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		foreach ( $list as $i => $t ) {
			$kind = is_array( $t ) ? $t[0] : null;
			$s    = is_array( $t ) ? $t[1] : $t;
			if ( 0 === $deep && in_array( $kind, array( T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML ), true ) ) {
				$parts[] = array( $now, 'code' );
				$parts[] = array( $s, T_INLINE_HTML === $kind ? 'page' : 'tag' );
				$now     = '';
				continue;
			}
			$now  .= $s;
			$deep += self::deeper( $kind, $s, '{([', '})]' );
			if ( T_CURLY_OPEN === $kind || T_DOLLAR_OPEN_CURLY_BRACES === $kind || null === $kind && '{' === $s ) {
				$quote[] = null !== $kind;
			} elseif ( null === $kind && '}' === $s && array_pop( $quote ) ) {
				continue;
			}
			if ( 0 === $deep && null === $kind && ( ';' === $s || '}' === $s && ! self::goes_on( $list, $i, $now ) || ':' === $s && preg_match( self::LABEL, self::bare( $now ) ) ) ) {
				$parts[] = array( $now, 'code' );
				$now     = '';
			}
		}
		$parts[] = array( $now, 'code' );
		return $parts;
	}

	/** 1 for an opening bracket, -1 for a closing one. A bracket in a quoted text is only a sign, but "{$name}" and "#[" open one. */
	private static function deeper( $kind, $s, $open = '{', $shut = '}' ) {
		if ( null !== $kind ) {
			return T_CURLY_OPEN === $kind || T_DOLLAR_OPEN_CURLY_BRACES === $kind || '#[' === $s && strpos( $open, '[' ) ? 1 : 0;
		}
		return false !== strpos( $open, $s ) ? 1 : ( false !== strpos( $shut, $s ) ? -1 : 0 );
	}

	/** Does the sentence go on after this "}"? "while" only belongs to it when it began with "do": otherwise it is the next sentence, often an honest one. */
	private static function goes_on( array $list, $i, $now ) {
		do {
			$t = isset( $list[ ++$i ] ) ? $list[ $i ] : '';
		} while ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) );
		if ( ! is_array( $t ) ) {
			return in_array( $t, array( ')', ',', ';' ), true );
		}
		return in_array( $t[0], array( T_ELSE, T_ELSEIF, T_CATCH, T_FINALLY ), true ) || T_WHILE === $t[0] && preg_match( '~^(?:\s++|/\*.*?\*/|(?://|\#)[^\r\n]*+)*+do\b~is', $now );
	}

	/** Puts the sentences together again, without the planted ones. null when a piece of the page cannot be healed, false when something honest would go with it. */
	private static function rebuild( array $parts, array $gone, $least ) {
		$out = '';
		foreach ( $parts as $i => list( $text, $kind ) ) {
			if ( isset( $gone[ $i ] ) ) {
				$text = 'page' === $kind ? self::heal_page( $text, $least ) : self::leave( $text, $gone[ $i ] );
				if ( ! is_string( $text ) ) {
					return $text;
				}
			}
			$out .= $text;
		}
		return $out;
	}

	/** A piece of the page without its planted tags. null when they cannot go alone, false when a script also does the site's own work: then the owner decides. */
	private static function heal_page( $html, $least ) {
		list( $rest ) = self::wash( $html );
		list( $bad )  = self::code( $rest );
		return $least >= self::SURE && self::shared( $html ) ? false : ( $bad >= self::ASK ? null : $rest );
	}

	/** What stays where a planted sentence stood: the comments above it, because the name of a plugin or of a page template is one, and an empty function when it left one. */
	private static function leave( $text, $new ) {
		$note = preg_match( '~^(?:\s+|/\*.*?\*/|(?://|\#(?!\[))[^\r\n]*(?:\r\n?|\n|$))++~s', $text, $m ) ? $m[0] : '';
		if ( is_string( $new ) ) {
			return '' !== $note && 0 === strpos( $new, $note ) ? $new : $note . $new;
		}
		return $note . ( 0 === strpos( ltrim( $text ), '<?=' ) ? '<?php ' : '' ); // the sign that closes it is still there, and visitors would see it
	}

	/** Is there a planted script that also does the site's own work? Then it calls something that it does not bring itself. */
	private static function shared( $html ) {
		preg_match_all( '/<script\b(?![^>]*\ssrc\s*=)[^>]*>(.*?)<\/script\s*>/is', $html, $all );
		foreach ( $all[1] as $js ) {
			list( $score ) = self::script( $js );
			if ( $score < self::SURE ) {
				continue;
			}
			if ( null !== self::apart( $js ) ) {
				return true;
			}
			$bare = preg_replace( '/"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'|\/\*.*?\*\/|(?<!:)\/\/[^\n]*/s', "''", $js );
			preg_match_all( '/(?<![\w$.])([A-Za-z_]\w*)\s*\(/', $bare, $m );
			foreach ( preg_grep( self::BROWSER, array_unique( $m[1] ), PREG_GREP_INVERT ) as $name ) {
				if ( ! preg_match( "/\\bfunction\\s+$name\\b|\\b$name\\s*=|[(,]\\s*$name\\s*[,)]/", $bare ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Some lines of a planted script share no name with the planted ones: they belong to the site, its menu or Google's numbers.
	 *
	 * @param string $js The script.
	 * @return string|null|false The script with only these lines. null: there are none. false: nobody can tell where its sentences end.
	 */
	private static function apart( $js ) {
		$bare = preg_replace_callback( '~"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\'|`(?:[^`\\\\]|\\\\.)*`|/\*.*?\*/|(?<!:)//[^\n]*|(?:(?<=[(,=:\[!&|?{};+])|(?<=\breturn)|^)\s*\K/(?![*/])(?:[^/\\\\\[\n]|\\\\.|\[(?:[^\]\\\\\n]|\\\\.)*\])+/[a-z]*~s', function ( $m ) { // without texts, comments and patterns, but just as long
			return str_repeat( ' ', strlen( $m[0] ) );
		}, $js );
		if ( null === $bare ) {
			return false;
		}
		$stay  = array(); // the sentences that stay
		$calm  = array(); // those of them that do something: the names that each one says
		$names = array(); // the names that the planted ones say
		$deep  = 0;
		$from  = 0;
		for ( $i = 0, $n = strlen( $bare ); $i < $n; $i++ ) {
			$c     = $bare[ $i ];
			$deep += false !== strpos( '{([', $c ) ? 1 : ( false !== strpos( '})]', $c ) ? -1 : 0 );
			if ( $deep < 0 || $i === $n - 1 && $deep ) {
				return false;
			}
			if ( $i < $n - 1 && ( $deep || ';' !== $c && '}' !== $c || ! preg_match( ';' === $c ? '/\G\s*+(?!else\b|while\b)/' : '/\G\s*+(?!else\b|catch\b|finally\b|while\b|from\b)[\w$]/', $bare, $m, 0, $i + 1 ) ) ) {
				continue; // the sentence goes on
			}
			$one  = substr( $bare, $from, $i + 1 - $from );
			$text = substr( $js, $from, $i + 1 - $from );
			if ( self::script( $text )[0] >= self::ASK ) {
				$names[] = self::says( $one );
			} elseif ( ';' !== trim( $text ) ) {
				$stay[ $from ] = $text;
				$calm         += '' === trim( $one, " \t\r\n;" ) ? array() : array( $from => self::says( $one ) );
			}
			$from = $i + 1;
		}
		if ( ! $names ) {
			return null; // only the whole script is guilty
		}
		$names = array_replace( ...$names );
		do { // whatever says one of these names belongs to them
			$n = count( $calm );
			foreach ( $calm as $i => $says ) {
				if ( array_intersect_key( $says, $names ) ) {
					$names += $says;
					unset( $calm[ $i ], $stay[ $i ] );
				}
			}
		} while ( count( $calm ) < $n );
		return $calm ? implode( '', $stay ) : null;
	}

	/** The names that a sentence of a script shares with the others: name => number. Not what every browser knows, nor what only lives inside its own functions. */
	private static function says( $js ) {
		preg_match_all( '/(?<![\w$.])[A-Za-z_$][\w$]*/', str_replace( 'window.', ' ', $js ), $all );
		preg_match_all( '/\bfunction\b[^(]*\(([^)]*)\)|\(([^()]*)\)\s*=>|([\w$]+)\s*=>/', $js, $takes );
		preg_match_all( '/\b(?:var|let|const|function|class)\s+([\w$]+)/', (string) strstr( $js, '{' ), $has );
		preg_match_all( '/[\w$]+/', implode( ' ', array_merge( $takes[1], $takes[2], $takes[3], $has[1] ) ), $own );
		$known = '/^(?:window|document|navigator|location|console|var|let|const|function|return|if|else|new|this|true|false|null|undefined|typeof|for|while|do|in|of|try|catch|finally|throw|switch|case|break|void|delete|import|export|from|as|async|await|Date|Math|String|Array|Object|JSON|RegExp|setTimeout|setInterval|encodeURIComponent|decodeURIComponent|parseInt|jQuery|\$)$/';
		return array_flip( preg_grep( $known, array_diff( $all[0], $own[0] ), PREG_GREP_INVERT ) );
	}

	/**
	 * Takes the planted tags, and the spam links that nobody can see, out of a piece of a page.
	 *
	 * @param string $html  The piece.
	 * @param bool   $links Also the hidden links. Not on a site whose own subject is games: there, a folded text about games is an ordinary text.
	 * @return array{0:string,1:string[]} What stays, and why something went.
	 */
	public static function wash( $html, $links = true ) {
		$why  = array();
		$kept = array();
		$html = self::inert( $html, $kept );
		$html = self::take_out( '/<script\b[^>]*>(.*?)<\/script\s*>/is', $html, $why, function ( $m ) {
			$tag               = preg_match( '/^<script\b[^>]*\ssrc\s*=[^>]*>(?=.*<script\b)/is', $m[0], $x ) ? $x[0] : $m[0]; // never closed: what follows is the page
			list( $score, $w ) = self::script( $tag );
			$left              = $score >= self::SURE && $tag === $m[0] && ! preg_match( '/\\\\["\']/', $m[1] ) ? self::apart( $m[1] ) : null; // not in a program's text, where every quote has a "\"
			$left              = ! is_string( $left ) || self::script( $left )[0] >= self::ASK ? '' : substr( $tag, 0, strpos( $tag, '>' ) + 1 ) . $left . '</script>';
			return array( $score >= self::SURE ? $w : array(), $left . substr( $m[0], strlen( $tag ) ) );
		} );
		$html = self::take_out( '/<(iframe|object)\b[^>]*>(?:(?!<\1\b).)*?<\/\1\s*>|<(?:link|embed)\b[^>]*>/is', $html, $why, function ( $m ) {
			$hostile = self::hostile( $m[0] );
			return array( $hostile && self::uses( $m[0], $hostile ) ? array( 'hackers_address' ) : array(), '' );
		} );
		if ( $links ) {
			$html = self::take_out( '/<(div|span|p|ul|section)\b[^>]*style\s*=\s*["\'][^"\']*(?:display\s*:\s*none|(?:left|top|text-indent)\s*:\s*-\d{3,}|font-size\s*:\s*0(?!\.)|(?:max-)?height\s*:\s*[01](?:px)?\s*[;"\'])[^>]*>((?:(?!<\1\b).)*?)<\/\1\s*>/is', $html, $why, function ( $m ) {
				return array( self::sells( $m[2] ) ? array( 'hidden_links' ) : array(), '' );
			} );
		}
		foreach ( array_reverse( $kept, true ) as $i => $x ) {
			$html = str_replace( "\1$i\1", $x, $html );
		}
		return array( $html, array_values( array_unique( $why ) ) );
	}

	/** Replaces the pieces that $judge finds planted. $judge gives the reasons (none: the piece stays) and what stays in its place. */
	private static function take_out( $pattern, $html, array &$why, $judge ) {
		$new = preg_replace_callback( $pattern, function ( $m ) use ( &$why, $judge ) {
			list( $w, $rest ) = $judge( $m );
			$why              = array_merge( $why, $w );
			return $w ? $rest : $m[0];
		}, $html );
		return null === $new ? $html : $new;
	}

	/** Does this hidden text link to casinos or pills somewhere else? One word is not enough: a hotel tells how to get to the Casino, and "slots" are also the hours in an honest calendar. */
	private static function sells( $html ) {
		preg_match_all( '/<a\s[^>]*href\s*=\s*["\']?\s*(?:https?:)?\/\/([^\/"\'\s>]+)[^>]*>.*?(?:<\/a>|$)/is', $html, $m );
		$text = '';
		foreach ( $m[0] as $i => $link ) {
			$to    = preg_replace( '/^www\./', '', strtolower( $m[1][ $i ] ) );
			$text .= '' !== self::$home && $to === self::$home ? '' : strip_tags( $link ) . ' ' . preg_replace( '/[\-_\/.]/', ' ', $link ) . "\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		}
		if ( '' === $text || ! preg_match_all( self::SPAM, $text, $m ) ) {
			return false;
		}
		$words = array_unique( preg_replace( '/s$/', '', array_map( 'strtolower', $m[0] ) ) );
		return count( $words ) > 1 || preg_match( '/(?:online|best|top|free|real\W*money|no\W*deposit|bonus|legit|en\W*ligne|buy|cheap)\W+(?:[\w-]+\W+){0,2}(?:casino|slot|poker|betting|viagra|cialis)|(?:casino|slot|poker|betting|viagra|cialis)s?\W+(?:online|en\W*ligne|bonus|real|games?|generic)|gacor|togel|sbobet|kamagra|казино/iu', $text );
	}

	/**
	 * Which sentences of a program are planted. One planted program is often several sentences: values, a function that uses them, and a
	 * line that starts it. They go together, or not at all: a line that starts a function which is gone stops the whole site.
	 *
	 * @param array $parts The sentences, from split().
	 * @param int   $least From this score on, a sentence is planted.
	 * @return array<int,int|string>|null|false Number of the sentence => PLANTED, STARTS, VALUE, or the text that takes its place.
	 *                                          null: nobody can tell the planted part from the rest. false: something honest would go too.
	 */
	private static function planted( array $parts, $least = self::SURE ) {
		$bare = array(); // each sentence without comments
		$sets = array(); // sentences that only give a value to a variable: number => variable
		foreach ( $parts as $i => list( $text, $kind ) ) {
			$bare[ $i ] = 'code' === $kind && '' !== trim( $text ) ? trim( self::bare( $text ) ) : '';
			if ( preg_match( '/^(\$\w+)\s*=(?![=>])/', $bare[ $i ], $m ) && '$this' !== $m[1] ) {
				$sets[ $i ] = $m[1];
			}
		}
		$uses = array(); // planted sentence => the values that it takes from the sentences above
		$gone = self::guilty( $parts, $bare, $sets, $least, $uses );
		$gone = $gone ? self::add_starters( $gone, $bare, $sets, $least ) : $gone;
		return $gone ? self::add_values( $gone, $uses, $parts, $bare, $sets ) : $gone;
	}

	/** The sentences that are planted by themselves, or together with the values that they take from the sentences above. */
	private static function guilty( array $parts, array $bare, array $sets, $least, array &$uses ) {
		$gone = array();
		$last = array(); // variable => the sentence that gave it its last value. The one before is somebody else's
		foreach ( $parts as $i => list( $text, $kind ) ) {
			if ( isset( $sets[ $i ] ) ) {
				$last[ $sets[ $i ] ] = $i;
			}
			if ( 'tag' === $kind || '' === trim( $text ) ) {
				continue;
			}
			list( $score, $why ) = self::code( ( 'page' === $kind ? '' : '<?php ' ) . $text );
			$with                = $score < self::SURE && ! isset( $sets[ $i ] ) ? self::takes( $bare[ $i ], $last ) : array();
			if ( $with ) {
				$values = '';
				foreach ( array_keys( $with ) as $j ) {
					$values .= $bare[ $j ] . "\n";
				}
				list( $more, $w2 ) = self::code( '<?php ' . $values . $text );
				$score             = max( $score, $more );
				$why               = array_merge( $why, $w2 );
			}
			if ( $score < $least && $least < self::SURE && preg_match( '/^function\s+&?\s*(\w+)/i', $bare[ $i ], $m ) ) { // the owner said yes: a function also counts together with the line that starts it
				list( $more, $w2 ) = self::code( '<?php ' . $text . "\n" . implode( "\n", preg_grep( '/^\\\\?add_(?:action|filter)\s*\([^;{}]*\'' . $m[1] . '\'/i', $bare ) ) );
				$score             = max( $score, $more );
				$why               = array_merge( $why, $w2 );
			}
			if ( $score < $least || ! self::meant( $why, $least ) ) {
				$in = $score < $least && 'code' === $kind && in_array( 'makes_admin', $why, true ) && self::has_block( $text ) ? self::inner( $text, $least ) : null;
				if ( null === $in ) {
					continue;
				}
				if ( ! is_string( $in ) || $least >= self::SURE ) {
					return false;
				}
				$gone[ $i ] = $in;
				$uses[ $i ] = array();
				continue;
			}
			$then = 'page' === $kind ? '' : (string) current( array_filter( array_slice( $bare, $i + 1 ), array( __CLASS__, 'full' ) ) );
			if ( preg_match( '/^(?:else|elseif|case|default)\b/i', $bare[ $i ] ) || preg_match( '/^(?:else|elseif)\b/i', $then ) && preg_match( '/^if\b/i', $bare[ $i ] ) ) { // the other half of an honest question
				return null;
			}
			$how = 'page' === $kind ? self::PLANTED : ( self::has_block( $text ) ? self::spare( $text, $bare[ $i ], $least ) : self::alone( $text, $bare[ $i ], $least ) );
			if ( false === $how ) {
				return false;
			}
			$gone[ $i ] = $how;
			$uses[ $i ] = $with;
			if ( is_string( $how ) && isset( $sets[ $i ] ) ) { // $f = an honest function, healed: the lines that use $f are honest too
				unset( $last[ $sets[ $i ] ] );
			}
		}
		return self::together( $gone, array_diff_key( $bare, $gone, array_replace( array(), ...array_values( $uses ) ) ), $least );
	}

	/**
	 * A guilty sentence without a block. It can also say something honest: echo '<p>Open from 9 to 5</p><script ...></script>'. Then only the tag
	 * goes. When nobody can take them apart, the owner decides.
	 */
	private static function alone( $text, $bare, $least ) {
		list( $rest )  = self::wash( $text );
		list( $score ) = self::code( '<?php ' . $rest );
		$left          = $rest !== $text && $score < self::ASK ? self::bare( $rest ) : null; // null: the planted part is more than a tag
		$name          = preg_match( '/^(?:define\s*\(|const\b|\$GLOBALS\s*\[)/i', $bare ); // other lines ask for this name: it stays, without its contents
		if ( null !== $left && ( $name || self::honest( $text, $rest ) ) ) {
			return $rest;
		}
		if ( ! self::joins( null === $left ? $bare : $left ) ) {
			return $least >= self::SURE && self::shared( $text ) ? false : self::PLANTED;
		}
		return $least >= self::SURE ? false : ( null === $left ? self::PLANTED : $rest );
	}

	/** The planted tag is out of this sentence. Is what stays worth keeping? */
	private static function honest( $text, $rest ) {
		$bare = self::bare( $rest );
		return self::speaks( $text, $rest ) || self::works( $bare, true ) || self::foreign( $bare );
	}

	/** Does this sentence hold a block of other sentences? A "{" in a text is only a sign. */
	private static function has_block( $text ) {
		foreach ( self::words( $text ) as list( $k, $s ) ) {
			if ( null === $k && '{' === $s ) {
				return true;
			}
		}
		return false;
	}

	/** Do the texts still say something to visitors when the tag is out? Words, a picture, a link, or the end of something that another text began. */
	private static function speaks( $text, $rest ) {
		$quotes = function ( $code ) {
			$out = array();
			foreach ( self::words( $code ) as list( $k, $s ) ) {
				if ( in_array( $k, array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) ) {
					$out[] = preg_replace( '/<!--.*?-->/s', '', trim( $s, "'\"" ) );
				}
			}
			return $out;
		};
		$was = $quotes( $text );
		foreach ( $quotes( $rest ) as $s ) {
			if ( in_array( $s, $was, true ) ) { // the tag never stood in this text: only a sentence with several words counts, 'wp_footer' does not
				$says = preg_match( '/[a-z\x80-\xff]{2}[,.!]?\s+[\w\x80-\xff]+[^=<>]*(?:<\/|$)/i', $s );
			} else {
				$says = preg_match( '/[^\W_]|[\x80-\xff]/', strip_tags( $s ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
					|| preg_match( '/<(?!\/?(?:div|span|p|center|noscript|br)\b)\/?[a-z]|<\w+\s[^>]*\b(?:id|class|role)\s*=/i', $s )
					|| substr_count( $s, '</' ) !== preg_match_all( '/<[a-z]/i', $s );
			}
			if ( $says ) {
				return true;
			}
		}
		return false;
	}

	/** return $text . shop_buttons() . <planted>: is a call of somebody else joined to the planted piece? */
	private static function joins( $bare ) {
		if ( ! preg_match( '/^(?:<\?=|return\b|echo\b|print\b|\$[^=;(]+?\.?=(?![=>]))/i', $bare, $m ) ) {
			return false;
		}
		$deep = 0;
		$all  = array( '' );
		foreach ( self::words( substr( $bare, strlen( $m[0] ) ) ) as list( $k, $s ) ) {
			$deep += self::deeper( $k, $s, '{([', '})]' );
			if ( 0 === $deep && null === $k && false !== strpos( '.,+?:', $s ) ) {
				$all[] = '';
			} else {
				$all[ count( $all ) - 1 ] .= $s;
			}
		}
		foreach ( count( $all ) > 1 ? $all : array() as $one ) {
			list( $score ) = self::code( '<?php ' . $one . ';' );
			if ( $score < self::ASK && self::foreign( $one ) ) {
				return true;
			}
		}
		return false;
	}

	/** The functions that PHP itself brings: name => number. */
	private static function php() {
		static $php = null;
		$php = null === $php ? array_flip( array_map( 'strtolower', get_defined_functions()['internal'] ) ) : $php;
		return $php;
	}

	/** Does it call something that neither PHP nor a planted program brings: a function of the theme, a shop's plugin? */
	private static function foreign( $text ) {
		$php  = self::php();
		$kind = array( T_STRING, defined( 'T_NAME_QUALIFIED' ) ? T_NAME_QUALIFIED : T_STRING, defined( 'T_NAME_FULLY_QUALIFIED' ) ? T_NAME_FULLY_QUALIFIED : T_STRING );
		$own  = array_change_key_case( self::declares( $text ) );
		$list = array();
		foreach ( self::words( $text ) as $t ) {
			if ( T_WHITESPACE !== $t[0] && ! ( T_NS_SEPARATOR === $t[0] && ( ! $list || T_STRING !== $list[ count( $list ) - 1 ][0] ) ) ) { // before PHP 8, the first \ of \name is a word of its own
				$list[] = $t;
			}
		}
		foreach ( $list as $i => list( $k, $s ) ) {
			if ( ! in_array( $k, $kind, true ) || ! isset( $list[ $i + 1 ] ) || '(' !== $list[ $i + 1 ][1] || ! preg_match( '/^\\\\?((?:\w+\\\\)*\w+)$/', $s, $m ) ) {
				continue; // not a call
			}
			$name = strtolower( $m[1] );
			$was  = $i ? $list[ $i - 1 ][0] : null;
			if ( T_FUNCTION === $was || T_NEW === $was || isset( $own[ $name ] ) || preg_match( self::WICKED, $name ) ) {
				continue;
			}
			if ( T_DOUBLE_COLON === $was || T_OBJECT_OPERATOR === $was ) {
				if ( ! preg_match( '/^(?:\$this|self|static|parent)$/i', $list[ $i - 2 ][1] ) && ! isset( $own[ strtolower( ltrim( $list[ $i - 2 ][1], '\\' ) ) ] ) ) {
					return true;
				}
			} elseif ( ! isset( $php[ $name ] ) && ! preg_match( self::QUIET, $name ) ) { // also Shop\go()
				return true;
			}
		}
		return false;
	}

	/** The orders that a planted program gives. Seeing them says nothing about honest work. */
	const WICKED = '/^(?:wp_(?:cre[a]te|ins[e]rt|update|delete)_user|wp_set_\w+|wp_signon|wp_hash_password|add_(?:action|filter|shortcode|user_meta|role|cap)|set_role|wp_(?:enqueue|register|add_inline)_script|wp_send_json\w*|wp_redirect|wp_verify_nonce|current_time|status_header|nocache_headers|maybe_\w+|flush_rewrite_rules|set|get|query|insert|prepare|update|get_var|get_results|get_param)$/';

	/** $id = wp_create_user( ... ); $who = new WP_User( $id ); $who->set_role( ... ); : none of them is guilty alone. Finds the shortest row that is. $bare: the sentences that are still there. */
	private static function together( array $gone, array $bare, $least ) {
		$row    = array_keys( array_filter( $bare, array( __CLASS__, 'full' ) ) );
		$guilty = function ( $from, $to ) use ( $row, $bare, $least ) {
			list( $score, $why ) = self::code( '<?php ' . implode( "\n", array_intersect_key( $bare, array_flip( array_slice( $row, $from, $to - $from + 1 ) ) ) ) );
			return $score >= $least && self::meant( $why, $least );
		};
		$end = count( $row ) - 1;
		if ( $end < 1 || strlen( implode( '', $bare ) ) > 60000 || ! $guilty( 0, $end ) ) {
			return $gone;
		}
		for ( $low = 0; $low < $end; ) { // where does the row end?
			$mid = ( $low + $end ) >> 1;
			$guilty( 0, $mid ) ? $end = $mid : $low = $mid + 1;
		}
		for ( $from = 0, $high = $end; $from < $high; ) { // and where does it begin?
			$mid = ( $from + $high + 1 ) >> 1;
			$guilty( $mid, $end ) ? $from = $mid : $high = $mid - 1;
		}
		if ( ! $guilty( $from, $end ) ) {
			return $gone;
		}
		$row  = array_slice( $row, $from, $end - $from + 1 );
		$mine = array( $row[0], end( $row ) ); // without these two, the row is calm
		do { // whatever speaks of the same values belongs to them
			$n = count( $mine );
			preg_match_all( '/\$(?!this\b)\w+/', implode( ' ', array_intersect_key( $bare, array_flip( $mine ) ) ), $m );
			$mine = array_keys( preg_grep( '/(?:' . ( $m[0] ? implode( '|', array_map( 'preg_quote', array_unique( $m[0] ) ) ) : '(?!)' ) . ')\b/', array_intersect_key( $bare, array_flip( $row ) ) ) + array_flip( $mine ) );
		} while ( count( $mine ) > $n );
		foreach ( $row as $i ) {
			if ( in_array( $i, $mine, true ) && ! self::foreign( $bare[ $i ] ) && ! self::works( $bare[ $i ], true ) && ! preg_match( '/^(?:return|echo|print|else|elseif|case|default|end\w+)\b|[:{]$/i', $bare[ $i ] ) ) {
				$gone[ $i ] = self::PLANTED;
			} elseif ( $least >= self::SURE ) { // an honest one stands between them
				return false;
			}
		}
		return $gone;
	}

	/** The sentences above whose values this one takes: number => variable. A function only sees the variables that it asks for. */
	private static function takes( $text, array $last ) {
		if ( preg_match( '/^(?:abstract\s+|final\s+)?(?:function|class|interface|trait)\b|^add_(?:action|filter)\s*\(/i', $text ) ) {
			preg_match_all( '/\bglobal\s+([^;]+);|\buse\s*\(([^)]+)\)|(\$GLOBALS\s*\[\s*[\'"]\w+)/', $text, $m );
			$text = str_replace( array( "\$GLOBALS['", '$GLOBALS["', "\$GLOBALS[ '" ), '$', implode( ' ', array_merge( $m[1], $m[2], $m[3] ) ) );
		}
		preg_match_all( '/\$\w+/', $text, $m );
		$with = array_flip( array_intersect_key( $last, array_flip( $m[0] ) ) );
		ksort( $with );
		return $with;
	}

	/** A guilty function or class. Was it honest before somebody wrote inside it? Then only the owner may decide, and after a yes the honest lines stay. */
	private static function spare( $text, $bare, $least ) {
		$rest = self::inner( $text, $least );
		if ( null === $rest ) { // the plant can also stand in the first line, as the value of an argument
			list( $new )   = self::wash( $text );
			list( $score ) = self::code( '<?php ' . $new );
			$rest          = $new !== $text && $score < self::ASK && self::honest( $text, $new ) ? $new : null;
		}
		$left = is_string( $rest ) ? self::bare( $rest ) : '';
		$own  = $least < self::SURE && '' !== $left && self::rest( $left, true ); // after a yes, more of it stays: better a crumb of the plant than an honest line less
		if ( null === $rest ? ! self::works( $bare, true ) && ! self::foreign( $bare ) : false !== $rest && ! $own && ! self::works( $left ) && ! self::decides( $bare, $left ) ) {
			return self::PLANTED;
		}
		if ( $least >= self::SURE || preg_match( '/^(?:(?:while|for)\b[^{]*|do\b.*\}\s*while\b[^{}]*)\b(?:(?:username|email)_exists|get_user\w*)\s*\(/is', $bare ) ) { // while ( ! username_exists( ... ) ) never ends without its planted lines
			return false;
		}
		return '' !== $left ? $rest : self::husk( $text );
	}

	/** An honest question that somebody wrote a planted line into. $left: the same without that line. */
	private static function decides( $bare, $left ) {
		if ( ! preg_match( '/^if\b/i', $bare ) || self::declares( $bare ) ) {
			return false;
		}
		$asks = substr( $bare, 0, (int) strpos( $bare, '{' ) );
		if ( preg_match( '/\b(?:return|exit|die|break|continue)\b/i', $left ) && ! preg_match( '/\$_|(?:username|email)_exists\b|get_(?:option|transient|user)/i', $asks ) ) {
			return true; // if ( ! is_user_logged_in() ) { return; } protects something, and if ( class_exists( 'Shop' ) ) { return; } keeps the site from starting twice
		}
		if ( preg_match( '/\badd_(?:action|filter)\s*\([^,]+,\s*(?:array\s*\(|\[)\s*\$this/i', $left ) ) {
			return true;
		}
		preg_match_all( '/(\$\w+)\s*\.?=(?![=>])/', $left, $m );
		foreach ( array_unique( $m[1] ) as $var ) { // $content_width = 640; : a value that the planted lines never mention
			if ( substr_count( $bare, $var ) === substr_count( $left, $var ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds the lines that start something that is gone. PHP 8 stops the whole site when such a line stays.
	 * When nothing here starts a planted function, another file may: an empty one with the same name stays for it. After a yes, an empty one
	 * also stays for the honest lines that call it.
	 */
	private static function add_starters( array $gone, array $bare, array $sets, $least ) {
		$names = self::orphans( $gone, $bare, $sets );
		$home  = (bool) preg_grep( '/^namespace\b/i', $bare );
		$said  = preg_replace( array(
			"/\\b__NAMESPACE__\\s*\\.\\s*'\\\\/",
			"/^(\\\\?add_(?:action|filter|shortcode)\\s*\\()\\s*'[^']*'\\s*,/i", // the name of the moment ("init") is not the name of a function
			"/(?:function|class)_exists\\s*\\(\\s*'[\\\\\\w]+'/i", // a careful question calls nothing
			'/\s+/',
			"/((?:array ?\\(|\\[) ?(?:\\$[\\w>-]+|[\\\\\\w]+ ?:: ?class|__CLASS__|[\\\\\\w:$>-]+ ?\\([^()]*\\))) ?, ?'\\w+'/i", // array( Shop::class, 'init' ) names a method, not the function init
			"/(\\b(?:(?:call_user_func(?:_array)?|spl_autoload_register|ob_start) ?\\( ?|(?:add_(?:action|filter|shortcode)|register_\\w+_hook) ?\\((?:[^,]*,)? ?)(?:array ?\\(|\\[) ?'[\\\\\\w]+') ?, ?'\\w+'/i", // and so does array( 'Shop', 'init' ) where a function is handed over
		), array( "'", '$1', '', ' ', '$1', '$1' ), str_replace( '\\\\', '\\', $bare ) );
		$todo  = array_keys( $names );
		while ( $todo ) {
			$name               = (string) array_shift( $todo );
			$var                = '$' === $name[0];
			$n                  = 0; // how often the planted sentences themselves say this name
			$need               = false; // honest lines call it
			list( $any, $only ) = self::searches( $name, $names[ $name ] );
			foreach ( $said as $j => $text ) {
				if ( $home && ! $var && ! isset( $gone[ $j ] ) && preg_match( '/\\\\' . preg_quote( $name, '/' ) . '(?![\w\x80-\xff\\\\])/i', $text ) ) { // of this namespace, or of another one?
					return null;
				}
				$hits = preg_match_all( $any, $text );
				$n   += $hits;
				if ( ! $hits || isset( $gone[ $j ] ) ) {
					continue;
				}
				if ( ! preg_match( $only, $text ) || preg_match_all( '/\badd_(?:action|filter|shortcode)\s*\(/i', $text ) > max( 1, $hits ) ) { // the rest of the program needs it, or an honest start stands in the same sentence
					if ( $least >= self::SURE || 'function' !== $names[ $name ] ) {
						return $var ? null : false;
					}
					$need = true;
					continue;
				}
				$gone[ $j ] = self::STARTS;
				if ( isset( $sets[ $j ] ) && ! isset( $names[ $sets[ $j ] ] ) ) { // $x = new Planted(): the lines that use $x go too
					$names[ $sets[ $j ] ] = 'value';
					$todo[]               = $sets[ $j ];
				}
			}
			foreach ( $var || $n > 1 && ! $need ? array() : array_keys( $gone, self::PLANTED, true ) as $i ) {
				if ( isset( self::declares( $bare[ $i ] )[ $name ] ) ) {
					$gone[ $i ] = self::husks( array( $name => $names[ $name ] ), $bare[ $i ], 0 === stripos( $bare[ $i ], 'if' ) );
					$need       = false;
				}
			}
			if ( $need ) {
				return false;
			}
		}
		return $gone;
	}

	/** The names that nobody declares any more when these sentences go: name => function, class, interface, trait, enum, or value for a variable. */
	private static function orphans( array $gone, array $bare, array $sets ) {
		$names = array();
		foreach ( $gone as $i => $how ) {
			$names += array_diff_key( self::declares( $bare[ $i ] ), is_string( $how ) ? self::declares( $how ) : array() );
			if ( self::PLANTED === $how && isset( $sets[ $i ] ) && ( preg_match( '/=\s*(?:static\s+)?(?:function|fn|new\s+class)\b|<script/i', $bare[ $i ] ) || self::needed( $sets[ $i ], array_diff_key( $bare, $gone ), $sets ) ) ) { // not when the others give it a value of their own
				$names[ $sets[ $i ] ] = 'value';
			}
		}
		foreach ( $names ? preg_grep( '/function|class/i', array_diff_key( $bare, $gone ) ) : array() as $text ) {
			foreach ( self::declares( $text ) as $name => $kind ) { // PHP does not tell "Quick" from "quick", but a function from a class
				foreach ( $names as $n => $k ) {
					if ( 0 === strcasecmp( $n, $name ) && ( 'function' === $k ) === ( 'function' === $kind ) ) {
						unset( $names[ $n ] );
					}
				}
			}
		}
		return $names;
	}

	/** Two searches for a name: does a sentence say it, and does a sentence do nothing but start it? A letter with an accent belongs to a name. */
	private static function searches( $name, $kind ) {
		$n     = preg_quote( $name, '/' );
		$hands = '^\\\\?(?:add_action|add_filter|add_shortcode|register_(?:activation|deactivation|uninstall)_hook|register_shutdown_function|spl_autoload_register|set_error_handler|ob_start|call_user_func(?:_array)?)\s*\([^;{}]*;?$'; // hands it to WordPress or to PHP
		if ( '$' === $name[0] ) {
			return array( "/$n(?![\\w\\x80-\\xff])/", "/$hands|^$n\\s*(?:\\(|->)[^;{}]*;?$/i" );
		}
		$end = '(?![\w\x80-\xff\\\\])';
		$free = '(?<![\w\x80-\xff$>:])(?<![\w\x80-\xff]\\\\)';
		if ( 'function' === $kind ) {
			return array( "/$free(?<!new )(?<!new \\\\)(?<!class )(?<!instanceof )(?<!extends )(?<!implements )$n$end(?!\\s*::)/i", "/$hands|^\\\\?$n\\s*\\([^;{}]*;?$/i" );
		}
		return array( "/$free(?:(?<=new )|(?<=new \\\\)|(?!$n\\s*\\())$n$end/i", "/$hands|^\\\\?$n\\s*::[^;{}]*;?$|^(?:\\$\\w+\\s*=\\s*)?new\\s+\\\\?$n{$end}[^;{}]*;?$/i" );
	}

	/** Adds the plain values right above a planted sentence that takes them, and the account that it raises. Never a setting of WordPress, nor other work: $shop = new Shop(). */
	private static function add_values( array $gone, array $uses, array $parts, array $bare, array $sets ) {
		foreach ( $uses as $i => $with ) {
			for ( $j = $i - 1; $j >= 0; $j-- ) {
				if ( isset( $gone[ $j ] ) || 'tag' !== $parts[ $j ][1] && '' === trim( $parts[ $j ][0] ) ) {
					continue;
				}
				if ( ! isset( $with[ $j ] ) || ! preg_match( '/^\$(?!(?:table_prefix|content_width|pagenow|wp_\w+)\b)\w+\s*=\s*(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*"|-?[\d.]+|true|false|null|wp_(?:cre[a]te|ins[e]rt)_user\s*\([^;{}]*\))\s*;$/is', $bare[ $j ] ) ) {
					break;
				}
				$gone[ $j ] = self::VALUE;
			}
		}
		foreach ( array_keys( $gone, self::VALUE, true ) as $i ) {
			$stays = array_diff_key( $bare, $gone ) + array_map( array( __CLASS__, 'bare' ), array_filter( $gone, 'is_string' ) );
			if ( self::needed( $sets[ $i ], $stays, $sets ) ) {
				unset( $gone[ $i ] );
			}
		}
		return $gone;
	}

	/** Does the rest of the program read this variable? Not when it gives the variable a value of its own. */
	private static function needed( $var, array $rest, array $sets ) {
		return ! in_array( $var, array_intersect_key( $sets, $rest ), true )
			&& preg_grep( '/' . preg_quote( $var, '/' ) . '\b|GLOBALS\s*\[\s*[\'"]' . substr( $var, 1 ) . '[\'"]/', $rest );
	}

	/** A sentence with blocks, without the planted sentences inside them. null when nothing inside can be told apart, false when something honest would go too. */
	private static function inner( $text, $least ) {
		static $level = 0;
		if ( $level >= 12 ) { // made to exhaust the memory: such a sentence goes whole, or not at all
			return null;
		}
		$level++;
		$new = self::blocks( $text, $least );
		$level--;
		return $new;
	}

	/** The same, block by block. */
	private static function blocks( $text, $least ) {
		$out   = '';
		$body  = '';
		$deep  = 0;
		$class = false;
		$match = false;
		$was   = null;
		$some  = false;
		foreach ( self::words( $text ) as list( $k, $s ) ) {
			$step  = self::deeper( $k, $s );
			$deep += min( 0, $step );
			if ( -1 === $step && 0 === $deep ) { // the end of a block
				$new = $match ? self::answers( $body, $least ) : self::block( $body, $class, $least );
				if ( ! is_string( $new ) ) {
					return $new;
				}
				$some  = $some || $new !== $body;
				$out  .= $new;
				$body  = '';
				$class = false;
				$match = false;
			}
			if ( $deep ) {
				$body .= $s;
			} else {
				$out  .= $s;
				$class = $class || in_array( $k, array( T_CLASS, T_TRAIT, defined( 'T_ENUM' ) ? T_ENUM : T_TRAIT ), true ) && T_DOUBLE_COLON !== $was;
				$match = $match || defined( 'T_MATCH' ) && T_MATCH === $k;
			}
			$deep += max( 0, $step );
			$was   = T_WHITESPACE === $k ? $was : $k;
		}
		return $some ? $out : null;
	}

	/** The answers of "match". None of them may go: PHP stops when no answer fits. */
	private static function answers( $body, $least ) {
		list( $score ) = self::code( '<?php ' . $body );
		if ( $score < $least ) {
			return $body;
		}
		list( $new )   = self::wash( $body );
		list( $score ) = self::code( '<?php ' . $new );
		return $score < self::ASK ? $new : false;
	}

	/** One block without its planted sentences. */
	private static function block( $body, $class, $least ) {
		$parts = array_slice( self::split( '<?php ' . $body ), 2 );
		if ( $class ) {
			return self::members( $parts, $least );
		}
		$gone = self::planted( $parts, $least );
		if ( ! $gone ) {
			return is_array( $gone ) ? $body : $gone;
		}
		$new = self::rebuild( $parts, $gone, $least );
		if ( ! is_string( $new ) ) {
			return $new;
		}
		foreach ( array_keys( $gone, self::PLANTED, true ) as $i ) {
			if ( preg_match( '/^return\b/i', trim( self::bare( $parts[ $i ][0] ) ) ) ) { // the answer of a function: somebody waits for it
				return self::works( self::bare( $new ) ) ? false : null;
			}
		}
		return $new;
	}

	/** The inside of a class. A planted method stays, empty: somebody may call it. */
	private static function members( array $parts, $least ) {
		$out = '';
		foreach ( $parts as list( $text ) ) {
			list( $score, $why ) = self::code( '<?php ' . $text );
			if ( $score >= $least && self::meant( $why, $least ) ) {
				$new = self::has_block( $text ) ? self::spare( $text, trim( self::bare( $text ) ), $least ) : self::alone( $text, 'const', $least ); // const and $value keep their name
				$new = self::PLANTED === $new && self::has_block( $text ) ? self::husk( $text ) : ( self::PLANTED === $new ? null : $new );
				if ( ! is_string( $new ) ) {
					return $new;
				}
				$text = $new;
			} elseif ( in_array( 'makes_admin', $why, true ) && self::has_block( $text ) ) {
				$new = self::inner( $text, $least );
				if ( null !== $new && ( ! is_string( $new ) || $least >= self::SURE ) ) {
					return false;
				}
				$text = null === $new ? $text : $new;
			}
			$out .= $text;
		}
		return $out;
	}

	/** The same function without its contents: it hands back what it receives, as a filter must, or something empty of the kind that its first line promises. */
	private static function husk( $text ) {
		if ( ! preg_match( '/^.*?\bfunction\b[^{]*\{/is', $text, $m ) ) {
			return '';
		}
		$first = $m[0];
		$plain = function ( $type ) {
			return strtolower( preg_replace( '/\s+/', '', $type ) );
		};
		$takes = preg_match( '/\bfunction\b[^(]*\(\s*([\w?|\\\\]+\s+)?(\$\w+)/i', $first, $x );
		$gives = preg_match( '/\)\s*:\s*([^(){}]+?)\s*\{$/', $first, $y ) ? $plain( $y[1] ) : null;
		if ( $takes && ( null === $gives || $plain( $x[1] ) === $gives ) ) {
			return "$first return $x[2]; }";
		}
		foreach ( null === $gives ? array() : array(
			'/^\?|\b(?:null|mixed)\b/'                   => 'return null;',
			'/\b(?:bool|false)\b/'                       => 'return false;',
			'/\btrue\b/'                                 => 'return true;',
			'/\b(?:array|iterable)\b/'                   => 'return array();',
			'/\bstring\b/'                               => "return '';",
			'/\bint\b/'                                  => 'return 0;',
			'/\bfloat\b/'                                => 'return 0.0;',
			'/^(?:static|self)$/'                         => preg_match( '/\bstatic\b[^(]*\bfunction\b/i', $first ) ? 'return new static();' : 'return $this;',
			'/^\\\\?(?:generator|traversable|iterator)$/' => 'yield from array();',
			'/^never$/'                                   => 'exit;',
		) as $re => $says ) {
			if ( preg_match( $re, $gives ) ) {
				return "$first $says }";
			}
		}
		return $first . '}';
	}

	/** What an empty class can do: be made, and answer to every name. */
	const HOLLOW = 'public function __construct() {} public function __call( $n, $x ) { return $x ? $x[0] : $this; } public static function __callStatic( $n, $x ) { return $x ? $x[0] : new self(); }';

	/** Empty functions and classes with these names, for the programs that still ask for them. $text: what they were, because PHP also stops at Quick::VERSION when nobody declares it. is_silent() knows how they look. */
	private static function husks( array $names, $text, $ask = true ) {
		$out = array();
		preg_match_all( '/\bconst\s+(?:[\w?|\\\\]+\s+)?(\w+)\s*=/i', $text, $c );
		preg_match_all( '/\bstatic\s+(?:[\w?|\\\\]+\s+)?(\$\w+)\s*[=;]/i', $text, $v );
		$has = ( $c[1] ? 'const ' . implode( " = ''; const ", array_unique( $c[1] ) ) . " = ''; " : '' );
		$own = ( $v[1] ? 'public static ' . implode( '; public static ', array_unique( $v[1] ) ) . '; ' : '' );
		foreach ( $names as $name => $kind ) {
			$is = array(
				'function' => "function $name( \$x = null ) { return \$x; }",
				'class'    => "class $name { $has$own" . self::HOLLOW . ' }', // a filter gets its text back, and ->one()->two() goes on
				'enum'     => "enum $name { $has" . str_replace( array( 'public function __construct() {} ', 'new self()' ), array( '', 'null' ), self::HOLLOW ) . ' }',
			);
			$new   = isset( $is[ $kind ] ) ? $is[ $kind ] : "$kind $name {}";
			$kind  = 'enum' === $kind ? 'class' : $kind; // for PHP, an enum is a class too
			$out[] = $ask ? "if ( ! {$kind}_exists( __NAMESPACE__ . '\\\\$name' ) ) { $new }" : $new;
		}
		return implode( "\n", $out );
	}

	/** A program without its contents: only the names that other programs may ask for. */
	public static function shell( $code ) {
		$bare = function_exists( 'token_get_all' ) ? self::bare( preg_replace( '/^.*?<\?php/s', '', $code, 1 ) ) : '';
		return ( preg_match( '/^\s*(namespace\s+[\w\\\\]+)\s*;/i', $bare, $m ) ? "\n$m[1];" : '' ) . "\n// Emptied by VigilWP Rescue.\n" . ( '' === $bare ? '' : self::husks( self::declares( $bare ), $bare ) . "\n" );
	}

	/**
	 * Does this program do work of its own? Questions, values and the start of a plant are not work.
	 *
	 * @param string $text A sentence without comments.
	 * @param bool   $sure Only count what a theme or a plugin does to set itself up, and a plant never does.
	 */
	public static function works( $text, $sure = false ) {
		$php  = self::php();
		$text = str_replace( self::HOLLOW, '', $text ); // what we left there ourselves
		$full = defined( 'T_NAME_FULLY_QUALIFIED' ) ? T_NAME_FULLY_QUALIFIED : T_STRING; // \name is one word since PHP 8
		$list = array();
		foreach ( self::words( $text ) as $t ) {
			if ( T_WHITESPACE !== $t[0] ) {
				$list[] = $t;
			}
		}
		foreach ( $list as $i => list( $k, $s ) ) {
			if ( ! $sure && ( T_ECHO === $k || T_PRINT === $k || T_INLINE_HTML === $k && '' !== trim( $s ) ) ) {
				return true;
			}
			if ( T_STRING !== $k && $full !== $k || ! isset( $list[ $i + 1 ] ) || '(' !== $list[ $i + 1 ][1] || ! preg_match( '/^\\\\?(\w+)$/', $s, $m ) ) {
				continue; // not a call
			}
			$name = strtolower( $m[1] );
			$was  = $i ? $list[ $i - 1 ][0] : null;
			if ( T_OBJECT_OPERATOR === $was && ! $sure && '$this' !== $list[ $i - 2 ][1] ) { // asks an object of somebody else
				return true;
			}
			if ( in_array( $was, array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
				continue;
			}
			if ( preg_match( self::SETUP, $name ) ) {
				return true;
			}
			$hook = preg_match( '/^add_(?:action|filter)$/', $name ) && preg_match( '/^(?:static)?function|^(?:array\(|\[)(?:\$this|__CLASS__|(?:self|static)::class)\b/i', implode( '', array_column( array_slice( $list, $i + 4, 6 ), 1 ) ) ); // starts something of its own: a function without a name, or its own method. array( 'Shop', 'init' ) is somebody else's
			if ( ! $sure && ! $hook && ! isset( $php[ $name ] ) && ! preg_match( self::QUIET, $name ) ) {
				return true;
			}
		}
		if ( ! $sure && preg_match_all( '/\bglobal\s+([^;]+);/i', $text, $m ) ) { // gives the whole site a value
			foreach ( preg_split( '/\s*,\s*/', implode( ',', $m[1] ) ) as $var ) {
				if ( preg_match( '/' . preg_quote( trim( $var ), '/' ) . '\s*=(?![=>])/', $text ) ) {
					return true;
				}
			}
		}
		if ( ! $sure && preg_match_all( '/\breturn\s+(\$\w+)\s*;/i', $text, $m ) ) { // hands back a value that it made itself. A filter that hands back what it got does nothing
			foreach ( $m[1] as $var ) {
				if ( preg_match( '/' . preg_quote( $var, '/' ) . '\s*\.?=(?![=>])/', preg_replace( '/\bfunction\b[^{]*\{/i', '', $text ) ) ) {
					return true;
				}
			}
		}
		return ! $sure && self::rest( $text );
	}

	/**
	 * Is something left when everything is taken out that a planted function also writes: values, questions, its own start?
	 *
	 * @param string $text A sentence without comments.
	 * @param bool   $yes  The owner said yes: a "return" and a call of the class's own method may be honest too.
	 */
	private static function rest( $text, $yes = false ) {
		$plain = '(?:\'[^\'<]*\'|"[^"<]*"|-?[\d.]+|true|false|null|\$\w+|\$_SERVER\s*\[[^\]]*\]|(?:get_option|get_transient)\s*\([^();]*\))'; // a value without work
		$cond  = '\((?:[^(){};]|\((?:[^(){};]|\([^(){};]*\))*\))*\)'; // what stands between the brackets of a question
		$stop  = '(?:return|exit|die)\b(?:\s*\(\s*\))?';
		$list  = array(
			'/\?>\s*<\?(?:php)?/i'                                                                 => ' ',
			'/\#\[[^\]]*\]/'                                                                       => ' ', // notes for PHP
			'/\b(?:(?:abstract|final|readonly|new)\s+)*class\b[^{};]*\{/i'                         => '{', // the first line of a class
			'/(?:\b(?:static|public|private|protected|final)\s+)*\bfunction\b[^{};]*\{/i'          => '{', // and of a function
			'/\b(?:global|static)\s+\$[^;=]+;/i'                                                   => ' ',
			"/(?:\b(?:var|static|public|private|protected|const)\s+)*\\$?\b\w+\s*=\s*$plain\s*;/i" => ' ', // a name for a value
			"/\bif\s*(?=\([^{};]*\b(?:(?:username|email)_exists|get_user_by)\s*\()$cond\s*\{?\s*$stop\s*;/i" => ' {', // it exists already
			'/\badd_(?:action|filter)\s*\(\s*\'[^\']*\'\s*,[\s\d,]*\)\s*;|\$\w+\s*=\s*;|\bdefined\s*\([^()]*\)\s*(?:\|\||or)\s*/i' => ' ', // starts nothing
			"/\b(?:if|elseif)\s*$cond\s*(?:\{\s*\}|(?=[};]|$))/i"                                  => ' ', // a question about nothing
			"/\bdo\s*\{\s*\}\s*while\s*$cond\s*;|\b(?:while|foreach)\s*$cond\s*\{\s*\}|\bfor\s*\([^(){}]*(?:\([^()]*\)[^(){}]*)*\)\s*\{\s*\}/i" => ' ', // a loop around nothing: it may never end
			'/(?:\belse\s*)?\{\s*\}/i'                                                             => ' ', // an empty block
			"/\b(?:if|elseif)\s*$cond\s*:\s*(?=(?:else|elseif|endif)\b)|\belse\s*:\s*(?=endif\b)|(?<![^{};\s])endif\s*;/i" => ' ', // the same, written with colons
		);
		$list += $yes ? array() : array(
			"/\b$stop(?:\s*\\\$\w+)?\s*;/i"                       => ' ', // stops. "return true" is an answer: somebody waits for it
			'/\$this\s*->\s*\w+\s*\([^();]*\)\s*;/'               => ' ', // calls its own method
			'/\badd_(?:action|filter)\s*\([^{};]*\)\s*;/i'         => ' ', // starts itself
		);
		preg_match_all( "/\\bget_(?:option|transient)\\s*\\(\\s*'([^']+)'/i", $yes ? '' : $text, $m );
		foreach ( array_unique( $m[1] ) as $name ) { // "not twice in an hour": it asks for its own note, and writes it. Any other note is for somebody else
			$list[ '/\b(?:(?:update|add)_option|set_transient)\s*\(\s*\'' . preg_quote( $name, '/' ) . '\'[^();]*\)\s*;/i' ] = ' ';
		}
		for ( $i = 0; $i < 6; $i++ ) { // blocks inside blocks
			$new = preg_replace( array_keys( $list ), array_values( $list ), $text );
			if ( null === $new || $new === $text ) {
				break;
			}
			$text = $new;
		}
		return '' !== trim( $text, " \t\r\n{}();," );
	}

	/** What this sentence declares for everybody: name => function, class, interface, trait or enum. Not the methods of a class, and not the words of a text or of a page. */
	private static function declares( $text ) {
		$out  = array();
		$is   = array( T_CLASS => 'class', T_INTERFACE => 'interface', T_TRAIT => 'trait' ) + ( defined( 'T_ENUM' ) ? array( T_ENUM => 'enum' ) : array() );
		$want = '';
		$deep = 0;
		$in   = null; // how deep the class stands whose methods we pass over
		$was  = null;
		foreach ( self::words( $text ) as list( $k, $s ) ) {
			if ( in_array( $k, array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) || '' !== $want && '&' === trim( $s ) ) {
				continue;
			}
			if ( '' !== $want && T_STRING === $k ) {
				$out[ $s ] = $want;
			}
			$want = '';
			if ( null === $in && T_FUNCTION === $k ) {
				$want = 'function';
			} elseif ( null === $in && isset( $is[ $k ] ) && T_DOUBLE_COLON !== $was ) {
				$want = $is[ $k ];
				$in   = $deep;
			}
			$step  = self::deeper( $k, $s );
			$deep += $step;
			$in    = -1 === $step && $deep === $in ? null : $in;
			$was   = $k;
		}
		return $out;
	}

	/** A sentence without its comments. Every quoted text stands between simple quotes. */
	private static function bare( $text ) {
		$out = '';
		foreach ( self::words( $text ) as list( $k, $s ) ) {
			if ( T_COMMENT === $k || T_DOC_COMMENT === $k ) {
				$s = ' ';
			} elseif ( T_CONSTANT_ENCAPSED_STRING === $k && preg_match( '/^"[^\\\\\'$]*"$/', $s ) ) {
				$s = "'" . substr( $s, 1, -1 ) . "'";
			}
			$out .= $s;
		}
		return $out;
	}

	/** The words of a sentence, one by one: array( kind, word ). A bracket and the other signs have no kind. */
	private static function words( $text ) {
		foreach ( @token_get_all( '<?php ' . $text ) as $i => $t ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $i ) { // the first one is ours
				yield is_array( $t ) ? $t : array( null, $t );
			}
		}
	}

	/* ------------------------------------------------------------------ programs that do nothing, or only start others */

	/** Is this still a program that PHP can read? */
	public static function parses( $code ) {
		if ( ! function_exists( 'token_get_all' ) || ! defined( 'TOKEN_PARSE' ) ) {
			return true;
		}
		try {
			token_get_all( $code, TOKEN_PARSE );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * A file that stops before doing anything: security plugins keep their notes like this, so that nobody can read them from outside.
	 * What follows never runs. It still counts when it is a program or a long packed text, which another program could be keeping there.
	 */
	public static function stops_first( $code ) {
		$quiet = '(?:\s|/\*.*?\*/|(?://|\#(?!\[))(?:(?!\?>)[^\r\n])*+(?:\r\n?|\n|(?=\?>)))*+';
		if ( ! preg_match( "~^<\\?php$quiet(?:(?:exit|die)\\s*(?:\\(\\s*(?:\\d+|'[^'\\\\]*'|\"[^\"\\\\\$]*\")?\\s*\\))?|__halt_compiler\\s*\\(\\s*\\))\\s*(?:;|\\?>)~is", $code, $m ) ) {
			return false;
		}
		$rest          = substr( $code, strlen( $m[0] ) );
		list( $score ) = self::code( '<?php ' . $rest );
		return $score < self::ASK && ! preg_match( '/<\?(?:php|=)/i', $rest ) && ! preg_match( '~[A-Za-z0-9+/=_-]{1500}|(?:\\\\x[0-9a-f]{2}){200}~i', $rest );
	}

	/**
	 * A program that knows only three small things: check that it may run, give names to plain values, and start other programs whose
	 * address is written in full. Security plugins leave such starters in the folder of programs that start by themselves.
	 *
	 * @param string $code The program.
	 * @return string[]|null The addresses that it starts ({WP_PLUGIN_DIR}, {dir}... stand for folders); null when it does anything else.
	 */
	public static function plain( $code ) {
		if ( ! function_exists( 'token_get_all' ) || strlen( $code ) > 40000 || preg_match( '~[A-Za-z0-9+/=_-]{1500}|<\?(?:php|=).*<\?(?:php|=)~is', $code ) ) {
			return null;
		}
		$word  = array( 'defined' => 'd', 'define' => 'f', 'file_exists' => 'e', 'is_file' => 'e', 'is_readable' => 'e', 'dirname' => 'u', 'plugins_url' => 'w', 'true' => 'N', 'false' => 'N', 'null' => 'N' );
		$kind  = array( T_IF => 'I', T_RETURN => 'R', T_EXIT => 'X', T_BOOLEAN_OR => '|', T_BOOLEAN_AND => '|', T_LOGICAL_OR => '|', T_LOGICAL_AND => '|', T_DIR => 'D', T_FILE => 'D', T_LNUMBER => 'N', T_CONSTANT_ENCAPSED_STRING => 'S', T_INCLUDE => 'P', T_INCLUDE_ONCE => 'P', T_REQUIRE => 'P', T_REQUIRE_ONCE => 'P', T_VARIABLE => 'V' );
		$shape = '';
		$said  = array();
		foreach ( @token_get_all( preg_replace( '/\?>\s*$/', '', $code ) ) as $i => $t ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$s = is_array( $t ) ? $t[1] : $t;
			$k = is_array( $t ) ? $t[0] : 0;
			if ( T_WHITESPACE === $k || T_COMMENT === $k || T_DOC_COMMENT === $k || 0 === $i && T_OPEN_TAG === $k ) {
				continue;
			}
			if ( T_STRING === $k ) {
				$c = in_array( $s, array( 'ABSPATH', 'WP_PLUGIN_DIR', 'WP_CONTENT_DIR', 'WPMU_PLUGIN_DIR' ), true ) ? 'C' : ( isset( $word[ strtolower( $s ) ] ) ? $word[ strtolower( $s ) ] : '?' );
			} elseif ( isset( $kind[ $k ] ) ) {
				$c = $kind[ $k ];
			} else {
				$c = 1 === strlen( $s ) && false !== strpos( '(){};!.,@=', $s ) ? $s : '?';
			}
			if ( '?' === $c || 'S' === $c && '"' === $s[0] && false !== strpos( $s, '\\' ) || 'V' === $c && preg_match( '/^\$(?:_|GLOBALS)/', $s ) ) {
				return null;
			}
			$shape .= $c;
			$said[] = T_FILE === $k ? '{file}' : ( 'D' === $c ? '{dir}' : ( 'S' === $c ? stripslashes( substr( $s, 1, -1 ) ) : ( 'C' === $c ? '{' . $s . '}' : $s ) ) );
		}
		$is = '~^(?&T)*$(?(DEFINE)'
			. '(?<B>S|C|D|w\(\)|u\(D\))'
			. '(?<A>(?&B)(?:\.(?&B))*)'
			. '(?<K>!?(?:d\(S\)|e\((?&A)\)|\((?&K)(?:\|(?&K))*\)))'
			. '(?<X>X(?:\([SN]?\))?;)'
			. '(?<T>;|R(?:N|\(N\))?;|(?&X)|(?&K)\|(?&X)|I\((?&K)(?:\|(?&K))*\)(?:\{(?&T)*\}|(?&T))|f\(S,[SN]\);|V=[SN];|@?P(?:\((?&A)\)|(?&A));)'
			. ')~';
		if ( ! preg_match( $is, $shape ) ) {
			return null;
		}
		$starts = array();
		for ( $i = 0, $n = strlen( $shape ); $i < $n; $i++ ) {
			if ( 'f' === $shape[ $i ] && preg_match( '/^(?:WP_(?:HOME|SITEURL|CONTENT|PLUGIN|DEBUG|CACHE|MEMORY|AUTO|ALLOW|TEMP|LANG|HTTP|DEFAULT)|WPMU|ABSPATH|DB_|AUTH|SECURE|LOGGED|NONCE|COOKIE|SITECOOKIE|ADMIN_|DISALLOW|FORCE|FS_|FTP|SUNRISE|MULTISITE|TEMPLATE|STYLESHEET)/i', $said[ $i + 2 ] ) ) {
				return null; // a setting of WordPress itself
			}
			if ( 'P' === $shape[ $i ] ) {
				$to = '';
				for ( $j = $i + 1; ';' !== $shape[ $j ]; $j++ ) {
					if ( 'u' === $shape[ $j ] ) { // dirname( __FILE__ ) or dirname( __DIR__ )
						$to .= '{file}' === $said[ $j + 2 ] ? '{dir}' : '{dir}/..';
						$j  += 3;
					} elseif ( 'w' === $shape[ $j ] ) {
						$to .= '{WP_PLUGIN_DIR}';
						$j  += 2;
					} elseif ( false !== strpos( 'SCD', $shape[ $j ] ) ) {
						$to .= $said[ $j ];
					}
				}
				$starts[] = $to;
			}
		}
		return $starts;
	}

	/** A file that only says "nothing to see here". */
	public static function is_silent( $code ) {
		list( $does, , $page ) = self::read( $code );
		$does = preg_replace( '/<\?php|\?>|<\?|\s+/i', '', $does );
		$does = preg_replace( "/^namespace[\\w\\\\]+;|if\\(!\\w+_exists\\(__NAMESPACE__\\.'~?[\\w~]+'\\)\\)\\{(?:function[^\\s(){}]+\\(\\\$x=null\\)\\{return\\\$x;\\}|(?:class|enum)[^\\s(){}]+\\{(?:const\\w+='';|publicstatic\\\$\\w+;)*(?:publicfunction__construct\\(\\)\\{\\})?publicfunction__call\\(\\\$n,\\\$x\\)\\{(?:return\\\$x\\?\\\$x\\[0\\]:\\\$this;)?\\}publicstaticfunction__callStatic\\(\\\$n,\\\$x\\)\\{(?:return\\\$x\\?\\\$x\\[0\\]:(?:newself\\(\\)|null);)?\\}\\}|(?:interface|trait|enum)[^\\s(){}]+\\{\\})\\}/i", '', $does ); // what we leave ourselves: names without contents
		return null !== $does && '' === trim( $page ) && preg_match( "/^(?:(?:header\\('[^']*'(?:,true,\\d+)?\\);)*|(?:if\\(!defined\\('\\w+'\\)\\)|defined\\('\\w+'\\)(?:\\|\\||or))?(?:exit|die)(?:\\((?:'[^']*')?\\))?;)*$/i", $does );
	}

	/** Nothing can happen in this file: it is silent, it stops before its notes, it holds a few words, or it only gives names to plain values. */
	public static function is_idle( $code ) {
		if ( self::is_silent( $code ) || self::stops_first( $code ) || strlen( $code ) < 1000 && false === strpos( $code, '<' ) ) {
			return true;
		}
		if ( array() !== self::plain( $code ) ) {
			return false;
		}
		list( $score ) = self::code( $code );
		return $score < self::ASK;
	}

	/* ------------------------------------------------------------------ the rules of the web server */

	/**
	 * Reads the web server's rules and takes out the ones that treat Google or visitors differently.
	 *
	 * @param string $text Contents of .htaccess.
	 * @param string $host Address of the site, to recognise its own redirections.
	 * @param string $at   Whose programs these rules govern: 'root' (sign-in page and dashboard), 'front' (the same, but the dashboard has
	 *                     its own rules), 'admin', 'copy' (the same words as rules already found guilty), or '' for any other folder.
	 * @return array{0:string,1:string[]} Healthy rules, reasons.
	 */
	public static function rules( $text, $host = '', $at = '' ) {
		$why  = array();
		$host = preg_quote( preg_replace( '/^www\./', '', strtolower( $host ) ), '/' );
		$out  = array();
		$cond = array();
		foreach ( preg_split( '/(?<=\n)/', $text ) as $line ) {
			if ( preg_match( '/^\s*RewriteCond\b/i', $line ) ) {
				$cond[] = $line;
				continue;
			}
			if ( preg_match( '/^\s*RewriteRule\b/i', $line ) ) {
				$block = implode( '', $cond );
				$bots  = preg_match( '/%\{HTTP_(?:USER_AGENT|REFERER)\}[^\n]*(?:google|bing|yahoo|yandex|baidu|duckduck|slurp)/i', $block );
				$away  = preg_match( '/^\s*RewriteRule\s+\S+\s+["\']?https?:\/\/([^\/\s"\']+)/i', $line, $m ) && ! ( '' !== $host && preg_match( "/(?:^|\\.)$host$/i", $m[1] ) ) && ! preg_match( '/%\{(?:HTTP_HOST|SERVER_NAME)\}|prerender\.io/i', $m[1] );
				$media = preg_match( '/^\s*RewriteRule\s+["\']?[^\s"\']*\b(?:jpe\?g|jpe?g|png|gif|webp|bmp|svg|mp[34]|pdf)\b[^\s"\']*\$/i', $line ); // only pictures: nobody else may show them
				if ( $bots && $away && ! $media ) {
					$why[] = 'two_faces';
				} else {
					$out[] = $block . $line;
				}
				$cond = array();
				continue;
			}
			if ( $cond && '' !== trim( $line ) && '#' !== substr( ltrim( $line ), 0, 1 ) ) {
				$out[] = implode( '', $cond );
				$cond  = array();
			}
			if ( preg_match( '/^\s*(?:AddHandler|AddType|SetHandler)\b[^\n]*php[^\n]*\.(?:ico|jpe?g|png|gif|bmp|txt|webp|css|svg)\b/i', $line ) ) {
				$why[] = 'pictures_run';
				continue;
			}
			$out[] = $line;
		}
		$text = implode( '', $out ) . implode( '', $cond );
		// The mass infection that closes every program of the site except the burglar's own.
		$new = preg_replace_callback( '/<FilesMatch\s+["\']([^\n]*)["\']\s*>.*?<\/FilesMatch>\s*/is', function ( $m ) use ( &$why ) {
			$odd = preg_match( '/suspected|PhP|pHp|phP|php5\|suspected/', $m[1] ) && preg_match( '/deny\s+from\s+all|require\s+all\s+denied/i', $m[0] );
			$own = preg_match( '/lock360|wp-l0gin|radio\.php|wp-the1me|wp-scr1pts|wp-22|admin-heade|mah\.php/i', $m[1] );
			if ( $odd || $own ) {
				$why[] = 'locks_owner_out';
				return '';
			}
			return $m[0];
		}, $text );
		$new = null === $new ? $text : $new;
		// Its other half, and its cousins with names that nobody knows yet: every program is closed, even the sign-in page.
		if ( in_array( 'locks_owner_out', $why, true ) || self::shuts( $new, $at ) ) {
			$why[] = 'locks_owner_out';
			$new   = self::reopen( $new );
		}
		return array( $new, array_values( array_unique( $why ) ) );
	}

	/** The parts of the rules that open or close files by name: the whole part, what it does (-1 closes to all, 1 opens to all, 0 anything else), a test for a name. */
	private static function gates( $text ) {
		preg_match_all( '/<Files(Match)?\s+(~\s*)?(["\']?)([^\n]*?)\3\s*>(.*?)<\/Files(?:Match)?>[ \t]*\n?/is', $text, $all, PREG_SET_ORDER );
		$out = array();
		foreach ( $all as $m ) {
			$some  = preg_match( '/allow\s+from\s+(?!all\b)\S|require\s+(?!all\b)\w|AuthType|SetEnvIf/i', $m[5] ); // only some people: an owner's choice
			$deny  = preg_match( '/deny\s+from\s+all|require\s+all\s+denied/i', $m[5] );
			$allow = preg_match( '/allow\s+from\s+all|require\s+all\s+granted/i', $m[5] );
			$regex = '' !== $m[1] || '' !== $m[2] ? $m[4] : '^' . str_replace( array( '\*', '\?' ), array( '.*', '.' ), preg_quote( $m[4] ) ) . '$'; // phpcs:ignore WordPress.PHP.PregQuoteDelimiter.Missing -- added just below.
			$out[] = array( $m[0], $some || $deny && $allow ? 0 : ( $deny ? -1 : ( $allow ? 1 : 0 ) ), '~' . str_replace( '~', '\~', $regex ) . '~' );
		}
		return $out;
	}

	/** Does the dashboard have its own rules, which let somebody in whatever the folder above says? */
	public static function opens( $text ) {
		$open = false;
		foreach ( self::gates( $text ) as $g ) {
			$open = @preg_match( $g[2], 'users.php' ) ? $g[1] >= 0 : $open; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the pattern belongs to the site.
		}
		return $open;
	}

	/** Is this program closed to everybody? The last part that names it decides, as in the web server. */
	private static function shut( array $gates, $name ) {
		$shut = false;
		foreach ( $gates as $g ) {
			if ( @preg_match( $g[2], $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the pattern belongs to the site.
				$shut = $g[1] < 0;
			}
		}
		return $shut;
	}

	/** A rule without condition that refuses every program. */
	private static function refuses( $line ) {
		return preg_match( '/^\s*RewriteRule\s+(["\']?)(\S+)\1\s+-\s+\[[^\]]*\b(?:F|forbidden|G|R=40\d)\b[^\]]*\]/i', $line, $m )
			&& @preg_match( '~' . str_replace( '~', '\~', $m[2] ) . '~', 'wp-login.php' ) && @preg_match( '~' . str_replace( '~', '\~', $m[2] ) . '~', 'qzxjw.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/** Do these rules close the owner's own dashboard? */
	private static function shuts( $text, $at ) {
		if ( '' === $at ) {
			return false; // closing the programs of the other folders is good advice, and many sites do it
		}
		$g    = self::gates( $text );
		$door = in_array( $at, array( 'root', 'front' ), true ) && self::shut( $g, 'wp-login.php' );
		$desk = 'front' !== $at && self::shut( $g, 'users.php' ) && self::shut( $g, 'admin-ajax.php' );
		if ( ( $door || $desk || 'copy' === $at ) && self::shut( $g, 'qzxjw.php' ) ) {
			return true;
		}
		$before = '';
		foreach ( explode( "\n", $text ) as $line ) {
			if ( self::refuses( $line ) && ! preg_match( '/^\s*RewriteCond\b/i', $before ) ) {
				return true;
			}
			$before = '' === trim( $line ) ? $before : $line;
		}
		return false;
	}

	/** Takes out the parts that close every program, and the lists of exceptions that went with them. */
	private static function reopen( $text ) {
		foreach ( self::gates( $text ) as $g ) {
			$all = @preg_match( $g[2], 'qzxjw.php' ) && @preg_match( $g[2], 'users.php' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $g[1] < 0 && $all || $g[1] > 0 && preg_match( '/\.php\b|php\)/i', $g[2] ) ) {
				$text = str_replace( $g[0], '', $text );
			}
		}
		$out    = array();
		$before = '';
		foreach ( preg_split( '/(?<=\n)/', $text ) as $line ) {
			if ( ! self::refuses( $line ) || preg_match( '/^\s*RewriteCond\b/i', $before ) ) {
				$out[] = $line;
			}
			$before = '' === trim( $line ) ? $before : $line;
		}
		return implode( '', $out );
	}

	/** Is there anything on this line? */
	private static function full( $line ) {
		return '' !== (string) $line;
	}
}
