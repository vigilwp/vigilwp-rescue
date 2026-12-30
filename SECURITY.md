# Report a security hole

Please don't open an issue for it: everybody can read issues. There are two private ways, in English or in French:

- **GitHub's private form:** [Report a vulnerability](https://github.com/vigilwp/vigilwp-rescue/security/advisories/new). Only you and we can read it. It needs a GitHub account.
- **An email** to **bonjour@vigilwp.ca**. It needs no account and no form.

What helps: the version of the plugin, the steps to see the problem, and what somebody could do with it.

What we promise, and what we ask of you: https://vigilwp.ca/en/report-a-security-hole

- A person answers you within 5 business days, and tells you when the hole is repaired.
- We name you among our [corrections](https://vigilwp.ca/en/corrections), if you want.
- We take no legal action against anybody who acts in good faith and respects that page.
- We don't pay a reward.

Only the newest version gets repairs.

## How the tool knows that a file is the original

By its SHA-256 fingerprint, and everything it compares with comes from WordPress.org over HTTPS:

- **Plugins:** WordPress.org's list of fingerprints for that version.
- **Themes:** the official package of that version.
- **WordPress itself:** WordPress.org's list only has MD5. So the tool reads the official package, checks that every file arrived whole, and makes the SHA-256 fingerprints itself.

MD5 is an old kind of fingerprint: somebody can make two different files with the same one. The tool only falls back on it when there is nothing better:

- when the package of WordPress can't be read, for example because the connection is too slow. The tool then says so (`old_list`);
- when WordPress.org's list has no SHA-256 for a file of a plugin.

Even then, a file that is different is certainly different. Only "the same" is a little less sure.

`md5()` also stands in three places where nothing depends on its strength: it gives short names to folders, to addresses and to texts that the tool has already seen.
