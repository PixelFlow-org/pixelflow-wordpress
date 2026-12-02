## Context

See `proposal.md`. Plugin Check (the version run by `wordpress/plugin-check-action@v1.1.9`
in `.github/workflows/ci.yml:144`) reports `inlined_react_dom` against `app/dist/index.js:1`
and fails the CI Plugin Check step on PR #31. Current state:

- `app/source/vite.config.ts` builds one ES module, `app/dist/index.js`, with React and
  React DOM 19.2.4 bundled in (version strings in the bundle;
  `app/source/node_modules/react-dom/package.json`).
- `pixelflow.php` `admin_enqueue_scripts()` loads it with `wp_enqueue_script_module()`
  (`:161`) and registers a second, source-less classic script under the same handle
  `pixelflow-admin` only to carry the inline `window.pixelflowSettings` (`:166`-`:169`).
- `app/source/src/main.tsx` mounts with `ReactDOM.createRoot` from `react-dom/client`; three
  components use `createPortal` from `react-dom`. No React 19-only API was found in `src/`
  or in `@pixelflow-org/*` dist (no `use(`, `useActionState`, `useOptimistic`,
  context-as-provider, ref-as-prop); the shared libraries declare `react: ^18 || ^19`.
- WordPress registers `react` and `react-dom` (React 18.3.1 in 7.1;
  `wp-includes/script-loader.php:91-110`), whose `ReactDOM` global exposes `createRoot`,
  `createPortal`, `flushSync`. `react-jsx-runtime` is registered only since 6.6; the plugin
  keeps `Requires at least: 6.5` (user's answer).
- React 19's `react/jsx-runtime` stamps elements with `Symbol.for('react.transitional.element')`
  (`node_modules/react/cjs/react-jsx-runtime.production.js`), which React 18 does not accept as
  an element, so the bundled JSX runtime cannot be kept when React comes from WordPress.
- `tests/test-tracking-onboarding.php:50` stubs `wp_enqueue_script_module()` to drive
  `admin_enqueue_scripts()`.

## Goals / Non-Goals

**Goals:**

- `admin-settings-app/The settings app uses the React that WordPress ships` and
  `admin-settings-app/The settings page works on the oldest WordPress the plugin supports`.
- The CI Plugin Check step passes.

**Non-Goals:** see proposal.

## Stack

| Scope | Stack token | Where |
|---|---|---|
| frontend | react-spa | `app/source/` (Vite config, JSX runtime shim, dependencies) |
| backend | wp-plugin | `pixelflow.php`, `tests/`, `readme.txt`, `README.md` |

## Decisions

Starting position for the implementing agents, who may refine the details (the user asked
that technical details be settled during implementation):

- **Build a classic script, not an ES module.** Vite/Rollup output `format: 'iife'` (one
  file, dynamic imports inlined) with `react`, `react-dom` and `react-dom/client` external and
  mapped to the globals `React` and `ReactDOM`. Because: WordPress orders classic scripts by
  their declared dependencies, which a script module cannot declare on classic handles; this
  is the same contract the dependency extraction plugin produces. Rejected: keep the ES module
  and import small shim modules that read `window.React` while enqueuing `react` separately
  (load order then rests on module deferral, not on a declared dependency); switching the
  build to webpack with `@wordpress/dependency-extraction-webpack-plugin` (a build-tool
  migration for one externals list, and it would add `react-jsx-runtime`, which 6.5 lacks).
- **Own JSX runtime over `React.createElement`.** Alias `react/jsx-runtime` and
  `react/jsx-dev-runtime` (also used by the precompiled `@pixelflow-org/*` dist) to a small
  module in `app/source/src/` that implements `jsx`, `jsxs` and `Fragment` with
  `window.React.createElement`, passing `key` through. No dependency on `react-jsx-runtime`, so
  the page renders on 6.5. Rejected: depending on `react-jsx-runtime` and registering a
  fallback when core lacks it (two code paths to test); bundling React's own JSX runtime (wrong
  element symbol, see Context).
- **Register the script with dependencies.** `admin_enqueue_scripts()` registers
  `pixelflow-admin` once, with the bundle URL, dependencies `array('react', 'react-dom')`, the
  existing `filemtime` version, in the footer; the inline `window.pixelflowSettings` stays
  `before` on the same handle. The `wp_enqueue_script_module()` call, the `type=module` data and
  the source-less second registration go. `#pixelflowroot` exists in the page markup before the
  footer runs. Rejected: header placement (the root element must exist when the script runs).
- **Develop and test against React 18.** Pin `react`, `react-dom` and their `@types` to 18.3 in
  `app/source/package.json` so vitest and `tsc` exercise the API WordPress serves. Rejected:
  keeping 19 in development, where tests pass on APIs the page does not get at runtime. If the
  `@types` downgrade surfaces type errors, the engineer fixes them in the code, not with casts.
- **CommonJS `require('react')` resolves to the global (added by the frontend engineer).**
  `react-redux` pulls in `use-sync-external-store`, which is CommonJS; `rollupOptions.external`
  alone left a bare `require('react')` in the IIFE (`require is not defined` at load). A
  build-only Vite plugin in `vite.config.ts` keeps ES imports of React external and rewrites those
  `require` calls to `window.React`. Rejected: aliasing `use-sync-external-store` away (React
  18's own `useSyncExternalStore` would do, but the shim is reached through a transitive path).
- **Changelog:** the existing 1.3.0 line in `readme.txt` and `README.md` gains a short clause,
  for example "the settings page loads React from WordPress". No version change.

## API & Contracts (scope: backend)

- Script handle `pixelflow-admin`: classic script, `src` `app/dist/index.js`, deps
  `react`, `react-dom`; inline `window.pixelflowSettings = {...}` before it (shape unchanged).
- Style handle `pixelflow-admin` unchanged.

## Frontend Components (scope: frontend)

- `vite.config.ts`: IIFE output named `index.js`, externals and globals as above, aliases for
  the JSX runtime; `style.css` and the empty `index.html` step unchanged.
- `vitest.config.ts` keeps resolving real `react` (18.3) so tests do not depend on a global.
- `main.tsx` unchanged apart from what the build requires.

## Risks / Trade-offs

- [A shared library uses a React 19-only API not caught by the grep.] → admin E2E on current
  WordPress and the 6.5 check exercise sign-in screen, tabs, onboarding window, activation.
- [WordPress later ships React 19.] → the app uses only the 18/19 common API and its own JSX
  runtime over `createElement`, which works on both.
- [Another plugin replaces WordPress's `react` handle with an incompatible copy.] → accepted;
  that is the shared-runtime contract WordPress asks for.

## Migration Plan

Ships in 1.3.0; no data migration. Rollback is the previous archive. Full test run and the
scenario report per the project rules, published with `e2e/live/scripts/publish-report.sh`;
the CI Plugin Check step on PR #31 must pass.

## Open Questions
