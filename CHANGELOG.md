# Changelog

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
