# Stage F9 — Excel and Board pack

## What you can do
- **Excel workbook** of the whole study (or chosen sections), English or Arabic: Share step → "Export".
- **Board pack**: a printable page of the sections you tick (one per A4 landscape page), with an Excel button.
- **Variance**: download the **Actual figures template**, fill it in Excel, **upload** it; download the variance as Excel.

## Rules
- Exports use the **saved** study only; the screen saves typed figures first.
- Needs `view financial_studies` for downloads; uploading needs `edit`.
- People on a share link get no files and no upload.
- Row names in the template stay in English so uploads always match.

## Files
New: `FsLabels.php`, `FsExportService.php`, `Fields/ExportPanel.vue`, `Pack.vue`, tests (`FsExportServiceTest`, `AnalysisStudyExportControllerTest`, `analysisStudyExport.test.js`).
Changed: `FsVarianceService.php`, `AnalysisStudyController.php`, `routes/web.php`, `studyApi.js`, `useVarDoc.js`, `VarianceActuals.vue`, `Variance.vue`, `Show.vue`.
No migration.

## Tests
`php vendor/bin/phpunit --filter "Fs|AnalysisStudy|Shared"` · `npx vitest run` · `npm run build`
(`ProductAccessFlowTest` needs MySQL.) Mutation checks were run on the upload reader, size limit, text-only writing, `applyCells`, `canFile`, and the viewer guard; every break was caught.

## Decisions and notes
- **Named versions and frozen share links were skipped by your decision**; the `fs_versions` table is not built.
- Not ported from V8: the older "Line" monthly-actuals template and plan-file save/load.
- The pack prints from the browser's Print dialog.

## Master document update
Methodologies **#87** ActualsTemplateRoundTrip and **#88** StudyExportTables; services +2 (`FsExportService`, `FsLabels`); 6 new study routes (`var.template`, `var.upload`, `var.book`, `book`, `pack`, `pack.data`); 1 new page (`Studies/Pack`).
