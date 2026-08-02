<?php

// phpcs:ignoreFile

/**
 * @file
 * Site directory resolution for this multi-site project.
 *
 * Drupdater never passes --uri. It runs drush as `composer exec -- drush` from
 * the project root and names the site it is working on in the SITE_NAME
 * environment variable instead (pkg/drush/drush.go). Without the block below,
 * every per-site drush call -- site:install, updatedb, config:export -- would
 * resolve to web/sites/default and the second site would silently never be
 * touched.
 *
 * The snippet is the one published at
 * https://drupdater.github.io/how-to/update-multiple-sites/ and is kept
 * verbatim: this repository exists to prove that documented snippet works.
 */

$sites = [];

// A real project maps hosts to directories here. This one is only ever driven
// by drupdater and drush, so there is nothing to map -- SITE_NAME is the only
// selector, and the block below is what turns it into a site directory.

$site_name = getenv('SITE_NAME');
if (is_string($site_name) && $site_name !== "") {
  $scheme = $request->getScheme();
  $port = $request->getPort();
  $site = $request->getHost();
  if ($site !== '') {
    if (('http' === $scheme && 80 != $port) || ('https' === $scheme && 443 != $port)) {
      $site = $port . '.' . $site;
    }
    if (!isset($sites[$site])) {
      $sites[$site] = $site_name;
    }
  }
  else {
    $sites[str_replace('/', '.', dirname($script_name))] = $site_name;
  }
}
