We are working on the Plugin for WordPress

The plugin is about integration Pixelflow service, which is a service to integrate with Facebook/Meta analytics

app/ is used to build the Settings page in /wp-admin /wp-admin/options-general.php?page=pixelflow-settings
It uses React to build the settings panel

It has optional Woo integration -- when the integration is enabled, it adds hooks to capture events

## SDLC kit on OpenSpec

Organization: PixelFlow-org. Base branch: `main`.

- Tech stack: backend `wp-plugin` (PHP, no composer; `pixelflow.php`, `includes/`, WooCommerce
  integration in `includes/woo/`); frontend `react-spa` (React + Vite + TypeScript + Tailwind,
  `app/source/`).
- Project structure: `includes/` plugin PHP, `app/source/` admin settings app, `tests/`
  standalone PHP tests, `e2e/tests` admin Playwright, `e2e/live` live storefront matrix,
  `openspec/` specs and changes.
- New changes use the `sdlc-kit` schema (`openspec/config.yaml`); changes created earlier keep
  the schema recorded in their own `.openspec.yaml`. `/opsx:propose` and `/opsx:apply` reach
  the kit through that schema.
- Protocol: `~/ineedit/sdlc/kit/references/OPENSPEC.md` and `.claude/rules/` (local, since
  `.claude/` is gitignored; each developer runs `/sdlc-kit:init` after cloning).
- Git hooks: `.githooks/pre-commit` runs `openspec validate --all --strict` when a commit
  touches `openspec/`. The kit's `commit-msg` hook is deliberately not installed: commits here
  keep the `Co-Authored-By` trailer.

## Frontend Testing Setup (v1.1.17+)

The project includes frontend test tooling for the React admin interface:

- **Unit/Component Tests**: vitest + @testing-library/react under `app/source/`
  - Run tests: `npm run test` (from `app/source/`)
  - Tests validate component behavior and state management
  
- **E2E Tests**: Playwright setup under `e2e/` (self-contained)
  - Tests verify user-facing workflows in the admin settings UI
  - Screenshots captured for key flows during test runs

## Documentation Language

All specs and planning artifacts are written in English — OpenSpec proposals, delta specs, design docs and task lists under `openspec/changes/`, PRDs, plans and analysis docs under `.claude/tasks/`, plus the changelog and README. Chat is in English as well.

## Version Bump

The plugin version lives in 5 places across 3 files; all must be updated together:

- `pixelflow.php:5` — `* Version:` plugin header
- `pixelflow.php:20` — `define('PIXELFLOW_VERSION', '...')`
- `readme.txt:7` — `Stable tag:`
- `readme.txt` — new `= X.Y.Z =` entry at the top of `== Changelog ==`
- `README.md` — new `### X.Y.Z` entry at the top of `## Changelog`

`app/source/package.json` carries its own version (1.0.0) and is deliberately
not kept in sync with the plugin version.

A fix increments the third segment (1.2.0 → 1.2.1); a feature addition increments
the second and resets the third (1.1.20 → 1.2.0). The changelog entry is a single
line, in English.

## When to run the full matrix

The live storefront matrix (`e2e/live`, about an hour) is the release gate, not the check
after every fix. While a change is being fixed or reviewed, run only what the edit touches:
the PHP suite (seconds), the frontend suite when `app/source` changed, the admin E2E when
the settings page changed, and from the live matrix only the spec files that exercise the
changed code (`e2e/live/scripts/run.sh tests/<file>.spec.ts ...`). Run the full matrix
once, on the final code, before the PR is marked ready or a release is published; a
change to plugin code after that run needs another full run before release.

## Test Scenario Report

`docs/test-scenarios.html` is the test scenario matrix. After every full test run — the PHP
suite, the frontend suite, the admin E2E (`e2e/tests`) and the live storefront matrix
(`e2e/live`) — update it before calling the run done:

- the plugin version in the title and the `<h1>` (`PixelFlow X.Y.Z — Test Scenario Matrix`);
- the header line: generation date, branch and OpenSpec change;
- the "Last full run" line: date, revision, and the result of each suite;
- any scenario whose status changed, and the header counts, recomputed from the rows.

Then publish it to the test site with `e2e/live/scripts/publish-report.sh`, which reads the
site's location from `e2e/live/.env`. A partial run does not update the report.
