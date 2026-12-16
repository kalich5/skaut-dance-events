# ADR-0042 — Plugin package, smoke install and release

## Status
Accepted

## Context
The Plugin Check job packaged the plugin with `git archive`. `build/` is
git-ignored, so that package had no compiled block and editor scripts; no
installable ZIP was produced or tested. Product owner decisions of 2026-12-16:
a package script with a CI artifact, a WP-CLI smoke install on single site and
multisite, a GitHub Release with the ZIP on version tags, no WordPress.org
deploy.

## Decision
- `bin/package.sh` builds the scripts (`npm ci && npm run build`), checks the
  four entries exist, and zips `git archive HEAD` (export-ignore rules in
  `.gitattributes`) plus `build/` into `dist/skaut-dance-events.zip`. One
  script for CI and releases, so they ship the same package.
- CI job `package` uploads the ZIP; `plugin-check` runs on the unpacked ZIP;
  `smoke` installs it with WP-CLI into clean WordPress 7.0 / PHP 8.3, single
  site and multisite, activates it (network-wide), and `tests/Smoke/checks.php`
  checks the schema version, every `sd_*` table, the REST namespace, both
  blocks and the built scripts; on multisite also on a site created after
  activation. Then deactivate and uninstall; any debug log line from the
  plugin fails the job.
- `release.yml` on `v*` tags checks the tag against the header `Version` and
  `readme.txt` `Stable tag`, builds the ZIP with the same script and creates a
  GitHub Release; only this job has `contents: write`.

## Alternatives
- Packaging only inline in `ci.yml`: no local way to build the same ZIP.
- WordPress.org SVN deploy: needs secrets and a listing; out of scope.

## Consequences
- Every push proves the real ZIP installs, migrates and uninstalls.
- A release needs the version bumped in both files before tagging.
- The release workflow itself is only exercised by the first tag.

## Related Requirements
- `docs/requirements/14-testing-and-compatibility.md`

## Related Phases
- Phase 34 — CI/CD
