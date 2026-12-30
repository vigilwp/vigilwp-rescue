#!/usr/bin/env python3
"""Is a download of VigilWP Rescue really the code in this folder?

    python check.py vigilwp-rescue.zip            compares every file, changes nothing
    python check.py --build vigilwp-rescue.zip    makes the zip from this folder

Needs only Python 3. The fingerprint of a zip that you build yourself can differ from ours, because two computers may pack
the same files in different ways. That is why this compares the files inside, not the zip.
"""
import hashlib
import pathlib
import sys
import zipfile

HERE = pathlib.Path(__file__).resolve().parent
NAME = "vigilwp-rescue"


def source():
    """Every file of the plugin, with the line ends that the download has."""
    return {
        p.relative_to(HERE).as_posix(): p.read_bytes().replace(b"\r\n", b"\n")
        for p in sorted((HERE / NAME).rglob("*"))
        if p.is_file()
    }


def build(path):
    with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for name, body in source().items():
            info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            info.create_system = 3
            z.writestr(info, body)
    print(f"made {path}")


def compare(path):
    ours = source()
    with zipfile.ZipFile(path) as z:
        names = [i.filename for i in z.infolist() if not i.is_dir()]
        problems = [f"twice in the zip: {n}" for n in sorted({n for n in names if names.count(n) > 1})]
        problems += [f"only in the zip:  {n}" for n in sorted(set(names) - set(ours))]
        problems += [f"only in the code: {n}" for n in sorted(set(ours) - set(names))]
        problems += [f"not the same:     {n}" for n in sorted(set(names) & set(ours)) if z.read(n) != ours[n]]
    print("SHA-256", hashlib.sha256(pathlib.Path(path).read_bytes()).hexdigest())
    if problems:
        print("\n".join(problems))
        print("DIFFERENT. Is it the same version? Compare it with the code of that version.")
        return 1
    print(f"THE SAME: all {len(ours)} files of the zip are the code in this folder.")
    return 0


if __name__ == "__main__":
    if len(sys.argv) == 3 and sys.argv[1] == "--build":
        build(sys.argv[2])
    elif len(sys.argv) == 2 and not sys.argv[1].startswith("-"):
        sys.exit(compare(sys.argv[1]))
    else:
        sys.exit(__doc__)
