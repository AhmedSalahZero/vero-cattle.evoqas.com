# Methodology reference — phase F9 (Excel and Board pack)

Code: `FsExportService` (template, upload reader, workbook, tables), `FsVarianceService::cells()`, `FsLabels` (names), `AnalysisStudyController` (export actions). Checked by `FsExportServiceTest` (31), `AnalysisStudyExportControllerTest` (14) and `analysisStudyExport.test.js` (29).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #87 `ActualsTemplateRoundTrip`
**Reference Name:** ActualsTemplateRoundTrip

### What it answers
How can the finance team type the **actual figures** in Excel, upload the file, and have exactly those numbers appear in the Variance step — without any figure being matched to the wrong line or month?

### Formulas
Row identity (case and surrounding spaces ignored):

$$key(r)=\mathrm{lower}(\mathrm{trim}(Section))\,|\,\mathrm{lower}(\mathrm{trim}(Item))\,|\,\mathrm{lower}(\mathrm{trim}(Field))$$

A cell $(r,m)$ is accepted when

$$key(r)\in K_{template}\ \wedge\ m\in M_{plan}\ \wedge\ v\ \text{is numeric after removing thousands commas}$$

Counts: $applied+left+outside+bad=$ number of non-empty figure cells read.

### Variables
| Symbol | Meaning |
|---|---|
| $K_{template}$ | Keys of the rows the study's template contains (one per typable figure) |
| $M_{plan}$ | Months of the study's plan (header written as text `YYYY-MM`; a real Excel date is also accepted) |
| $left$ | Cells whose row is not in the template |
| $outside$ | Cells whose month is not in the plan |
| $bad$ | Cells that are not numbers |

### Step by step
1. **Input:** the saved variance document and the plan/finance months.
2. **Template:** sheet "Data" — header `Section | Item | Field | Unit | months…`; one row per figure (Herd → Feed purchased → Cost of sales → Salaries → Expenses → Below EBITDA); typed figures are pre-filled; sheet "Instructions" in both languages.
3. **Upload:** read only the first 20 header rows, up to 3,000 rows and column CZ; match rows by key and columns by month.
4. **Output:** a list of cells `{path, month, value}` plus the counts. The server changes nothing; the screen applies the cells and saves through its normal versioned save.

### Assumptions
Row names stay in English so that uploads match whatever language the page uses. A blank cell means "leave as is", not zero.

### Why chosen
Matching by names (not row numbers) survives sorting, inserted rows and added columns. Applying through the normal save keeps version-conflict protection.

### Edge cases
| Case | Handling |
|---|---|
| File over 2 MB / not readable | Refused with a plain message (`tooBig` / `unreadable`) |
| File without the template header | Refused (`notTemplate`) |
| Unknown row / month outside plan / text in a number cell | Counted in $left$ / $outside$ / $bad$, not applied |
| Number written `1,250` | Commas removed |
| Names starting with `=` | Written as text, never as a formula |
| Viewer or share link | No template-upload; viewers may download only |

### Pseudocode
```
rows = readTemplateRows(file, limit=3000)
for each row: k = key(row)
  if k not in template: left += nonEmptyCells(row); continue
  for each month column m:
    v = clean(cell)
    if blank: continue
    if m not in plan: outside++ ; elif not numeric(v): bad++
    else: cells.push({path(k), m, v}); applied++
return {cells, applied, left, outside, bad}
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: ActualsTemplateRoundTrip

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #88 `StudyExportTables`
**Reference Name:** StudyExportTables

### What it answers
How do the Excel workbook and the printable Board pack always show the **same numbers** as the screen, in either language?

### Formulas
No new calculation. Every number is a result the existing services already produce from the saved documents:

$$table_s=\mathrm{render}\big(service_s(\text{saved plan},\text{saved finance},\text{saved variance}),\ lang\big)$$

Workbook = one sheet per section; Board pack = the same tables shown on screen, one section per printed page.

### Variables
| Symbol | Meaning |
|---|---|
| $s$ | Section: key figures, herd, feed, statements, scenarios, variance, basis |
| $lang$ | `en` or `ar` (anything else means English) |
| row kind | `line`, `sub`, `total`, `head`; format `int`, `pct`, `d2`, `text` |

### Step by step
1. Read the **saved** documents only (nothing is created or changed by an export).
2. Each section builder returns tables `{title, head, fmt, rows}` using names from `FsLabels`.
3. The workbook writes them with cell formats; Arabic sheets are right-to-left. The pack page requests the same tables as JSON and prints them.

### Assumptions
Unsaved typing is saved by the screen before a download is requested. Scenario results are computed once per request and reused.

### Why chosen
One table model means a number cannot differ between the Excel file and the pack.

### Edge cases
| Case | Handling |
|---|---|
| No section chosen, or only unknown names | All sections |
| Study with no data in a section | Section shows empty table, no error |
| Names starting with `=` | Stored as text |
| Share link viewer | No route to any file |
| Downloads | `Cache-Control: no-store, private` |

### Pseudocode
```
docs = savedDocs(study)
for s in wanted(sections): tables[s] = builder[s](docs, lang)
if format == xlsx: writeSheets(tables, rtl = lang == 'ar')
else: return json(tables)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: StudyExportTables
