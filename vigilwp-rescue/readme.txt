=== VigilWP Rescue ===
Contributors: vigilwp
Tags: malware, hacked, security, hidden admin, cleanup
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.2.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shows what a hacked site hides from its owner, takes it out, and can put everything back in one click.

== Description ==

Since November 2026, hackers have been getting into WordPress sites through three popular plugins: WP Rocket, Popup Maker and Kubio. They leave programs and administrators that the dashboard does not show. Updating the plugin does not remove them.

VigilWP Rescue reads the real files and the real database of your site. It compares what it finds with what your dashboard shows, and tells you the difference.

= What it looks at =

* Administrators, including the ones hidden from the Users screen, and ordinary roles that were given an administrator's powers.
* Plugins and must-use programs, including the ones hidden from the Plugins screen.
* WordPress, your plugins and your themes, compared file by file with the originals from WordPress.org.
* Programs hidden among your pictures, unknown folders, rigged server rules.
* Casino, betting and pill pages, and the scripts planted in your own pages.
* Settings, timers and triggers left in the database.

= What it does =

1. It looks. Nothing is changed.
2. It shows you what it is certain about, and asks you about the rest. It never removes something it only suspects.
3. When you press the button, it takes out what is certain, puts official originals back, and checks that your site still answers. A copy of everything it touches is kept.
4. One click puts everything back exactly as it was.
5. It changes the locks: everybody is signed out, the secret keys change, and other administrators must choose a new password.

It also opens for an owner who can no longer sign in to WordPress. See the questions below.

= The clean room =

A hidden program can lie to any security plugin that runs beside it. So the work is done in a page that does not start WordPress: nothing planted in your site runs there. Only you can open that page, with a key that exists in your browser and nowhere else, for two hours. If your host blocks it, the same work is done from inside WordPress.

= What it does not do =

* No tool sees everything. "Nothing found" does not prove that a site is clean.
* It does not find out how the hackers got in. Update everything, and change your hosting password.
* It does not replace a backup.
* Networks of sites (multisite) are not supported yet.
* A program encrypted by its author cannot be read: you will be asked about it.

= For hosting companies and agencies =

The same engine runs from the command line, without WordPress:

`sudo -u client php cli.php /home/client/public_html`
`sudo -u client php cli.php /home/client/public_html clean`
`sudo -u client php cli.php /home/client/public_html undo`

Add `--json` for your own tools and `--cache=/folder` to download each original only once.

= Privacy =

Nothing is sent to VigilWP: no site address, no file, no statistics. To compare your files, the plugin asks WordPress.org for the official lists of fingerprints and the official packages of the WordPress, plugin and theme versions that you use. WordPress.org receives the names and versions, and the address of your server, as it does when you update a plugin.

* WordPress.org privacy policy: https://wordpress.org/about/privacy/

Copies are kept in a private folder on your own site. You can erase them with one button. Uninstalling the plugin erases them too.

The last screen offers paid help from VigilWP, as plain links. The plugin never opens them for you.

== Installation ==

1. In WordPress, open Plugins, then Add Plugin, then Upload Plugin, and choose the zip file.
2. Activate it. The tool opens by itself. You can find it again in Tools, then VigilWP Rescue.
3. Press "See what my site is hiding".

== Frequently Asked Questions ==

= I updated WP Rocket, Popup Maker or Kubio. Am I safe? =

Not necessarily. The update closes the door. It does not remove a program or an administrator that was added before the update. Those are often hidden from your dashboard, so look for them.

= Can it break my site? =

It keeps a copy of everything it touches and checks that your site answers after the cleaning. If the site does not start again, it puts the pieces back by itself. You can also put everything back in one click. Your host's own backup remains a good idea.

= Will it remove my paid plugins? =

Not because they are paid. WordPress.org does not have their originals, so the tool reads their code and asks you when it has a doubt. If it finds planted code in one of them, you see it in the list before you press the button.

= My agency hides its account on purpose. Will the tool accuse it? =

No. Some agencies hide their account or their plugin. The tool shows it to you and asks. Without an answer, it does not touch it. It needs proof to be certain, such as an account created in the same minutes as a planted program.

= I cannot sign in to WordPress any more. =

You do not need to. Extract the plugin into wp-content/plugins with your host's file manager, then open this address in your browser: https://your-site.com/wp-content/plugins/vigilwp-rescue/door.php

That page asks you to create a small empty file in the plugin's folder. Only somebody who has access to the hosting can do that, so it opens for you and for nobody else. After the cleaning, the tool gives your account a new password, or creates an account for you.

If your host has suspended the site, ask them to run the tool from the command line.

= What should I do afterwards? =

Change your hosting password and your WordPress password, update everything, and look again in a few days.

= Is it really free? =

Yes. The whole tool is free, with no locked button. VigilWP sells monitoring and cleanups done by a person.

== Changelog ==

= 1.2.4 =
* Safer: the files of WordPress, of its plugins and of its themes are now compared by their SHA-256 fingerprints. Until now the tool used MD5, an old kind that a very determined person can fool. WordPress.org has no SHA-256 list for WordPress itself, so the tool reads the official package instead: 13 to 27 MB, only the first time. When the connection is too slow for that, it uses the old list and tells you so.
* Repaired: some hosts switch off `ini_set` or `set_time_limit`. With PHP 8, the tool could not start on their servers.
* Repaired, on the command line: strange signs in the name of a file are now written out. Before, a name could change what the terminal shows.
* Works with PHP 8.6 without a warning.

= 1.2.3 =
* New: more fake plugins are known by name, also when their folder is called something else: HSEO, WP Security Helper, Advanced LinkFlow, "Woocommerce custom inputs" and others.
* New: the hidden administrator that the fake plugin WP Compat makes again and again is known too.

= 1.2.2 =
* An owner who cannot sign in any more now gets an account even when no administrator is left on the site and nothing else was found.

= 1.2.1 =
* The tool no longer names a price for a repair by a person: the page it leads to always shows the current one.

= 1.2.0 =
* New: works on sites whose database is SQLite, and in WordPress's own demo inside a browser.
* "Put everything back" now says what your host did not let us put back, keeps those copies, and lets you try again. Before, it could say that everything was back when some files were not.
* When no copy can be kept, for example on a full disk, nothing more is changed, and the screen says why.
* Files and folders whose names are not clean text are now handled too.

= 1.1.0 =
* New: knows the addresses that the hackers' programs of December 2026 come from (false "verify you are human" pages, false browser updates, coredelivr, TableFrame and others), and takes those programs out of plugins, themes, settings, widgets, pages and the copies kept by a cache. A text that only speaks of such an address is never touched.
* New: the names of the files that the attack on WP Rocket drops, and of twenty more fake plugins.

= 1.0.1 =
* Switched on from the command line, it no longer keeps the next command from working.
* Knows our own plugin for agencies, and does not ask about it.
* Works beside security plugins that start before the site (Wordfence, All In One Security, NinjaFirewall): it no longer asks about their own files, and a cleaning leaves their start lines in place.
* On a day when WordPress.org does not answer, WordPress's own files are repaired in place and never taken away, and the look no longer waits for minutes.

= 1.0.0 =
* First version.
