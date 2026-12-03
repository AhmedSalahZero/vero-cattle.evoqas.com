# Stage F8 — Sharing

## What you can do now
**Create a read-only link for an investor or a bank.** In the list of studies every row has a **Share** button (and a **Share** page inside each study). It opens the links of that study:
- **New link:** a label (who it is for, e.g. "Bank Misr"), the **last valid day** (30 days from today unless you pick another; the maximum is a setting, 365 days by default), the **parts** they may see — *Forecast (steps 1–7)*, *Financial Planning (steps 8–13)*, *Variance and actuals* — and whether they may **print**. Forecast and Financial Planning are ticked; Variance and printing are off until you tick them. At least one part is needed.
- **The link** appears with a **Copy** button. You can copy it again later from the list, as long as it works.
- **The list of links:** label, parts, last day, how many times it was opened and when last, and its status — **Active**, **Expired** or **Deleted**. **Delete** asks once more and then stops the link at once.

**What the investor sees (no account, no login):** the study's name and period, the pages you allowed with the same screens you see — tables, charts, statements, the summary — but every box locked. There is a note that the figures are live and the last day of the link, a **Refresh figures** button, a language switch, and **Print** only if you allowed it. They see nothing of your company's other data, your other studies or your menu.

**A link that does not work** (wrong, expired, deleted, or its study was deleted) shows one plain page: *"This link has expired or was removed. Please ask the sender for a new one."* — the same page for every reason, so an outsider learns nothing. If a link ends while the investor has the page open, the page turns into the same message on its next request.

## Who can do what
Creating, listing and deleting links needs the right **edit financial studies** (Company Admin and Super Admin always). Users who can only view see no Share button. The list of links is limited to the same people because an address is a secret.

## Rules kept
- **Read-only by construction:** the shared addresses are GET only; the viewer's page sends no document and saves nothing; figures come from the saved study (a document typed or forged by a viewer is ignored); a part the link does not include is refused even if its address is typed by hand.
- **Safe addresses:** a 48-character random token; the database keeps only its fingerprint (plus an encrypted copy so you can copy the link again); lookups are rate-limited (120 per minute); every answer says *do not index*, *do not store* and *do not pass the address on*; the public page is given only the shared route names, never the application's other addresses.
- **Live:** the investor sees later changes you make. 
- A link of another company's or another study's is never found; the company, creator and mode always come from the server.
- Deleting a study deletes its links.

## Decisions to know about
1. **Sections are three groups, not 13 single steps.** They match the three documents of a study (Forecast, Financial Planning, Variance). Hiding one single step while its document is shared would only hide it on the screen, so it is not offered.
2. **Frozen snapshots** wait for named versions (F9). Every link is live today; the table already has the `mode` and `version_id` columns.
3. **The longest a link may last** is `config('fs.share_max_days')` (365 if not set); a screen to change it per company is not built.
4. **Printing off** hides the print buttons and prints a note instead of the figures. It is not a lock: what is on the screen can still be copied or photographed.

## Files
- Database: migration `2026_30_06_000035_create_fs_share_links_table.php` (table `fs_share_links`). Run `php artisan migrate`.
- Server: `app/Models/FsShareLink.php`, `app/Services/FsShareService.php`, `app/Http/Controllers/SharedStudyController.php`, `app/Http/Middleware/SharedViewHeaders.php`; `AnalysisStudyController` (`shareList`, `shareStore`, `shareDestroy`); `FsStudyService::delete`; `HandleInertiaRequests` (own page shell for the public pages); routes `ap.studies.shares`, `.shares.store`, `.shares.destroy` and the public group `shared.*`; `config/ziggy.php` (group `shared`); `resources/views/shared.blade.php`.
- Screens: `Studies/Shared.vue` (the investor page), `Fields/SharePanel.vue` (create / copy / delete), `studyApi.js` (how the three loaders reach the server: by study id for you, by token for a link); `Index.vue` (Share dialog), `Show.vue` and `steps.js` (Share page), `Steps/Variance.vue` (print follows the link); `usePlanDoc.js`, `useFinDoc.js`, `useVarDoc.js` (read through `studyApi.js`).
- Methodology #69 `StudyShareLinkLifecycle` — `docs/METHODOLOGY_69_StudyShareLinkLifecycle.md`.

## Tests
- PHP: `php vendor/bin/phpunit --filter "Fs|AnalysisStudy"` (new: `FsShareServiceTest` 30, `SharedStudyControllerTest` 19, `AnalysisStudyShareControllerTest` 10).
- JS: `npx vitest run` (new: `tests/js/analysisStudyShare.test.js` 31; changed: the old tests that treated Share as an unbuilt placeholder, and `vuePages.test.js` which now also guards the public page).
- Build: `npm run build`.
- Mutation checks on the new service, controllers, middleware and screens: 45 changes tried; every one that mattered was caught by a test. The survivors do the same thing as the original (a guard written twice, a length check before a lookup that returns nothing anyway, a unfiltered `parts` list the calculators ignore, the study delete that the database cascade also covers).

## Notes
- **Try it:** open a study → Share → Create link → open the link in a private browser window. Delete the link and reload that window: the plain message appears.
- **Not in this phase (F9):** named versions and frozen links, the Excel workbook and V8's variance Excel template / upload, the Board pack.
- Not planned (out of scope): sending the link by e-mail from the application, password-protected links, tracking viewers by name.
