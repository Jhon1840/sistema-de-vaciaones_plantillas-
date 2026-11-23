# Administrative UI refresh
Branch: feature/admin-ui-refresh. Delivery: ask-on-risk. Runner: npm run check; npm run types:check; npm run build.

## Specs
S1. "mejora la ux/ui de todo el proyecto, usa paneles adminsitrativos o plantilla como ejemplo" — Refresh the shared app shell and all active page clusters while preserving behavior.
S2. Use the attached reference image as an admin-panel direction: light content surfaces, left navigation, compact cards and clear information hierarchy; retain the repository palette.
S3. Apply the requested better-ui and ui-ux-pro-max guidance; preserve accessibility, responsive behavior and reduced-motion support.

## Tasks
- [x] T1 (S1-S3, inline): Establish reusable shell, tokens and surface styling. Commit: pending.
- [ ] T2 (S1-S3, inline): Refresh dashboard and administrative workflows. Dashboard refreshed; workflows pending. Commit: pending.
- [ ] T3 (S1-S3, inline): Refresh authentication/settings/public pages and verify. Commit: pending.

## Log
L1 (2026-11-22): "mejora la ux/ui de todo el proyecto, usa paneles adminsitrativos o plantilla como ejemplo, [$better-ui](C:\Users\jhonv\\.codex\skills\better-ui\SKILL.md)  [$ui-ux-pro-max](C:\Users\jhonv\\.codex\skills\ui-ux-pro-max\SKILL.md)"
L2: Existing local .atl modifications predate this work and must remain untouched. The generated design-system search suggested a dark glass palette, conflicting with the repository's light-surface slate-indigo direction; retain repository tokens.
L3: Shared shell surfaces, heading hierarchy, focus states, reduced motion and dashboard quick links implemented. Scoped vp check, Vue typecheck, and build passed. Repository-wide vp check fails on pre-existing formatting in other files, including .atl files; those were not normalized. Visual browser and mobile verification pending.
