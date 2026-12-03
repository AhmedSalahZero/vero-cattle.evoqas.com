# 📌 METHODOLOGY AND LOGIC REFERENCE

Two business rules were added in Stage 1 of Financial Studio. Both are *access rules*, not accounting maths.

| # | Reference Name | Owner |
|---|---|---|
| **54** | `ProductAccessAndLanding` | `ProductAccessService` · `EnsureProductAccess` · `LauncherController` |
| **55** | `ApDataSourceSwitch` | `ApDataSourceService` · `AnalysisController` |

---

# #54 — `ProductAccessAndLanding`

**Business question:** Which products may this company use today, where should each user land after login, and how do we keep the company's overall validity (the login gate) in step with its products?

## Formulas

A product row $p$ is **active on day $D$** when:

$$\text{active}(p, D) = \text{on}(p) \;\wedge\; \big(S_p = \varnothing \vee D \ge S_p\big) \;\wedge\; \big(E_p = \varnothing \vee D \le E_p\big)$$

The products a company may use on day $D$:

$$\text{Products}(C, D) = \{\, p \in \text{rows}(C) : \text{active}(p, D) \,\} \qquad\text{(or } \{\text{ERP}\}\text{ if } \text{rows}(C)=\varnothing\text{)}$$

The company's overall validity, kept on the company record for the login gate. Let $R$ be the switched-on rows:

$$E_C = \begin{cases} \text{yesterday} & R = \varnothing \\ \varnothing \;(\text{never}) & \exists\, p\in R : E_p = \varnothing \\ \max_{p \in R} E_p & \text{otherwise} \end{cases}
\qquad
S_C = \begin{cases} \varnothing & R = \varnothing \,\vee\, \exists\, p\in R : S_p = \varnothing \\ \min_{p \in R} S_p & \text{otherwise} \end{cases}$$

Landing after login:

$$\text{Landing}(U, C) = \begin{cases} \text{companies list} & U \text{ is Super Admin and has not entered a company} \\ \text{home}(p) & |\text{Products}(C,\text{today})| = 1,\; \text{Products} = \{p\} \\ \text{launcher} & \text{otherwise (two or more, or none)} \end{cases}$$

## Variables

| Symbol | Meaning | Source |
|---|---|---|
| $p$ | One product subscription row (`cattle_erp` or `cattle_ap`) | `company_products` |
| $\text{on}(p)$ | The manual on/off switch | `is_active` |
| $S_p, E_p$ | Start / end date of that product ($\varnothing$ = no limit) | `starts_at`, `ends_at` |
| $D$ | The day being checked (today unless told otherwise) | Server clock |
| $C$ | The company | User's company, or the company a Super Admin "entered" |
| $E_C, S_C$ | Company-level validity, read by the login gate | `companies.subscription_ends_at / starts_at` |

## Step-by-step

1. **Input** — company, user, day.
2. **Processing**
   1. Find the company: normal user → own company; Super Admin → the company entered in the session.
   2. Read its product rows. No rows at all → it is an old company: grant the ERP only (nothing changes for it).
   3. Keep rows that are *active on the day* (formula above).
   4. Pages: ERP pages need `cattle_erp`; Analysis & Planning pages need `cattle_ap`. Shared pages (launcher, profile, language/theme, companies, users) are open to everyone logged in.
   5. On saving products: write **both** rows every time, then recompute $S_C, E_C$.
3. **Output** — list of products, the landing page name, or "refused" (page → redirected to the launcher with a message; save/delete → 403).

## Assumptions

- Exactly two products exist today: `cattle_erp`, `cattle_ap`. A third is added by adding its name to the list and its home page.
- Dates are whole calendar days; the end date is **inclusive** (last valid day).
- One company → many users; products belong to the company, never to a single user.
- Only the Super Admin sets products and dates. A company admin cannot extend or add a product.

## Why chosen

- **One row per product** lets each product have its own dates and switch, and lets new products be added without changing the company table.
- **Mirroring the overall validity to the company record** means the existing login gate and its tests keep working untouched: a company can log in while *any* of its products is valid.
- **Fail-closed ERP guard** — every page is treated as an ERP page unless it is on the short shared list. A page added in future is protected automatically.

## Edge cases

| Case | Handling |
|---|---|
| Old company with no rows | Keeps the ERP exactly as before (migration also gives it an ERP row with its old dates) |
| User with no company | Treated like an old company (ERP rule only) |
| Super Admin who has not entered a company | Not restricted on ERP pages (as before); sent to the companies list for Analysis & Planning |
| Ends today | Still active (end date inclusive) |
| Starts tomorrow | Not active yet; if it is the only product the user sees an empty launcher with a clear message |
| All products switched off | Company validity ends yesterday → login blocked |
| One product ended, other valid | Can log in; lands in the valid product |
| Unknown product name | Never granted |
| Switching between ERP and Analysis shells | Full page load (never drawn inside the other shell) |

## Pseudocode

```
activeProducts(company, day):
    if company is null:            return [ERP]
    rows = company.productRows
    if rows is empty:              return [ERP]          # old company
    return [ r.product for r in rows
             if r.on and (r.start is null or day >= r.start)
                     and (r.end   is null or day <= r.end) ]

landing(user, company):
    if user.isSuperAdmin and company is null: return "companies list"
    active = activeProducts(company, today)
    if len(active) == 1: return home(active[0])
    return "launcher"

syncCompanyDates(company):
    R = rows where on
    if R is empty:                     start = null; end = yesterday
    else:
        start = null if any r.start is null else min(r.start)
        end   = null if any r.end   is null else max(r.end)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `ProductAccessAndLanding`

---

# #55 — `ApDataSourceSwitch`

**Business question:** Where does Cattle Analysis & Planning get its numbers — from Excel uploads, or directly from the Cattle ERP — and from which day?

## Formulas

$$\text{source}(D) = \begin{cases} \text{ERP} & \text{setting}=\text{ERP} \;\wedge\; T \neq \varnothing \;\wedge\; \text{ERPactive} \;\wedge\; D \ge T \\ \text{Excel} & \text{otherwise} \end{cases}$$

## Variables

| Symbol | Meaning | Source |
|---|---|---|
| $D$ | The calendar date whose data is being read | The analysis |
| $T$ | The day Analysis & Planning starts reading the ERP | `ap_settings.erp_start_date` |
| setting | `excel` (default) or `erp` | `ap_settings.data_source` |
| ERPactive | The company has a valid Cattle ERP subscription **today** | `ProductAccessService` |

## Step-by-step

1. **Input** — company, the admin making the change, chosen source, start date.
2. **Processing (saving)**
   1. Source must be `excel` or `erp`.
   2. If `erp`: the company must have an active ERP subscription **and** a start date.
   3. If `excel`: the start date is cleared.
   4. Save one row per company, with who changed it.
3. **Processing (reading)** — apply the formula above for each date.
4. **Output** — the saved setting, or the source for a date.

## Assumptions

- Nothing is ever deleted when the setting changes. Excel data before $T$ stays; ERP data from $T$ stays.
- Changing $T$ later is allowed; it changes which source is read for the dates in between, never what has already been stored.
- If the ERP subscription lapses, Analysis & Planning reads Excel again, but the saved choice and date are kept, so renewing the ERP restores the ERP reading.

## Why chosen

It matches how companies actually grow: they start with Analysis & Planning on Excel, and a year later subscribe to the ERP and switch on a chosen day, keeping their full history.

## Edge cases

| Case | Handling |
|---|---|
| Company never chose | Excel (nothing written to the database) |
| ERP chosen without ERP subscription | Refused with a clear message |
| ERP chosen without a start date | Refused |
| Date exactly on $T$ | ERP |
| Day before $T$ | Excel |
| ERP subscription lapses | Falls back to Excel; saved choice kept |
| Unknown source name | Refused |
| Two companies | Fully independent |
| Saved twice | Still exactly one row per company |

## Pseudocode

```
sourceForDate(company, D):
    s = setting(company)                      # default: excel
    if s.source == "erp" and s.start is not null and erpActive(company):
        return "erp" if D >= s.start else "excel"
    return "excel"

save(company, user, source, start):
    require source in {excel, erp}
    if source == "erp":
        require erpActive(company)
        require start is not null
    store(source, start if source == "erp" else null, updated_by = user)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `ApDataSourceSwitch`
