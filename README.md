# VigilWP Rescue

**A free WordPress plugin that shows what a hacked site hides from its owner, takes it out, and can put everything back in one click.**

Since November 2026, hackers have been getting into WordPress sites through popular plugins such as WP Rocket, Popup Maker and Kubio. They leave programs and administrators that the dashboard does not show, and updating the plugin does not remove them. VigilWP Rescue reads the real files and the real database, and tells you the difference between what is there and what WordPress shows you.

- **Download:** https://vigilwp.ca/en/rescue (or the [latest release](../../releases/latest) here)
- **Try it in your browser, without installing anything:** [demo on a practice site](https://playground.wordpress.net/?mode=seamless&blueprint-url=https://vigilwp.ca/demo/rescue.json)
- **En français :** https://vigilwp.ca/sauvetage

## What it does

1. **It looks.** Nothing is changed.
2. **It shows what it is certain about, and asks about the rest.** A clue is a question, not a verdict: honest agencies sometimes hide their own account or plugin.
3. **It cleans when you press the button.** What is certain is taken out, official originals from WordPress.org are put back, and it checks that your site still answers. A copy of everything it touches is kept.
4. **It can undo.** One click puts everything back, and it tells you if your host refused something.
5. **It changes the locks.** Everybody is signed out and the secret keys change.

It looks at administrators (also the ones hidden from the Users screen), plugins and must-use programs (also hidden ones), changed WordPress, plugin and theme files, programs hidden among your pictures, casino and pill pages, and settings, timers and triggers in the database.

## What it does not do

- **No tool sees everything.** "Nothing found" does not prove that a site is clean.
- It does not find out how the hackers got in. Update everything, and change your hosting password.
- It does not replace a backup.
- Networks of sites (multisite) are not supported yet.
- So far it has been tested on practice shops with harmless copies of real hacks (WordPress 5.6, 5.9, 7.1 and 7.2). If you use it on a real hacked site, please [tell us what it got wrong](../../issues).

## Install

In WordPress: **Plugins → Add Plugin → Upload Plugin**, choose the zip, activate it. You find it again under **Tools → VigilWP Rescue**. It needs WordPress 5.6 and PHP 7.2 or newer.

**You can't sign in any more?** Extract the plugin into `wp-content/plugins` with your host's file manager and open `https://your-site.com/wp-content/plugins/vigilwp-rescue/door.php`. The page asks you to create a small empty file in the plugin's folder. Only somebody with access to the hosting can do that.

## For hosting companies and agencies

The same engine runs from the command line, without starting WordPress:

```sh
sudo -u client php cli.php /home/client/public_html          # look only
sudo -u client php cli.php /home/client/public_html clean
sudo -u client php cli.php /home/client/public_html undo
```

`--json` gives an answer for your own tools. `--cache=/folder` downloads each original only once. Every option, exit code and field of the answer: [the command line](docs/COMMAND-LINE.md).

## Privacy

Nothing is sent to VigilWP: no address, no file, no statistics. The plugin asks WordPress.org for the official fingerprints and packages of the versions you use. WordPress.org receives those names and versions, and the address of your server, as it does with every update.

## Is the download really this code?

Yes, and you can check it. [`check.py`](check.py) needs only Python:

```sh
python check.py vigilwp-rescue.zip
```

It compares every file in the zip with the ones here. GitHub does the same for every release: it takes the zip from vigilwp.ca, compares it, and signs it only if every file is the same ([how](.github/workflows/release.yml)). With GitHub's own program you can check that signature, also for a zip that you downloaded from vigilwp.ca:

```sh
gh attestation verify vigilwp-rescue.zip --repo vigilwp/vigilwp-rescue
```

The fingerprint (SHA-256) of each version stands in its release, and that of the newest one at https://vigilwp.ca/downloads/vigilwp-rescue.zip.sha256 .

## How the code is laid out

| File | What it is |
|---|---|
| `vigilwp-rescue.php` | The plugin. It only opens the door: the work is done where WordPress is not loaded, so that nothing planted in the site can run beside it |
| `run.php`, `screen.js` | The clean room, and its screen |
| `door.php` | The way in for an owner who can't sign in |
| `cli.php` | The command line |
| `lib/engine.php` | Reads the site and compares it with the originals |
| `lib/package.php` | Reads the official package of WordPress piece by piece, and makes the fingerprints |
| `lib/judge.php` | Decides: certain, a question, or nothing |
| `lib/fixes.php` | Takes out, repairs and puts back |
| `lib/cases.php`, `lib/hostile.php` | The attacks it knows by name, and addresses that hackers load programs from (as fingerprints) |
| `lib/texts.php` | Every sentence, in English and in French |

## Is it tested?

Every change here goes through public tests on real WordPress sites, and through two programs that read the code for mistakes ([results](../../actions/workflows/tests.yml)). A healthy site must stay without an accusation. One harmless changed line must be found, repaired, and put back exactly by `undo`, down to the date of the file. You need only Docker to run them yourself:

```sh
bash tests/run.sh
```

These tests contain no hack: a practice hack would show others how to build one. We keep those tests to ourselves, so the public ones do not tell you how much the tool finds on a site that is really hacked.

## Something is wrong?

- **A mistake in the tool, or an idea:** open an [issue](../../issues). Please never write a password or the address of a hacked site there: everybody can read it.
- **A security hole in the tool:** see [SECURITY.md](SECURITY.md).
- **You want to change something:** see [CONTRIBUTING.md](CONTRIBUTING.md). Changes come as pull requests, and a new function needs a test.

## Who makes it

[VigilWP](https://vigilwp.ca/en/about) is one person in Montreal who repairs hacked websites. The tool is whole and free, with no locked button. If you would rather have somebody do it for you, [that is what we sell](https://vigilwp.ca/en/hacked-wordpress-site).

VigilWP is not connected with WordPress, WP Rocket, Popup Maker, Kubio or any other product named here.

## Licence

[GPL-2.0-or-later](LICENSE), like WordPress.
