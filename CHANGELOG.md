# Changelog

## 1.2.6 (2026-12-31)

- New: knows ten more addresses that hackers load programs from. Nine belong to the attack on visitors' iPhones. The tool takes the programs out of your pages, your posts, your settings and your theme, also when they stand there several times. Version 1.2.5 left them where they were: please update and look again.
- Such a program can have taken the place of a page's whole text. The tool takes the program out, but it can't write your text again: open the page and take an older version under "Revisions".

## 1.2.5 (2026-12-31)

- Repaired: a cleaning could stop a website whose theme is not on WordPress.org. The tool could take a planted function out and leave the line that starts it, and PHP 8 then stopped every page. The two now go together, or you are asked. When another file may still call the function, an empty one stays in its place.
- Repaired: a cleaning could take honest lines along with the planted ones, such as a title beside a hackers' tag, the name of a plugin above a planted line, or an honest function that somebody had written a planted line into. Now only the planted lines go. When they cannot be told apart, you are asked.
- Repaired: on a site that keeps its database in one SQLite file, a cleaning could take that file away when a page or a widget contained PHP. The tool no longer touches that file.
- Repaired: a cleaning cut off the end of a program longer than 3 MB, or of server rules longer than 256 KB. The tool now leaves a file alone when it did not read all of it.
- Repaired: from the command line, and when you come in without your password, a cleaning could turn every emoji into "?" and lose all widgets. It happened when `wp-config.php` says "utf8". From the dashboard, it did not.
- Repaired: "Put everything back" forgot links and empty folders, could not write read-only files, and lost sight of pages when the database was away for a moment. Now everything returns as it was.
- Repaired: a closed folder, a full disk or one odd sign in the name of a plugin could stop the tool, sometimes for good.
- Repaired: the tool only looked at the first 2,000 posts that contain a script. Now it looks at all of them.
- Safer: Google's numbers or your menu can stand in the same script as planted lines. In your pages and settings, only the planted lines go. In a file of your theme, you are asked first.
- Safer: when somebody changed an official file of a theme or a plugin, your own lines in it stay, and only the planted ones go.
- If an earlier version took too much away, update, then press "Put everything back". It works as long as the copies are there.
- New: knows the hack that makes a hidden administrator called "sys_maint" again at every visit, from public reports of August to October 2026. It takes out the lines in the theme, then the account, then the settings that go with it.
- New: knows two more programs by the names that public reports give: a loader that fetches hackers' scripts through a blockchain, and the fake plugin "Security Sentinel".
- New: knows the attack on visitors' iPhones (DarkSword). It takes out the folder `wp-includes/js/analystic`, in which Ohey found the attack's whole program, and names the two addresses that hidden frames load it from. It does not read every script file (.js) of your theme and your paid plugins yet: search those for the words on our page about this attack.
- New: asks about a plugin called "Upload Organizer", which the maker of Popup Maker names in his report about the attack of December 2026.
- New: a plugin folder with the name of a paid plugin and a number behind it, such as "divi-builder-54", is now a question, unless WordPress.org knows it. Hackers use such names.
- Fairer: lines that only make an administrator are also what guides teach to owners who lost their password, and what some agencies do. When nothing else on the site is certain, the tool now asks you first, about the lines and about the account.
- Fairer: a file inside WordPress's own folders that WordPress never had is now a question when it does nothing suspicious. Some hosts leave a file of their own there. A suspicious one is still taken out at once.
- Fairer: when you answer "No, take it out" about the functions.php of your theme, only the doubtful lines go. If that is not possible, the tool says so before you answer.
- Fairer: many honest habits are now a question, or nothing at all: an agency that hides its account or its helper, practice accounts at example.com, articles about casinos or pills, a sign-in link by e-mail, a list for the accountant behind a long key, old lines of Google Analytics, a paid plugin with a scrambled licence, server rules that protect your pictures. An account with a technical name, made in the same minutes as a planted program, is a question too.
- In a list of widgets, only the planted one goes.
- When a part of your site could not be checked, the first line on the screen now says so.
- What changed between the look and the cleaning is looked at once more, and left alone when it is calm.
- When the tool cannot finish reading a file, it now names it. Before, it passed over it without a word.

## 1.2.4 (2026-12-30)

- Safer: the files of WordPress, of its plugins and of its themes are now compared by their SHA-256 fingerprints. Until now the tool used MD5, an old kind that a very determined person can fool. WordPress.org has no SHA-256 list for WordPress itself, so the tool reads the official package instead: 13 to 27 MB, only the first time. When the connection is too slow for that, it uses the old list and tells you so.
- Repaired: some hosts switch off `ini_set` or `set_time_limit`. With PHP 8, the tool could not start on their servers.
- Repaired, on the command line: strange signs in the name of a file are now written out. Before, a name could change what the terminal shows.
- Works with PHP 8.6 without a warning.

## 1.2.3 (2026-12-29)

- New: more fake plugins are known by name, also when their folder is called something else: HSEO, WP Security Helper, Advanced LinkFlow, "Woocommerce custom inputs" and others.
- New: the hidden administrator that the fake plugin WP Compat makes again and again is known too.

## 1.2.2 (2026-12-29)

- An owner who cannot sign in any more now gets an account even when no administrator is left on the site and nothing else was found.

## 1.2.1 (2026-12-28)

- The tool no longer names a price for a repair by a person: the page it leads to always shows the current one.

## 1.2.0 (2026-12-27)

- New: works on sites whose database is SQLite, and in WordPress's own demo inside a browser.
- "Put everything back" now says what your host did not let us put back, keeps those copies, and lets you try again. Before, it could say that everything was back when some files were not.
- When no copy can be kept, for example on a full disk, nothing more is changed, and the screen says why.
- Files and folders whose names are not clean text are now handled too.

## 1.1.0 (2026-12-26)

- New: knows the addresses that the hackers' programs of December 2026 come from (false "verify you are human" pages, false browser updates, coredelivr, TableFrame and others), and takes those programs out of plugins, themes, settings, widgets, pages and the copies kept by a cache. A text that only speaks of such an address is never touched.
- New: the names of the files that the attack on WP Rocket drops, and of twenty more fake plugins.

## 1.0.1 (2026-12-26)

- Switched on from the command line, it no longer keeps the next command from working.
- Knows our own plugin for agencies, and does not ask about it.
- Works beside security plugins that start before the site (Wordfence, All In One Security, NinjaFirewall): it no longer asks about their own files, and a cleaning leaves their start lines in place.
- On a day when WordPress.org does not answer, WordPress's own files are repaired in place and never taken away, and the look no longer waits for minutes.

## 1.0.0 (2026-12-24)

- First version.

What was wrong in earlier versions stands, with the date, at https://vigilwp.ca/en/corrections .
