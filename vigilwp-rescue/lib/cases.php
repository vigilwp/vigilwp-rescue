<?php
/**
 * VigilWP Rescue: attacks that hit thousands of sites at once, and the traces that each one leaves.
 * Every trace comes from the public report named in "source".
 *
 * plugins: plugin => first and last version that the attackers could use
 * folders: plugin folders they add          files: files inside those folders
 * mu: programs that start by themselves     uploads: files among the pictures     anywhere: files dropped in several places
 * doors: the option that holds the plugin's settings, and the settings that let the attackers in
 * options, cached, timers: traces in the database     people: "login email" of the accounts they create
 * titles: names that a fake plugin gives itself, whatever its folder is called
 * holds: the option in which they write down the number of that account
 * inside: a folder of WordPress itself that they add, with everything in it
 * names: "ask" when a name is not enough
 *
 * @license GPL-2.0-or-later
 */
return array(
	'wp-rocket'   => array(
		'name'     => 'WP Rocket',
		'when'     => '2026-11',
		'plugins'  => array( 'wp-rocket' => array( '3.15', '3.24.1' ) ),
		'doors'    => array( 'wp_rocket_settings', array( 'lazyload_css_bg_img', 'host_fonts_locally' ) ),
		'anywhere' => '/^(?:wp-media-[0-9a-f]{8}|Lo[k]i_[0-9a-f]{12}|Lumi[n]a_[0-9a-f]{10}|l[z][0-9a-f]{10}|wp-cache-a13[f]|xml[r]c)\.php$/i',
		'source'   => 'https://patchstack.com/articles/critical-wp-rocket-rce-cve-2026-125812-under-active-attack/',
	),
	'popup-maker' => array(
		'name'    => 'Popup Maker',
		'when'    => '2026-12',
		'plugins' => array( 'popup-maker' => array( '1.17.1', '1.24.0' ) ),
		'folders' => '/^wp-uploads-manager$/',
		'files'   => '/^xjox-.*\.php$/',
		'uploads' => '/^fz[0-9a-z]{6}\.php$/',
		'options' => '/^xjox_[0-9a-f]{6}_cfg$/',
		'timers'  => '/^xjox_hb$/',
		'cached'  => array( '/pum_plugin_notices$/', '/491648|FZ_N10|pum-cache-repair-js|wpopupmake[r]r/' ),
		'source'  => 'https://www.wordfence.com/blog/2026/12/popup-maker-supply-chain-compromise/',
	),
	'kubio'       => array(
		'name'    => 'Kubio, Colibri, Mesmerize, Materialis, One Page Express',
		'when'    => '2026-12',
		'plugins' => array(
			'kubio'                      => array( '0', '2.9.5' ),
			'colibri-page-builder'       => array( '0', '1.0.392' ),
			'mesmerize-companion'        => array( '0', '1.6.179' ),
			'one-page-express-companion' => array( '0', '1.6.55' ),
			'materialis-companion'       => array( '0', '1.3.61' ),
			'siteleads'                  => array( '0', '1.3.0' ),
			'iconvert-email-marketer'    => array( '0', '1.2.1' ),
			'iconvert-promoter'          => array( '0', '1.3.0' ),
		),
		'folders' => '/^wp-object-cache-ext$/',
		'mu'      => '/^(?:class-wp-loader|lib-common|core-setup|wp-base-tools|site-fundamentals|class-wp-init|wp-init-lib|base-functions|core-init|wp-basic-lib|loader-common|wp-core-utils|wp-shim|lib-core|class-wp-compat|wp-session-handler|class-wp-cache|wp-object-store|class-wp-query-filter)-[0-9a-f]{6}\.php$/',
		'options' => '/^_wp_[0-9a-f]{6}_hd$/',
		'people'  => '/^(\w+) \1\d{2}@(?:wordpress\.org|example\.com|wp-mail\.org|site-admin\.net)$/',
		'cached'  => array( '/_notifications$/', '/kiingxros[s]|<img src=.{0,3}x.{0,3} onerror/' ),
		'source'  => 'https://www.wordfence.com/blog/2026/12/extendthemes-supply-chain-compromise/',
	),
	'casino'      => array(
		'name'   => 'Casino',
		'when'   => '2026',
		'source' => 'https://vigilwp.ca/en/hidden-casinos',
	),
	'compat'      => array( // it makes its administrator again at every visit, so the plugin and the account go together
		'name'    => 'WP Compat',
		'when'    => '2025-07',
		'names'   => 'ask',
		'folders' => '/^wp-compa[t](?:ibility-patch)?$/i',
		'titles'  => '/^WP Compatibility Patc[h]$/i',
		'people'  => '/^admin1?backu[p] adminbackup@wordpress\.org$/',
		'source'  => 'https://blog.sucuri.net/2025/07/unauthorized-admin-user-created-via-disguised-wordpress-plugin.html',
	),
	'sysmaint'    => array( // a line in the theme makes its administrator again at every visit, so both go together
		'name'    => 'sys_maint',
		'when'    => '2026-08',
		'names'   => 'ask', // WordPress.org has an honest plugin with the same folder name
		'folders' => '/^testimonials-slide[r]$/i',
		'people'  => '/^sys_main[t] (?:sys_maint@local\.com|sys@localhost\.local)$/',
		'holds'   => '_sys_integrity_created',
		'options' => '/^_sys_integrity_(?:created|active)$/',
		'source'  => 'https://satkid.net/wordpress-malware-removal-case-study-8-sites-2-payloads-and-an-admin-that-rebuilt-itself/',
	),
	'fakes'       => array(
		'name'    => 'Fake plugins',
		'when'    => '',
		'names'   => 'ask', // an honest developer could choose one of these names: the program must behave like the fake too
		'folders' => '/^(?:upload-organize[r]|wp-runtime-cache|zend-fonts-wp|akis-met-system|ciassi[c]-editor|blak[c]-editor|posts-manager-pro|wordpress-defender|white-engine|wp-accelerate-pro|wordpress-secure|wpclan[c]rd|white-lab-cp|wicaru[s]|site-statistic|shieldpro-agent|safeguard-agent|shieldfence-engine|sentinel-guard|vexor-engine|gridpulse-engine|wp-minify-cache-helper|wordpress-api-sync|wp-sync-api|plugins(?:a)?monsters|updrat123|core-stab|three-column-screen-layout|ioptimizations?|wp-antymalwar[y]-bot|hse[o]|wp-security-helpe[r]|advanced-linkflo[w][\w-]*|dynamic-linkflo[w][\w-]*|woocommerce_(?:input[s]|ta[g])|http(?:2|sd2)-cache-engin[e])$/i',
		'titles'  => '/^(?:Upload Organize[r]|HSE[O]|WP Security Helpe[r]|Advanced LinkFlo[w]\b.*|Dynamic LinkFlo[w]\b.*|Woocommerce custom (?:input[s]|TA[G])|(?:HTTP2|WordPress) Basic Cache Engin[e]|WP Flavo[r]|Flavor Syn[c]|Elementor Safe Das[h]|One User Tool[s]|Symfony Framework HttpKerne[l]|WordPress Posts Cache Engin[e])$/i',
		'files'   => '/^(?:wp-antymalwar[y]-bot|wpbasiccaheengin[e])\.php$/i',
		'source'  => 'https://vigilwp.ca/en/fake-wordpress-plugins',
	),
	'darksword'   => array( // its whole program stands in a folder that WordPress never had: Ohey found it in a hacked shop
		'name'   => 'DarkSword',
		'when'   => '2026-12',
		'inside' => '#^wp-includes/js/analysti[c]/#',
		'source' => 'https://ohey.ca/threats/ios-exploits/darksword/',
	),
	'hostile'     => array( // a program that calls an address of hackers: see hostile.php
		'name'   => 'Planted programs',
		'when'   => '2026-12',
		'source' => 'https://vigilwp.ca/en/website-attacks',
	),
);
