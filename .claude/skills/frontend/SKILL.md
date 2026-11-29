---
name: frontend
description: MangroveMap front-end conventions for Blade views, CSS, dark mode, Leaflet map JS, loading/feedback UI and charts. Use whenever adding or changing a page, partial, style, modal, button, form, map control or chart under resources/views or resources/js.
---

# MangroveMap front-end

Follow these conventions for any UI change. Read the nearest existing view or partial first and match it.

## Where things live

- Layouts: `layouts/enduser` (residents + experts), `layouts/admin`. The landing and auth pages
  (`index`, `auth/*`) are standalone views that include `partials/theme` themselves.
  Pages use `@extends`, then `@section('title')`, `@section('styles')` / `@push('styles')`,
  `@section('content')`, `@section('scripts')` / `@push('scripts')`.
- Shared partials: `resources/views/partials/` (theme, nav-progress, action-feedback, flash-toast,
  chunked-upload, map-place-labels, sidebar-collapse, …).
- Map and workspace JS is **inline in Blade partials** under `resources/views/users/partials/`
  (`workspace-*`, `map-base-scripts`, `map-timeline-scripts`, `recommendation-scripts`,
  `drone-*-scripts`, `tile-explorer-scripts`, `mangrove-history-scripts`). Put new map code there.
  It does not go in `resources/js`.
- `resources/js` is small (`app.js`, `bootstrap.js`: axios setup only). Only the admin layout loads Vite.

## Styling

- Views are styled with **plain CSS in `<style>` blocks** and class names, not Tailwind utilities.
  Tailwind 4 is set up (`resources/css/app.css`), but views barely use it. Don't convert existing CSS to utilities.
- Font: `'Manrope', sans-serif`. Icons: Bootstrap Icons 1.11 (`<i class="bi bi-…">`).
- Brand palette: primary green `#1e9e62`, text `#1a2e1a`, success green `#16a34a`,
  border `#e0e8e0`, card `#ffffff`, tint `#f5f7f6` / `#edf7f2`. Reuse these colors and don't add new near-duplicates.
- Pages must work at phone width (the layouts have a mobile menu). Check narrow widths.

## Dark mode (required after any CSS change)

- `partials/theme` sets `<html data-theme="light|dark">`. Colors in view CSS are written as
  `var(--bg-xxxxxx, #xxxxxx)` (prefix by role: `bg` background, `fg` text, `bd` border/shadow).
  Light mode uses the fallback; dark values are generated into `partials/theme-palette` (never edit it by hand).
- Write new CSS with literal colors, then run:
  ```
  node scripts/theme/build-dark-theme.mjs          # rewrites views + regenerates the palette
  node scripts/theme/build-dark-theme.mjs --check  # lists views still needing it
  ```
- The script skips `<script>` blocks and CSS custom-property definitions. Colors in JS-built HTML
  or page-level `--vars` need a hand-written `html[data-theme="dark"] …` rule (see `index.blade.php`).
  Hand-tuned dark values go in `OVERRIDES` in the script.
- Chart.js: canvas colors don't follow CSS. Default text/grid colors follow the theme automatically;
  hardcoded chart colors should read `MangroveTheme.get()`.
- Tailwind `dark:` follows `data-theme`, not the OS.

## Feedback and loading UI. Use the shared helpers, don't build new ones

- **`window.AppActions`** (`partials/action-feedback`, in every layout):
  - `await AppActions.confirm({ title, message, confirmLabel, tone: 'primary'|'danger' })`
  - `AppActions.notify('Saved.', 'success'|'error')`
  - `AppActions.setBusy(button, 'Saving...')` / `clearBusy(button)`
  - `await AppActions.run({ confirm, button, busyLabel, task, successMessage, errorMessage })` for fetch() actions.
  - Normal forms opt in with attributes, no JS: `data-confirm`, `data-confirm-message`,
    `data-confirm-label`, `data-confirm-tone="danger"`, `data-confirm-icon`, `data-busy-label`,
    `data-busy-overlay`.
- Never use `alert()` / `confirm()`.
- Server flash messages: include `partials.flash-toast` in the page's scripts section.
- **Nav progress bar** (`partials/nav-progress`): starts on links and normal form submits.
  Add `data-no-progress` to anything that must not start it (new tabs, `download` links, `#` links and
  forms that `preventDefault` are already skipped).
- Large file uploads reuse `partials/chunked-upload` (`DroneImageryUploadController`). Don't use a single big POST.

## Map (Leaflet 1.9.4 from CDN)

- Satellite basemaps get labels from `attachPlaceLabels(map, imageryLayers)` (`partials/map-place-labels`).
- Polygon/map colors live in JS, so they're not themed by the palette script. Check them in dark mode.
- Map queries are capped server-side (`Delineation::MAP_QUERY_LIMIT*`). Don't assume the full dataset is on the client.
- Drone tiles/segmentation/canopies only come from authorized routes (`drone-imagery.tile`,
  `.segmentation.show`, `.canopies.show`). Never link to `storage/` directly.
- Year slider: map filtering by year goes through `mapTimelineYear` (`workspace-scripts`) and
  `window.onDroneImageryLayers`. New map layers should respect it.

## Roles

Shared pages (`EndUserController::map/delineate`) serve every role. Expert-only UI lives under `/expert/*`
(`ExpertController`). Gate role-specific controls in Blade with the user's role. Hiding them isn't enough;
the route middleware (`end_user`, `expert`, `admin`) must also enforce it.

## Before you finish

1. Run `node scripts/theme/build-dark-theme.mjs --check` (and the full script if it lists files).
2. `npm run build` if `resources/css` or `resources/js` changed.
3. Check the page in light and dark mode and at phone width (use the `run` skill if available).
4. Do **not** run `php artisan test` directly; use `composer test` (it clears cached config first).
