<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsStatementsEngine — opening balance, loans, funding facility, tax and the three statements (phase F5)
//
//  The second half of V8's finRun. It takes the herd run, the pay / expense / asset figures of FsFinanceEngine (phase F4)
//  and the rest of the finance document: the opening balance sheet and how each balance settles, the loans you already
//  have, new loans and loans against assets, the funding facility, owners' money and tax.
//  It returns the income statement, the balance sheet and the cash flow by month (rounded to 2 decimals only at the end),
//  with the balance-sheet check, the debt, the funding need and the opening-balance report.
//
//  Money is added, multiplied and divided with bcmath (scale 10).
//
//  📌 METHODOLOGY REFERENCE: OpeningBalanceSettlement (#79), LoansAndFundingFacility (#80), IncomeTaxOnYearToDateProfit (#81), ThreeStatementsFromTheModel (#82)
// ══════════════════════════════════════════════════════════════════

class FsStatementsEngine
{
    private const SC  = 10;
    private const DPM = 30;

    public function __construct(private ?FsFinanceEngine $fin = null)
    {
        $this->fin ??= new FsFinanceEngine();
    }

    // ── bcmath helpers on number texts ───────────────────────────
    private static function b($x): string { return sprintf('%.' . self::SC . 'F', (float) $x); }
    private static function n($x): string { return self::b(FsFinModel::num($x)); }
    private static function add(string $a, string $b): string { return bcadd($a, $b, self::SC); }
    private static function sub(string $a, string $b): string { return bcsub($a, $b, self::SC); }
    private static function mul(string $a, string $b): string { return bcmul($a, $b, self::SC); }
    private static function div(string $a, string $b): string { return bccomp($b, '0', self::SC) === 0 ? '0' : bcdiv($a, $b, self::SC); }
    private static function gt(string $a, string $b): bool { return bccomp($a, $b, self::SC) > 0; }
    private static function lt(string $a, string $b): bool { return bccomp($a, $b, self::SC) < 0; }
    private static function min(string $a, string $b): string { return bccomp($a, $b, self::SC) <= 0 ? $a : $b; }
    private static function max(string $a, string $b): string { return bccomp($a, $b, self::SC) >= 0 ? $a : $b; }
    private static function neg(string $a): string { return self::sub('0', $a); }
    private static function abs(string $a): string { return self::lt($a, '0') ? self::neg($a) : $a; }
    private static function z(int $n): array { return array_fill(0, $n, '0'); }
    private static function r2(string $v): float { return FsPlanEngine::r2($v); }
    private static function r2s(array $a): array { return array_map(fn ($v) => self::r2($v), $a); }
    private static function sum(array $a): string { $t = '0'; foreach ($a as $v) { $t = self::add($t, $v); } return $t; }
    private const TINY = '0.000000001';

    /** 1 + rate / 12 power, with extra digits so a 60-month annuity stays exact to the cent. */
    private static function annuityPmt(string $amt, string $r, int $n): string
    {
        $one = '1';
        $f = bcpow(bcadd($one, $r, 24), (string) $n, 24);                    // (1 + r)^n
        $den = bcsub('1', bcdiv('1', $f, 24), 24);                           // 1 - (1 + r)^-n
        return bcdiv(bcmul($amt, $r, 24), $den, self::SC);
    }

    private function dateAfter(string $iso, int $days): string
    {
        return (new \DateTimeImmutable($iso . ' 00:00:00 UTC'))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    // ── opening-balance settlement schedules ─────────────────────

    private function itemOf(array $ob, string $ref): ?array
    {
        $s = explode('|', $ref);
        if ($s[0] === 'items') {
            return $ob['items'][$s[1]] ?? null;
        }
        foreach ($ob['free'][$s[1]] ?? [] as $r) {
            if ((int) ($r['id'] ?? 0) === (int) $s[2]) {
                return $r;
            }
        }

        return null;
    }

    public function defSched(array $ms, string $ref): array
    {
        $k = explode(':', (string) array_slice(explode('|', $ref), -1)[0])[0];

        return ['mode' => 'equal', 'm' => $ms[0], 'n' => in_array($k, ['vatPay', 'whtPay', 'citPay'], true) ? 1 : 3];
    }

    public function schedOf(array $ob, array $ms, string $ref): array
    {
        $it = $this->itemOf($ob, $ref);

        return is_array($it['s'] ?? null) ? $it['s'] : $this->defSched($ms, $ref);
    }

    /** V8 obDist: how an opening balance turns into cash month by month. */
    public function dist(array $ms, array $s, string $amt): array
    {
        $N = count($ms);
        $z = self::z($N);
        if (! self::gt($amt, '0')) {
            return $z;
        }
        $idx = fn ($ym): int => ($i = array_search($ym, $ms, true)) === false ? -1 : (int) $i;
        $mode = $s['mode'] ?? '';
        if ($mode === 'one') {
            $i = $idx($s['m'] ?? '');
            if ($i >= 0) {
                $z[$i] = $amt;
            }
        } elseif ($mode === 'equal') {
            $m = (string) ($s['m'] ?? '');
            $i = $idx($m);
            $n = max(1, FsPlanModel::round(FsFinModel::num($s['n'] ?? 1) ?: 1));
            if ($i < 0 && $m !== '' && $m < $ms[0]) {
                $i = 0;
            }
            if ($i >= 0) {
                for ($k = 0; $k < $n; $k++) {
                    if ($i + $k < $N) {
                        $z[$i + $k] = self::add($z[$i + $k], self::div($amt, (string) $n));
                    }
                }
            }
        } elseif ($mode === 'pct') {
            $base = $this->dateAfter($ms[0] . '-01', -1);
            foreach ((array) ($s['rows'] ?? []) as $x) {
                $ym = substr($this->dateAfter($base, max(0, FsPlanModel::round(FsFinModel::num($x['d'] ?? 0)))), 0, 7);
                $t = $idx($ym);
                if ($t < 0 && $ym < $ms[0]) {
                    $t = 0;
                }
                if ($t >= 0 && $t < $N) {
                    $z[$t] = self::add($z[$t], self::mul($amt, self::n($x['p'] ?? 0)));
                }
            }
        } elseif ($mode === 'months') {
            foreach ((array) ($s['a'] ?? []) as $k => $v) {
                $i = $idx((string) $k);
                if ($i >= 0) {
                    $z[$i] = self::add($z[$i], self::n($v));
                }
            }
        }

        return $z;
    }

    /** What is still unsettled after each month. */
    private static function remOf(array $arr, string $amt): array
    {
        $c = '0';

        return array_map(function ($v) use (&$c, $amt) {
            $c = self::add($c, $v);

            return self::max('0', self::sub($amt, $c));
        }, $arr);
    }

    // ── loans ────────────────────────────────────────────────────

    private static function miDiff(string $a, string $b): int
    {
        return ((int) substr($b, 0, 4) - (int) substr($a, 0, 4)) * 12 + ((int) substr($b, 5, 2) - (int) substr($a, 5, 2));
    }

    /** V8 obLoanSim: a loan you already have. */
    private function loanSim(array $L, array $ms, int $tot): array
    {
        $next = (string) ($L['next'] ?? '');
        $nxi = $next !== '' ? self::miDiff($ms[0], $next) : -1;
        $nx  = ($next !== '' && $nxi >= 0) ? $nxi : PHP_INT_MAX;
        $iv  = FsFinModel::FA_IV[$L['iv'] ?? ''] ?? 3;
        $r   = self::n($L['rate'] ?? 0);
        $inst = self::n($L['inst'] ?? 0);
        $S = ['beg' => self::z($tot), 'prin' => self::z($tot), 'end' => self::z($tot), 'ie' => self::z($tot), 'ip' => self::z($tot), 'accEnd' => self::z($tot), 'pay' => self::z($tot)];
        $bal = self::n($L['bal'] ?? 0);
        $acc = self::n($L['acc'] ?? 0);
        for ($j = 0; $j < $tot; $j++) {
            $S['beg'][$j] = $bal;
            $ie = self::div(self::mul($bal, $r), '12');
            $acc = self::add($acc, $ie);
            $S['ie'][$j] = $ie;
            $pr = '0';
            $ip = '0';
            if ($j >= $nx && ($j - $nx) % $iv === 0 && (self::gt($bal, self::TINY) || self::gt($acc, self::TINY))) {
                if (! empty($L['incl'])) {
                    $pay = self::min($inst, self::add($bal, $acc));
                    $ip  = self::min($acc, $pay);
                    $pr  = self::sub($pay, $ip);
                } else {
                    $pr = self::min($inst, $bal);
                    $ip = $acc;
                }
            }
            $bal = self::sub($bal, $pr);
            $acc = self::sub($acc, $ip);
            if (self::lt(self::abs($bal), self::TINY)) { $bal = '0'; }
            if (self::lt(self::abs($acc), self::TINY)) { $acc = '0'; }
            $S['prin'][$j] = $pr; $S['ip'][$j] = $ip; $S['pay'][$j] = self::add($pr, $ip); $S['end'][$j] = $bal; $S['accEnd'][$j] = $acc;
        }

        return $S;
    }

    private function loanRun(array $F, array $ms): array
    {
        $N = count($ms);
        $T = $N + 12;
        $R = ['rows' => [], 'beg' => self::z($N), 'prin' => self::z($N), 'end' => self::z($N), 'cur' => self::z($N), 'lt' => self::z($N), 'ie' => self::z($N),
            'ip' => self::z($N), 'accBeg' => self::z($N), 'accEnd' => self::z($N), 'cash' => self::z($N)];
        foreach ($F['ob']['loans'] as $L) {
            $S = $this->loanSim($L, $ms, $T);
            $c = self::z($N);
            for ($j = 0; $j < $N; $j++) {
                for ($k = 1; $k <= 12; $k++) {
                    $c[$j] = self::add($c[$j], $S['prin'][$j + $k]);
                }
            }
            $done = null;
            if (self::gt(self::n($L['bal'] ?? 0), '0')) {
                for ($j = 0; $j < $T; $j++) {
                    if (! self::gt($S['end'][$j], self::TINY) && ! self::gt($S['accEnd'][$j], self::TINY)) {
                        $done = $j;
                        break;
                    }
                }
            }
            $R['rows'][] = ['L' => $L, 'done' => $done, 'S' => $S, 'c' => $c];
            for ($j = 0; $j < $N; $j++) {
                $R['beg'][$j] = self::add($R['beg'][$j], $S['beg'][$j]);
                $R['prin'][$j] = self::add($R['prin'][$j], $S['prin'][$j]);
                $R['end'][$j] = self::add($R['end'][$j], $S['end'][$j]);
                $R['cur'][$j] = self::add($R['cur'][$j], self::min($S['end'][$j], $c[$j]));
                $R['ie'][$j] = self::add($R['ie'][$j], $S['ie'][$j]);
                $R['ip'][$j] = self::add($R['ip'][$j], $S['ip'][$j]);
                $R['accEnd'][$j] = self::add($R['accEnd'][$j], $S['accEnd'][$j]);
            }
        }
        $acc0 = '0';
        foreach ($F['ob']['loans'] as $L) {
            $acc0 = self::add($acc0, self::n($L['acc'] ?? 0));
        }
        for ($j = 0; $j < $N; $j++) {
            $R['lt'][$j] = self::sub($R['end'][$j], $R['cur'][$j]);
            $R['accBeg'][$j] = $j ? $R['accEnd'][$j - 1] : $acc0;
            $R['cash'][$j] = self::add($R['prin'][$j], $R['ip'][$j]);
        }

        return $R;
    }

    /**
     * V8 loanSched: a new loan, or a loan against an asset.
     *
     * 📌 METHODOLOGY REFERENCE: LoanInstallmentInterval
     * Interest runs every month on the balance and is paid monthly. The principal is repaid in instalments
     * that fall every `iv` months (1, 3, 6 or 12) after the grace months. The last instalment clears the balance.
     */
    private function loanSched(array $L, array $ms, int $T): array
    {
        $bal = self::z($T); $intr = self::z($T); $prin = self::z($T); $draw = self::z($T);
        $amt = self::n($L['amount'] ?? 0);
        $r = self::div(self::div(self::n($L['rate'] ?? 0), '100'), '12');
        $s = array_search((string) ($L['start'] ?? ''), $ms, true);
        $s = $s === false ? -1 : (int) $s;
        $grace = max(0, FsPlanModel::round(FsFinModel::num($L['grace'] ?? 0)));
        $months = max(0, FsPlanModel::round(FsFinModel::num($L['months'] ?? 0)));
        $iv = FsFinModel::FA_IV[$L['iv'] ?? 'm'] ?? 1;
        $span = $months > 0 ? max(1, $months - $grace) : 0;           // months over which the principal is repaid
        if ($span > 0) {
            $iv = min($iv, $span);                                      // an interval longer than the repayment time is one payment at its end
        }
        $n = $span > 0 ? max(1, intdiv($span, $iv)) : 0;               // number of instalments
        $first = $s + 1 + $grace;
        if ($s < 0 || $s >= $T || ! self::gt($amt, '0')) {
            return ['bal' => $bal, 'intr' => $intr, 'prin' => $prin, 'draw' => $draw];
        }
        // interest accrues for `iv` months on the balance before an instalment, so the period rate is r × iv
        $rp  = self::mul($r, (string) $iv);
        $pmt = ($n && self::gt($rp, '0')) ? self::annuityPmt($amt, $rp, $n) : ($n ? self::div($amt, (string) $n) : '0');
        $prev = '0';
        $method = $L['method'] ?? 'equal';
        for ($i = 0; $i < $T; $i++) {
            $d = $i === $s ? $amt : '0';
            $op = $prev;
            $intr[$i] = self::mul($op, $r);
            $draw[$i] = $d;
            $p = '0';
            $k = $i - $first;
            // an instalment falls at the end of each period of `iv` months, counted from the first repayment month
            if ($n > 0 && $k >= 0 && ($k + 1) % $iv === 0 && intdiv($k + 1, $iv) <= $n) {
                $j = intdiv($k + 1, $iv);
                if ($j === $n) {
                    $p = self::add($op, $d);
                } elseif ($method === 'annuity') {
                    $p = self::min(self::add($op, $d), self::sub($pmt, self::mul($op, $rp)));
                } else {
                    $p = self::min(self::add($op, $d), self::div($amt, (string) $n));
                }
            }
            $prin[$i] = $p;
            $bal[$i] = self::sub(self::add($op, $d), $p);
            $prev = $bal[$i];
        }

        return ['bal' => $bal, 'intr' => $intr, 'prin' => $prin, 'draw' => $draw];
    }

    // ── the opening balance sheet (V8 obCalcF) ───────────────────

    /** V8 openHerdCost: the cost of the opening herd that the plan can use (head entered and a known type). */
    public static function openHerdCost(array $P): string
    {
        $names = array_column($P['types'] ?? [], 'name');
        $t = '0';
        foreach ($P['open'] ?? [] as $o) {
            if (FsFinModel::num($o['head'] ?? 0) > 0 && in_array($o['type'] ?? null, $names, true)) {
                $t = self::add($t, self::n($o['cost'] ?? 0));
            }
        }

        return $t;
    }

    public function openingBalance(array $P, array $F): array
    {
        $ob = $F['ob'];
        $g  = fn (string $k): string => self::n($ob['items'][$k]['amt'] ?? 0);
        $sf = function (string $k) use ($ob): string {
            $t = '0';
            foreach ($ob['free'][$k] as $r) { $t = self::add($t, self::n($r['amt'] ?? 0)); }
            return $t;
        };
        $stock = self::openHerdCost($P);
        $feedStock = '0';
        foreach ($P['feed']['items'] ?? [] as $it) {
            $feedStock = self::add($feedStock, self::n($it['openValue'] ?? 0));
        }
        $O = ['cash' => self::n($ob['cash']), 'inv' => self::n($ob['inv']), 'stock' => $stock, 'feedStock' => $feedStock];
        $O['recv0'] = $g('recv'); $O['prepaid0'] = $g('prepaid');
        $O['oca0'] = self::add(self::add($g('whtRecv'), $g('vatRecv')), $sf('oca'));
        $O['onc'] = $sf('onc');
        $O['gross'] = array_fill_keys(FsFinModel::CLASSES, '0');
        $O['acc0'] = '0';
        foreach ($ob['fa'] as $r) {
            $cl = FsFinModel::lineOfCat((string) ($r['cat'] ?? ''));
            $O['gross'][$cl] = self::add($O['gross'][$cl], self::n($r['gross'] ?? 0));
            $O['acc0'] = self::add($O['acc0'], self::n($r['acc'] ?? 0));
        }
        $O['fa0'] = self::sub(self::sum($O['gross']), $O['acc0']);
        $O['ap0'] = self::add(self::add($g('supPay'), $g('expPay')), $g('faPay'));
        $O['accr0'] = self::add(self::add($g('salaryTax'), $g('siPay')), $g('netPay'));
        $O['cit0'] = $g('citPay');
        $O['ocl0'] = self::add(self::add($g('vatPay'), $g('whtPay')), $sf('ocl'));
        $O['loans0'] = '0'; $O['accInt0'] = '0';
        foreach ($ob['loans'] as $L) {
            $O['loans0'] = self::add($O['loans0'], self::n($L['bal'] ?? 0));
            $O['accInt0'] = self::add($O['accInt0'], self::n($L['acc'] ?? 0));
        }
        $O['fac0'] = self::max('0', self::n($F['fac']['open'] ?? 0));
        $O['assets0'] = self::sum([$O['cash'], $O['stock'], $O['feedStock'], $O['inv'], $O['recv0'], $O['prepaid0'], $O['oca0'], $O['fa0'], $O['onc']]);
        $O['liab0'] = self::sum([$O['ap0'], $O['accr0'], $O['cit0'], $O['ocl0'], $O['loans0'], $O['accInt0'], $O['fac0']]);
        $O['eqOther'] = $sf('eq');
        $O['eqT'] = self::sum([self::n($ob['eq']['paid']), self::n($ob['eq']['legal']), self::n($ob['eq']['re']), $O['eqOther']]);
        $O['diff'] = self::sub(self::sub($O['assets0'], $O['liab0']), $O['eqT']);

        return $O;
    }

    /** V8 obProblems, as codes the page turns into sentences. */
    public function problems(array $F, array $ms): array
    {
        $p = [];
        $o = $F['ob'];
        foreach ($o['loans'] as $L) {
            $nm = (string) ($L['name'] ?? '');
            if (trim($nm) === '') { $p[] = ['code' => 'loanName', 'name' => '']; }
            if (! (FsFinModel::num($L['bal'] ?? 0) > 0)) { continue; }
            if (! (FsFinModel::num($L['inst'] ?? 0) > 0)) { $p[] = ['code' => 'instNeeded', 'name' => $nm]; }
            $next = (string) ($L['next'] ?? '');
            if ($next === '' || self::miDiff($ms[0], $next) < 0) { $p[] = ['code' => 'nextMonth', 'name' => $nm, 'from' => $ms[0]]; }
            $iv = FsFinModel::FA_IV[$L['iv'] ?? ''] ?? 3;
            if (! empty($L['incl']) && FsFinModel::num($L['inst'] ?? 0) <= FsFinModel::num($L['bal'] ?? 0) * FsFinModel::num($L['rate'] ?? 0) * $iv / 12 && FsFinModel::num($L['rate'] ?? 0) > 0) {
                $p[] = ['code' => 'instCover', 'name' => $nm];
            }
        }
        foreach ($o['fa'] as $r) {
            $nm = (string) ($r['name'] ?? '');
            if (trim($nm) === '') { $p[] = ['code' => 'faName', 'name' => '']; }
            if (FsFinModel::num($r['acc'] ?? 0) > FsFinModel::num($r['gross'] ?? 0)) { $p[] = ['code' => 'accMore', 'name' => $nm]; }
            if (($r['cat'] ?? '') !== 'land' && FsFinModel::num($r['gross'] ?? 0) - FsFinModel::num($r['acc'] ?? 0) > 0 && ! (FsPlanModel::round(FsFinModel::num($r['rem'] ?? 0)) >= 1) && bccomp(FsFinModel::faMonthly($r), '0', self::SC) <= 0) {
                $p[] = ['code' => 'remMonths', 'name' => $nm];
            }
        }
        foreach ($o['free'] as $rows) {
            foreach ($rows as $r) {
                if (trim((string) ($r['label'] ?? '')) === '' && FsFinModel::num($r['amt'] ?? 0) != 0) { $p[] = ['code' => 'extraName', 'name' => '']; }
            }
        }

        return $p;
    }

    /** For every opening balance that settles over time: the schedule in force (yours or the suggested one) and the month-by-month result. */
    public function schedules(array $F, array $ms): array
    {
        $ob = $F['ob'];
        $out = [];
        $mk = function (string $ref, string $amt) use ($ob, $ms, &$out) {
            if (! self::gt($amt, '0')) {
                return;
            }
            $it = $this->itemOf($ob, $ref);
            $s = $this->schedOf($ob, $ms, $ref);
            $d = $this->dist($ms, $s, $amt);
            $out[] = ['ref' => $ref, 'amt' => self::r2($amt), 'user' => is_array($it['s'] ?? null), 's' => $s, 'a' => self::r2s($d), 'left' => self::r2(self::sub($amt, self::sum($d)))];
        };
        foreach (['recv', 'prepaid', 'supPay', 'expPay', 'faPay', 'vatPay', 'whtPay', 'citPay'] as $k) {
            $mk('items|' . $k, self::n($ob['items'][$k]['amt'] ?? 0));
        }
        foreach (['oca', 'ocl'] as $g) {
            foreach ($ob['free'][$g] as $r) {
                $mk('free|' . $g . '|' . $r['id'], self::n($r['amt'] ?? 0));
            }
        }

        return $out;
    }

    // ── the run ───────────────────────────────────────────────────

    public function run(array $P, array $F, ?array $herd = null): array
    {
        $P = FsPlanModel::fill($P);
        $F = FsFinModel::fill($F);
        $fx  = $this->fin->run($P, $F, $herd, true);
        $raw = $fx['raw'];
        $R   = $raw['R'];
        $ms  = $fx['ms'];
        $N   = $fx['N'];
        $T   = $N + 12;
        $ob  = $F['ob'];
        $z   = fn () => self::z($N);
        $idx = fn ($ym): int => ($i = array_search($ym, $ms, true)) === false ? -1 : (int) $i;
        $calM = fn (int $i): int => (int) substr($ms[$i], 5, 2);
        $col = fn (string $k): array => array_map(fn ($v) => self::b($v), (array) $R[$k]);

        $rev = $col('revenue'); $rcost = $col('cost'); $rPur = $col('cPur'); $rFeed = $col('cFeed'); $rMed = $col('cMed'); $rMloss = $col('mloss'); $rInv = $col('inv'); $rFeedStock = $col('feedStock');
        $O = $this->openingBalance($P, $F);
        $g = fn (string $k): string => self::n($ob['items'][$k]['amt'] ?? 0);

        // settlement of the opening balances
        $dist = fn (string $ref, string $amt): array => $this->dist($ms, $this->schedOf($ob, $ms, $ref), $amt);
        $collRecv = $dist('items|recv', $O['recv0']);
        $relPre   = $dist('items|prepaid', $O['prepaid0']);
        $freeColl = $z(); $freeCollRem = $z(); $apPaid0 = $z(); $apRem0 = $z(); $otherPaid0 = $z(); $otherRem0 = $z(); $citPaid0 = $z(); $citRem0 = $z();
        $openRows = [];
        foreach ($ob['free']['oca'] as $r) {
            $amt = self::n($r['amt'] ?? 0);
            $d = $dist('free|oca|' . $r['id'], $amt);
            $rm = self::remOf($d, $amt);
            for ($i = 0; $i < $N; $i++) { $freeColl[$i] = self::add($freeColl[$i], $d[$i]); $freeCollRem[$i] = self::add($freeCollRem[$i], $rm[$i]); }
            $openRows[] = ['kind' => 'in', 'ref' => 'free|oca|' . $r['id'], 'label' => (string) ($r['label'] ?? ''), 'a' => $d];
        }
        $addPay = function (string $k, array &$paid, array &$rem) use ($g, $dist, $N, &$openRows) {
            $amt = $g($k);
            $d = $dist('items|' . $k, $amt);
            $rm = self::remOf($d, $amt);
            for ($i = 0; $i < $N; $i++) { $paid[$i] = self::add($paid[$i], $d[$i]); $rem[$i] = self::add($rem[$i], $rm[$i]); }
            if (array_filter($d, fn ($v) => self::gt($v, '0') || self::lt($v, '0'))) {
                $openRows[] = ['kind' => 'out', 'ref' => 'items|' . $k, 'label' => null, 'a' => array_map([self::class, 'neg'], $d)];
            }
        };
        $addPay('supPay', $apPaid0, $apRem0); $addPay('expPay', $apPaid0, $apRem0); $addPay('faPay', $apPaid0, $apRem0);
        $addPay('vatPay', $otherPaid0, $otherRem0); $addPay('whtPay', $otherPaid0, $otherRem0); $addPay('citPay', $citPaid0, $citRem0);
        foreach ($ob['free']['ocl'] as $r) {
            $amt = self::n($r['amt'] ?? 0);
            $d = $dist('free|ocl|' . $r['id'], $amt);
            $rm = self::remOf($d, $amt);
            for ($i = 0; $i < $N; $i++) { $otherPaid0[$i] = self::add($otherPaid0[$i], $d[$i]); $otherRem0[$i] = self::add($otherRem0[$i], $rm[$i]); }
            $openRows[] = ['kind' => 'out', 'ref' => 'free|ocl|' . $r['id'], 'label' => (string) ($r['label'] ?? ''), 'a' => array_map([self::class, 'neg'], $d)];
        }
        $prepRem0 = self::remOf($relPre, $O['prepaid0']);
        $payroll0 = $z();
        $payroll0[0] = $O['accr0'];
        $othCA = [];
        for ($i = 0; $i < $N; $i++) { $othCA[$i] = self::add(self::add($g('whtRecv'), $g('vatRecv')), $freeCollRem[$i]); }

        // F4 figures (raw)
        $pay = $raw['pay']; $payAll = $raw['payAll']; $ex = $raw['ex']; $expPaid = $raw['expPaid']; $expPre = $raw['expPre']; $expAP = $raw['expAP'];
        $assetBill = $raw['assetBill']; $assetPaid = $raw['assetPaid']; $instInt = $raw['instInt']; $proceeds = $raw['proceeds']; $gainLoss = $raw['gainLoss'];
        $dep = $raw['dep']; $accDep = $raw['accDep']; $gross = $raw['gross'];

        // loans: the ones you have, new loans, loans against assets
        $LR = $this->loanRun($F, $ms);
        $assetLoans = [];
        foreach ($F['cap'] as $a) {
            $s = $idx($a['ym']);
            $cost = self::n($a['cost']);
            if ($s < 0 || ! self::gt($cost, '0') || ($a['terms'] ?? '') !== 'loan') { continue; }
            $eq = self::div(self::b(FsPlanModel::clamp(FsFinModel::num($a['eqPct'] ?? 0), 0, 100)), '100');
            $Lc = $a['loan'] ?? [];
            $assetLoans[] = ['start' => $a['ym'], 'amount' => self::mul($cost, self::sub('1', $eq)), 'rate' => FsFinModel::num($Lc['rate'] ?? 0), 'months' => FsFinModel::num($Lc['months'] ?? 0),
                'grace' => FsFinModel::num($Lc['grace'] ?? 0), 'method' => $Lc['method'] ?? 'equal', 'iv' => $Lc['iv'] ?? 'm'];
        }
        $news = array_map(fn ($L) => $this->loanSched($L, $ms, $T), array_merge($F['loans'], $assetLoans));
        $nb = $z(); $nIntr = $z(); $np = $z(); $nd = $z(); $ncur = $z();
        foreach ($news as $s) {
            for ($i = 0; $i < $N; $i++) {
                $nb[$i] = self::add($nb[$i], $s['bal'][$i]); $nIntr[$i] = self::add($nIntr[$i], $s['intr'][$i]);
                $np[$i] = self::add($np[$i], $s['prin'][$i]); $nd[$i] = self::add($nd[$i], $s['draw'][$i]);
            }
        }
        for ($i = 0; $i < $N; $i++) {
            $c = '0';
            foreach ($news as $s) {
                for ($k = $i + 1; $k <= $i + 12 && $k < $T; $k++) { $c = self::add($c, $s['prin'][$k]); }
            }
            $ncur[$i] = self::min($nb[$i], $c);
        }
        $loanBal = []; $curPart = [];
        for ($i = 0; $i < $N; $i++) {
            $loanBal[$i] = self::add($LR['end'][$i], $nb[$i]);
            $curPart[$i] = self::add($LR['cur'][$i], $ncur[$i]);
        }

        // herd costs are paid after the supplier days, sales are collected after the customer days
        $cs = max(0, FsPlanModel::round(FsFinModel::num($P['custDays'] ?? 0) / self::DPM));
        $ss = max(0, FsPlanModel::round(FsFinModel::num($P['suppDays'] ?? 0) / self::DPM));
        $herdPaid = [];
        for ($i = 0; $i < $N; $i++) { $herdPaid[$i] = $i - $ss >= 0 ? $rcost[$i - $ss] : '0'; }
        $ar = $z(); $ap = $z(); $coll = $z(); $herdAP = $z(); $assetAP = $z();
        $a = $O['recv0']; $hb = $hp = $ab = $apd = '0';
        for ($i = 0; $i < $N; $i++) {
            $coll[$i] = self::add($i - $cs >= 0 ? $rev[$i - $cs] : '0', $collRecv[$i]);
            $a = self::add($a, self::sub($rev[$i], $coll[$i]));
            $ar[$i] = $a;
            $hb = self::add($hb, $rcost[$i]); $hp = self::add($hp, $herdPaid[$i]);
            $herdAP[$i] = self::sub($hb, $hp);
            $ab = self::add($ab, $assetBill[$i]); $apd = self::add($apd, $assetPaid[$i]);
            $assetAP[$i] = self::sub($ab, $apd);
            $ap[$i] = self::sum([$apRem0[$i], $herdAP[$i], $expAP[$i], $assetAP[$i]]);
        }

        // owners' money, operating result
        $eqm = $z();
        foreach ($F['eq'] as $e) {
            $i = $idx((string) ($e['ym'] ?? ''));
            if ($i >= 0) { $eqm[$i] = self::add($eqm[$i], self::n($e['amt'] ?? 0)); }
        }
        $cos = $sm = $ga = $ebitda = [];
        for ($i = 0; $i < $N; $i++) {
            $cos[$i] = self::sum([$rPur[$i], $rFeed[$i], $rMed[$i], $pay['Operations'][$i], $rMloss[$i], $ex['COGS'][$i]]);
            $sm[$i]  = self::sum([$pay['Sales & Marketing'][$i], $ex['Marketing'][$i], $ex['Sales'][$i]]);
            $ga[$i]  = self::add($pay['General'][$i], $ex['General'][$i]);
            $ebitda[$i] = self::sub(self::sub(self::sub($rev[$i], $cos[$i]), $sm[$i]), $ga[$i]);
        }

        // the monthly loop
        $fin = $z(); $cashInt = $z(); $intFac = $z(); $pbt = $z(); $tax = $z(); $ni = $z(); $taxPaid = $z(); $taxPlanPay = $z(); $cash = $z(); $cashPre = $z();
        $fac = $z(); $facDraw = $z(); $cfo = $z(); $cfi = $z(); $cff = $z(); $gap = $z(); $need = $z(); $paidIn = $z(); $re = $z();
        $C = ['coll' => $z(), 'othRecv' => $z(), 'supp' => $z(), 'emp' => $z(), 'othPay' => $z(), 'intp' => $z(), 'taxp' => $z()];
        $fx_ = $F['fac'];
        $facLimit = self::max('0', self::n($fx_['limit'] ?? 0));
        $frate = self::div(self::div(self::n($fx_['rate'] ?? 0), '100'), '12');
        $minC = self::n($fx_['minCash'] ?? 0);
        $taxRate = self::n($F['tax']['rate'] ?? 0);
        $payMonth = (int) FsFinModel::num($F['tax']['payMonth'] ?? 4);
        $bucket = [];
        $curYr = null; $ytd = '0'; $taxCumPrev = '0'; $cPrev = $O['cash']; $facPrev = $O['fac0']; $piPrev = self::n($ob['eq']['paid'] ?? 0);
        $re0 = self::sub(self::sub(self::sub(self::sub($O['assets0'], $O['liab0']), self::n($ob['eq']['paid'] ?? 0)), self::n($ob['eq']['legal'] ?? 0)), $O['eqOther']);
        $rePrev = $re0;
        for ($i = 0; $i < $N; $i++) {
            $yr = substr($ms[$i], 0, 4);
            if ($yr !== $curYr) { $curYr = $yr; $ytd = '0'; $taxCumPrev = '0'; }
            $intFac[$i] = self::mul($facPrev, $frate);
            $fin[$i] = self::sum([$LR['ie'][$i], $nIntr[$i], $intFac[$i], $instInt[$i]]);
            $cashInt[$i] = self::sum([$LR['ip'][$i], $nIntr[$i], $intFac[$i], $instInt[$i]]);
            $pbt[$i] = self::sub(self::sub(self::add($ebitda[$i], $gainLoss[$i]), $dep[$i]), $fin[$i]);
            $ytd = self::add($ytd, $pbt[$i]);
            $tc = self::max('0', self::div(self::mul($ytd, $taxRate), '100'));
            $tax[$i] = self::sub($tc, $taxCumPrev);
            $taxCumPrev = $tc;
            $bucket[$yr] = self::add($bucket[$yr] ?? '0', $tax[$i]);
            $ni[$i] = self::sub($pbt[$i], $tax[$i]);
            $taxPaid[$i] = '0';
            if ($calM($i) === $payMonth) {
                foreach ($bucket as $y => $v) {
                    if ((int) $y < (int) $yr) { $taxPaid[$i] = self::add($taxPaid[$i], $v); $bucket[$y] = '0'; }
                }
            }
            $taxPlanPay[$i] = self::sum($bucket);
            $C['coll'][$i] = $coll[$i]; $C['othRecv'][$i] = $freeColl[$i];
            $C['supp'][$i] = self::add(self::neg(self::sum([$herdPaid[$i], $expPaid[$i], $apPaid0[$i]])), $relPre[$i]);
            $C['emp'][$i] = self::neg(self::add($payAll[$i], $payroll0[$i]));
            $C['othPay'][$i] = self::neg($otherPaid0[$i]);
            $C['intp'][$i] = self::neg($cashInt[$i]);
            $C['taxp'][$i] = self::neg(self::add($taxPaid[$i], $citPaid0[$i]));
            $cfo[$i] = self::sum([$C['coll'][$i], $C['othRecv'][$i], $C['supp'][$i], $C['emp'][$i], $C['othPay'][$i], $C['intp'][$i], $C['taxp'][$i]]);
            $cfi[$i] = self::add(self::neg($assetPaid[$i]), $proceeds[$i]);
            $pre = self::add(self::sub(self::sub($nd[$i], $LR['prin'][$i]), $np[$i]), $eqm[$i]);
            $cashPre[$i] = self::sum([$cPrev, $cfo[$i], $cfi[$i], $pre]);
            $draw = '0';
            if (self::gt($facLimit, '0') || self::gt($facPrev, '0')) {
                $needNow = self::max('0', self::sub($minC, $cashPre[$i]));
                $room = self::max('0', self::sub($facLimit, $facPrev));
                $draw = self::gt($needNow, '0') ? self::min($needNow, $room) : self::neg(self::min($facPrev, self::max('0', self::sub($cashPre[$i], $minC))));
            }
            $facDraw[$i] = $draw; $fac[$i] = self::add($facPrev, $draw); $cff[$i] = self::add($pre, $draw); $cash[$i] = self::add($cashPre[$i], $draw);
            $gap[$i] = self::max('0', self::sub($minC, $cash[$i])); $need[$i] = self::add($fac[$i], $gap[$i]);
            $paidIn[$i] = self::add($piPrev, self::max('0', $eqm[$i]));
            $re[$i] = self::add(self::add($rePrev, $ni[$i]), self::min('0', $eqm[$i]));
            $piPrev = $paidIn[$i]; $rePrev = $re[$i]; $cPrev = $cash[$i]; $facPrev = $fac[$i];
        }

        $legal = self::n($ob['eq']['legal'] ?? 0);
        $B = [
            'cash' => $cash, 'ar' => $ar, 'inv' => $rInv, 'feedInv' => [], 'prepay' => [], 'othCA' => $othCA,
            'land' => $gross['Land'], 'build' => $gross['Buildings and pens'], 'mach' => $gross['Machinery and vehicles'],
            'accDep' => array_map([self::class, 'neg'], $accDep), 'onc' => array_fill(0, $N, $O['onc']),
            'ap' => $ap, 'accrued' => $z(), 'taxPay' => [], 'othCL' => $otherRem0, 'intPay' => $LR['accEnd'], 'stLoans' => [], 'ltLoans' => [],
            'paidIn' => $paidIn, 'legal' => array_fill(0, $N, $legal), 're' => $re, 'othEq' => array_fill(0, $N, $O['eqOther']),
        ];
        for ($i = 0; $i < $N; $i++) {
            $B['feedInv'][$i] = self::add($rFeedStock[$i], $O['inv']);
            $B['prepay'][$i] = self::add($prepRem0[$i], $expPre[$i]);
            $B['taxPay'][$i] = self::add($taxPlanPay[$i], $citRem0[$i]);
            $B['stLoans'][$i] = self::add($curPart[$i], $fac[$i]);
            $B['ltLoans'][$i] = self::sub($loanBal[$i], $curPart[$i]);
        }
        $assets = $liab = $equity = $check = [];
        for ($i = 0; $i < $N; $i++) {
            $assets[$i] = self::sum([$B['cash'][$i], $B['ar'][$i], $B['inv'][$i], $B['feedInv'][$i], $B['prepay'][$i], $B['othCA'][$i], $B['land'][$i], $B['build'][$i], $B['mach'][$i], $B['accDep'][$i], $B['onc'][$i]]);
            $liab[$i] = self::sum([$B['ap'][$i], $B['accrued'][$i], $B['taxPay'][$i], $B['othCL'][$i], $B['intPay'][$i], $B['stLoans'][$i], $B['ltLoans'][$i]]);
            $equity[$i] = self::sum([$B['paidIn'][$i], $B['legal'][$i], $B['re'][$i], $B['othEq'][$i]]);
            $check[$i] = self::sub(self::sub($assets[$i], $liab[$i]), $equity[$i]);
        }
        $ebit = $gp = $dpAll = [];
        for ($i = 0; $i < $N; $i++) {
            $ebit[$i] = self::sub($ebitda[$i], $dep[$i]);
            $gp[$i] = self::sub($rev[$i], $cos[$i]);
        }
        $IS = ['rev' => $rev, 'cPur' => $rPur, 'cFeed' => $rFeed, 'cMed' => $rMed, 'lab' => $pay['Operations'], 'mloss' => $rMloss, 'cOth' => $ex['COGS'], 'cos' => $cos, 'gp' => $gp,
            'smSal' => $pay['Sales & Marketing'], 'mkt' => $ex['Marketing'], 'sal' => $ex['Sales'], 'sm' => $sm, 'gaSal' => $pay['General'], 'gen' => $ex['General'], 'ga' => $ga,
            'ebitda' => $ebitda, 'dep' => $dep, 'ebit' => $ebit, 'other' => $gainLoss, 'fin' => $fin, 'pbt' => $pbt, 'tax' => $tax, 'ni' => $ni];
        $loanDraw = $nd;
        $loanRep = [];
        for ($i = 0; $i < $N; $i++) { $loanRep[$i] = self::neg(self::add($LR['prin'][$i], $np[$i])); }
        $capexPaid = array_map([self::class, 'neg'], $assetPaid);
        $CF = ['coll' => $C['coll'], 'othRecv' => $C['othRecv'], 'supp' => $C['supp'], 'emp' => $C['emp'], 'othPay' => $C['othPay'], 'intp' => $C['intp'], 'taxp' => $C['taxp'], 'cfo' => $cfo,
            'capex' => $capexPaid, 'disp' => $proceeds, 'cfi' => $cfi, 'draw' => $loanDraw, 'rep' => $loanRep, 'fac' => $facDraw, 'eq' => $eqm, 'cff' => $cff, 'net' => []];
        for ($i = 0; $i < $N; $i++) { $CF['net'][$i] = self::sum([$cfo[$i], $cfi[$i], $cff[$i]]); }

        // summary
        $minIdx = 0;
        foreach ($cash as $i => $v) { if (self::lt($v, $cash[$minIdx])) { $minIdx = $i; } }
        $peak = '0'; $peakIdx = -1;
        foreach ($need as $i => $v) { if (self::gt($v, $peak)) { $peak = $v; $peakIdx = $i; } }
        $lp = []; $li = [];
        for ($i = 0; $i < $N; $i++) {
            $lp[$i] = self::add($LR['prin'][$i], $np[$i]);
            $li[$i] = self::add($LR['ie'][$i], $nIntr[$i]);
        }
        $capexT = self::sum($raw['capex']);
        $tot = ['rev' => self::sum($rev), 'gp' => self::sum($gp), 'ebitda' => self::sum($ebitda), 'ni' => self::sum($ni), 'fin' => self::sum($fin), 'tax' => self::sum($tax),
            'capex' => $capexT, 'sold' => (float) ($R['tot']['sold'] ?? 0), 'bought' => (float) ($R['tot']['bought'] ?? 0)];

        $rr = fn (array $m) => array_map([self::class, 'r2s'], $m);
        $loanRows = array_map(fn ($r) => ['name' => (string) ($r['L']['name'] ?? ''), 'bal' => self::r2(self::n($r['L']['bal'] ?? 0)),
            'state' => self::gt(self::n($r['L']['bal'] ?? 0), '0') ? ($r['done'] !== null ? ($r['done'] < $N ? 'repaid' : 'after') : 'not') : 'none',
            'doneYm' => ($r['done'] !== null && $r['done'] < $N) ? $ms[$r['done']] : null,
            'id' => $r['L']['id'] ?? null, 'rate' => (float) FsFinModel::num($r['L']['rate'] ?? 0), 'inst' => self::r2(self::n($r['L']['inst'] ?? 0)), 'iv' => $r['L']['iv'] ?? 'q', 'next' => $r['L']['next'] ?? '', 'incl' => ! empty($r['L']['incl']),
            'beg' => self::r2s(array_slice($r['S']['beg'], 0, $N)), 'prin' => self::r2s(array_slice($r['S']['prin'], 0, $N)), 'ie' => self::r2s(array_slice($r['S']['ie'], 0, $N)),
            'ip' => self::r2s(array_slice($r['S']['ip'], 0, $N)), 'end' => self::r2s(array_slice($r['S']['end'], 0, $N)), 'accEnd' => self::r2s(array_slice($r['S']['accEnd'], 0, $N)), 'cur' => self::r2s($r['c'])], $LR['rows']);

        return [
            'N' => $N, 'ms' => $ms, 'lineE' => $fx['lineE'],
            'IS' => $rr($IS), 'BS' => $rr($B), 'CF' => $rr($CF),
            'revTypes' => array_map(fn ($m) => self::r2s(array_map([self::class, 'b'], array_slice((array) $m, 0, $N))), (array) ($R['revByType'] ?? [])),
            'assets' => self::r2s($assets), 'liab' => self::r2s($liab), 'equity' => self::r2s($equity), 'check' => self::r2s($check),
            'tot' => array_map(fn ($v) => is_string($v) ? self::r2($v) : $v, $tot),
            'minCash' => self::r2($cash[$minIdx]), 'minIdx' => $minIdx, 'peakNeed' => self::r2($peak), 'peakIdx' => $peakIdx,
            'lb' => self::r2s($loanBal), 'cur' => self::r2s($curPart), 'fac' => self::r2s($fac), 'need' => self::r2s($need), 'gap' => self::r2s($gap),
            'nd' => self::r2s($nd), 'lp' => self::r2s($lp), 'li' => self::r2s($li), 'intFac' => self::r2s($intFac),
            'LR' => ['beg' => self::r2s($LR['beg']), 'prin' => self::r2s($LR['prin']), 'end' => self::r2s($LR['end']), 'cur' => self::r2s($LR['cur']), 'lt' => self::r2s($LR['lt']),
                'ie' => self::r2s($LR['ie']), 'ip' => self::r2s($LR['ip']), 'accBeg' => self::r2s($LR['accBeg']), 'accEnd' => self::r2s($LR['accEnd']), 'cash' => self::r2s($LR['cash']), 'rows' => $loanRows],
            'collRecv' => self::r2s($collRecv), 'relPre' => self::r2s($relPre), 'payroll0' => self::r2s($payroll0),
            'openRows' => array_map(fn ($r) => ['kind' => $r['kind'], 'ref' => $r['ref'], 'label' => $r['label'], 'a' => self::r2s($r['a'])], $openRows),
            'O' => array_map(fn ($v) => is_array($v) ? array_map(fn ($w) => self::r2($w), $v) : self::r2($v), $O),
            're0' => self::r2($re0),
            'problems' => $this->problems($F, $ms),
            'sched' => $this->schedules($F, $ms),
        ];
    }
}
