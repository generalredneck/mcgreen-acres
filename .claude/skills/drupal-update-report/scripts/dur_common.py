"""Shared helpers for the drupal-update-report scripts (stdlib only).

- version helpers (stable versions newer than installed)
- composer metadata: which package lives where, which drupal.org *project* a
  package belongs to, which module/theme machine names a package ships
- which modules/themes are enabled (config/sync/core.extension.yml or drush)
"""
import json
import os
import re
import subprocess
from collections import defaultdict
from pathlib import Path

SKILL_DIR = Path(__file__).resolve().parent.parent


def cache_base():
    """Root of all skill caches (release digests, advisories)."""
    return Path(os.environ.get("DRUPAL_UPDATE_CACHE_DIR") or SKILL_DIR / "cache")


def repo_root():
    """Repo root = nearest ancestor of the skill dir that has composer.json."""
    for p in [SKILL_DIR, *SKILL_DIR.parents]:
        if (p / "composer.json").exists():
            return p
    return Path.cwd()


# ---------------------------------------------------------------- versions
_STAGES = {"alpha": 1, "a": 1, "beta": 2, "b": 2, "rc": 3}
STABLE = 4
_VERSION = re.compile(r"v?(\d+(?:\.\d+){0,3})(?:[-.]?(alpha|beta|rc|a|b)\.?(\d*))?", re.I)


def vkey(version):
    return [int(x) for x in re.findall(r"\d+", version)][:3]


def parse_version(version):
    """Sortable (n, n, n, n, stage, stage number), or None for dev and odd ones."""
    m = _VERSION.fullmatch(version.strip())
    if not m:
        return None
    nums = [int(x) for x in m[1].split(".")]
    stage = _STAGES[m[2].lower()] if m[2] else STABLE
    return (*nums, *[0] * (4 - len(nums)), stage, int(m[3] or 0))


def is_prerelease(version):
    parsed = parse_version(version)
    return bool(parsed) and parsed[4] < STABLE


def newer_versions(versions, installed):
    """Releases newer than `installed`, sorted. dev versions never count.

    Stable releases always count. Pre-releases count only when the installed
    version is itself one (rc3 -> rc4, beta14 -> beta18), and then only within
    the installed major or at least as mature as the installed one, so an rc
    install is not offered a 2.0.0-alpha1.
    """
    base = parse_version(installed)
    if not base:
        return []

    def wanted(p):
        if p[4] == STABLE:
            return True
        return base[4] < STABLE and (p[0] == base[0] or p[4] >= base[4])

    found = [(parse_version(v), v) for v in versions]
    return [v for p, v in sorted((p, v) for p, v in found if p) if p > base and wanted(p)]


def composer_show(name, version=None):
    """`composer show -a` metadata as a dict; retried once, raises RuntimeError."""
    command = ["composer", "show", "-a", name, *([version] if version else []),
               "--format=json", "--no-interaction"]
    for _ in range(2):
        result = subprocess.run(command, capture_output=True, text=True, cwd=repo_root())
        try:
            data = json.loads(result.stdout)
            data["versions"]
            return data
        except (ValueError, KeyError, TypeError):
            continue
    raise RuntimeError(f"composer show {name} failed: {result.stderr.strip()[-200:]}")


def versions_newer(name, installed):
    """newer_versions() over every release composer knows of `name`."""
    return newer_versions(composer_show(name)["versions"], installed)


def _term(parsed, term):
    """One constraint term against a parsed version: True, False or None (unknown)."""
    term = term.split("@")[0]
    if term in ("*", ""):
        return True
    m = re.fullmatch(r"(\^|~|>=|<=|!=|==|=|>|<)?v?(\d+(?:\.\d+){0,3})(\.[*x])?(?:-(alpha|beta|rc)\.?(\d*))?", term, re.I)
    if not m:
        return None
    op, wildcard = m[1] or "", bool(m[3])
    nums = [int(x) for x in m[2].split(".")]
    pad = lambda n: (*n, *[0] * (4 - len(n)))
    stage = (_STAGES[m[4].lower()], int(m[5] or 0)) if m[4] else None
    bump = lambda i: pad([*nums[:i], nums[i] + 1])
    if op in ("^", "~") or wildcard:
        if wildcard:
            index = len(nums) - 1
        elif op == "~":
            index = max(len(nums) - 2, 0)
        else:
            index = next((i for i, n in enumerate(nums) if n), len(nums) - 1)
        return parsed >= (*pad(nums), *(stage or (0, 0))) and parsed[:4] < bump(index)
    bound = (*pad(nums), *(stage or (STABLE, 0)))
    return {
        ">=": parsed >= bound, ">": parsed > bound, "<=": parsed <= bound,
        "<": parsed < (*pad(nums), *(stage or (0, 0))), "!=": parsed != bound,
    }.get(op, parsed == bound)


def satisfies(version, constraint):
    """Does `version` satisfy a composer constraint? None when it can't tell."""
    parsed = parse_version(version)
    if not parsed:
        return None
    unknown = False
    for alternative in re.split(r"\s*\|\|?\s*", constraint.strip()):
        joined = re.sub(r"(\^|~|>=|<=|!=|==|=|>|<)\s+", r"\1", alternative)
        results = [_term(parsed, t) for t in re.split(r"[\s,]+", joined) if t]
        if all(r is True for r in results):
            return True
        unknown = unknown or (None in results and False not in results)
    return None if unknown else False


def group_by_major(versions):
    out = defaultdict(list)
    for v in versions:
        out[vkey(v)[0]].append(v)
    return dict(sorted(out.items()))


# ------------------------------------------------------- composer metadata
class Packages:
    """Reads vendor/composer/installed.json and indexes info.yml files."""

    def __init__(self, root=None):
        self.root = Path(root) if root else repo_root()
        data = json.load(open(self.root / "vendor/composer/installed.json"))
        self.by_name = {p["name"]: p for p in data["packages"]}
        self._infos = None  # package name -> set of module/theme machine names
        self._owner = None  # machine name -> package name

    def path(self, name):
        p = self.by_name.get(name)
        if not p or not p.get("install-path"):
            return None
        return (self.root / "vendor/composer" / p["install-path"]).resolve()

    def _scan(self):
        self._infos, self._owner = {}, {}
        for name, p in self.by_name.items():
            if not name.startswith("drupal/") or not p.get("install-path"):
                continue
            base = self.path(name)
            found = set()
            if base and base.is_dir():
                for dirpath, dirnames, filenames in os.walk(base):
                    dirnames[:] = [d for d in dirnames if d not in ("node_modules", "tests", "vendor", ".git")]
                    for f in filenames:
                        if f.endswith(".info.yml"):
                            found.add(f[: -len(".info.yml")])
            self._infos[name] = found
            for m in found:
                self._owner.setdefault(m, name)

    def module_names(self, name):
        """Machine names of modules/themes/profiles shipped by a package."""
        if self._infos is None:
            self._scan()
        return self._infos.get(name, set())

    def owner_of_module(self, machine_name):
        if self._owner is None:
            self._scan()
        return self._owner.get(machine_name)

    def project_of(self, name):
        """drupal.org project name for a composer package.

        core packages -> 'drupal'; otherwise the project in the source URL
        (git.drupalcode.org/project/<project>.git); metapackages such as
        drupal/commerce_cart or drupal/mailer_transport (no source, no path)
        -> the package that ships a module of that name; else the bare name.
        """
        if name.startswith("drupal/core"):
            return "drupal"
        p = self.by_name.get(name, {})
        m = re.search(r"/project/([^/.]+)(?:\.git)?$", (p.get("source") or {}).get("url", ""))
        if m:
            return m.group(1)
        bare = name.split("/", 1)[-1]
        owner = self.owner_of_module(bare)
        if owner and owner != name:
            return self.project_of(owner)
        return bare


# --------------------------------------------------------- enabled modules
def enabled_from_config(root=None):
    """Enabled module/theme/profile names from config/sync/core.extension.yml."""
    root = Path(root) if root else repo_root()
    names, section = set(), None
    for line in open(root / "config/sync/core.extension.yml"):
        if m := re.match(r"^profile:\s*(\S+)", line):
            names.add(m.group(1))
        elif re.match(r"^\w+:\s*$", line):
            section = line.split(":")[0]
        elif section in ("module", "theme") and (m := re.match(r"^  (\S+):\s*-?\d+\s*$", line)):
            names.add(m.group(1))
    return names


def enabled_from_drush():
    """Enabled names according to the live (Lando) database."""
    out = subprocess.run(
        ["lando", "drush", "config:get", "core.extension", "--format=json"],
        capture_output=True, text=True, check=True,
    ).stdout
    data = json.loads(out)
    return set(data.get("module", {})) | set(data.get("theme", {}))
