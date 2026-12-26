# Local environment

- **Local**: Lando with MariaDB 11.4, PHP 8.5, mailpit for email capture. Site URL: `https://mcgreen-acres.lndo.site` Mailpit: https://mail-mcgreen-acres.lndo.site (these are the defaults for the main checkout; other checkouts use their own app name — see below)
- **Running multiple checkouts side by side**: each checkout of this repo can run as its own Lando app at the same time, provided its gitignored `.lando.local.yml` sets a unique `name:`, a unique mailpit proxy hostname and a unique database `portforward`. Lando derives the site URL (`https://<name>.lndo.site`), containers, network and database volume from `name`, so nothing else is shared. `.lando.yml` therefore must not hard-code a site hostname or port: `lando drush` / `lando build` take the URI from `$LANDO_APP_NAME` via `.lando/scripts/drush.sh`, and `.lando.yml` has no `proxy:` block because Lando *concatenates* proxy lists from the two files, so a mail hostname set in `.lando.yml` would be claimed by every checkout and collide. Minimal `.lando.local.yml` for a second checkout (the main checkout needs the same, with its own values, e.g. `name: mcgreen-acres` is the default and `mail-mcgreen-acres.lndo.site` for mail):

  ```yaml
  name: mcgreen-acres-agent2          # unique per checkout → https://mcgreen-acres-agent2.lndo.site
  proxy:
    mail:
      - mail-mcgreen-acres-agent2.lndo.site   # unique; Mailpit UI
  services:
    database:
      portforward: 60200              # unique host port (main checkout uses 60100)
  ```

  After changing `.lando.local.yml`, run `lando rebuild -y` (or `lando restart` for proxy-only changes). Each checkout has its own database, so run `lando build` (or `lando db-import`) in a new one to populate it. `settings.php` treats the site as `local` unless a `live.txt` exists, and opens trusted hosts when local, so no Drupal settings change is needed; just use the checkout's own URL in browsers, Playwright and curl (e.g. `https://mcgreen-acres-agent2.lndo.site`). `lando phpunit` is unaffected (it uses `https://localhost` inside the container).
- **Fake time**: the Lando appserver installs `libfaketime` (see `.lando.yml`). Set/uncomment `FAKETIME` there to freeze or shift the container clock — useful for testing `commerce_recurring` renewal/billing behavior at future dates. Unset it afterwards.

## SEO / Content Workstream

Active SEO and content work lives at the repo root (currently untracked):

- `content-drafts/` — paired article files: `NN-brief-<slug>.md` (outline/approach) and `NN-copy-<slug>.md` (draft copy), e.g. raw-milk and herd-share articles, location pages
- `mcgreenacres-seo-audit-v2.md` — full site SEO audit with keyword targets and priorities
- `mockups/` — static HTML design mockups (homepage, location page); gitignored, along with root-level `*.gz` theme/db backups
