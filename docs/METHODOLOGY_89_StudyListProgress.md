# METHODOLOGY 89 — StudyListProgress

📌 METHODOLOGY AND LOGIC REFERENCE
Reference Name: StudyListProgress

**Where:** `FsStudyService::list()` / `listExtras()` — shown on Financial Studies → list.
**What it does:** turns a study's saved inputs into (a) a 13-segment progress bar, (b) a Complete / In progress / Not started badge, (c) who created and who last changed it. It calculates no money.

## Variables
| Symbol | Meaning |
|---|---|
| P | the saved plan document (steps 1–7 inputs) |
| F | the saved finance document (steps 8–11 inputs) |
| active types | cattle types in P with `active = true` |
| bought | any head bought (any active type) or any opening head > 0 |
| priced | at least one active type has a sale price |

## Step-by-step
1. Input: the study and its saved documents (P, F).
2. Each of the 13 steps gets a state:
   - **done** (user entered it): Assumptions (capacity > 0 or a type is active) · Purchase Plan (bought) · Feed Stock (feed items exist) · Feeding & Health (an active type has phases) · Selling Prices (priced) · Manpower (positions exist) · Expenses (lines exist) · CAPEX (assets exist) · Opening Balance (confirmed).
   - **auto** (worked out from other steps, ready): Herd Flow (bought) · Sales & Cost of Sales (bought and priced) · Financial Statements and Summary (bought and the finance document exists).
   - **empty**: anything else.
3. Output: `done` = 13 − empty steps; badge = Complete (no empty step) · Not started (all empty) · In progress (otherwise).
4. Created = study creator and date. Modified = the later of the study and its documents, with the person who saved it.

## Assumptions
- A study with no capex, for example, shows that step as empty, so it reads "In progress" until something is entered there.
- Names shown are the user's `name` / `name_en` / `name_ar`, in the page language.

## Why chosen
The list must answer "is this study ready?" at a glance, from stored inputs only, so it can never disagree with the study itself.

## Edge cases
- No documents saved: Not started, Modified = created.
- Empty or damaged document: treated as empty, never an error.
- User deleted: name shows "—".

## Pseudocode
```
for step in 13 steps:
    if step is an input step:  state = entered(step) ? done : empty
    else:                      state = ready(step)   ? auto : empty
empty = count(state == empty)
badge = empty == 0 ? Complete : empty == 13 ? NotStarted : InProgress
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: StudyListProgress
