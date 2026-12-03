# 📌 METHODOLOGY AND LOGIC REFERENCE
**Reference Name:** CattleTypeCarryOver (#92)

**Formulas:** none (data rule). Source = plan document with the latest `updated_at` among the company's studies.
**Variables:** company_id (server-side only); source plan types[], feed{}.
**Steps:** 1) New study has no plan and company has no sales history → blank plan. 2) Find the company's most recently changed plan. 3) Copy each cattle type (name, weights, prices, phases, vaccination, medicine, mortality) and the feed items its rations use. 4) Clear monthly purchases, opening herd and per-type notes. 5) Add a note in "How the starting figures were worked out".
**Assumptions:** The latest study holds the company's current definitions. Companies with sales history keep the history-based seed.
**Why chosen:** Types are company knowledge; retyping them per study wastes time and causes inconsistency.
**Edge cases:** no earlier study → blank; other companies never read; types without a name skipped; a study with no types → nothing copied.
**Pseudocode:**
```
if no history: src = latest plan(company); if src.types: plan.types = clear_buys(src.types); plan.feed = src.feed
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: CattleTypeCarryOver
