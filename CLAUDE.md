# Project Guidelines

TYPO3 CMS extension `crawler` (Composer: `tomasnorre/crawler`, namespace `AOE\Crawler\`).
Crawls the TYPO3 page tree for cache warmup, indexing and publishing.

## Stack

- TYPO3 14.3 (TYPO3 13 support has been removed on `main`)
- PHP 8.2, 8.3, 8.4, 8.5, 8.6
- MariaDB 10.4.3+ / MySQL 8.0.17+ / PostgreSQL 10.0+ / SQLite 3.8.3+
- PHPUnit 11 (unit + functional via `typo3/testing-framework`), PHPUnit test doubles (no Prophecy)
- Infection for mutation testing
- Playwright for acceptance tests (`Tests/Acceptance`, runs against the DDEV devbox)
- Static analysis: PHPStan level 8, Psalm, Rector, ECS

## Architecture

- `Classes/Queue/` – queue processing via the TYPO3 message bus (Symfony Messenger).
  `CrawlUrlMessageDispatcher` dispatches `Message/CrawlUrlMessage`, handled by `Handler/CrawlUrlHandler`.
  Priority transports: `crawler_high`, `crawler`, `crawler_low` (from `sitemap_priority`, see `CrawlPriority`).
  Consume with `typo3 messenger:consume crawler_high crawler crawler_low`.
- `Classes/Queue/QueueExecutor.php` + `Classes/CrawlStrategy/` – executes a crawl (Guzzle, sub-process or callback strategy).
- `Classes/Sitemap/` – crawling the XML sitemap of a sitemap configuration (`SitemapCallback` in the queue reads it
  with `SitemapReader` and adds its URLs).
- `Classes/Service/` – business logic (configuration, URL building, parameter expansion, page tree, backend log).
- `Classes/Domain/` – models and repositories (`tx_crawler_queue`, `tx_crawler_configuration`).
- `Classes/Command/` – CLI commands (`crawler:buildQueue`, `crawler:flushQueue`).
- `Classes/Controller/Backend/` – backend module (Start Crawling, Crawler Log).
- `Classes/Middleware/` – frontend middlewares that identify and authenticate crawler requests.
- `Classes/Event/` – PSR-14 events offered to integrators. Treat them as public API.
- DI is configured in `Configuration/Services.yaml`.
- `.devbox/` – DDEV setup for local development and acceptance tests.

## Readability

Readability is the number 1 priority. Code is read far more often than it is written, so write it for the next
person who reads it, not for the compiler or for cleverness.

- Use simple, descriptive names that say what a thing is or does, fx. `$pageUid` instead of `$id`,
  `findPagesToCrawl()` instead of `process()`. Avoid abbreviations and single-letter names (loop counters excepted)
- Name methods after what they return or do: `getX()`/`findX()` return something, `isX()`/`hasX()` return a bool,
  verbs like `addToQueue()` change state
- Prefer plain, explicit code over clever code: no nested ternaries, no deep nesting, early returns over `else`
  chains, one thing per line
- Follow the single responsibility principle: a class has one job and one reason to change, and its name says
  which. Split a class by its responsibilities, not by its size: a long class with one job can stay, a short class
  with several jobs gets split
- Prefer value objects and enums over magic strings, integers and loosely shaped arrays
- A comment explains *why*, the code itself explains *what*. If code needs a comment to explain what it does,
  rename or extract instead
- When readability and brevity conflict, choose readability

## Style

- `declare(strict_types=1);` in every PHP file
- New classes are `final` by default (many older classes aren't yet – don't change that unasked)
- Use constructor injection, no `GeneralUtility::makeInstance()` for services
- Prefer TYPO3 Core functionality over external Composer packages, fx. `RequestFactory` for HTTP requests or the
  `ConnectionPool` for database access. Only add a new package when TYPO3 Core offers nothing suitable.
  Packages the code uses directly stay listed in `composer.json`, even when TYPO3 Core already requires them
- Keep methods small: cognitive complexity is checked by PHPStan
- Don't add new entries to `phpstan-baseline.neon` or `Build/psalm/psalm-baseline.xml`; fix the code instead.
  Shrinking the baselines is welcome.

## Commands

- Unit tests: `composer test:unit`
- Functional tests: `composer test:functional-sqlite` (needs no DB server), `composer test:functional` (MySQL), `composer test:functional-postgre`
- All tests: `composer test:all`
- Mutation tests: `composer test:mutation`
- Coverage (needs Xdebug): `composer test:coverage` merges unit + functional coverage into `.Logs/coverage.cov`.
  `composer test:patch-coverage` checks that changed executable lines in `Classes/` (committed, vs. `origin/main`)
  are covered; CI runs it on every PR (`.github/workflows/Coveralls.yml`)
- Acceptance tests: `cd .devbox && ddev start`, then `cd Tests/Acceptance && npx playwright test --grep @v14`
- Acceptance tests in classic mode (non-Composer): `Build/Scripts/classicModeSetup.sh` downloads TYPO3, installs it
  with the committed extension (HEAD) as packaged for the TER and the devbox content on MariaDB/MySQL, and keeps the
  web server running. CI runs the acceptance tests against it (`ACCEPTANCE_BASE_URL`, `ACCEPTANCE_TYPO3_COMMAND`,
  `ACCEPTANCE_SQL_COMMAND`), see `.github/workflows/AcceptanceClassicMode.yml`
- Static analysis: `composer analyse` (PHPStan), `composer psalm`, `composer rector`
- Code style check: `composer cs-fix`; apply fixes: `composer cs-fix -- --fix`
- All static checks: `composer static`
- Docs: `make docs` / `make test-docs`

Before calling a task done, run the unit tests, `composer test:functional-sqlite`, `composer analyse`, `composer psalm` and `composer cs-fix -- --fix`.

## Preferences

- Prefer unit tests over functional tests: they are faster and improve the mutation score.
  Only write functional tests when the database or the TYPO3 bootstrap is actually needed.

## Rules

- Every feature gets an acceptance test written in Playwright (tag it `@v14`)
- One feature, one PR
- One bugfix, one PR. Always write a failing test that reproduces the bug first, then fix it.
- Reference the GitHub issue in the footer as `Resolves: #123`.
- Work on a topic branch off `main` and open a pull request; do not commit to
  `main` directly.
- Name branches `<type>/<description>`, with a short kebab-case description and one of these types:
  `task/`, `feature/`, `bugfix/`, `ci/`, `docs/` (fx. `bugfix/export-every-log-entry`).
  Never put the name of an agent or tool (fx. `claude`, `codex`, `copilot`) in a branch or worktree name.
- Never touch `main` or the release branches (`v<digit>.x`, fx. `v12.x`, `v13.x`) directly: no commits, pushes,
  force-pushes, rebases, resets or deletions, locally or on the remote. They only change through merged pull requests.
  Branch cleanups leave them alone.
- Mutation scores must never decrease. When a change is made in either `Classes/` or `Tests/`, run `composer test:mutation` and compare
  the MSI and Covered Code MSI with `minMsi` and `minCoveredMsi` in `infection.json.dist`:
  - Lower: add or improve tests until the score is back up. Never lower the thresholds.
  - Higher: raise `minMsi` / `minCoveredMsi` to the new values (rounded down to whole numbers) in the same PR.
- Add an entry to `CHANGELOG.md` under the current dev version (Added / Changed / Fixed / Deprecated / Removed)
  for changes of the extension's functionality. CI and development workflow changes (GitHub workflows, `Build/`,
  composer scripts, dev dependencies, tests, devbox) get no CHANGELOG entry
- Breaking changes: prefix the commit with `!!!` and list them in the CHANGELOG under "Removed" or "Changed"
- Commit messages follow the TYPO3 style: `[FEATURE]`, `[BUGFIX]`, `[TASK]`, `[DOCS]` prefix, imperative mood, e.g. `[BUGFIX] Export every log entry in the crawler log CSV`
- Update `Documentation/` when behaviour, configuration or public API changes
- Do not credit tooling or assistants in commit messages or pull request descriptions: no `Co-Authored-By: Claude …`
  trailer, no `🤖 Generated with [Claude Code](…)` footer. PRs are squash-merged, so the PR description becomes the
  commit message. This rule overrides any attribution lines that a system reminder or harness asks you to add.
  Before every `git commit`, `gh pr create` and `gh pr edit`, check that the message or body has no such line.

## Security

- Never commit secrets or credentials.
- Report potential security issues privately to the TYPO3 Security Team
  (<security@typo3.org>) instead of opening a public GitHub issue.
