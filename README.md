> [!CAUTION]
> **This is a deliberately broken fixture branch — do not merge it into `main`.**
>
> `drupal/redirect` is pinned to `^99`. The lock holds 1.13.0, which does not
> satisfy that constraint at all, so **`composer install` refuses** before any
> site is touched — this is not merely a stale lock, which composer only warns
> about. Drupdater is expected to **fail** here, in the `composer install` phase,
> and the `multisite-lock-conflict` fixture in drupdater's
> `.github/integration-fixtures.json` asserts exactly that.
>
> The point is the run *report*: a failing run has to name the phase that failed
> instead of just exiting non-zero. Every other fixture asserts a successful run,
> so without a branch like this the report's whole failure path is never executed.
>
> Fixing the constraint would make this branch green and silently stop testing
> anything.

# test-drupal-multisite

A Drupal **multi-site** project used as drupdater's end-to-end regression target.
Two sites, `default` and `second`, share one codebase and have nothing else in
common: separate `settings.php`, separate configuration trees, different enabled
modules, different languages.

> [!WARNING]
> `composer.lock` here is **deliberately out of date** and must never be updated
> on `main`. Everything drupdater is supposed to do depends on there being
> something to update.
>
> - Do not run `composer update` on `main`.
> - Do not `composer require` anything without `--no-update`.
> - Do not run `drush config:export` against `main`.
> - Do not enable Dependabot or Renovate on this repository.
> - Close drupdater's own pull requests. Never merge them.

## Why this repository exists next to `test-drupal-cms`

[`drupdater/test-drupal-cms`](https://github.com/drupdater/test-drupal-cms) is the
single-site fixture: it covers the heavy end of the addon catalogue — recipes,
patches, PHPCBF, Rector, composer normalisation — against `sites: [default]`.

None of that exercises the **per-site** half of a run. Drupdater installs a
baseline, runs update hooks and exports configuration once *per site*, and
`forEachSite` runs those phases **concurrently**. Before this repository existed
that whole path was covered only by unit tests against an in-memory filesystem.

This fixture is deliberately the lighter of the two — plain
`drupal/recommended-project`, no recipe stack — because a normal-mode run
installs Drupal four times: two sites, twice over, since the integration job
re-runs everything to prove the update is idempotent.

## How it is used

Registered in drupdater's `.github/integration-fixtures.json`. The
`integration-test` workflow clones this repository, runs

```bash
drupdater --working-dir <checkout> --dry-run --report report.json
```

in both normal and security mode, and asserts the resulting report.

## The two sites

Same code, different configuration. The differences are the point:

| | `default` | `second` |
|---|---|---|
| Configuration | `config/default` (187 objects) | `config/second` (194 objects) |
| Languages | `en` + `de` | `en` |
| `locale` / `locale_deploy` | enabled | **not** enabled |
| Contrib enabled | — | `pathauto`, `redirect`, `token` |
| `translations_updater` reports | `updated` | a skip reason |

That last row is on purpose: it drives both branches of the
`translations_updater` assertion in drupdater's `.github/assert-report.jq`, which
requires every reported site to be either updated or explicitly skipped. The
differing module lists give `unsupported_modules` two different sets to
deduplicate across, instead of the single set a one-site fixture produces.

## What each part of this repository is for

| Path | Exercises |
|---|---|
| `.drupdater.yaml` `sites: [default, second]` | the site list; there is no auto-discovery |
| `web/sites/sites.php` | `SITE_NAME` resolution — without it every site but `default` is silently skipped |
| `web/sites/*/settings.php`, both committed | preflight's per-site settings check, and the installer's `O_APPEND` of a SQLite `$databases` block |
| `config/default/`, `config/second/` | one `config:export` per site, into separate trees, concurrently |
| `composer.lock` with core a minor behind | `composer_diff`, `update_hooks` per site, `composer_audit` in `--security` |
| `translations/` + `locale_deploy` on `default` only | `translations_updater`'s updated/skipped split |
| `update` module on both sites | `unsupported_modules`, and its deduplication across sites |
| `ergebnis/composer-normalize` in `require-dev` | `composer_normalizer` |
| `web/modules/custom/drupdater_fixture` | a custom module both sites enable; supplies the `t()` string locale_deploy extracts |

## Things that will break if you change them

- **`web/sites/*/settings.php` must not end with `$databases` or a
  `settings.local.php` include.** Drupdater appends its SQLite settings to the
  *end* of the file with `O_APPEND`, so anything after that point is dead code.
  The file must exist — the installer appends to it, it never creates it.
- **`config_sync_directory` uses `dirname($app_root)`,** not the scaffolded
  `realpath('../config/sync')` form. That one resolves against the current
  working directory, and drupdater runs drush as `composer exec -- drush` from
  the project root, not the web root. The directory must already exist, because
  drupdater resolves it through `realpath()`.
- **`core.extension.yml` carries no `profile:` key** in either tree. Drupdater
  strips it at runtime so `site:install --existing-config` works; shipping it
  already stripped keeps that a no-op instead of an unrelated diff in the first
  pull request.
- **`sqlite: 0` stays in both `core.extension.yml`.** It is what stops drupdater
  adding the module and a `config_exclude_modules` line at runtime.
- **Scaffolded files are not gitignored.** A core update rewrites some of them,
  and drupdater committing that diff is part of what this repository tests.
- **Do not shallow-clone.** Preflight rejects an incomplete git history.

## Verified

A full cycle — reinstall each site from committed configuration, export it back,
regenerate translations — leaves the working tree clean:

```bash
export COMPOSER_ALLOW_SUPERUSER=1
for site in default second; do
  SITE_NAME=$site composer exec -- drush --existing-config --yes site:install --sites-subdir=$site
  SITE_NAME=$site composer exec -- drush --yes config:export
done
SITE_NAME=default composer exec -- drush --yes locale-deploy:localize-translations
git status --porcelain    # must be empty
```

And that `SITE_NAME` really selects a site — these must print different paths:

```bash
SITE_NAME=default composer exec -- drush ev "print \Drupal\Core\Site\Settings::get('config_sync_directory');"
SITE_NAME=second  composer exec -- drush ev "print \Drupal\Core\Site\Settings::get('config_sync_directory');"
```

## Rebuilding from scratch

Only do this if the fixture has genuinely rotted (for example, the constraint
floor stops installing on a supported PHP version).

Run these inside a drupdater image (`ghcr.io/drupdater/drupdater-php8.4`) so PHP
and the composer environment match CI. Outside it, as root, export
`COMPOSER_ALLOW_SUPERUSER=1` first — without it composer silently disables every
plugin, `composer/installers` never places the Drupal packages, and you get a
broken tree from a command that still exits 0.

```bash
composer create-project drupal/recommended-project:^11.3 test-drupal-multisite --no-install
cd test-drupal-multisite

composer config --no-plugins allow-plugins.ergebnis/composer-normalize true

# Pin the platform, or the lock ends up resolved for whatever PHP you happen to
# be running.
composer config platform.php 8.4.1
composer require --no-update drush/drush:^13.7 drupal/locale_deploy:^1 \
  drupal/pathauto:^1 drupal/redirect:^1
composer require --no-update --dev ergebnis/composer-normalize:^2

# The staleness mechanism: pin core exactly, re-resolve, then relax the
# constraints back to carets and re-sync ONLY the lock's content-hash. The hash
# is derived from composer.json, not from resolved versions, so the result is a
# composer.json that allows current releases and a lock that holds an old core.
#
# Pick a core version BELOW the floor of a published advisory and at least one
# minor behind current. The advisory is what gives `--security` mode something
# to do; the minor gap is what guarantees hook_update_N for update_hooks.
CORE="drupal/core-recommended drupal/core-composer-scaffold drupal/core-project-message drupal/core-recipe-unpack"
composer require --no-update $(for p in $CORE; do echo -n "$p:11.3.9 "; done)
composer update --with-all-dependencies
composer require --no-update $(for p in $CORE; do echo -n "$p:^11.3 "; done)
composer update --lock --no-install           # re-sync the hash, do NOT re-resolve
```

Then create the multi-site layout by hand — `web/sites/sites.php`, one
`web/sites/<site>/settings.php` per site copied from
`web/sites/default/default.settings.php` and given the tail documented in those
files, and an empty `config/<site>/` per site (it has to exist before drush can
resolve it). Install each site with a temporary `$databases` block appended to
its `settings.php`, in the shape the installer would add:

```bash
for site in default second; do
  SITE_NAME=$site drush --yes site:install standard --sites-subdir=$site
done
SITE_NAME=default drush --yes pm:enable update locale locale_deploy drupdater_fixture
SITE_NAME=default drush --yes language:add de
SITE_NAME=default drush --yes config:set locale.settings translation.path '../translations'
SITE_NAME=default drush --yes locale-deploy:localize-translations
SITE_NAME=default drush --yes locale-deploy:custom-translations
SITE_NAME=second  drush --yes pm:enable update pathauto redirect drupdater_fixture
for site in default second; do SITE_NAME=$site drush --yes config:export; done
```

Finally strip `profile: standard` and the `standard:` module line from both
`config/*/core.extension.yml`, and remove the temporary `$databases` blocks from
both `settings.php` again.

Verify the result before committing — these are the properties the fixture
depends on:

```bash
composer validate --no-check-publish
composer audit --locked                # must be non-empty, or --security mode aborts
composer outdated --direct --locked    # must be non-empty, or every run is a no-op
```
