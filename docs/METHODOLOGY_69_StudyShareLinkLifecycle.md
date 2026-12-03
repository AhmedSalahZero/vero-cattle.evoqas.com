# Methodology reference — phase F8 (Sharing)

Code: `FsShareService` (the life of a link), `SharedStudyController` (what the viewer can reach), `SharedViewHeaders` (privacy headers), table `fs_share_links`. No financial figure is calculated here: the viewer receives the same figures the owner's services already produce, read from the saved study. Checked by `FsShareServiceTest` (30), `SharedStudyControllerTest` (19), `AnalysisStudyShareControllerTest` (10) and `analysisStudyShare.test.js` (31).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #69 `StudyShareLinkLifecycle`
**Reference Name:** StudyShareLinkLifecycle

### What it answers
How does the owner of a study give an investor or a bank a **read-only, time-limited, deletable** view of it — without giving them an account — and how is it guaranteed that the viewer can read only what was shared and can change nothing?

### Formulas
Token and lookup (the address carries the token; the database keeps only its fingerprint):

$$token\in\{A\!-\!Z,a\!-\!z,0\!-\!9\}^{48}\ \text{(random)},\qquad h=\mathrm{SHA256}(token),\qquad \text{lookup by } h$$

Number of possible tokens: $62^{48}\approx 2^{285}$ — a guess is not feasible.

Expiry. The owner picks a day $d$; $t_0$ is today, $M$ the maximum number of days (setting `fs.share_max_days`, 365 by default), and no day gives the default $d=t_0+30$:

$$t_0\le d\le t_0+M,\qquad expires\_at=\text{the last second of day }d$$

Status of a link $\ell$ at time $t$:

$$status(\ell,t)=\begin{cases}\text{deleted}&revoked\_at\ne\varnothing\\ \text{expired}&t>expires\_at\\ \text{active}&\text{otherwise}\end{cases}$$

A link can be used only if it is active **and** its study still exists:

$$\text{usable}(\ell,t)=status(\ell,t)=\text{active}\ \wedge\ study(\ell)\ne\varnothing$$

What a viewer may reach: with the link's sections $\Sigma\subseteq\{fc,fp,var\}$ (Forecast = steps 1–7, Financial Planning = steps 8–13, Variance):

$$\text{allowed}(\ell,x)=usable(\ell)\ \wedge\ section(x)\in\Sigma$$

Views: $views\leftarrow views+1$ and $last\_viewed\leftarrow t$ on every successful open of the page.

Limit: at most 50 **active** links per study.

### Variables
| Symbol | Meaning |
|---|---|
| $token$ | the secret in the address (48 characters, shown to the owner, never stored in clear) |
| $h$ | its SHA-256 fingerprint, the only form in the lookup column |
| $d,\ expires\_at$ | the last valid day chosen by the owner, and the last second of it |
| $M$ | the longest a link may last, in days (setting) |
| $\Sigma$ | the parts of the study the link includes: `fc`, `fp`, `var` |
| `allow_print` | whether the viewer page offers printing (default off) |
| `mode` | `live` — the viewer always sees the study as it is now |

### Step by step
**Create** (owner with the right to edit)
1. **Input:** study (of the owner's company), label, last day, parts, print yes/no.
2. **Processing:** tidy the label (max 100 characters); check the day (not past, not beyond $M$; no day = 30 days); keep only known parts in a fixed order (none left → refused; no choice = Forecast + Financial Planning, Variance off); lock the study row and count active links (50 → refused); make the token; store $h$, an encrypted copy of the token (so the owner can copy the link again later), the choices, the creator and `mode = live`.
3. **Output:** the link record and the clear address once; the list shows it again only while the link is active.

**Delete** — set `revoked_at`; the row stays (dates and views remain traceable). Deleting twice changes nothing. A link of another study or company is never found.

**Open** (anyone with the address, no login)
1. **Input:** the token from the address.
2. **Processing:** $h=\mathrm{SHA256}(token)$ → find the link → $usable$? If not: the plain "expired or removed" page, status 410, **the same for a wrong token, an expired one, a deleted one and a study that is gone**. If yes: count the view and send the page with only the study's name, period and scenario, the allowed parts, the print flag and the last day.
3. **Output:** the page reads its figures through GET addresses only; each address checks $\text{allowed}(\ell,x)$ again (403 for a part the link does not include) and calculates from the **saved** study, ignoring any document a viewer might send.

### Assumptions
- Live links: the viewer sees later changes the owner makes. (Frozen snapshots wait for named versions, F9; the `mode` and `version_id` columns are ready.)
- The last day counts in full: a link made to expire on the 5th works until 23:59:59 of the 5th, in the server's time zone.
- A study that is archived keeps working links; deleting the study deletes its links.
- Printing is a courtesy switch: when off, the print button is hidden and a printed page carries only a note. What is on the screen can still be copied.
- Who may create, list and delete links: Super Admin, Company Admin and users with `edit financial_studies`. The list needs the same right as creating, because an address is a secret.

### Why chosen
A long random token plus a fingerprint lookup means a stolen copy of the database does not hand out working links. One answer for every failure means an outsider cannot learn whether an address ever existed. Keeping the viewer to GET addresses that read the saved study makes "read-only" a property of the routes, not of the screen: even a hand-typed address cannot save, calculate on a forged document, or reach a part that was not shared.

### Edge cases
- Day in the past, beyond the maximum, not a real date (30 Feb), or text → refused with the field named; nothing is created.
- No part chosen, or only unknown parts → refused.
- 51st active link → refused; deleted and expired links do not count.
- Token empty or longer than 200 characters → the same plain page, no database lookup of consequence.
- The application key was changed → old links still work (they are found by fingerprint); the owner's list shows them without an address and the owner makes a new one.
- A study never opened by its owner → the viewer sees a plan built in memory from the history; **nothing is saved** by a viewer.
- A link deleted or expired while the viewer's page is open → the next figure request answers 410 and the page turns into the same plain message.
- The company's history lists, the company name and the owner's other studies are never sent.

### Pseudocode
```
create(study, user, choices):
    label    = tidy(choices.label)              # <= 100
    day      = choices.day or today + 30
    require today <= day <= today + M ; expires_at = endOfDay(day)
    parts    = known(choices.parts) in order(fc, fp, var) ; default [fc, fp] ; require not empty
    lock study ; require countActive(study) < 50
    token = random(48) ; store(sha256(token), encrypt(token), label, parts, print, expires_at, user, mode = live)

open(token):
    link = find by sha256(token)
    if link is null or link.revoked or now > link.expires_at or study is gone:  return gone(410)
    views += 1 ; last_viewed = now
    return page(study.name, period, scenario, link.parts, link.print, link.expires_at)

figures(token, part):                            # GET only
    link = usable(token) or return gone(410)
    if part.section not in link.parts:  return refuse(403)
    return calculate(saved study documents)      # never from anything the viewer sends
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: StudyShareLinkLifecycle
