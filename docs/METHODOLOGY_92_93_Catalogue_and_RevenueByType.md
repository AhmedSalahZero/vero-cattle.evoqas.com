# 📌 METHODOLOGY AND LOGIC REFERENCE

## #92 SavedCattleTypeAndFeedCatalogue
**Rule:** The list offered when adding a cattle type = uploaded-data types ∪ every `types[].name` in the saved plan of any study of the company. Feed (stock) items = `feed.items[]` of those plans, one per name (case-insensitive), newest study first, placeholder "New feed item" skipped. Picking a known feed name copies uom, rUom, conv, cover, moq when the new item still has default units and no opening stock.
**Variables:** company_id (server only). **Edge cases:** other companies never read; blank names skipped; no study → only uploaded types.
**Pseudocode:** `for plan in plans(company) newest first: add names not yet seen`
Logic Reference saved. You can reuse this exact methodology by asking me to reference: SavedCattleTypeAndFeedCatalogue

## #93 RevenueByCattleType
**Formula:** revenue_type[m] = Σ over batches of that type sold in month m of (head × weight × price × scenario factor); Σ_type revenue_type[m] = Revenue[m].
**Steps:** the plan engine accumulates revenue per type when a batch is sold; the statements engine returns `revTypes`; the Income Statement shows one indented sub row per type directly under Revenue (by month, year and total); the Excel export mirrors them.
**Edge cases:** types with no sale in the plan do not appear; batches sold after the plan add nothing; bcmath throughout.
Logic Reference saved. You can reuse this exact methodology by asking me to reference: RevenueByCattleType
