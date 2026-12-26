#!/usr/bin/env python3
"""Apply every composer patch to the releases an update would install.

Release notes don't say whether a patch still applies, and with
composer-exit-on-patch-failure one failure aborts the whole update. This takes
every patch composer would honour -- the root composer.json (and patches-file)
plus patches declared by dependencies such as vardot/varbase-patches -- and
applies them, in composer's order, to the archives composer would download:

  - each patched package at its INSTALLED version (baseline: a failure there
    means the result for that package can't be trusted) and at the newest
    release of each major it can move to;
  - with the patches as they are now, and again with each newer release of a
    patch-providing package (they are not drupal/*, so `composer outdated
    "drupal/*"` never lists them);
  - installed packages that are not outdated, when a newer provider changes
    their patches, since composer would reinstall them.

Usage:
  patch_check.py <outdated.json> --workdir DIR [--only a,b]
                 [--version drupal/name=1.2.3 ...]
  outdated.json  `composer outdated "drupal/*" --format=json`, UNFILTERED:
                 composer patches disabled modules too.
  --workdir      new or empty directory outside the repo; holds the downloads.
  --only         limit the outdated packages to these projects/packages.
  --version      also test this release (a stepping stone); repeatable.
Prints JSON to stdout and a summary to stderr.

Read-only for the project: it reads composer.json, composer.lock and local
patch files, and writes only inside --workdir. Downloaded code is applied to
and never executed. Requires GNU patch, and git for dev versions.
"""
import argparse
import hashlib
import json
import shutil
import subprocess
import sys
import tarfile
import urllib.request
import zipfile
from pathlib import Path

from dur_common import (Packages, composer_show, newer_versions, parse_version,
                        repo_root, satisfies)

# Order composer-patches 1.x tries when extra.patchLevel doesn't name one.
LEVELS = ["-p1", "-p0", "-p2", "-p4"]
FILTER_PLUGIN = "vardot/varbase-patches"
# What that plugin honours unless composer-patches.allowed-dependency-patches.
FILTER_DEFAULT = ["vardot/varbase-patches", "vardot/drupal-core-patches"]


def patch_map(entries):
    """{title: source} from either composer-patches format."""
    if isinstance(entries, list):
        return {e.get("description", e["url"]): e["url"] for e in entries}
    return dict(entries or {})


class Fetcher:
    """Downloads patches and package archives into the work directory."""

    def __init__(self, workdir, root):
        self.workdir, self.root = workdir, root
        self.trees = {}
        self.count = 0

    def download(self, url, folder):
        if not url.startswith(("https://", "http://")):
            raise RuntimeError(f"not an http(s) URL: {url}")
        target = self.workdir / folder / hashlib.sha1(url.encode()).hexdigest()
        if not target.exists():
            target.parent.mkdir(parents=True, exist_ok=True)
            request = urllib.request.Request(url, headers={"User-Agent": "patch-check"})
            with urllib.request.urlopen(request, timeout=180) as response:
                target.write_bytes(response.read())
        return target

    def patch_file(self, source):
        if "://" in source:
            return self.download(source, "patches")
        path = (self.root / source).resolve()
        if not path.is_relative_to(self.root.resolve()) or not path.is_file():
            raise RuntimeError(f"local patch not found in the project: {source}")
        return path

    def pristine(self, name, version, dist, source):
        """Unpatched copy of a release, extracted once."""
        key = (name, version)
        if key in self.trees:
            return self.trees[key]
        self.count += 1
        base = self.workdir / "releases" / f"{self.count:03d}-{name.replace('/', '-')}"
        base.mkdir(parents=True)
        if dist and dist.get("url"):
            archive = self.download(dist["url"], "archives")
            if zipfile.is_zipfile(archive):
                with zipfile.ZipFile(archive) as z:
                    z.extractall(base)
            else:
                with tarfile.open(archive) as t:
                    t.extractall(base, filter="data")
            children = list(base.iterdir())
            tree = children[0] if len(children) == 1 and children[0].is_dir() else base
        elif source and source.get("type") == "git":
            tree = base / "clone"
            for command in (["git", "clone", "-q", "--", source["url"], str(tree)],
                            ["git", "-C", str(tree), "checkout", "-q", source["reference"]]):
                subprocess.run(command, check=True, capture_output=True, timeout=600)
            shutil.rmtree(tree / ".git")
        else:
            raise RuntimeError("no dist or git source to download")
        self.trees[key] = tree
        return tree

    def copy(self, tree):
        self.count += 1
        target = self.workdir / "applied" / f"{self.count:03d}"
        shutil.copytree(tree, target, symlinks=True)
        return target


def run_patch(tree, path, level, *extra):
    return subprocess.run(
        ["patch", level, *extra, "--no-backup-if-mismatch", "-d", str(tree), "-i", str(path)],
        capture_output=True, text=True, stdin=subprocess.DEVNULL,
    )


def apply_one(tree, path, levels):
    """Apply one patch in place: ('ok' | 'already-applied' | 'fails', note)."""
    first = ""
    for level in levels:
        dry = run_patch(tree, path, level, "-N", "--dry-run")
        if dry.returncode == 0:
            run_patch(tree, path, level, "-N")
            return "ok", level
        first = first or "; ".join(
            line for line in dry.stdout.splitlines()
            if "FAILED" in line or "previously applied" in line or "can't find" in line)[:200]
    for level in levels:
        if run_patch(tree, path, level, "-R", "-f", "--dry-run").returncode == 0:
            return "already-applied", "the release already contains it; composer still fails"
    return "fails", first


class Project:
    """What composer.json and composer.lock say about patching."""

    def __init__(self, root):
        self.root = root
        self.json = json.loads((root / "composer.json").read_text())
        lock = json.loads((root / "composer.lock").read_text())
        self.lock = {p["name"]: p for k in ("packages", "packages-dev") for p in lock.get(k, [])}
        self.extra = self.json.get("extra", {})
        self.root_patches = {k: patch_map(v) for k, v in self.extra.get("patches", {}).items()}
        if file := self.extra.get("patches-file"):
            for name, entries in json.loads((root / file).read_text()).get("patches", {}).items():
                self.root_patches.setdefault(name, {}).update(patch_map(entries))
        self.levels = self.extra.get("patchLevel", {})
        self.providers = {n: p["extra"]["patches"] for n, p in self.lock.items()
                          if p.get("extra", {}).get("patches") and self.honoured(n)}

    def honoured(self, provider):
        """Whether composer reads this dependency's patches."""
        if FILTER_PLUGIN not in self.lock:
            return True
        settings = self.extra.get("composer-patches", {})
        allowed = settings.get("allowed-dependency-patches", FILTER_DEFAULT)
        return provider in allowed and provider not in settings.get("ignore-dependency-patches", [])

    def patches_for(self, package, providers):
        """[(origin, title, source)] in composer's order; later titles win."""
        merged = {title: ("root", source) for title, source in self.root_patches.get(package, {}).items()}
        ignored = self.extra.get("patches-ignore", {})
        for provider, patches in providers.items():
            drop = ignored.get(provider, {}).get(package, {})
            drop = set(drop.values() if isinstance(drop, dict) else drop)
            for title, source in patch_map(patches.get(package)).items():
                if source not in drop:
                    merged[title] = (provider, source)
        return [(origin, title, source) for title, (origin, source) in merged.items()]

    def constraints_on(self, name):
        """Every constraint root and installed packages place on `name`."""
        found = []
        for package in [self.json, *self.lock.values()]:
            for key in ("require", "require-dev"):
                if name in package.get(key, {}):
                    found.append(package[key][name])
        return found


def provider_candidates(project, name):
    """Newer releases allowed by the current constraints, newest per minor line."""
    installed = project.lock[name]["version"]
    constraints = project.constraints_on(name)
    best = {}
    for version in newer_versions(composer_show(name)["versions"], installed):
        if all(satisfies(version, c) is not False for c in constraints):
            best[parse_version(version)[:2]] = version
    return list(best.values())


def target_versions(name, installed, latest, extra):
    """Newest release of each major newer than installed, plus requested ones."""
    if installed.startswith("dev-"):
        return [latest.split()[0]] if latest else []
    best = {}
    for version in newer_versions(composer_show(name)["versions"], installed):
        best[parse_version(version)[0]] = version
    return sorted({*best.values(), *extra}, key=lambda v: parse_version(v) or ())


def blockers(releases, package, version):
    """Why composer could not pair these provider releases with this release."""
    reasons = []
    for provider, release in releases.items():
        constraint = release["requires"].get(package)
        if constraint and satisfies(version, constraint) is False:
            reasons.append(f"{provider} {release['version']} requires {package} {constraint}")
    return reasons


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("outdated")
    parser.add_argument("--workdir", required=True)
    parser.add_argument("--only", default="")
    parser.add_argument("--version", action="append", default=[])
    args = parser.parse_args()

    root = repo_root().resolve()
    workdir = Path(args.workdir).resolve()
    if workdir.is_relative_to(root):
        sys.exit("--workdir must be outside the repo")
    if workdir.exists() and any(workdir.iterdir()):
        sys.exit("--workdir must be new or empty")
    workdir.mkdir(parents=True, exist_ok=True)

    project = Project(root)
    fetch = Fetcher(workdir, root)
    errors, checks, set_changes = [], [], {}
    extra_versions = {}
    for item in args.version:
        name, _, version = item.partition("=")
        extra_versions.setdefault(name, []).append(version)

    # Installed providers, then their newer releases.
    releases = {}  # provider -> {version, patches, requires}
    for name in project.providers:
        locked = project.lock[name]
        releases[name] = {"version": locked["version"], "patches": project.providers[name],
                          "requires": locked.get("require", {})}
    candidates = {}  # "provider@version" -> (provider, release)
    provider_info = {}
    for name in project.providers:
        provider_info[name] = {"installed": project.lock[name]["version"],
                               "constraints": project.constraints_on(name), "candidates": []}
        try:
            for version in provider_candidates(project, name):
                data = composer_show(name, version)
                tree = fetch.pristine(name, version, data.get("dist"), data.get("source"))
                patches = json.loads((tree / "composer.json").read_text()).get("extra", {}).get("patches", {})
                candidates[f"{name}@{version}"] = (name, {"version": version, "patches": patches,
                                                         "requires": data.get("requires", {})})
                provider_info[name]["candidates"].append(version)
        except Exception as error:  # noqa: BLE001
            errors.append(f"{name}: newer patch sets not checked: {error}")

    def set_for(label):
        """{provider: release} with one provider swapped for a candidate."""
        chosen = dict(releases)
        if label != "current":
            name, release = candidates[label]
            chosen[name] = release
        return chosen

    def patches(package, label):
        return project.patches_for(package, {n: r["patches"] for n, r in set_for(label).items()})

    def check(package, version, role, label, data=None):
        entry = {"package": package, "version": version, "role": role, "set": label, "patches": []}
        if reasons := blockers(set_for(label), package, version):
            # An incompatible candidate is just not an option; only report when
            # the patches as they are now rule the release out.
            if label == "current":
                entry.update(status="blocked", detail="; ".join(reasons))
                checks.append(entry)
            return
        checks.append(entry)
        try:
            if data is None:
                data = composer_show(package, version)
            if version.startswith("dev-"):
                entry["commit"] = (data.get("source") or {}).get("reference", "")[:7]
            tree = fetch.copy(fetch.pristine(package, version, data.get("dist"), data.get("source")))
        except Exception as error:  # noqa: BLE001
            entry.update(status="error", detail=str(error)[:300])
            errors.append(f"{package} {version}: {entry['detail']}")
            return
        level = project.levels.get(package)
        for origin, title, source in patches(package, label):
            try:
                status, note = apply_one(tree, fetch.patch_file(source), [level] if level else LEVELS)
            except Exception as error:  # noqa: BLE001
                status, note = "error", str(error)[:300]
                errors.append(f"{package} {version}: {title}: {note}")
            entry["patches"].append({"origin": origin, "title": title, "source": source,
                                     "status": status, "note": note})
        shutil.rmtree(tree, ignore_errors=True)
        states = {p["status"] for p in entry["patches"]}
        entry["status"] = "fail" if states & {"fails", "already-applied"} else "error" if "error" in states else "pass"

    pkgs = Packages(root)
    only = {n.strip().removeprefix("drupal/") for n in args.only.split(",") if n.strip()}
    entries = json.loads(Path(args.outdated).read_text())["installed"]
    selected = [e for e in entries if not only or e["name"].removeprefix("drupal/") in only
                or pkgs.project_of(e["name"]) in only]
    checked, affected_labels, unpatched = set(), set(), []
    for entry in sorted(selected, key=lambda e: e["name"]):
        name = entry["name"]
        locked = project.lock.get(name)
        if not locked:
            continue
        labels = ["current", *[c for c in candidates if patches(name, c) != patches(name, "current")]]
        if not any(patches(name, label) for label in labels):
            unpatched.append(name)
            continue
        checked.add(name)
        affected_labels.update(labels[1:])
        installed = locked["version"]
        for label in labels:
            check(name, installed, "installed", label, locked)
        try:
            targets = target_versions(name, installed, entry.get("latest"), extra_versions.get(name, []))
        except Exception as error:  # noqa: BLE001
            errors.append(f"{name}: targets not checked: {error}")
            continue
        for version in targets:
            # A newer provider may be what makes this release installable.
            unblock = bool(blockers(releases, name, version))
            needed = ["current", *[c for c, (_, release) in candidates.items()
                                   if c in labels or (unblock and name in release["requires"])]]
            for label in needed:
                affected_labels.update([label] if label != "current" else [])
                check(name, version, "target", label)

    # Installed packages whose patches a newer provider changes.
    for label, (provider, release) in candidates.items():
        if only and label not in affected_labels:
            continue
        old, new = releases[provider]["patches"], release["patches"]
        for package in sorted(set(old) | set(new)):
            if package not in project.lock:
                continue
            before, after = patch_map(old.get(package)), patch_map(new.get(package))
            change = {"added": [t for t in after if t not in before],
                      "removed": [t for t in before if t not in after],
                      "changed": [t for t in after if t in before and after[t] != before[t]]}
            if not any(change.values()):
                continue
            set_changes.setdefault(label, {})[package] = change
            if package not in checked and patches(package, label):
                locked = project.lock[package]
                check(package, locked["version"], "installed", label, locked)

    baseline_failed = sorted({c["package"] for c in checks
                              if c["role"] == "installed" and c["set"] == "current" and c["status"] == "fail"})
    json.dump({"composer_patches": project.lock.get("cweagans/composer-patches", {}).get("version"),
               "providers": provider_info, "checks": checks, "set_changes": set_changes,
               "baseline_failed": baseline_failed, "no_patches": unpatched, "errors": errors},
              sys.stdout, indent=1)

    out = sys.stderr
    print("", file=out)
    for name, info in provider_info.items():
        print(f"patch provider {name} {info['installed']}: newer {', '.join(info['candidates']) or 'none'}", file=out)
    for c in checks:
        commit = f" @{c['commit']}" if c.get("commit") else ""
        print(f"{c['status'].upper():7} {c['package']} {c['version']}{commit} ({c['role']}, patches: {c['set']})"
              + (f" -- {c['detail']}" if c.get("detail") else ""), file=out)
        for p in c["patches"]:
            if p["status"] != "ok":
                print(f"          {p['status']}: [{p['origin']}] {p['title'][:90]}", file=out)
    for label, packages in set_changes.items():
        for package, change in packages.items():
            counts = ", ".join(f"{len(v)} {k}" for k, v in change.items() if v)
            print(f"{label} changes patches on {package}: {counts}", file=out)
    if baseline_failed:
        print(f"BASELINE FAILED, results for these are unreliable: {', '.join(baseline_failed)}", file=out)
    for error in errors:
        print(f"ERROR {error}", file=out)
    print(f"{len(unpatched)} outdated packages have no patches", file=out)


if __name__ == "__main__":
    main()
