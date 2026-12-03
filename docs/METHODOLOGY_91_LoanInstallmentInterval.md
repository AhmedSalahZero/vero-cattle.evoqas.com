# 📌 METHODOLOGY AND LOGIC REFERENCE
**Reference Name:** LoanInstallmentInterval (#91)

## Formulas
- Monthly interest (paid every month): $I_t = B_{t-1}\cdot r/12$
- Interval in months: $iv \in \{1,3,6,12\}$ (monthly, quarterly, semi-annual, annual); effective $iv = \min(iv, S)$
- Installments: $n=\max(1,\lfloor S/iv\rfloor)$, where $S$ = repayment span (months after grace)
- Equal principal: $P_j = A/n$ (last installment clears the balance)
- Annuity: $r_p = (r/12)\cdot iv$; $PMT = A\cdot r_p/(1-(1+r_p)^{-n})$; $P_j = PMT - B\cdot r_p$

## Variables
| Symbol | Meaning |
|---|---|
| A | Loan amount drawn |
| r | Annual interest rate |
| B | Outstanding balance |
| S | Repayment months (term − grace) |
| iv | Installment interval (months) |
| n | Number of installments |
| k | Months since repayment start (i − (start+1+grace)) |

## Steps
1. Input: amount, rate, term, grace, method (equal/annuity), interval.
2. Processing: accrue and pay interest monthly; on months where (k+1) mod iv = 0 and installment number ≤ n, pay principal; last installment clears balance.
3. Output: monthly interest, principal and closing-balance schedules.

## Assumptions
Interest is paid monthly even when principal is paid less often. Grace period has interest only. Legacy method "bullet" is mapped to "equal"; missing/invalid interval is monthly.

## Why chosen
Real bank loans have installment intervals; it removes the gap where only monthly repayment was possible and avoids the unrealistic Bullet option.

## Edge cases
Interval longer than span → one payment at span end. Zero span → no installments. Last installment absorbs rounding. Invalid method → equal.

## Pseudocode
```
iv = min(IV[loan.iv], span); n = max(1, span div iv)
for each month: pay interest = balance*r/12
  if k>=0 and (k+1)%iv==0 and (k+1)/iv<=n:
     j=(k+1)/iv; principal = (j==n) ? balance : (equal ? A/n : pmt - balance*r*iv/12)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: LoanInstallmentInterval
