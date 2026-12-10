# Steady Link Checker

A WordPress plugin that finds broken links and images in your content **without false alarms**: no account, no cloud service, no credit card, no limits. It runs on your own server in small background batches.

- `steady-link-checker/`: the plugin (what ships to WordPress.org)
- `wporg-assets/`: banner, icon and screenshots for the WordPress.org listing
- `tests/`: smoke, render, PHPCS and Plugin Check scripts that run in [WordPress Playground](https://wordpress.github.io/wordpress-playground/)

## How it avoids false alarms

A link is reported **Broken** only when the answer is clear: 404/410, a domain that does not resolve on two checks, or three server errors in a row. Sites that refuse automated requests (401, 403, 429, 999), time out, or have certificate problems go to **Needs review** with a plain explanation.

Requests identify themselves honestly: `SteadyLinkChecker/1.0 (WordPress link checker; +https://wordpress.org/plugins/steady-link-checker/)`. At most three requests per outside site per run.

## Run the tests (no PHP install needed)

```bash
npm i @wp-playground/cli
npx wp-playground-cli php --mount-dir ./steady-link-checker /wordpress/wp-content/plugins/steady-link-checker \
  --mount-dir ./tests /tests -- /tests/smoke.php
```

Plugin Check / PHPCS: add `--blueprint tests/check-blueprint.json` and run `/tests/plugin-check.php` or `/tests/phpcs.php`.

## Hooks for developers

`steady_lc_sources`, `steady_lc_post_types`, `steady_lc_is_excluded`, `steady_lc_request_args`, `steady_lc_link_checked`, `steady_lc_bulk_actions`, `steady_lc_row_actions`, `steady_lc_handle_action`, `steady_lc_edit_suggestion`, `steady_lc_after_table`.

## License

GPL-2.0-or-later
