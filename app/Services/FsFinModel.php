<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFinModel — the shape of the finance document ("fin") of a study
//
//  Holds the defaults of V8's newFinBase / capDefaults / finMigrate and makes a saved document complete and
//  safe before it is used: unknown cost centres, expense types, methods and payment terms are replaced by
//  the V8 default, numbers are numbers, lists are lists. It never invents figures.
//  Phase F4 owns: sal, man, exp, cap, infl. Phase F5 owns: ob, loans, eq, fac, tax (kept as they are).
//
//  📌 METHODOLOGY REFERENCE: FinanceDocumentShape (part of #75)
// ══════════════════════════════════════════════════════════════════

final class FsFinModel
{
    public const CCS       = ['Operations', 'Sales & Marketing', 'General'];
    public const ETYPES    = ['COGS', 'Marketing', 'Sales', 'General'];
    public const CLASSES   = ['Land', 'Buildings and pens', 'Machinery and vehicles'];
    public const METHODS   = ['fixed', 'pctSales', 'perHead', 'once'];
    public const EXP_TERMS = ['monthly', 'q', 's', 'a', 'custom'];
    public const CAP_TERMS = ['cash', 'custom', 'inst', 'loan'];
    public const LOAN_METHODS = ['equal', 'annuity'];
    public const FA_IV     = ['m' => 1, 'q' => 3, 's' => 6, 'a' => 12];
    /** Opening balance lines that turn into cash (receivables, prepaid, payables …) and the ones that stay (V8 OB_CA / OB_CL). */
    public const OB_CA = ['recv', 'whtRecv', 'vatRecv', 'prepaid'];
    public const OB_CL = ['supPay', 'expPay', 'faPay', 'salaryTax', 'siPay', 'netPay', 'vatPay', 'whtPay', 'citPay'];
    public const OB_FREE = ['oca', 'onc', 'ocl', 'eq'];
    public const PT_ADV    = ['q' => 3, 's' => 6, 'a' => 12];

    public static function newObBase(): array
    {
        return ['nextId' => 100, 'cash' => 0, 'inv' => 0, 'items' => [], 'free' => ['oca' => [], 'onc' => [], 'ocl' => [], 'eq' => []],
            'fa' => [], 'loans' => [], 'eq' => ['paid' => 0, 'legal' => 0, 're' => 0], 'ok' => false];
    }

    public static function newFinBase(): array
    {
        return ['v' => 2, 'infl' => 0, 'sal' => ['oncost' => 20, 'raise' => 10, 'raiseMonth' => 1], 'man' => [], 'exp' => [], 'cap' => [],
            'loans' => [], 'eq' => [], 'ob' => self::newObBase(), 'fac' => ['limit' => 0, 'rate' => 20, 'minCash' => 0, 'open' => 0],
            'tax' => ['rate' => 22.5, 'payMonth' => 4], 'basis' => []];
    }

    /** JavaScript's  +x || 0  */
    public static function num($v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /** V8 capDefaults: payment terms of an asset */
    public static function capDefaults(array $a): array
    {
        $a['terms']  = in_array($a['terms'] ?? null, self::CAP_TERMS, true) ? $a['terms'] : 'cash';
        $a['custom'] = self::schedule($a['custom'] ?? null);
        $inst        = is_array($a['inst'] ?? null) ? $a['inst'] : [];
        $a['inst']   = array_replace(['down' => 0.2, 'n' => 4, 'iv' => 'q', 'int' => 0], $inst);
        if (! isset(self::FA_IV[$a['inst']['iv']])) {
            $a['inst']['iv'] = 'q';
        }
        $loan        = is_array($a['loan'] ?? null) ? $a['loan'] : [];
        $a['loan']   = self::loanDefaults($loan);
        if (! isset($a['eqPct']) || $a['eqPct'] === null || $a['eqPct'] === '') {
            $a['eqPct'] = 20;
        }
        $a['method'] = in_array($a['method'] ?? null, ['sl', 'none'], true) ? $a['method'] : 'sl';

        return $a;
    }

    /**
     * 📌 METHODOLOGY REFERENCE: LoanInstallmentInterval
     * A new loan or a loan against an asset: rate, months, grace, repayment method and the months between instalments.
     * The old "bullet at the end" method is gone: a saved loan that has it becomes equal principal.
     */
    public static function loanDefaults(array $loan): array
    {
        $loan = array_replace(['rate' => 18, 'months' => 36, 'grace' => 0, 'method' => 'equal', 'iv' => 'm'], $loan);
        if (! in_array($loan['method'], self::LOAN_METHODS, true)) {
            $loan['method'] = 'equal';
        }
        if (! isset(self::FA_IV[$loan['iv']])) {
            $loan['iv'] = 'm';
        }

        return $loan;
    }

    /** A list of {p: share 0–1, d: days}; an empty list is one line: all, after 30 days. */
    public static function schedule($rows): array
    {
        $out = [];
        foreach ((array) $rows as $r) {
            if (is_array($r)) {
                $out[] = ['p' => self::num($r['p'] ?? 0), 'd' => $r['d'] ?? 0];
            }
        }

        return $out ?: [['p' => 1, 'd' => 30]];
    }

    /** A saved document made complete (unknown parts are kept as they are). */
    public static function fill(array $F): array
    {
        $F = array_replace(self::newFinBase(), $F);
        $F['v']    = 2;
        $F['infl'] = self::num($F['infl']);
        $sal       = is_array($F['sal']) ? $F['sal'] : [];
        $F['sal']  = [
            'oncost'     => self::num($sal['oncost'] ?? 20),
            'raise'      => self::num($sal['raise'] ?? 10),
            'raiseMonth' => max(1, min(12, (int) self::num($sal['raiseMonth'] ?? 1))),
        ];

        $man = [];
        foreach ((array) $F['man'] as $m) {
            if (! is_array($m)) {
                continue;
            }
            $hire = [];
            foreach ((array) ($m['hire'] ?? []) as $ym => $v) {
                if (self::num($v) != 0) {
                    $hire[(string) $ym] = $v;
                }
            }
            $man[] = array_replace($m, [
                'cc' => in_array($m['cc'] ?? null, self::CCS, true) ? $m['cc'] : 'Operations',
                'title' => (string) ($m['title'] ?? ''), 'head' => $m['head'] ?? 0, 'sal' => $m['sal'] ?? 0, 'hire' => $hire,
            ]);
        }
        $F['man'] = $man;

        $exp = [];
        foreach ((array) $F['exp'] as $e) {
            if (! is_array($e)) {
                continue;
            }
            $method = in_array($e['method'] ?? null, self::METHODS, true) ? $e['method'] : 'fixed';
            $terms  = in_array($e['terms'] ?? null, self::EXP_TERMS, true) ? $e['terms'] : 'monthly';
            $exp[]  = array_replace($e, [
                'etype' => in_array($e['etype'] ?? null, self::ETYPES, true) ? $e['etype'] : 'General',
                'cat' => (string) ($e['cat'] ?? ''), 'name' => (string) ($e['name'] ?? ''), 'method' => $method,
                'amt' => $e['amt'] ?? 0, 'ym' => (string) ($e['ym'] ?? ''), 'n' => ($e['n'] ?? 0) ?: 1,
                'terms' => $terms, 'custom' => self::schedule($e['custom'] ?? null),
            ]);
        }
        $F['exp'] = $exp;

        $cap = [];
        foreach ((array) $F['cap'] as $a) {
            if (is_array($a)) {
                $a = array_replace($a, [
                    'name' => (string) ($a['name'] ?? ''), 'cls' => (string) ($a['cls'] ?? 'Machinery and vehicles'),
                    'ym' => (string) ($a['ym'] ?? ''), 'disp' => (string) ($a['disp'] ?? ''),
                ]);
                $cap[] = self::capDefaults($a);
            }
        }
        $F['cap'] = $cap;

        $F['ob']    = self::obState(is_array($F['ob']) ? $F['ob'] : []);
        $F['fac']   = array_replace(['limit' => 0, 'rate' => 20, 'minCash' => 0, 'open' => 0], is_array($F['fac']) ? $F['fac'] : []);
        $F['tax']   = array_replace(['rate' => 22.5, 'payMonth' => 4], is_array($F['tax']) ? $F['tax'] : []);
        $F['loans'] = array_map(fn ($l) => self::loanDefaults($l), array_values(array_filter((array) $F['loans'], 'is_array')));
        $F['eq']    = array_values(array_filter((array) $F['eq'], 'is_array'));
        $F['basis'] = array_values((array) $F['basis']);

        return $F;
    }

    /** V8 obState: every part of the opening balance exists. */
    public static function obState(array $o): array
    {
        $o = array_replace(self::newObBase(), $o);
        $items = [];
        foreach (array_merge(self::OB_CA, self::OB_CL) as $k) {
            $it = is_array($o['items'][$k] ?? null) ? $o['items'][$k] : [];
            $items[$k] = array_replace(['amt' => 0], $it);
        }
        $o['items'] = $items;
        $free = [];
        foreach (self::OB_FREE as $g) {
            $free[$g] = array_values(array_filter((array) ($o['free'][$g] ?? []), 'is_array'));
        }
        $o['free']  = $free;
        $o['fa']    = array_values(array_filter((array) $o['fa'], 'is_array'));
        $o['loans'] = array_values(array_filter((array) $o['loans'], 'is_array'));
        $o['eq']    = array_replace(['paid' => 0, 'legal' => 0, 're' => 0], is_array($o['eq']) ? $o['eq'] : []);
        $o['nextId'] = (int) ($o['nextId'] ?: 100);
        $o['cash']  = self::num($o['cash']);
        $o['inv']   = self::num($o['inv']);
        $o['ok']    = (bool) $o['ok'];

        return $o;
    }

    /** V8 obFaMonthly: monthly depreciation of an asset owned before the plan, as a number text. */
    public static function faMonthly(array $r): string
    {
        if (($r['cat'] ?? '') === 'land') {
            return '0';
        }
        $dep = $r['dep'] ?? null;
        if ($dep !== null && $dep !== '' && is_numeric($dep)) {
            return (string) max(0.0, (float) $dep);
        }
        $rem = FsPlanModel::round(self::num($r['rem'] ?? 0));

        return $rem > 0 ? bcdiv((string) max(0.0, self::num($r['gross'] ?? 0) - self::num($r['acc'] ?? 0)), (string) $rem, 10) : '0';
    }

    public static function lineOfCat(string $c): string
    {
        return $c === 'land' ? 'Land' : (($c === 'building' || $c === 'plant') ? 'Buildings and pens' : 'Machinery and vehicles');
    }
}
