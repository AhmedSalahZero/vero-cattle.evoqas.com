# JS Tests — Batch 1: Setup and Safety Net

## What this batch does (plain language)
Until now only the server side (PHP) was tested. This batch adds a second set of tests that opens the real
screens in a simulated browser and checks them: what is shown, what a click does, and what would be sent to the
server. Run them with `npm test` — about 5 seconds.

## Install (baby steps)
1. Copy the files from the zip into the project, keeping the folders (`package.json` is replaced — it only
   gains a `test` command and three test tools).
2. `npm install`
3. `npm test`
Expected: 6 test files, 107 tests, all passing. (`routeNames.test.js` calls `php artisan route:list`; PHP must be
reachable from the command line, as it is for artisan.)

## What the tests protect
- **Safety net** — all 106 Vue files compile; no broken import; every page a controller shows exists; the ERP and
  Analysis & Planning page shells stay separate; the V8 stylesheet is in place and only loaded by its own shell;
  both entry points are in the build.
- **Route names** — every web address a page asks for (`route('...')`) exists on the server (279 names checked).
- **Language switch** — start language (saved choice, then account, then English), toggle, right-to-left direction,
  bilingual name pickers, local calendar date (never UTC).
- **Permissions in the screen** — Super Admin, listed permissions, nobody signed in.
- **Intro page** — one card per valid product in server order, plain links (full page load), validity line,
  empty state, English/Arabic, Sign out, language switch, saved theme.
- **Analysis & Planning** — user menu (name, initials, email, Sign out, closes on outside click and Escape), tabs,
  Products link only with several products, company badge, language and theme buttons, overview tiles
  (Excel / ERP / ERP lapsed), the Data source choice (ERP locked without a subscription, viewers read-only, date
  only for ERP, Save sends exactly the chosen values).

## Checked that the tests really bite
Five deliberate breaks were made in the code (sign-out not closing the menu, ERP selectable without a
subscription, unknown products shown, UTC date, wrong save route). Each was caught by a test. The code was then restored.

## Findings (nothing user-visible today; recorded so they cannot get worse)
1. `Procurement/CreateEdit.vue` keeps `<input type="hidden" v-model="form.po_type">` — against the project rule,
   harmless because the value is already part of the form.
2. `Components/TagInput.vue` uses `text-left` (would align wrongly in Arabic) — not used by any screen.
3. `TagInput.vue`, `SubscriptionAlert.vue` and `stores/subscription.js` call routes that do not exist
   (`company.tags.*`, `subscription.status`) — nothing mounts them. Candidates for deletion.
4. Three pages a controller can show were never built: `Accounting/Accounts/CreateEdit`, `Companies/Show`,
   `Slaughter/Show`. No screen links to them, so nobody can reach them by clicking.
These are listed inside the tests; if a screen ever starts using one of them, or a new file repeats a rule slip,
the tests fail.

## Files
New: `vitest.config.js`, `tests/js/` (6 test files, 3 support files, README), this doc.
Changed: `package.json` (test commands + Vitest, Vue Test Utils, jsdom).
Production build is untouched (`vite.config.js` is not changed).
