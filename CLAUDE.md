# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

McGreen Acres: a Drupal 11 Commerce site for a farm/herd share business, with recurring subscriptions and a custom theme. Stripe is the only live payment gateway; `square`, `check`, `cash` and `zelle` use the `manual` plugin so staff can record offline payments for reporting.

## Commands

Run `drush` and `composer` through Lando:

```bash
lando drush cr               # Clear cache
lando drush cim -y           # Import config from config/sync/
lando drush cex -y           # Export config to config/sync/
lando drush updb -y          # Run database updates
lando drush sql-sync @prod @self -y  # Pull prod database locally
lando composer <command>
lando build                  # Full rebuild (drops the local db, syncs from @prod)
lando phpunit <path>         # Read docs/testing.md first
```

PHP syntax check: `composer.json` script `lint`. CI also runs `phpcs` and `phpstan analyze`.

## Rules

- Local site: `https://mcgreen-acres.lndo.site` (other checkouts use their own name); Mailpit: `https://mail-mcgreen-acres.lndo.site`.
- Pushing to `master` is safe: CI builds to `deploy-master`, and production needs a manual approval in CircleCI. Never push `deploy-master` by hand.
- Never leave `web/core/tests` un-hardened.
- Never serialize or queue a live order from inside a save (it silently drops the state transition).
- Patches live in `composer.json` `extra.patches`, and one that fails aborts the whole `composer update`. When updating a patched module, check each patch still applies or has been merged upstream.
- When pinning a version, record why under "Pinned versions".

## Layout

- Config: `config/sync/`; dev-only config is split in `config_split.config_split.dev.yml`. `.env` is not committed.
- Theme: `web/themes/custom/mcgreen_acres_theme/` (based on `stable9`, plain CSS/JS, no build). Don't edit `mcgreen_acres_theme.old/`. Admin theme: `default_admin`.
- Custom modules in `web/modules/custom/` (details in `docs/modules.md`, read it before changing one):
  - Store and checkout: `mcgreen_acres_store`, `mcgreen_subscription_payment`, `mcgreen_by_weight_orders`, `mcgreen_order_payment`, `mcgreen_square_sync`, `mcgreen_acres_quick_stock`, `herd_share`, `sales_chart`, `commerce_receipt_on_payment`, `custom_commerce_tip`, `custom_commerce_login_pane`
  - Newsletter: `mcgreen_acres_newsletter_segments`, `mcgreen_acres_newsletter_send_log`, `mcgreen_acres_newsletter_history`, `custom_commerce_simplenews_checkout`, `simplenews_stats_unsubscribe`
  - Forms and other: `mcgreen_cut_sheet`, `mcgreen_webform_network_check`, `mcgreen_acres_custom`, `custom_user_tokens`, `custom_mailer_timeout`, `juicer_capture`, `duplicate_modal_block`
- SEO/content work (untracked, repo root): `content-drafts/`, `mcgreenacres-seo-audit-v2.md`, `mockups/`.

## Pinned versions

Record the *why* when adding a pin; remove the entry when lifting it.

- `drupal/better_exposed_filters` is `8.0.1 as 7.2.0`: `varbase_media` 10.1.x requires `^7`, and the alias lets 8.x install. It is also an exact pin. Remove once `varbase_media` allows `^8` (or is gone).

## Read when relevant

- `docs/testing.md`: PHPUnit (core tests are stripped) and driving the local site with Playwright.
- `docs/local-environment.md`: multiple checkouts side by side, fake time.
- `docs/deployment.md`: hosting, CI/CD steps and tags, environment detection, the PHP 8.5 Stripe workaround.
- `docs/modules.md`: what each custom module does and its gotchas.
- `docs/security-watch.md`: the `/drupal-update-report` skill and the `watch.py` cron watcher.
