#!/usr/bin/env python3
"""List every release newer than the installed one, grouped by major.

composer outdated only reports the single newest version, which hides a safer
same-major release (e.g. symfony_mailer 1.6.3 next to 2.0.2). This lists them all.

Usage: upgrade_paths.py <outdated.json> [--include-core] [--only name1,name2]
  outdated.json is the output of `composer outdated "drupal/*" --format=json`.
Prints one line per project: "<package> <installed>: <major>.x: v1, v2 | <major>.x: ..."
Drupal core packages and dev-* versions are skipped (core is excluded on purpose;
dev versions have no releases). Pre-releases are listed only when the
installed version is itself one.
"""
import json
import sys
from concurrent.futures import ThreadPoolExecutor

from dur_common import group_by_major, versions_newer


def paths(entry):
    name, installed = entry["name"], entry["version"]
    try:
        newer = versions_newer(name, installed)
    except RuntimeError as error:
        return f"{name} {installed}: ERROR {error}"
    body = " | ".join(f"{m}.x: {', '.join(vs)}" for m, vs in group_by_major(newer).items())
    return f"{name} {installed}: {body or 'none'}"


def main():
    include_core = "--include-core" in sys.argv
    only = None
    if "--only" in sys.argv:
        names = sys.argv[sys.argv.index("--only") + 1].split(",")
        only = {n if n.startswith("drupal/") else "drupal/" + n for n in names}
    entries = json.load(open(sys.argv[1]))["installed"]
    entries = [
        e for e in entries
        if not e["version"].startswith("dev-")
        and (include_core or not e["name"].startswith("drupal/core"))
        and (only is None or e["name"] in only)
    ]
    with ThreadPoolExecutor(max_workers=6) as pool:
        for line in pool.map(paths, entries):
            print(line)


if __name__ == "__main__":
    main()
