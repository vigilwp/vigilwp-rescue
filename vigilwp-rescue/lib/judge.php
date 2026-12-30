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
	const HINT = '/ev[a]l|ass[e]rt|create_f[u]nction|base64_d[e]code|gz(?:inf[l]ate|uncompress|decode)|str_r[o]t13|hex2b[i]n|shell_e[x]ec|passt[h]ru|\bsyst[e]m\b|\bex[e]c\b|p[o]pen|proc_[o]pen|move_uploaded_f[i]le|\$_FILES|pre_user_q[u]ery|pre_get_us[e]rs|all_pl[u]gins|admin[U]serList|wp_(?:cre[a]te|ins[e]rt)_user|wp_set_(?:auth_co[o]kie|current_us[e]r)|\bgoto\s|\\\\x[0-9a-f]{2}\\\\x|\\\\[0-7]{3}\\\\|googleb[o]t|bingb[o]t|impl[o]de|chr\s*\(|\$\{|\$[O0]{5}|file_put_cont[e]nts|curl_ex[e]c|is_user_logged_[i]n|php_un[a]me|`|\$_(?:GET|POST|REQUEST|COOKIE)|HTTP_(?:HOST|USER_AG[E]NT|REF[E]RER)|wp_foot[e]r|wp_he[a]d|authent[i]cate|wp_log[i]n\b|display\s*:\s*none|active_pl[u]gins|INP[U]T_|php:\/\/inp[u]t|get_par[a]m|base_conv[e]rt|curr[e]nt_user_can|(?:include|require)(?:_once)?\b[^;\n]{0,200}(?:\\\\x|\\\\[0-7]{2}|:\/\/|\.(?:ico|png|jpe?g|gif|bmp|webp|log|tmp|dat|woff2?|ttf|zip)\b)/i';

	/** Names that known planted programs carry. */
	const FAMILY = '/(?<![A-Za-z0-9+])(?:Files[M]an|W[S]O\s?[1-5]\.\d|b37[4]k|c99s[h](?:ell)?|r57s[h]ell|Indo[X]ploit(?:er)?|Alfa\s?Te[a]m\s?Shell|sole[v]isible|alfac[g]iapi|wee[v]ely|PHPS[P]Y|0x5a45555[3]|0byt3m[1]n1|Gel4[y]|Mr\.Com[b]et|wp[-_]v[c]d|WP_V_[C]D|div_code_n[a]me|xle[e]t|xm[r]ig|mine[x]mr|cryptoni[g]ht|wp_admin_users_prot[e]ct|_pre_user_[i]d|wp-antymal[w]ary|wp-media-[0-9a-f]{8}\.ph[p])(?![A-Za-z0-9+])|<title>[^<]{0,40}hacked\s+by|Bypass\s+(?:403|WAF)\s+Shell/i';

	/** Pills and gambling, in the languages that spammers use most. */
	const SPAM = '/(?<!\w)(?:casinos?|kasino\w*|cassino\w*|kaszin\w*|kazino\w*|казино|καζίνο\w*|娱乐场|赌场|카지노|カジノ|slots?|gacor|togel|sbobet|jackpots?|pokies|roulette|ruleta|blackjack|baccarat|sportsbook|bookmaker\w*|букмекер\w*|betting|wager\w*|bahis\w*|1xbet|1win|mostbet|pin-?up|vavada|free spins?|freispiele|gokkast\w*|tragaperras|tragamonedas|no deposit|viagra|cialis|kamagra|sildenafil|tadalafil|levitra)(?!\w)/iu';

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
		$why   = array();
		$score = 0;
		$add   = function ( $points, $reason ) use ( &$why, &$score ) {
			if ( $points && ! in_array( $reason, $why, true ) ) {
				$why[]  = $reason;
				$score += $points;
			}
		};
		$top = substr( $code, 0, 1500 );
		if ( preg_match( '/ionCube|SourceGuardian|sg_load\s*\(/i', $top ) && preg_match( '/^<\?php\s*(?:\/\/0|@Zend|if\s*\(\s*!\s*(?:extension_loaded|function_exists))/i', $top ) ) {
			return array( 0, array( 'encoded' ) );
		}
		if ( ! preg_match( self::HINT, $code ) && ! self::family( $code ) && ! self::hostile( $code ) ) {
			return array( 0, array() );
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
				$add( 90, 'remote_code' );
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
			if ( $small && ! $checks && $in( "/$var" . "[^;]{0,60}$sec/" ) || $in( "/{$no}extract\\s*\\(\\s*$sec/i" ) && $in( "/$var\\s*\\$/" ) ) {
				$add( 90, 'obeys_anyone' );
			}
		}
		if ( ! $checks && $in( "/{$no}file_put_cont[e]nts\\s*\\(\\s*(?:\\w+\\s*\\(\\s*)?$sec/i" ) ) {
			$add( 90, 'open_upload' );
		}
		if ( $small && ! $checks && $in( "/{$no}(?:file_put_cont[e]nts|fwrite|fputs)\\s*\\([^;]{0,120}$any/i" ) && $in( '/\b(?:include|require)(?:_once)?\s*\(?\s*\$/i' ) ) {
			$add( 100, 'obeys_anyone' );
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
		} elseif ( $in( "/\\b(?:include|require)(?:_once)?\\b[^;,=]{0,160}\\.(?:ico|png|jpe?g|gif|bmp|webp|log|tmp|dat|woff2?|ttf|zip)'/i" ) ) {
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
		if ( $in( '/wp_set_auth_co[o]kie\s*\(/i' ) && ! $checks && ( $small || $in( "/wp_set_auth_co[o]kie\\s*\\(\\s*1\\b/i" ) ) ) {
			$add( $in( "/$sec/" ) && ( $in( "/'administrator'/i" ) || $in( "/get_user_by\\s*\\(\\s*'(?:id'\\s*,\\s*1\\b|login'\\s*,\\s*')/i" ) || $in( '/wp_set_auth_co[o]kie\s*\(\s*1\b/i' ) ) ? 95 : 45, 'opens_door' );
		}
		if ( $in( "/md5\\s*\\(\\s*@?$sec\\s*\\[[^\\]]+\\]\\s*\\)\\s*={2,3}\\s*'[0-9a-f]{32}'/i" ) || $in( "/'[0-9a-f]{32}'\\s*={2,3}\\s*md5\\s*\\(\\s*@?$sec/i" ) ) {
			$add( 90, 'secret_password' );
		} elseif ( $in( "/$sec\\s*\\[[^\\]]{1,60}\\]\\s*={2,3}\\s*'[0-9a-f]{32}'/i" ) ) {
			$add( 90, 'secret_password' );
		} elseif ( $in( "/$sec\\s*\\[[^\\]]{1,60}\\]\\s*={2,3}\\s*'(?=[a-z0-9]*\\d)(?=[a-z0-9]*[a-z])[a-z0-9]{8,64}'/i" ) ) {
			$add( 45, 'secret_password' );
		}
		if ( $small && ( $in( "/'(?:authenticate|wp_authenticate|wp_authenticate_user|wp_login|check_password|wp_login_failed|login_init)'/i" ) || $in( "/\\\$_POST\\s*\\[\\s*'(?:pwd|log)'/i" ) ) ) {
			$sends = $in( '/wp_remote_post|wp_remote_get|curl_ex[e]c|fsockopen/i' ) || $in( "/{$no}(?:mail|wp_mail)\\s*\\(/i" );
			$notes = $in( "/{$no}(?:file_put_cont[e]nts|fwrite|fputs|update_option)\\s*\\(/i" );
			if ( $in( "/\\\$_POST\\s*\\[\\s*'pwd'/i" ) && ( $sends || $notes ) ) {
				$add( 90, 'steals_passwords' );
			} elseif ( $sends && ! $checks && $in( '/\$(?:p|pw|pwd|pass|passwd|password|user_pass)\b/i' ) ) {
				$add( 60, 'steals_passwords' );
			}
		}
		// Shows one thing to Google or to visitors, and another to the owner.
		$spam = preg_match_all( self::SPAM, $text . ' ' . $page );
		if ( $in( '/HTTP_USER_AG[E]NT/' ) && preg_match( '/(?:googleb[o]t|bingb[o]t|yandexb[o]t|baiduspider|slurp).{0,1200}/is', $does, $m ) && $in( '/\b(?:exit|die)\b/i' ) ) {
			$near = $m[0];
			if ( preg_match( '/(?:echo|print|die|exit)\s*\(?\s*@?(?:file_get_contents|curl_ex[e]c)\s*\(/i', $near ) ) {
				$add( 90, 'two_faces' );
			} elseif ( $spam >= 3 ) {
				$add( 100, 'two_faces' );
			} elseif ( $small && ( preg_match( "/header\\s*\\(\\s*'Location/i", $near ) || preg_match( '/file_get_contents|curl_ex[e]c|wp_remote_get/i', $near ) || preg_match( '/<html|<title/i', $text . $page ) ) ) {
				$add( 60, 'two_faces' );
			}
		}
		if ( $small && $in( "/HTTP_REF[E]RER.{0,300}'[^']{0,60}(?:google|bing|yahoo).{0,600}(?:wp_redirect|header\\s*\\(\\s*'Location)/is" ) ) {
			$add( preg_match( '/wp_redirect\s*\(\s*[\'"]https?:|Location:\s*https?:/i', $code ) ? 90 : 60, 'two_faces' );
		}
		if ( $small && ! $checks && $in( '/(?:file_get_contents|curl_init|wp_remote_get)\s*\([^;]{0,300}HTTP_HOST/i' ) && $in( '/\becho\b|\bprint\b/' ) && $in( '/\b(?:exit|die)\b/i' ) ) {
			$add( 70, 'two_faces' );
		}
		$links = (int) preg_match_all( '/<a\s[^>]*href[^>]*>[^<]{0,80}/i', $text . $page, $m );
		$bad   = $links ? count( preg_grep( self::SPAM, $m[0] ) ) : 0;
		if ( ( $bad > 1 || $bad && preg_match( '/casino|gacor|togel|sbobet|viagra|cialis|kamagra|казино/iu', implode( ' ', $m[0] ) ) ) && preg_match( '/display\s*:\s*none|(?:left|top|text-indent)\s*:\s*-\d{3,}|font-size\s*:\s*0(?!\.)/i', $text . $page ) ) {
			$add( 90, 'hidden_links' );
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
				$add( 90, 'hidden_script' );
			}
		}
		if ( preg_match_all( '/<script[^>]*>(.*?)<\/script>/is', $text . "\n" . $page, $m ) ) {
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
			$loads = $script || $in( '/\bwp_(?:enqueue|register)_script\s*\(|\bwp_remote_(?:get|post|request)\s*\(|\bcurl_init\s*\(|\bfile_get_contents\s*\(\s*\'?(?:https?|\$)/i' );
			$used  = self::uses( $page . "\n" . $text, $hostile ) || self::uses( $does, $hostile );
			$add( $used ? 100 : ( count( $hostile ) > 3 || ! $loads ? 60 : 100 ), $used || $loads && count( $hostile ) <= 3 ? 'hackers_address' : 'names_family' ); // a long list of such addresses is a security tool's
		} elseif ( preg_match_all( "/\\bwp_(?:enqueue|register)_script\\s*\\(\\s*'([\\w-]{2,60})'\\s*,\\s*'(?:https?:)?\\/\\//i", $does, $m ) ) {
			foreach ( $m[1] as $name ) {
				$add( self::hostile_name( $name . '-js' ) ? 60 : 0, 'known_script' );
			}
		}
		// Tools of a burglar.
		$wp = $in( '/\bABSPATH\b|add_action|current_user_can|wp_die|\b(?:class|interface|trait|namespace)\s+\w/i' );
		if ( ! $wp && ( $in( '/move_uploaded_f[i]le\s*\(/i' ) || $in( '/\bcopy\s*\(\s*\$_FILES/i' ) ) && strlen( $code ) < 40000 ) {
			$add( strlen( $code ) < 4000 && ! $in( '/pathinfo|in_array|preg_match|getimagesize|finfo|session|mime|allow|extension/i' ) ? 95 : 80, 'open_upload' );
		}
		$tools = 0;
		foreach ( array( 'chmod', 'rename', 'unlink', 'scandir|opendir', 'fileperms', 'posix_getpwuid', 'disk_total_space|disk_free_space', 'php_un[a]me', 'shell_e[x]ec|passt[h]ru|syst[e]m|proc_[o]pen' ) as $f ) {
			$tools += $in( "/$no(?:$f)\\s*\\(/i" ) ? 1 : 0;
		}
		if ( ! $wp && $tools >= 5 && $in( "/$sec/" ) ) {
			$add( 90, 'file_manager' );
		}
		$guard = "'(?:wordfence\\/wordfence|sucuri-scanner\\/sucuri|better-wp-security\\/better-wp-security|malcare-security\\/malcare|all-in-one-wp-security-and-firewall\\/wp-security|clavigil[\\w\\-]*\\/[\\w\\-]+)\\.php'";
		if ( $in( "/(?:deactivate_plugins\\s*\\(|unset\\s*\\().{0,200}$guard/is" ) || $small && $in( "/$guard/i" ) && $in( '/deactivate_plugins|active_plugins/i' ) ) {
			$add( 60, 'blinds_guard' );
		}
		if ( preg_match( '/^\s*GIF8[79]a.{0,40}<\?(?:php|=)/is', $code ) ) {
			$add( 100, 'disguised' );
		}
		// Some agencies hide their own account and their own plugin. Hiding alone is a question for the owner, never a proof.
		$calm = ! array_diff( $why, array( 'hides_person', 'hides_plugin' ) );
		if ( self::family( $page . "\n" . preg_replace( "/'[^']*'/", "''", $does ) ) ) {
			$add( $score >= 45 ? 100 : 60, 'known_family' );
		} else {
			if ( self::family( $text ) ) {
				$add( $score >= 45 && ! $calm ? 100 : 60, $score >= 45 && ! $calm ? 'known_family' : 'names_family' ); // a name in quotes proves nothing: security tools use it too
			}
			$score = $calm ? min( $score, self::SURE - 1 ) : $score;
		}
		return array( $score, $why );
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
		$low = strtolower( $text );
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
		if ( $hostile && ( self::uses( $js, $hostile ) || count( $hostile ) <= 3 && preg_match( '~["\'`](?:https?:)?(?://|\\\\/\\\\/)(?:' . implode( '|', array_map( 'preg_quote', array_keys( $hostile ) ) ) . ')~i', $js ) && ! preg_match( '/^\s*<(?!script)/i', $js ) ) ) {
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
			array( '/String\.fromCharCode\s*\(\s*(?:\d+\s*,\s*){15,}/', 90, 'hidden_script' ),
			array( '/document\.write\s*\(\s*unescape\s*\(/i', 90, 'hidden_script' ),
			array( '/ev[a]l\s*\(\s*function\s*\(\s*p\s*,\s*a\s*,\s*c\s*,\s*k/i', 60, 'hidden_script' ),
			array( '/atob\s*\([^)]{0,400}\)[\s\S]{0,400}createElement\s*\(\s*.script/i', 90, 'hidden_script' ),
			array( '/^(?![\s\S]*(?:stripe|paypal|braintree|squareup|moneris|authorize\.net|adyen|helcim|bambora|elavon|mollie|klarna))[\s\S]*(?:card-?num|cc-?num|card_number|cardnumber|\bcvv\b|billing_card)[\s\S]{0,3000}(?:(?:fetch|sendBeacon|open)\s*\([^)]{0,40}["\'](?:https?:)?\/\/|\.src\s*=\s*["\'](?:https?:)?\/\/|atob\s*\()/i', 90, 'steals_cards' ),
			array( '/\bif\s*\(\s*(?:typeof\s+)?nds[a-z]\s*===?\s*["\']?undefined/', 100, 'known_family' ),
		) as $r ) {
			if ( preg_match( $r[0], $js ) ) {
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

	/**
	 * Takes the planted sentences out of a program and leaves the rest as it was.
	 *
	 * @param string $code The program.
	 * @return string|null The healthy program, or null when it cannot be separated safely.
	 */
	public static function cut( $code ) {
		if ( ! function_exists( 'token_get_all' ) ) {
			return null;
		}
		$parts = array();
		$now   = '';
		$depth = 0;
		$list  = @token_get_all( $code ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$n     = count( $list );
		for ( $i = 0; $i < $n; $i++ ) {
			$t    = $list[ $i ];
			$s    = is_array( $t ) ? $t[1] : $t;
			$kind = is_array( $t ) ? $t[0] : null;
			if ( T_OPEN_TAG === $kind || T_CLOSE_TAG === $kind || T_INLINE_HTML === $kind ) {
				if ( 0 === $depth ) {
					$parts[] = array( $now, true );
					$parts[] = array( $s, T_INLINE_HTML === $kind );
					$now     = '';
					continue;
				}
			}
			$now .= $s;
			if ( '{' === $s || '(' === $s || '[' === $s || T_CURLY_OPEN === $kind || T_DOLLAR_OPEN_CURLY_BRACES === $kind ) {
				$depth++;
			} elseif ( '}' === $s || ')' === $s || ']' === $s ) {
				$depth--;
			}
			if ( 0 === $depth && ( ';' === $s || '}' === $s ) ) {
				if ( '}' === $s ) {
					for ( $j = $i + 1; $j < $n && is_array( $list[ $j ] ) && in_array( $list[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ); $j++ ); // phpcs:ignore
					if ( $j < $n && ( is_array( $list[ $j ] ) ? in_array( $list[ $j ][0], array( T_ELSE, T_ELSEIF, T_CATCH, T_FINALLY, T_WHILE ), true ) : in_array( $list[ $j ], array( ')', ',', ';' ), true ) ) ) {
						continue;
					}
				}
				$parts[] = array( $now, true );
				$now     = '';
			}
		}
		$parts[] = array( $now, true );
		$out     = '';
		$cut     = 0;
		foreach ( $parts as $p ) {
			if ( $p[1] && '' !== trim( $p[0] ) ) {
				$html        = 0 === strpos( ltrim( $p[0] ), '<' );
				list( $bad ) = self::code( $html ? $p[0] : '<?php ' . $p[0] );
				if ( $bad >= self::SURE ) {
					$cut++;
					$out .= preg_match( '/^\s+/', $p[0], $m ) ? $m[0] : '';
					continue;
				}
			}
			$out .= $p[0];
		}
		$out = preg_replace( '/<\?php\s*\?>\s*(?=<\?php)/', '', $out );
		list( $left ) = self::code( $out );
		return $cut && $left < self::ASK && self::parses( $out ) ? $out : null;
	}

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
		$quiet = '(?:\s|/\*.*?\*/|(?://|\#(?!\[))(?:(?!\?>)[^\n])*+(?:\n|(?=\?>)))*+';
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
		return '' === trim( $page ) && preg_match( "/^(?:(?:header\\('[^']*'(?:,true,\\d+)?\\);)*|(?:if\\(!defined\\('\\w+'\\)\\)|defined\\('\\w+'\\)(?:\\|\\||or))?(?:exit|die)(?:\\((?:'[^']*')?\\))?;)*$/i", $does );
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
				if ( $bots && $away ) {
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
}
