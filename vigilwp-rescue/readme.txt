=== VigilWP Rescue ===
Contributors: vigilwp
Tags: malware, hacked, security, hidden admin, cleanup
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.2.6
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

= 1.2.6 =
* New: knows ten more addresses that hackers load programs from. Nine belong to the attack on visitors' iPhones. The tool takes the programs out of your pages, your posts, your settings and your theme, also when they stand there several times. Version 1.2.5 left them where they were: please update and look again.
* Such a program can have taken the place of a page's whole text. The tool takes the program out, but it can't write your text again: open the page and take an older version under "Revisions".

= 1.2.5 =
* Repaired: a cleaning could stop a website whose theme is not on WordPress.org. The tool could take a planted function out and leave the line that starts it, and PHP 8 then stopped every page. The two now go together, or you are asked. When another file may still call the function, an empty one stays in its place.
* Repaired: a cleaning could take honest lines along with the planted ones, such as a title beside a hackers' tag, the name of a plugin above a planted line, or an honest function that somebody had written a planted line into. Now only the planted lines go. When they cannot be told apart, you are asked.
* Repaired: on a site that keeps its database in one SQLite file, a cleaning could take that file away when a page or a widget contained PHP. The tool no longer touches that file.
* Repaired: a cleaning cut off the end of a program longer than 3 MB, or of server rules longer than 256 KB. The tool now leaves a file alone when it did not read all of it.
* Repaired: from the command line, and when you come in without your password, a cleaning could turn every emoji into "?" and lose all widgets. It happened when `wp-config.php` says "utf8". From the dashboard, it did not.
* Repaired: "Put everything back" forgot links and empty folders, could not write read-only files, and lost sight of pages when the database was away for a moment. Now everything returns as it was.
* Repaired: a closed folder, a full disk or one odd sign in the name of a plugin could stop the tool, sometimes for good.
* Repaired: the tool only looked at the first 2,000 posts that contain a script. Now it looks at all of them.
* Safer: Google's numbers or your menu can stand in the same script as planted lines. In your pages and settings, only the planted lines go. In a file of your theme, you are asked first.
* Safer: when somebody changed an official file of a theme or a plugin, your own lines in it stay, and only the planted ones go.
* If an earlier version took too much away, update, then press "Put everything back". It works as long as the copies are there.
* New: knows the hack that makes a hidden administrator called "sys_maint" again at every visit, from public reports of August to October 2026. It takes out the lines in the theme, then the account, then the settings that go with it.
* New: knows two more programs by the names that public reports give: a loader that fetches hackers' scripts through a blockchain, and the fake plugin "Security Sentinel".
* New: knows the attack on visitors' iPhones (DarkSword). It takes out the folder `wp-includes/js/analystic`, in which Ohey found the attack's whole program, and names the two addresses that hidden frames load it from. It does not read every script file (.js) of your theme and your paid plugins yet: search those for the words on our page about this attack.
* New: asks about a plugin called "Upload Organizer", which the maker of Popup Maker names in his report about the attack of December 2026.
* New: a plugin folder with the name of a paid plugin and a number behind it, such as "divi-builder-54", is now a question, unless WordPress.org knows it. Hackers use such names.
* Fairer: lines that only make an administrator are also what guides teach to owners who lost their password, and what some agencies do. When nothing else on the site is certain, the tool now asks you first, about the lines and about the account.
* Fairer: a file inside WordPress's own folders that WordPress never had is now a question when it does nothing suspicious. Some hosts leave a file of their own there. A suspicious one is still taken out at once.
* Fairer: when you answer "No, take it out" about the functions.php of your theme, only the doubtful lines go. If that is not possible, the tool says so before you answer.
* Fairer: many honest habits are now a question, or nothing at all: an agency that hides its account or its helper, practice accounts at example.com, articles about casinos or pills, a sign-in link by e-mail, a list for the accountant behind a long key, old lines of Google Analytics, a paid plugin with a scrambled licence, server rules that protect your pictures. An account with a technical name, made in the same minutes as a planted program, is a question too.
* In a list of widgets, only the planted one goes.
* When a part of your site could not be checked, the first line on the screen now says so.
* What changed between the look and the cleaning is looked at once more, and left alone when it is calm.
* When the tool cannot finish reading a file, it now names it. Before, it passed over it without a word.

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
