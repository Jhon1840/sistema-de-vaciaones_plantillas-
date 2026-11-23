# Administrative UI refresh
Branch: feature/admin-ui-refresh. Delivery: ask-on-risk. Runner: npm run check; npm run types:check; npm run build.

## Specs
S1. "mejora la ux/ui de todo el proyecto, usa paneles adminsitrativos o plantilla como ejemplo" — Refresh the shared app shell and all active page clusters while preserving behavior.
S2. Use the attached reference image as an admin-panel direction: light content surfaces, left navigation, compact cards and clear information hierarchy; retain the repository palette.
S3. Apply the requested better-ui and ui-ux-pro-max guidance; preserve accessibility, responsive behavior and reduced-motion support.

## Tasks
- [x] T1 (S1-S3, inline): Establish reusable shell, tokens and surface styling. Commit: pending.
- [x] T2 (S1-S3, delegated admin-page writer): Refresh dashboard and administrative workflows. Commit: dashboard f51d064; admin pages pending.
- [x] T3 (S1-S3, delegated auth/settings writer): Refresh authentication/settings/public pages and verify. Commit: pending.

## Log
L1 (2026-11-22): "mejora la ux/ui de todo el proyecto, usa paneles adminsitrativos o plantilla como ejemplo, [$better-ui](C:\Users\jhonv\\.codex\skills\better-ui\SKILL.md)  [$ui-ux-pro-max](C:\Users\jhonv\\.codex\skills\ui-ux-pro-max\SKILL.md)"
L2: Existing local .atl modifications predate this work and must remain untouched. The generated design-system search suggested a dark glass palette, conflicting with the repository's light-surface slate-indigo direction; retain repository tokens.
L3: Shared shell surfaces, heading hierarchy, focus states, reduced motion and dashboard quick links implemented. Scoped vp check, Vue typecheck, and build passed. Repository-wide vp check fails on pre-existing formatting in other files, including .atl files; those were not normalized. Visual browser and mobile verification pending.
L4: Two independent writers refreshed admin and auth/settings/public page surfaces without touching shared files. Their diff is over 400 authored lines, so commit/delivery strategy needs the user's chain choice. Scoped checks of all 17 pages, Vue typecheck, production build, and Docker rebuild passed; login responds HTTP 200. Visual browser and mobile states remain unverified.

L5: User correction (2026-11-22): "esos botones esta, rotos, no tienen ningun tipo de separacion entre ambas ventanas, esta muy rota la parte de los empleados, apenas se logra apreciarlos". Filament's admin panel examples guided the sidebar divider, directory hierarchy and labeled detail section. Edge reproduced two sidebar triggers before the fix. After removing explicitly nested shells in four admin pages, the browser checks passed for one trigger, desktop collapse/reopen, no sidebar overlap, light/dark variants, and four routes at 375px without horizontal overflow. Scoped lint, Vue typecheck, and Docker rebuild passed.
