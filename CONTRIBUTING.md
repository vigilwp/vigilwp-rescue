# Take part

Thank you for looking. You can write in English or in French. One person looks after this project, so an answer can take a few days.

## Report a mistake, or suggest something

Open an [issue](../../issues). It says what the tool missed, what it accused by mistake, what it broke, or what you would like. The form asks for the versions and for how you ran it.

- **Never write a password, a customer's name or the address of a hacked site there.** Everybody can read it.
- **A security hole in the tool** does not belong in an issue: see [SECURITY.md](SECURITY.md).
- **A hack that the tool does not know:** describe it in words. Don't attach the malicious program and don't paste it, not even a harmless imitation of it.

## Propose a change

1. For anything bigger than a small correction, open an issue first, so that nobody works for nothing.
2. Make a copy of this repository (a fork) and a branch in it.
3. Change one thing. Add a test for it, and a line to [CHANGELOG.md](CHANGELOG.md) if a user will notice it.
4. Run the tests and the analysis, as described below.
5. Open a pull request, and say what changes and why.

GitHub runs the same tests and the same analysis on every pull request and on every push. A change goes in when they pass and when it has been read and agreed to in the pull request. The answer can also be no, with the reason.

## What a change must respect

These rules are what makes the tool safe to use on somebody's only website:

1. **A clue is a question. Only proof is certain.** The tool never takes out something that it only suspects.
2. **Everything can be undone.** Before a file or a row is touched, its copy and its line in the log must be written. Without them, nothing changes.
3. **It talks only to WordPress.org.** No statistics, no other address, no library loaded from elsewhere.
4. **Looking changes nothing.**
5. **It runs on PHP 7.2 and WordPress 5.6**, and on the newest ones.
6. **Every sentence exists in English and in French** (`lib/texts.php`), in plain words.
7. **It follows [WordPress's coding standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/)**, and the analysis finds nothing.
8. **A mark that silences the analysis** (`phpcs:ignore`) names the rule and gives the reason. Many older marks do not do that yet.

## Tests

**A new function needs a test in the same change, and so does a repaired mistake.** Without it, a change does not go in.

You need [Docker](https://docs.docker.com/get-docker/) and a bash shell (on Windows: Git Bash), and nothing else:

```sh
bash tests/run.sh        # about a minute: the tests
bash tests/analyse.sh    # less than a minute: two programs read the code for mistakes
bash tests/broken.sh     # a few minutes: breaks the tool on purpose, and checks that the tests notice
```

With PHP and [Composer](https://getcomposer.org), `composer install` and then `composer test` and `composer analyse` do the same.

| File | What it is |
|---|---|
| `tests/run.sh` | Starts everything. Its first lines explain how to run only one part |
| `tests/code.php` | PHP 7.2 and PHP 8.6 can read every program, the version is the same everywhere, every sentence exists in both languages |
| `tests/site.php` | Installs a real WordPress (5.6 and 7.2, with MariaDB and with SQLite), changes it in harmless ways, and checks what the tool sees, repairs and puts back, file by file and row by row |
| `tests/connection.php` | A small server answers in the name of WordPress.org: it is slow, breaks off, sends damaged bytes or never answers. The tool must go on, or say what it could not do |
| `tests/broken.php` | The ways in which `tests/broken.sh` breaks the tool, and the test that must notice each one |
| `phpstan.neon.dist`, `phpcs.xml.dist` | What the analysis looks for, and the few known messages, each with its reason |

**These tests contain no hack, and they must stay that way.** We also test each version on practice sites with harmless copies of real hacks. Those tests are not here: they would show others how to build one. So what you can check here is that the tool leaves a healthy site alone, finds what is different, repairs it, and puts everything back. How much it finds on a site that is really hacked, these tests don't say.

## How a version is made

1. The changes come to the branch `main` one after the other, where everybody can read them before the version exists.
2. The tests and the analysis pass there.
3. The new download is published on vigilwp.ca, and the version gets its tag here.
4. GitHub runs the tests and the analysis again, compares the download with the code of the tag, signs it and publishes it ([how](.github/workflows/release.yml)). If one of these fails, there is no release here.

Version numbers have three parts, as in [Semantic Versioning](https://semver.org).

## Licence

What you contribute is published under the same licence as the rest: [GPL-2.0-or-later](LICENSE).
