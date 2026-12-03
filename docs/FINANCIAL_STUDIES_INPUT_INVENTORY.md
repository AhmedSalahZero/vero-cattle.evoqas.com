# Financial Studies — Input Inventory (V8 → the study)

Purpose: **nothing the user can type in V8 may be lost in the port.** This is the checklist every phase is built and reviewed against.
Source: `Financial_Studio_Vero_Cattle_V8.html` — the model builders (`newPlanBase`, `specFromRows`, `planFillMonths`, `newFinBase`, `obState`, `capDefaults`, `varLoad`) and the screens. The V8 file also carries a real sample of each document (its embedded `fs-state`), which becomes the **golden fixture** for the parity tests of F1–F7.

## How a study stores inputs

V8 keeps three documents in the browser (`vero_fs_plan`, `vero_fs_fin`, `vero_fs_var`). A study keeps the **same three documents, with the same keys**, in `fs_study_docs` (`doc` = `plan`, `fin`, `var`), each with a version number so two tabs can never overwrite each other. Keeping V8's own key names is deliberate: the PHP engines of F1–F7 read exactly what the V8 engine reads, so numbers can be compared one to one.

Study columns that mirror the plan bar and stay in step with `plan` (`scen`, `start`, `n`): `scenario`, `start_ym`, `months`.

Everything that is **calculated** (herd flow, sales, statements, variance, summary) is never stored.

## Document `plan` (the Forecast)

| Key | Meaning | Step |
|---|---|---|
| `v` | document version marker (1) | — |
| `start`, `n`, `scen` | plan bar: first month `YYYY-MM`, length 12/18/24/36/48/60, scenario low/base/high | plan bar |
| `capacity` | pen capacity, head (0 = not set) | 1 Assumptions |
| `custDays`, `suppDays` | customers pay after / suppliers are paid after, days | 1 |
| `growth.sell`, `growth.buy`, `growth.feed` | yearly price growth from year 2, % | 1 / 2 / 6 |
| `scenarios.low / base / high` → `sell`, `buy`, `feed`, `adg`, `mort` | % change of sale price, purchase price, feed price, daily gain; points added to mortality | 1 |
| `types[]` | one entry per cattle type (below) | 1, 2, 4, 6 |
| `open[]` → `type`, `head`, `w`, `fed`, `cost` | opening herd: head, average weight, months already fed, cost to date | 2 |
| `feed.items[]` (below), `feed.nid`, `feed.cleared` | feed stock items | 3 |
| `basis[]` | text lines: how the starting figures were worked out | 1 |
| `dirty` | the user changed the starting figures | — |

`types[]` entry:

| Key | Meaning | Step |
|---|---|---|
| `name`, `active` | cattle type, included in the plan | 1 |
| `w0` | purchase weight per head, kg | 1 |
| cycle (from `phases`: months total; typing a cycle refits `phases` from `pbase`) | cycle in months | 1 |
| `phases[]` → `m`, `adg`, `ration{itemId: kg per head per day}` (max 4) | feeding phases | 4 |
| `pbase[]` | the phases as first fitted, kept so a new cycle refits with the same proportions | 4 (hidden) |
| `vacc` | vaccination and arrival treatment, EGP per head | 4 |
| `med` | medicine, EGP per head per month on feed | 4 |
| `mort`, `mortWhen` (`last` = last month, `even` = spread over the cycle, …) | mortality over the whole cycle %, and when the deaths happen | 4 |
| `bh` | default monthly purchase head (fills months not typed) | 2 |
| `buys.head{ym}`, `buys.w{ym}` | head bought, and weight, by month | 2 |
| `buys.ppk{ym}` | purchase price per kg by month (first 12 typed; blank copies the previous) | 2 |
| `sells.ppk{ym}` | sale price per kg by month | 6 |
| `buyPpk`, `sellPpk` | first-month prices, derived from the two tables above (kept for display) | — |
| `basis[]`, `_pm` | notes about the starting figures; migration marker | 1 |

`feed.items[]` entry: `id`, `name`, `uom` (unit of measure), `rUom` (ration unit), `conv` (ration units in one stock unit), `openQty`, `openValue`, `cover` (coverage days), `moq` (minimum purchase quantity), `prices{ym}` (forecast price per unit, by month).

## Document `fin` (the Financial Planning)

| Key | Meaning | Step |
|---|---|---|
| `v` | 2 | — |
| `infl` | yearly cost increase, % | 9 |
| `sal.oncost`, `sal.raise`, `sal.raiseMonth` | on-cost %, yearly salary increase %, month the increase takes effect | 8 |
| `man[]` → `cc` (Operations / Sales & Marketing / General), `title`, `head`, `sal`, `hire{ym}` | positions | 8 |
| `exp[]` → `etype` (COGS / Marketing / Sales / General), `cat`, `name`, `method` (fixed / pctSales / perHead / once), `amt`, `ym`, `n`, `terms` (monthly / q / s / a / custom), `custom[{p,d}]` | expenses | 9 |
| `cap[]` → name, class, month bought, cost, life, `method` (sl / none), salvage %, month sold, sale proceeds, `terms` (cash / custom / inst / loan), `custom[]`, `inst{down,n,iv,int}`, `loan{rate,months,grace,method}`, `eqPct` | assets bought in the plan | 10 |
| `loans[]` | new loans during the plan: name, month, amount, rate, months, grace, method | 11 |
| `eq[]` | owners' funding: month, amount | 11 |
| `fac` → `limit`, `rate`, `minCash`, `open` | funding facility | 11 |
| `tax` → `rate`, `payMonth` | corporate tax | 11 |
| `ob` → `cash`, `inv`, `items{recv, whtRecv, vatRecv, prepaid, supPay, expPay, faPay, salaryTax, siPay, netPay, vatPay, whtPay, citPay}.amt` and their settlement schedules (collected / paid / released), `free{oca, onc, ocl, eq}[]` (extra rows), `fa[]` (`id, name, cat, gross, acc, rem, dep`), `loans[]` (`id, name, bal, rate, inst, iv, next, incl, acc`), `eq{paid, legal, re}`, `nextId`, `ok` | opening balance sheet | 11 |
| `basis[]`, `dirty` | notes; changed flag | 11 |

## Document `var` (Variance)

| Key | Meaning | Page |
|---|---|---|
| `month` | month open on page 1 | 1 |
| `a2{cellKey: {ym: value}}` | the actual figures the user typed, month by month (herd by type, expenses by line, statement lines) | 2 |
| `over{}` | overrides typed on the variance grid | 1 |
| `notes{}` | meeting notes | 1 |
| `ln{}`, `nl{}` | line notes / new lines | 1, 2 |
| `open{}`, `view`, `entry`, `sample` | screen state (which groups are open, which view, the month being entered) | — |

## Not stored in the study

The loaded data (sales, purchases, mortality, expenses, statements) — it belongs to the company and lives in the Data tab; a study only **reads** it when it is built from history and when actuals are taken from it. `vero_fs_versions` (named versions) becomes the `fs_versions` table in F9. `vero_fs_snmin`, `vero_fs_theme`, `vero_fs_company` are screen settings, not study inputs.

## Review rule for every phase

Before a step is called done: open its V8 screen, list every field, tick each against this inventory and against the sample document; a field with no place in the document is a defect, not a simplification. Where this inventory says "name, class, …" for a row whose exact V8 keys were not needed in F0 (`cap`, `loans`, `eq`), the exact keys are read from the V8 sample and screen at the start of that phase and written back here.


---
## Changes made in phase F1

- **Clear planning data** (V8's button that wipes the plan) is replaced by study-level **Duplicate** and **Delete** on the list, and by **Rebuild from data** inside steps 1 and 2 (it asks first).
- **`basis[]`** lines are now bilingual (`{en, ar}`); older plain-text lines still display.
- Everything V8 let you type in Assumptions and Purchase Plan is still typable: pen capacity, customer and supplier days, per type (in the plan, purchase weight, cycle), the three yearly price changes, the scenario table (Low/High; Base is fixed at 0 as in V8), head and price per month, opening herd (head, weight, months fed, cost, extra batches).
- The feeding phases of a type re-fit when its cycle changes (methodology #71); they are edited in step 4 (phase F2).

---
## Changes made in phase F2

Everything V8 let you type in Feed Stock and Feeding & Health is still typable and lands in the `plan` document under the same V8 keys:

| Step | V8 field | Key in `plan` |
|---|---|---|
| 3 | Feed item name, unit of measure, ration unit, ration units in one stock unit | `feed.items[i].name / uom / rUom / conv` |
| 3 | Opening stock quantity and value (cost per unit is worked out) | `feed.items[i].openQty / openValue` |
| 3 | Coverage days, minimum purchase quantity | `feed.items[i].cover / moq` |
| 3 | Forecast purchase price per unit, by month ("…" copies to the right) | `feed.items[i].prices{ym}` |
| 3 | Add / remove a feed item | `feed.items[]`, `feed.nid`, `feed.cleared` |
| 4 | Per phase: months (0–24), daily gain, quantity of each item per head per day | `types[i].phases[j].m / adg / ration{id}` |
| 4 | Add a phase (up to 4, copies the last) / remove a phase (at least 1) | `types[i].phases[]`, `types[i].pbase[]` |
| 4 | Vaccination, medicine, mortality (0–100), when the deaths happen | `types[i].vacc / med / mort / mortWhen` |

- Typing the unit of measure resets the ration unit and the conversion (ton = kg and 1,000; any other unit = 1) unless the user typed them; this is kept in `feed.items[i].rCustom`.
- Any edit of a phase also updates the type's `pbase`, so the next cycle fit starts from what the user typed (as in V8).
- Nothing on these two pages is calculated in the browser: the stock, purchases, costs, chips and the weight gained come from the server (`planCalc` with `parts`).

---
## Changes made in phase F3

Steps 5 (Herd Flow) and 7 (Sales & Cost of Sales) are results pages: V8 has nothing to type there, and nothing is lost. Step 6 (Selling Prices) holds every field V8 has:

| Step | V8 field | Key in `plan` |
|---|---|---|
| 6 | Sale price change per year, from the second year (all types) | `growth.sell` |
| 6 | Sale price per kg of any month, per active cattle type (a blank month uses the worked-out price, shown in grey) | `types[i].sells.ppk{ym}` |
| 6 | "Set the first 12 months to" a price, then Apply | writes `types[i].sells.ppk{ym}` for the first 12 months of that type |

- A price of 0 or a cleared box means "use the worked-out price" (same as V8).
- The grey price in each box comes from the server (`calc.types[i].sellEff`); the browser calculates nothing.
- Steps 5 and 7 ask the server for their own figures only (`planCalc` with `parts: ['flow']` and `parts: ['sales']`).

---
## Changes made in phase F4

Steps 8, 9 and 10 write to the second stored document of the study, the finance document (`fin`). Every V8 field of these three pages is kept:

| Step | V8 field | Key in `fin` |
|---|---|---|
| 8 | On-cost on salaries (%), yearly salary increase (%), month the increase takes effect | `sal.oncost / raise / raiseMonth` |
| 8 | Position: cost centre, title, people today, monthly salary | `man[i].cc / title / head / sal` |
| 8 | New hires by month (blank or 0 removes the month) | `man[i].hire{ym}` |
| 9 | Yearly cost increase (%) | `infl` |
| 9 | Expense line: type, category, name | `exp[i].etype / cat / name` |
| 9 | Method (fixed per month, % of sales, per head sold, one-time) and amount | `exp[i].method / amt` |
| 9 | One-time: month paid, months it is spread over | `exp[i].ym / n` |
| 9 | Payment terms (monthly, quarterly / semi-annual / annual in advance, customized) and the customized schedule (share, days) | `exp[i].terms / custom[{p,d}]` |
| 10 | Asset: name, class, month bought, cost, life in years | `cap[i].name / cls / ym / cost / life` |
| 10 | Depreciation (straight line / none), salvage % | `cap[i].method / salv` |
| 10 | Sold in (month) and proceeds | `cap[i].disp / proceeds` |
| 10 | Payment terms: cash, customized (share, days), installments (down payment, number, every, interest) | `cap[i].terms / custom / inst{down,n,iv,int}` |
| 10 | Against a loan: own-funds %, interest, months, grace months, repayment method | `cap[i].eqPct / loan{rate,months,grace,method}` |

- Land is never depreciated: choosing it sets depreciation to none and salvage to 0 and locks those boxes.
- Advance payment terms are offered to a fixed monthly amount only; changing the method resets them to monthly.
- The down payment and the customized shares are kept as fractions (0.2 = 20%) as in V8; the screen shows and takes percents.
- The loan itself (its instalments and interest) is built in phase F5; here the asset is paid in full in cash, and the screen says so.
- Starting figures come from the company's expenses file the first time the study opens (`FsFinSeedService`); "Rebuild from data" replaces everything typed in the finance document.
- Nothing on these pages is calculated in the browser: pay, expenses, assets and every total come from the server (`finCalc` with `parts: ['man']`, `['exp']` or `['cap']`).

---
## Changes made in phase F5

Steps 11 and 12 use the same finance document (`fin`). Every V8 field of the opening-balance and funding pages is kept:

| Step | V8 field | Key in `fin` |
|---|---|---|
| 11 | Cash, inventory (medicine, spares, materials) | `ob.cash`, `ob.inv` |
| 11 | Trade receivables, withholding and VAT receivable, prepaid (+ settlement schedule) | `ob.items.{recv,whtRecv,vatRecv,prepaid}.amt / s` |
| 11 | Suppliers (operating, fixed assets), expenses payable, salary tax, insurance, net salaries, VAT, withholding, income tax owed (+ schedule) | `ob.items.{supPay,expPay,faPay,salaryTax,siPay,netPay,vatPay,whtPay,citPay}.amt / s` |
| 11 | Extra rows: other current assets, other non-current assets, other current liabilities, other equity items | `ob.free.{oca,onc,ocl,eq}[{id,label,amt,s}]` |
| 11 | Fixed assets you own: name, category, cost, depreciation to date, remaining months, monthly depreciation (blank = auto) | `ob.fa[{id,name,cat,gross,acc,rem,dep}]` |
| 11 | Existing loans: name, balance, yearly rate (fraction), installment, interval, next month, includes interest, interest owed | `ob.loans[{id,name,bal,rate,inst,iv,next,incl,acc}]` |
| 11 | Paid-up capital, legal reserve, retained earnings | `ob.eq.{paid,legal,re}` |
| 11 | Facility already used | `fac.open` |
| 11 | Confirmed opening balance | `ob.ok` |
| 11 | New loans: name, amount, month drawn, rate %, months, grace, method | `loans[{name,amount,start,rate,months,grace,method}]` |
| 11 | Facility: limit, rate %, minimum cash | `fac.{limit,rate,minCash}` |
| 11 | Capital in / dividends out | `eq[{ym,amt}]` |
| 11 | Tax rate %, payment month | `tax.{rate,payMonth}` |
| 11 | Settlement schedule (one / equal / % and days / month by month) | `…s = {mode, m, n, rows[{p,d}], a{ym:amt}}` |
| 12 | Nothing is typed | |

- Rates of existing loans are kept as fractions (0.18 = 18%) as in V8; new-loan and facility rates as percents; the screen takes percents everywhere.
- Herd stock and feed stock are read from the plan and cannot be typed.

---
## Changes made in phase F6

Step 13 has no input of its own. Everything it shows comes from the plan (step 1 scenario changes: sale price, purchase price, feed, daily gain, mortality for Low / Base / High, pen capacity, the selected scenario in the study bar) and the finance document (steps 8–12). Nothing V8 lets you type is lost: the scenario table of step 1 stays where it was.

---
## Changes made in phase F7

The Variance page has its own document (`var`). Every V8 field is kept:

| Page | V8 field | Key in `var` |
|---|---|---|
| 1 | Open / closed totals of the grids | `open{id: true}` |
| 1 | By month / By year | `view` (`month` or `year`) |
| 1 | Note on a line and month; line and month chosen for the next note | `ln{"line|month": text}`, `nl{id, ym}` |
| 2 | Month to enter | `entry` |
| 2 | Herd by cattle type: head, kg and EGP bought and sold, head died | `a2["h",type,field]{month: n}` (fields `bh bkg be sh skg se d`) |
| 2 | Feed bought by item: quantity and cost | `a2["f",itemId,"q"/"e"]` |
| 2 | Cost of sales: cattle cost of the head sold, feed, medicine and vaccination, mortality loss | `a2["c","cPur"/"feed"/"med"/"mloss"]` |
| 2 | Salaries: Operations, Sales & Marketing, General | `a2["s",costCentre]` |
| 2 | Expense lines by type / category / name | `a2["x","Type|Category|Name"]` |
| 2 | Below EBITDA: depreciation, other income, finance cost, income tax | `a2["t","dep"/"oth"/"fin"/"tax"]` |
| 2 | Sample actual figures loaded | `over{line:{month:n}}`, `sample`, `month` |
| 3 | Month to analyse | `month` |
| 3 | Note for the meeting (per month) | `notes{month: text}` |

- Keys of `a2` are the JSON of the path, as V8 wrote them, so a V8 file can be read as it is. Notes are trimmed and limited to 4,000 characters.
- Typing a figure turns the "sample" warning off. "Clear all typed figures" removes `a2` and `over`.
- Not here until F9: V8's Excel template, upload and download for the variance.

---
## F8 — Sharing (share-link choices)
| Choice | Value |
|---|---|
| Link type | Live only (frozen links wait for named versions, F9) |
| Parts a link can include | Forecast (steps 1–7), Financial Planning (steps 8–13), Variance — default Forecast + Financial Planning |
| Printing | Off unless the owner ticks it (a courtesy switch, not a lock) |
| Label | Free text, up to 100 characters |
| Last valid day | Default today + 30 days; not in the past; at most `config('fs.share_max_days')` (365) days |
| Active links per study | 50 |
| Who can create / list / delete | Super Admin, Company Admin, users with `edit financial_studies` |
| Failure page | One identical message (HTTP 410) for wrong, expired, deleted or orphaned links |

---
## F9 — Excel and Board pack (choices)
| Choice | Value |
|---|---|
| Named versions / frozen links | Not built (your decision); `fs_versions` not created |
| Template | Sheet "Data" (Section, Item, Field, Unit, months as text) + bilingual "Instructions" |
| Upload limits | 2 MB, 3,000 rows, columns to CZ; Xlsx/Xls/Csv |
| Language | `?lang=en|ar`, anything else English; Arabic sheets right-to-left |
| Permissions | Downloads: view; upload: edit; share links: none |
| Not ported | V8 "Line" monthly template; plan-file save/load |
