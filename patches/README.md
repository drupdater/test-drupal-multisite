# Why this patch exists

`redirect-pin-info.patch` is not a fix for anything. It exists so that a
drupdater run has a patch it must report a **conflict** for, deterministically,
on every run and without asking any server what happened to an issue.

## How it is made to fail

The patch appends a comment to `redirect.info.yml`, and its context includes the
three lines Drupal.org's packaging script injects at release time:

```
version: '8.x-1.12'
project: 'redirect'
datestamp: 1756419165
```

Two of those change with every single release, so the patch applies to exactly
one version of the module and to no other. `composer.lock` holds
`drupal/redirect` at 1.12.0 while `composer.json` allows `^1`, so every run tries
to move the module forward and the patch stops applying the moment it does.

That is the whole mechanism. It keeps working when a new release appears — the
patch fails against 1.14.0 for the same reason it fails against 1.13.0 — so this
branch does not rot the way a real-world patch would.

## Why the description names no issue

`extra.patches` describes this patch as *"Pin the packaged version line so the
patch stops applying when the module moves"*, and the file is called
`redirect-pin-info.patch`. Neither contains a run of six or more digits, and that
is deliberate.

Drupdater looks for an issue number in the description and then in the path
(`FindIssueNumber`, regex `(\d{6,})`). Finding one, it asks drupal.org for the
issue's status and may go looking for a newer patch in the issue fork — behaviour
whose outcome depends on what maintainers do upstream, and which therefore cannot
be asserted by a fixture. With no issue number, the addon takes the offline
branch: patch does not apply, report a conflict, hold the package back.

## What the run is expected to do

1. `composer install` applies the patch to 1.12.0 cleanly.
2. `composer_patches` sees `drupal/redirect` in the update operations, tests the
   patch against the newer version, and finds it rejected.
3. The module is pinned at 1.12.0 for this run and listed under
   `addons.composer_patches.conflicts` in the run report, with a
   `## 🩹 Patch updates` section in the merge request description.
4. `drupal/core` still updates — holding one contrib module back does not block
   it, which is why the fixture can assert both at once.

`composer-exit-on-patch-failure` is deliberately **not** set. With it, a
regression in the pinning logic would surface as a raw composer crash during the
update; without it, the run continues and the report says what happened, which is
what the fixture is asserting.
