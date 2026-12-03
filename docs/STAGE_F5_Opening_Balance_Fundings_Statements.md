# Stage F5 — Opening Balance, Fundings and the Financial Statements (steps 11 and 12)

## What you can do now
- **Step 11, page 1 Opening balances:** type every line of the opening balance sheet; say when each balance turns into cash (settlement popup, with a "Suggested" schedule until you choose); add extra rows, assets you already own (monthly depreciation automatic or typed) and existing loans; make the sheet balance; fill from the latest uploaded statements; confirm.
- **Page 2 New loans, funding and tax:** new loans, the funding facility (limit, rate, minimum cash and already used), capital in / dividends out by month, tax rate and payment month; tiles, two charts and the debt table.
- **Page 3 Balance sheet and loan statements:** the opening balance sheet, the balances turning into cash by month or year, loan and interest statements.
- **Step 12 Financial Statements:** Income Statement, Balance Sheet, Cash Flow by month or year, with the plan's key figures and a balance badge.

## Rules kept
Nothing is calculated in the browser; money uses bcmath; Arabic and English both work; a view-only user changes nothing; versions are protected (409 if changed elsewhere).

## Tests
- PHP: `php vendor/bin/phpunit --filter "Fs|AnalysisStudy"` (280 tests; the statements engine and the seeding match V8's own code to the cent).
- JS: `npx vitest run` (1601 tests; new file `tests/js/analysisStudyFinanceF5.test.js`).
- Build: `npm run build`.

## Notes
- The three previous placeholder tests that used step 11 now use step 13.
- F6 (Scenarios & Summary), F7 (Variance), F8 (Sharing) and F9 (versions, Excel, board pack) follow. V8's "Download the three statements as Excel" belongs to F9.
