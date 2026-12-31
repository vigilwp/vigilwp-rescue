<?php
/**
 * Plugin Name:       VigilWP Rescue
 * Plugin URI:        https://vigilwp.ca/en/rescue
 * Description:       Shows what a hacked site hides from its owner (administrators, plugins, programs, casino pages), takes it out in seconds, and can put everything back in one click.
 * Version:           1.2.5
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            VigilWP
 * Author URI:        https://vigilwp.ca
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package VigilWP_Rescue
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/lib/session.php';

/**
 * WordPress only opens the door: the work is done in run.php, where WordPress is not loaded.
 */
final class VigilWP_Rescue {

	const PAGE = 'vigilwp-rescue';

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'first_time' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'link' ) );
		add_action( 'wp_ajax_vigilwp_rescue_open', array( __CLASS__, 'open' ) );
		foreach ( array( 'wp_ajax_', 'wp_ajax_nopriv_' ) as $a ) { // these two answer only to the session key
			add_action( $a . 'vigilwp_rescue_run', array( __CLASS__, 'run' ) );
			add_action( $a . 'vigilwp_rescue_done', array( __CLASS__, 'done' ) );
		}
		add_action( 'template_redirect', array( __CLASS__, 'gone' ), 1 );
		register_activation_hook( __FILE__, array( __CLASS__, 'activated' ) );
	}

	/** The words of the person who is signed in. */
	private static function t( $id ) {
		static $t = null;
		if ( null === $t ) {
			$all = include __DIR__ . '/lib/texts.php';
			$t   = $all[ self::lang() ];
		}
		return $t[ $id ];
	}

	private static function lang() {
		return 0 === strpos( get_user_locale(), 'fr' ) ? 'fr' : 'en';
	}

	public static function activated( $network ) {
		if ( ! $network && ! is_multisite() ) {
			set_transient( 'vigilwp_rescue_first', get_current_user_id(), 60 );
		}
	}

	/** Somebody whose site is hacked should not have to look for the button. */
	public static function first_time() {
		if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! current_user_can( 'manage_options' ) || (int) get_transient( 'vigilwp_rescue_first' ) !== get_current_user_id() ) {
			return;
		}
		delete_transient( 'vigilwp_rescue_first' );
		if ( ! isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
			exit;
		}
	}

	public static function menu() {
		add_management_page( 'VigilWP Rescue', 'VigilWP Rescue', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html( self::t( 'menu_go' ) ) . '</a>' );
		return $links;
	}

	public static function page() {
		$no = is_multisite() ? 'menu_multi' : ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE && ! self::file() ? 'menu_sqlite' : ( ! wp_is_writable( VigilWP_Rescue_Session::home() ) && ! VigilWP_Rescue_Session::dir() ? 'menu_write' : '' ) );
		echo '<div class="wrap" style="max-width:680px"><h1>VigilWP Rescue</h1><p style="font-size:17px;line-height:1.6">' . esc_html( self::t( 'menu_lead' ) ) . '</p>';
		if ( $no ) {
			echo '<div class="notice notice-warning inline"><p style="font-size:15px">' . esc_html( self::t( $no ) ) . '</p></div></div>';
			return;
		}
		echo '<p style="margin:26px 0"><button id="vigilwp-go" class="button button-primary button-hero">' . esc_html( self::t( 'menu_go' ) ) . '</button></p><p id="vigilwp-no" hidden style="font-size:15px;color:#b32d2e">' . esc_html( self::t( 'menu_fail' ) ) . '</p>';
		if ( VigilWP_Rescue_Session::dir() && is_file( VigilWP_Rescue_Session::dir() . 'log.php' ) ) {
			echo '<p style="font-size:15px"><strong>' . esc_html( self::t( 'menu_again' ) ) . '</strong></p>';
		}
		echo '<p style="font-size:15px">' . esc_html( self::t( 'menu_safe' ) ) . '</p><p style="font-size:15px">' . esc_html( self::t( 'menu_sends' ) ) . '</p></div>';
		$js = '(function(){var b=document.getElementById("vigilwp-go"),no=document.getElementById("vigilwp-no");b.addEventListener("click",function(){b.disabled=true;no.hidden=true;'
			. 'fetch(' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"action=vigilwp_rescue_open&_wpnonce=' . esc_js( wp_create_nonce( 'vigilwp_rescue_open' ) ) . '"})'
			. '.then(function(r){return r.json()}).then(function(r){if(!r.success){throw 0}var d=r.data;return fetch(d.room+"&ping=1",{credentials:"omit",cache:"no-store"}).then(function(x){return x.ok?x.json():{}}).catch(function(){return{}}).then(function(x){location.href=(x.vigilwp===1?d.room:d.plain)+d.key})})'
			. '.catch(function(){b.disabled=false;no.hidden=false})})})();';
		if ( function_exists( 'wp_print_inline_script_tag' ) ) { // since WordPress 5.7
			wp_print_inline_script_tag( $js );
		} else {
			echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- made above, every value is encoded.
		}
	}

	/** Makes the key and notes what the dashboard shows, to compare it with the truth. */
	public static function open() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'vigilwp_rescue_open', false, false ) || is_multisite() ) {
			wp_send_json_error( null, 403 );
		}
		global $wpdb;
		$up  = wp_upload_dir( null, false );
		$cfg = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		$new = VigilWP_Rescue_Session::create( array(
			'root'        => ABSPATH,
			'content'     => WP_CONTENT_DIR,
			'plugins'     => WP_PLUGIN_DIR,
			'mu'          => WPMU_PLUGIN_DIR,
			'uploads'     => $up['basedir'],
			'themes'      => get_theme_root(),
			'config'      => $cfg,
			'self'        => str_replace( '\\', '/', __DIR__ ),
			'host'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'urls'        => array( home_url(), site_url() ),
			'locale'      => get_locale(),
			'me'          => get_current_user_id(),
			'prefix'      => $wpdb->prefix,
			'base_prefix' => $wpdb->base_prefix,
			'db'          => array(
				'host'    => DB_HOST,
				'user'    => DB_USER,
				'pass'    => DB_PASSWORD,
				'name'    => DB_NAME,
				'charset' => $wpdb->charset,
				'flags'   => defined( 'MYSQL_CLIENT_FLAGS' ) ? MYSQL_CLIENT_FLAGS : 0,
				'file'    => self::file(),
			),
			'visible'     => self::visible(),
		) );
		if ( ! $new ) {
			wp_send_json_error( null, 500 );
		}
		$lang = self::lang();
		$site = array(
			'home'  => home_url( '/' ),
			'admin' => admin_url(),
			'login' => wp_login_url(),
			'done'  => admin_url( 'admin-ajax.php?action=vigilwp_rescue_done&s=' . $new[0] ),
			'gone'  => home_url( '/?vigilwp-gone=1' ),
		);
		wp_send_json_success( array(
			'room'  => plugins_url( 'run.php', __FILE__ ) . '?s=' . $new[0] . '&l=' . $lang,
			'plain' => admin_url( 'admin-ajax.php?action=vigilwp_rescue_run&s=' . $new[0] . '&l=' . $lang ),
			'key'   => '#k=' . $new[1] . '&u=' . rawurlencode( wp_json_encode( $site ) ),
		) );
	}

	/** A site with SQLite keeps its whole database in one file: this one. Empty for every other site. */
	public static function file() {
		$f = defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ? ( defined( 'DB_PATH' ) ? DB_PATH : ( defined( 'FQDB' ) ? FQDB : '' ) ) : '';
		return is_string( $f ) && '' !== $f && is_file( $f ) ? $f : '';
	}

	/** Exactly what the owner sees in the dashboard: hidden accounts and plugins are missing here. */
	private static function visible() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$was = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : null;
		$out = array();
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- some planted programs hide things on these two pages only.
		$GLOBALS['pagenow'] = 'users.php';
		$out['admins']      = array_map( 'intval', get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 500 ) ) );
		$GLOBALS['pagenow'] = 'plugins.php';
		$out['plugins']     = array_keys( (array) apply_filters( 'all_plugins', get_plugins() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$out['mustuse']     = (bool) apply_filters( 'show_advanced_plugins', true, 'mustuse' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$GLOBALS['pagenow'] = $was;
		// phpcs:enable
		$out['orphans'] = array();
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( is_array( $hooks ) ? array_keys( $hooks ) : array() as $h ) {
				if ( ! has_action( $h ) ) {
					$out['orphans'][] = $h;
				}
			}
		}
		$out['orphans'] = array_values( array_unique( $out['orphans'] ) );
		return $out;
	}

	/** For hosts that forbid the clean room: the same page, from inside WordPress. */
	public static function run() {
		require __DIR__ . '/run.php';
		exit;
	}

	/** After the work: WordPress forgets its old copies of pages, people and counts. */
	public static function done() {
		if ( isset( $_GET['alive'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only says that WordPress is running.
			wp_send_json_success();
		}
		$id = isset( $_GET['s'] ) ? sanitize_key( $_GET['s'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$k  = isset( $_POST['k'] ) ? sanitize_key( $_POST['k'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the session key is stronger than a nonce.
		if ( ! is_array( VigilWP_Rescue_Session::open( $id, $k ) ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_cache_flush();
		foreach ( get_taxonomies( array(), 'names' ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'tt_ids', 'number' => 2000 ) );
			if ( $terms && ! is_wp_error( $terms ) ) {
				wp_update_term_count_now( $terms, $tax );
			}
		}
		$gone  = array();
		$state = VigilWP_Rescue_Session::dir( $id ) . 'state.php';
		$state = is_file( $state ) ? json_decode( substr( (string) file_get_contents( $state ), strlen( VigilWP_Rescue_Session::SHUT ) ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		foreach ( isset( $state['found'] ) ? $state['found'] : array() as $f ) {
			if ( 'folder' === $f['k'] && ! empty( $f['ok'] ) ) {
				$gone[] = self::address( $f['n'] );
			}
		}
		update_option( 'vigilwp_rescue_gone', $gone, false );
		flush_rewrite_rules( false );
		self::empty_caches();
		wp_send_json_success();
	}

	/** Where visitors found this folder, seen from the home page. */
	private static function address( $n ) {
		$n    = 0 === strncmp( $n, "\1b64:", 5 ) ? base64_decode( substr( $n, 5 ) ) : $n; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a folder whose name is not clean text, as engine.php keeps it.
		$root = str_replace( '\\', '/', ABSPATH );
		$full = preg_match( '/^(?:\/|[a-z]:)/i', $n ) ? $n : $root . $n;
		$more = trim( substr( (string) wp_parse_url( site_url( '/' ), PHP_URL_PATH ), strlen( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) ), '/' );
		$web  = '' === $more ? $root : substr( $root, 0, -strlen( $more . '/' ) );
		return 0 === strpos( $full, $web ) ? substr( $full, strlen( $web ) ) : $n;
	}

	/** Copies of whole pages, kept by the host or by a cache plugin, may still show the casino. */
	private static function empty_caches() {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the hooks of other plugins.
		foreach ( array( 'litespeed_purge_all', 'wpfc_clear_all_cache', 'breeze_clear_all_cache', 'cache_enabler_clear_complete_cache', 'wphb_clear_page_cache', 'rt_nginx_helper_purge_all', 'swcfpc_purge_cache' ) as $hook ) {
			do_action( $hook );
		}
		// phpcs:enable
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'sg_cachepress_purge_cache', 'pantheon_wp_clear_edge_all', array( 'WpeCommon', 'purge_memcached' ), array( 'WpeCommon', 'purge_varnish_cache' ), array( 'autoptimizeCache', 'clearall' ) ) as $call ) {
			if ( is_callable( $call ) ) {
				try {
					call_user_func( $call );
				} catch ( Throwable $e ) {
					continue; // somebody else's cache is not worth stopping for
				}
			}
		}
	}

	/** Pages that were taken out are gone for good: Google drops a "410" much faster than a "404". */
	public static function gone() {
		global $wpdb;
		if ( isset( $_GET['vigilwp-gone'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::sitemap();
		}
		if ( ! is_404() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ), '/' );
		$slug = sanitize_title( basename( $path ) );
		$gone = '' !== $slug && $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_vigilwp_rescue' WHERE p.post_name=%s AND p.post_status='trash' LIMIT 1", substr( $slug, 0, 190 ) . '__trashed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$base = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
		foreach ( (array) get_option( 'vigilwp_rescue_gone', array() ) as $folder ) {
			$gone = $gone || 0 === strpos( $path . '/', $folder . '/' );
		}
		if ( $gone ) {
			status_header( 410 );
			nocache_headers();
		}
	}

	/** The addresses of the pages that were taken out, for Google Search Console. */
	private static function sitemap() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT p.*, m.meta_value AS taken FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID AND m.meta_key='_vigilwp_rescue' WHERE p.post_status='trash' ORDER BY p.ID LIMIT 20000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		foreach ( $rows as $r ) {
			$when           = (int) $r->taken;
			$r->post_status = 'publish';
			$r->post_name   = preg_replace( '/__trashed$/', '', $r->post_name );
			$r->filter      = 'raw'; // so that WordPress takes this copy as it is
			echo '<url><loc>' . esc_url( get_permalink( new WP_Post( $r ) ) ) . '</loc><lastmod>' . esc_html( gmdate( 'Y-m-d', $when ) ) . '</lastmod></url>';
		}
		echo '</urlset>';
		exit;
	}
}

VigilWP_Rescue::boot();
