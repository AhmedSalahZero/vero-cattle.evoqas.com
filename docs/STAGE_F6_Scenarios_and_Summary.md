# Stage F6 — Scenarios & Summary (step 13)

## What you can do now
- **Step 13 shows, without typing anything:** ten headline tiles (head bought and sold, revenue, margin per head, EBITDA, net income, lowest cash, return per cycle, herd against capacity, break-even sale price per kg); three charts (revenue / EBITDA / net income by month, cash and funding need by month, what moves net income most); the three scenarios side by side with the selected one named in words; and the sensitivity table.
- The scenario is chosen in the bar at the top of the study and its changes are set in step 1; this page runs the whole plan again for Low, Base and High and for each driver moved up and down.

## Rules kept
Nothing is calculated in the browser; money uses bcmath; Arabic and English both work; the page is the same for a view-only user. The study documents are never changed by the calculation.

## Tests
- PHP: `php vendor/bin/phpunit --filter "Fs|AnalysisStudy"` (new: `FsScenarioServiceTest`, 10 tests on 8 plans checked against V8's own code; one controller test).
- JS: `npx vitest run` (new: `tests/js/analysisStudyFinanceF6.test.js`).
- Build: `npm run build`.
- Mutation checks on the new service and screen: every change that mattered was caught by a test.

## Notes
- Calculating step 13 runs the plan about 55 times (about 1.5 seconds for 24 months); it happens only when step 13 is open.
- Step 13 now uses the finance document (it asks for part `sum`), so old tests that used step 13 as the placeholder now use the Variance page.
- F7 (Variance), F8 (Sharing) and F9 (versions, Excel, Board pack) follow.
