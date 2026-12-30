# The command line: reference

For hosting companies, agencies and anybody with a terminal. It needs PHP 7.2 or newer. It never starts WordPress, so nothing that was planted in the site runs.

```sh
php cli.php /path/to/wordpress [job] [options]
```

Run it as the user who owns the site, never as root: `sudo -u client php cli.php /home/client/public_html`. As root it refuses, unless root owns the site.

## Jobs

| Job | What it does |
|---|---|
| `scan` (when you name none) | Looks. Changes nothing in the site |
| `clean` | Takes out what is certain, puts official originals back, and keeps a copy of everything it touches. Looks first if you have not |
| `locks` | Changes the secret keys in `wp-config.php`, ends every session and every application password, and gives every administrator found by the last look a password that nobody knows: each one chooses a new one with "Lost your password?". It also switches off the editing of programs in the dashboard and stops programs from running among the pictures |
| `undo` | Puts everything back, also what `locks` changed. Sessions stay ended |

## Options

| Option | What it does |
|---|---|
| `--json` | Answers with one line of JSON |
| `--work=/folder` | Where the copies and the answers are kept. Default: `.vigilwp-rescue` in the home folder of the user who runs it, or the system's temporary folder when there is none. Keep the folder: `undo` needs it. Keep it out of reach of the web |
| `--cache=/folder` | Keeps the official originals there, so that many sites share one download. The first look at a version of WordPress reads 13 to 27 MB |
| `--content=/folder` | The site's `wp-content`, when it was moved and `wp-config.php` does not say where |
| `--yes=12,14` | With `clean`: also takes out these findings (the number stands on each line) |
| `--no=3` | With `clean`: keeps these ones, even if they are certain |
| `--v` | Also shows the notes, which are neither certain nor a question |

## Exit code

| Code | Meaning |
|---|---|
| 0 | Nothing certain is left |
| 1 | Something certain is there. After `undo` that is normal: what was taken out is back |
| 2 | It could not run, or it stopped before the end. The reason is on the error output |

0 does not prove that a site is clean: no tool sees everything. Look at the questions too.

## What it prints

```
#2   FOUND core/original       wp-includes/pluggable.php  (core_changed)
#1   ASK   people/user         owner  (false_mail)
scan: 1 certain, 1 to decide, 0 failed, 2.2 s, {"files":3711,"compared":3684}
```

`FOUND` is certain, `ASK` is a question for you, `OUT` was taken out, `note` is for your information.

## JSON

| Field | What it holds |
|---|---|
| `site` | The folder of the site |
| `job`, `done` | The job, and whether it reached its end |
| `found` | The findings, see below |
| `failed` | After `clean`: the numbers of the findings that could not be repaired. After `undo`: the files that could not be put back. Their copies are kept: run it again when the reason is gone |
| `cases` | The known attacks: `found` (traces of it are there) or `exposed` (a version of a plugin that it used is installed) |
| `notes` | What it could not do, for example `no_core_list` (WordPress.org did not answer) or `no_database`. With one of these, the look was not complete. `old_list` means that WordPress's own files were compared by MD5, because the official package could not be read: see [SECURITY.md](../SECURITY.md) |
| `count` | How many files it read and compared, and so on |
| `took` | Seconds |
| `undo` | Whether there is something to put back |

Each finding:

| Field | What it holds |
|---|---|
| `id` | Its number, for `--yes` and `--no` |
| `a` | Where: `core`, `plugins`, `themes`, `uploads`, `folders`, `root`, `alone` (programs that start by themselves), `rules`, `config`, `people`, `pages` or `settings` |
| `k` | What: for example `original` (an official file that was changed), `file`, `plugin`, `folder`, `user`, `pages` |
| `s` | How sure: `2` certain, `1` a question, `0` a note |
| `n` | Its name: a file, a plugin, an account |
| `w` | Why, as words. What each one means stands under `'w'` in [`lib/texts.php`](../vigilwp-rescue/lib/texts.php), in English and in French |
| `x` | Details: size, date, version, and the first signs of the text |
| `ok` | `1` once it was taken out |

New fields and new words can come with every version: see the [changelog](../CHANGELOG.md).
