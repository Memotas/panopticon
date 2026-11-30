# Browser tests (Playwright)

`tests/browser/`, run with `composer test:browser` (`phing test-browser`). Not part of `composer test`. Details of the
harness: `tests/browser/README.md`. Status: **provisional** wherever marked below; proven only on the remote test host.

## Rules

- **Shared toolchain only.** Playwright, the launcher and the helpers come from `../buildfiles/playwright/`. The project
  holds `playwright.config.mjs`, `fixtures.mjs`, `specs/` and a `.gitignore`; no `package.json`, no `node_modules`, no
  browser cache. Config and specs import only from `../buildfiles/playwright/lib/index.mjs` (mind the `../` depth).
  **Why:** a second Playwright copy makes the runner refuse to load the specs.
- **Run it on the remote test host.** `run.sh` sources `../buildfiles/docker/e2e/remote.sh`; with `e2e.docker.host`
  configured the whole run happens there, results land in `tests/browser/remote-results/` (git-ignored). Never open or
  copy a `build*.properties` file.
- **The image is built from the working tree, so ignored build outputs must travel.** `run.sh` lists them in
  `E2E_INCLUDE` (`vendor`, `version.php`, the copied `media/` packages). A new git-ignored runtime file needs adding
  there, or the remote run fails in ways that look like application bugs.
- **`tests/WebServer`'s Dockerfile does not build** with the current root `.dockerignore` (it excludes `/tests`, then
  `COPY tests/WebServer/...` fails). `tests/browser/docker/Dockerfile.php` takes the vhost and entrypoint from an
  additional build context instead. Keep that if you touch either.
- **State is set up programmatically.** Users and groups via the CLI (`user:add`, `group:add`); sites via SQL (their
  `config` JSON). The CLI commands `user:add`, `user:create` and `group:add` exit non-zero on success (AWF's
  `saveUser()` returns void), so `provision()` ignores the status and verifies the rows. `user:create` always makes a
  **Super User**: use `user:add` for a limited user.
- **Seed what the templates read.** Config timestamps (`core.lastAttempt`, `extensions.lastAttempt`) are Unix integers;
  a string 500s the page in `timeAgo()`. Extension entries need `authorEmail` and `naughtyUpdates`, or the templates log
  undefined-property warnings. Scheduled updates live in `#__queue` (not `#__tasks`); `resetSites()` clears both.
- **Notices are collected, never failed.** `docker/e2e-prepend.php` (auto_prepend_file) writes JSONL; `run.sh` probes it
  and warns if the probe was not recorded. A zero-notice report without a live probe means nothing.
- **Never trigger a native dialog.** `watchPage()` dismisses and fails on `alert`/`confirm`/`prompt`.
- **A spec that exposes a product bug uses `test.fail()` with a comment naming the bug**; never weaken the spec.

## Gotchas

- The smoke spec derives views from `src/View/*/Html.php` (`Trait/`, `Passkeys/`, `Pushsubscriptions/` are not views).
  Task-list views (`backuptasks`, `scannertasks`, ...) need `site_id`; without it they answer AccessDenied (HTTP 500) by
  design.
- Playwright treats an `aria-disabled` link as not actionable: use `{force: true}` to click a busy button.
- Absolute URLs in the page use the host port of the run (`localhost:<slot port>`), so same-origin checks work.
- `tmpfs` content (`/e2e-log`) cannot be taken with `docker compose cp`; read it through `exec ... cat`.

## Known product bugs the specs record (all `test.fail()` until fixed)

1. **Search text is lost on re-render.** `site-state.spec.mjs`, "the extensions search text survives a re-render".
   Filter buttons persist in localStorage, the `#extensions-filter-search` value does not; the rows stay filtered.
2. **Tooltips initialised twice after a re-render.** `site-state.spec.mjs`, "using the filters after a re-render logs no
   console error". Console: `Bootstrap doesn't allow more than one instance per element. Bound instance: bs.tooltip.`
   A related `TypeError: Cannot convert undefined or null to object` (Bootstrap `_isWithActiveTrigger`, a hide callback
   of a disposed tooltip) appears intermittently after a re-render with a filter active.
3. **The site page of any site opens for any logged-in user (older than #1106).** `site-links.spec.mjs`, "a viewer is
   refused the site page of a site outside their groups". `view=site&task=read&id=<n>`; the ACL map says
   `'read' => ['*']` and nothing checks the user's privilege on the site.

Observed, not asserted: `view=overrides` answers HTTP 500 (`ConnectException`) and `view=backuptasks` answers HTTP 500
(`AkeebaBackupNoInfoException`) for a site which is unreachable / has no Akeeba Backup info. Both are skipped in the
smoke spec with that reason; whether they should degrade gracefully is the maintainer's call.

## Not yet covered

Akeeba Backup and Admin Tools sections (needs seeded `akeebabackup.info` / a live remote), `view=backuptasks` and
`view=overrides`, the real `refresh` links of those sections (the spec injects one into the DOM instead).
