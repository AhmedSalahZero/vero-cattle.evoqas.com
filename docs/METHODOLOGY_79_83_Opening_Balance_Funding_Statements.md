# Methodology references — phase F5 (Opening Balance, Fundings and the Financial Statements)

Code: `FsStatementsEngine` (#79–#82), `FsFinSeedService::obFromStatements` (#83), shaped for the screens by `FsFinancePlanService`. All money is added with bcmath at scale 2 on values already rounded half up; rates, months and day counts are ordinary numbers. Every rule is the one V8 uses, and the engine matches V8's own code to the cent on the golden cases (`tests/fixtures/fin/stm.json`, `obseed.json`).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #79 `OpeningBalanceSettlement`
**Reference Name:** OpeningBalanceSettlement

### What it answers
What the farm owns and owes on the day before the plan starts, and when each balance turns into cash inside the plan.

### Formulas
- Assets $A_0=\text{cash}+\text{herd}+\text{feed}+\text{inventory}+\sum\text{current assets}+\sum NBV_k+\text{other non-current}$.
- Liabilities $L_0=\sum\text{current liabilities}+\text{facility used}+\sum(\text{loan balance}+\text{interest owed})$.
- Equity $E_0=\text{paid-up}+\text{legal}+\text{retained}+\text{other equity items}$; difference $D=A_0-L_0-E_0$.
- Fixed asset $k$: $NBV_k=\text{cost}-\text{depreciation to date}$; monthly depreciation $=\dfrac{NBV_k}{\text{remaining months}}$ unless typed; land has none.
- A settlement schedule gives shares $s_m$ per plan month with $\sum s_m\le 1$; settled in month $m$ $=\text{balance}\times s_m$; left on the sheet $=\text{balance}-\sum$ settled.
- Modes: *one* ($s=1$ in month $m_0$); *equal* ($s=1/n$ over $n$ months from $m_0$); *pct* (share $p_j$ falls in the month containing day $d_j$ after the opening date); *months* (typed amounts by month).
- Default schedule: *equal*, $n=3$ from the first month ($n=1$ for VAT, withholding and income tax owed).

### Variables
| Symbol | Meaning |
|---|---|
| $A_0,L_0,E_0,D$ | opening assets, liabilities, equity, difference |
| $s_m$ | share of a balance settled in plan month $m$ |
| $n,m_0,p_j,d_j$ | months, first month, shares and days of the schedule |

### Step by step
1. **Input:** the opening-balance block of the finance document, the herd cost to date and the feed stock from the plan.
2. **Processing:** add the lines; for each scheduled balance expand its schedule into months; trade receivables are also collected as the plan's own sales fall due; salary tax, insurance and net salaries owed are paid in the first month.
3. **Output:** totals, difference, settled amounts by month and year, amounts left, problems list.

### Assumptions
Herd and feed stock are read from the plan, never typed. A balance not settled inside the plan stays on the balance sheet.

### Why chosen
It is the V8 opening-balance page: the user states the balance sheet and says when each balance turns into cash.

### Edge cases
Remaining months 0 on a depreciating asset → problem `remMonths`; depreciation to date above cost → `accMore`; unnamed loan / asset / extra row → named problems; settled shares above 100% → the excess is left unsettled and the schedule is flagged; percentage schedule days past the plan → left on the sheet. The sheet cannot be confirmed with a difference or a problem.

### Pseudocode
```
A0 = cash+herd+feed+inv+Σca+Σnbv+onc ; L0 = Σcl+fac+Σ(loanBal+loanAcc) ; E0 = Σequity
D  = A0-L0-E0
for item in scheduled(items+free): spread(item.amt, schedule(item) or default) over plan months
left = amt - Σ spread
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: OpeningBalanceSettlement

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #80 `LoansAndFundingFacility`
**Reference Name:** LoansAndFundingFacility

### What it answers
Interest, repayments and balance of every loan (existing, new, or taken against an asset), and how much of the funding facility is drawn each month to keep cash above the minimum.

### Formulas
- New loan: drawn $P$ in month $m_0$; interest for month $t$ $=B_{t-1}\cdot r/12$ (starts the month after the draw); principal by method — *equal*: $P/n$ after grace; *annuity*: $\text{pmt}=P\dfrac{i}{1-(1+i)^{-n}}-\text{interest}$; *bullet*: $P$ at the end.
- Asset loan: $P=\text{cost}\times(1-\text{own funds \%})$.
- Existing loan: installment every interval from the next month; if the installment *includes* interest, principal $=\text{inst}-\text{interest}$ and cash paid $=\text{inst}$; otherwise cash $=\text{inst}+\text{interest}$; interest owed is carried until paid.
- Facility: need$_t=\max(0,\ \text{min cash}-\text{cash before facility}_t)$; draw $=\min(\text{need},\ \text{limit}-F_{t-1})$; repay $=\min(F_{t-1},\ \text{surplus})$; interest on $F_{t-1}$; gap $=\text{need}-\text{draw}$.

### Variables
$P$ amount, $r$ yearly rate, $n$ months, $B$ balance, $F$ facility used, $i=r/12$.

### Step by step
1. Build each loan schedule; 2. add loan cash to the plan's cash before the facility; 3. run the facility month by month; 4. add facility interest to finance cost.

### Assumptions
Interest is a monthly expense; cash leaves on installment dates. No limit → shortfall shown as a funding gap.

### Why chosen
Mirrors V8 (`obLoanSim`, `loanSched`, the auto-draw loop).

### Edge cases
Installment below interest → `instCover` problem; next month outside the plan → `nextMonth`; missing installment → `instNeeded`; loan already repaid / repaid after the plan / not repaid inside the schedule → state shown; grace ≥ months → repayment at the end only.

### Pseudocode
```
for t in months: int=B*r/12; prin=schedule(t); B-=prin ; cash+= -prin-intPaid
for t in months: need=max(0,min-cash); draw=min(need,limit-F); repay=min(F,max(0,cash-min)); F+=draw-repay
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: LoansAndFundingFacility

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #81 `IncomeTaxOnYearToDateProfit`
**Reference Name:** IncomeTaxOnYearToDateProfit

### What it answers
How much income tax the plan owes each month and when it is paid.

### Formulas
For calendar year $y$ and month $t$: $\text{tax}_t=\max(0,\ \tau\sum_{s\le t,\,s\in y}PBT_s)-\sum_{s<t,\,s\in y}\text{tax}_s$; it is paid in month $p$ of year $y+1$. Income tax owed at the opening date is paid by its own schedule.

### Variables
$\tau$ tax rate, $PBT$ profit before tax, $p$ payment month.

### Step by step
Accumulate year-to-date profit; tax to date $=\max(0,\tau\times YTD)$; the month's tax is the change from last month (negative if a later loss reverses it); add to taxes payable; pay in the chosen month next year.

### Assumptions
Year-to-date profit is never negative for tax purposes; no carried-forward losses between years.

### Why chosen
Same as V8; a loss month reverses earlier tax of the same year.

### Edge cases
Rate 0 → no tax; payment month beyond the plan → stays payable on the balance sheet; first year starts at the plan start.

### Pseudocode
```
ytd+=pbt ; due=max(0,rate*ytd) ; tax=due-taxedSoFar ; taxedSoFar=due ; payable[payMonth next year]+=...
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: IncomeTaxOnYearToDateProfit

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #82 `ThreeStatementsFromTheModel`
**Reference Name:** ThreeStatementsFromTheModel

### What it answers
The income statement, balance sheet and cash flow by month and by year, and the plan's key figures.

### Formulas
- $\text{Gross profit}=\text{Revenue}-\text{Cost of sales}$; $\text{EBITDA}=GP-\text{sales and marketing}-\text{general}$; $EBIT=EBITDA-\text{depreciation}$; $PBT=EBIT+\text{other}-\text{finance cost}$; $NI=PBT-\text{tax}$.
- Cash flow: operating (collected − suppliers − employees − other − interest − tax) + investing + financing; $\text{close}_t=\text{open}_t+\text{net}_t$.
- Balance sheet from the model's balances; check $=\text{assets}-\text{liabilities}-\text{equity}$, zero every month through the retained-earnings plug $re_0$ for any opening difference.
- By year: flows add up; balances take the year's last month; opening cash takes the year's first month.
- KPIs: revenue, EBITDA, NI (whole plan), closing cash and lowest month, peak funding need and its month, balanced yes/no.

### Variables
Model lines of steps 1–11.

### Step by step
Run the plan and the finance engines once; shape rows `{id, kind, months, years, total}`; the browser only names and displays them.

### Assumptions
Statements always balance; a difference on the opening sheet is carried in retained earnings and flagged.

### Why chosen
One source of truth; the V8 statements reproduced to the cent.

### Edge cases
Gross margin with zero revenue → blank; flow totals blank for percentage and opening/closing cash rows.

### Pseudocode
```
IS = fold(plan,fin) ; BS = balances(plan,fin,loans,facility,tax) ; CF = movements
check = assets - liabilities - equity ; byYear(flow=sum, balance=last, open=first)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: ThreeStatementsFromTheModel

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #83 `OpeningBalanceFromStatements`
**Reference Name:** OpeningBalanceFromStatements

### What it answers
Where the first opening balance comes from when the company has uploaded financial statements.

### Formulas
Take the latest month with a balance sheet; map accounts to opening lines (cash, receivables, prepaid, other assets, fixed assets by class, suppliers, accruals, taxes, loans, capital, reserve, retained); feed and medicine stock goes to `ob.inv`; retained earnings are the balancing figure so that $A_0=L_0+E_0$ with the plan's herd and feed stock included.

### Variables
Statement lines per account; $re$ = retained earnings.

### Step by step
Find last statement month → map lines → set `ob.*` → plug retained earnings → write basis notes ({en, ar}).

### Assumptions
Statements are posted in the Data tab; the user still reviews and confirms.

### Why chosen
Gives a sensible starting point without retyping, same as V8.

### Edge cases
No statements → returns false, button disabled and the page says so; the study document changed elsewhere → 409.

### Pseudocode
```
m = lastStatementMonth(company) ; if none: return false
ob = map(statements[m]) ; ob.eq.re += (assets0 - liab0 - eq0) ; basis += note
```

Two deliberate deviations from V8: feed-and-medicine stock from statements stays in `ob.inv`, and only edits to the opening balance un-confirm it (V8 un-confirms on any finance edit).

Logic Reference saved. You can reuse this exact methodology by asking me to reference: OpeningBalanceFromStatements
