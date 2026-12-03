<?php

namespace App\Services;

use App\Exceptions\FsStaleVersionException;
use App\Models\FsShareLink;
use App\Models\FsStudy;
use App\Models\FsStudyDoc;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  FsStudyService — Financial Studies, phase F0 (storage of studies)
//
//  No financial calculation lives here. It owns:
//    • the list of studies of a company and one study (always scoped to the company)
//    • create / rename / change status / duplicate / delete
//    • the "plan bar" of a study: scenario, first month, length
//    • the three input documents (plan, fin, var): read, and save with a version check
//
//  Inputs only. Herd, statements and variance are recalculated by their own
//  services in later phases, so a study can never show numbers that disagree
//  with its own inputs.
//
//  Document rules (nothing the user typed may be lost):
//    1. A document is stored exactly as sent (JSON, Arabic text unescaped).
//    2. A save must name the version it was based on. If the stored version is newer
//       the save is refused (FsStaleVersionException) and nothing changes.
//    3. When the plan document carries scen / start / n, the study's own columns follow it,
//       and the other way round (updatePlanBar patches the plan document).
// ══════════════════════════════════════════════════════════════════

class FsStudyService
{
    public const MAX_DOC_BYTES = 4_000_000;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    // ── Reading ───────────────────────────────────────────────────

    /** Every study of the company, newest change first. */
    public function list(int $companyId): array
    {
        $studies = FsStudy::where('company_id', $companyId)->orderByDesc('updated_at')->orderByDesc('id')->get();
        $docRows = FsStudyDoc::whereIn('study_id', $studies->pluck('id'))->get(['study_id', 'doc', 'payload', 'updated_by', 'updated_at'])->groupBy('study_id');
        $users   = \App\Models\User::whereIn('id', $studies->pluck('created_by')->merge($docRows->map->pluck('updated_by')->flatten())->filter()->unique())
            ->get(['id', 'name', 'name_en', 'name_ar'])->keyBy('id');
        $who = function (?int $id) use ($users): array {
            $u = $id ? $users->get($id) : null;

            return $u ? ['en' => $u->name ?: ($u->name_en ?: $u->name_ar), 'ar' => $u->name_ar ?: ($u->name ?: $u->name_en)] : ['en' => '', 'ar' => ''];
        };

        return $studies->map(function (FsStudy $s) use ($docRows, $who) {
            $rows = $docRows[$s->id] ?? collect();

            return $this->format($s, $rows->pluck('doc')->all()) + $this->listExtras($s, $rows, $who);
        })->all();
    }

    /**
     * 📌 METHODOLOGY REFERENCE: StudyListProgress (#89)
     * What the Studies list shows beyond the study itself:
     *   progress  the 13 steps, each 'done' (the user entered it), 'auto' (worked out from other steps, ready) or 'empty'
     *   status    complete = no step is empty · none = nothing entered · partial otherwise
     *   created / modified  who and when (modified = the latest of the study and its documents)
     * Reads inputs only; it calculates no money.
     */
    private function listExtras(FsStudy $s, $docRows, callable $who): array
    {
        $payload = fn (string $doc) => ($r = $docRows->firstWhere('doc', $doc)) ? (json_decode($r->payload, true) ?: []) : [];
        $P = $payload('plan');
        $F = $payload('fin');

        $types  = array_values(array_filter((array) ($P['types'] ?? []), fn ($t) => is_array($t) && ! empty($t['active'])));
        $heads  = fn ($t) => array_sum(array_map('floatval', array_values((array) ($t['buys']['head'] ?? []))));
        $bought = array_sum(array_map($heads, $types)) > 0 || array_sum(array_map(fn ($o) => (float) ($o['head'] ?? 0), (array) ($P['open'] ?? []))) > 0;
        $priced = (bool) array_filter($types, fn ($t) => ! empty($t['sells']['ppk']));

        $entered = [
            'assump' => ! empty($P) && ($types !== [] || (float) ($P['capacity'] ?? 0) > 0),
            'buy'    => $bought,
            'stock'  => ! empty($P['feed']['items']),
            'feed'   => (bool) array_filter($types, fn ($t) => ! empty($t['phases'])),
            'price'  => $priced,
            'man'    => ! empty($F['man']),
            'exp'    => ! empty($F['exp']),
            'cap'    => ! empty($F['cap']),
            'open'   => ! empty($F['ob']['ok']),
        ];
        $progress = [];
        // only the pages the user must fill in count; pages that just show results are not part of the progress
        foreach (\App\Http\Controllers\AnalysisStudyController::STEPS as $k) {
            if (isset($entered[$k])) {
                $progress[] = ['key' => $k, 'state' => $entered[$k] ? 'done' : 'empty'];
            }
        }
        $empty = count(array_filter($progress, fn ($x) => $x['state'] === 'empty'));
        $total = count($progress);

        $lastDoc = $docRows->sortByDesc('updated_at')->first();
        $docNewer = $lastDoc && $lastDoc->updated_at && $s->updated_at && $lastDoc->updated_at->gt($s->updated_at);

        return [
            'progress' => $progress,
            'done'     => $total - $empty,
            'total'    => $total,
            'complete' => $empty === 0 ? 'complete' : ($empty === $total ? 'none' : 'partial'),
            'created_by_name'  => $who($s->created_by),
            'modified_by_name' => $who($docNewer ? $lastDoc->updated_by : ($lastDoc?->updated_by ?? $s->created_by)),
            'modified_at'      => ($docNewer ? $lastDoc->updated_at : $s->updated_at)?->toIso8601String(),
        ];
    }

    /** One study of THIS company, or a 404. A study of another company is never found. */
    public function find(int $companyId, int $id): FsStudy
    {
        return FsStudy::where('company_id', $companyId)->where('id', $id)->firstOrFail();
    }

    public function format(FsStudy $s, ?array $docs = null): array
    {
        $docs ??= $s->docs()->pluck('doc')->all();

        return [
            'id'             => $s->id,
            'name'           => $s->name,
            'notes'          => $s->notes,
            'status'         => $s->status,
            'scenario'       => $s->scenario,
            'start_ym'       => $s->start_ym,
            'end_ym'         => $this->addMonths($s->start_ym, max(1, (int) $s->months) - 1),
            'months'         => (int) $s->months,
            'docs'           => ['plan' => in_array('plan', $docs, true), 'fin' => in_array('fin', $docs, true), 'var' => in_array('var', $docs, true)],
            'last_opened_at' => $s->last_opened_at?->toIso8601String(),
            'updated_at'     => $s->updated_at?->toIso8601String(),
            'created_at'     => $s->created_at?->toIso8601String(),
        ];
    }

    public function touchOpened(FsStudy $s): void
    {
        FsStudy::whereKey($s->id)->update(['last_opened_at' => now()]);
    }

    // ── Create / change / copy / delete ───────────────────────────

    public function create(int $companyId, ?int $userId, array $in): FsStudy
    {
        $name = $this->cleanName($in['name'] ?? '');
        $this->assertNameFree($companyId, $name);
        $bar = $this->cleanBar($in + ['start_ym' => $this->nextMonth(), 'months' => 24, 'scenario' => 'base']);

        return FsStudy::create([
            'company_id' => $companyId,
            'name'       => $name,
            'notes'      => $this->cleanNotes($in['notes'] ?? null),
            'start_ym'   => $bar['start_ym'],
            'months'     => $bar['months'],
            'scenario'   => $bar['scenario'],
            'status'     => 'draft',
            'created_by' => $userId,
        ]);
    }

    /** Name, notes and status. Only the keys given are changed. */
    public function updateMeta(FsStudy $s, array $in): FsStudy
    {
        if (array_key_exists('name', $in)) {
            $name = $this->cleanName($in['name']);
            $this->assertNameFree($s->company_id, $name, $s->id);
            $s->name = $name;
        }
        if (array_key_exists('notes', $in)) {
            $s->notes = $this->cleanNotes($in['notes']);
        }
        if (array_key_exists('status', $in)) {
            if (! in_array($in['status'], FsStudy::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => 'Unknown status.']);
            }
            $s->status = $in['status'];
        }
        $s->save();

        return $s;
    }

    /**
     * The plan bar: scenario, first month and length. The study's columns change, and if the plan
     * document exists its scen / start / n change with them (so the two can never differ).
     */
    public function updatePlanBar(FsStudy $s, array $in, ?int $userId = null): FsStudy
    {
        $bar = $this->cleanBar($in + ['start_ym' => $s->start_ym, 'months' => $s->months, 'scenario' => $s->scenario]);

        return DB::transaction(function () use ($s, $bar, $userId) {
            $s->fill($bar)->save();
            $doc = FsStudyDoc::where('study_id', $s->id)->where('doc', 'plan')->lockForUpdate()->first();
            if ($doc) {
                $p = json_decode($doc->payload, true);
                if (is_array($p)) {
                    $p['scen']  = $bar['scenario'];
                    $p['start'] = $bar['start_ym'];
                    $p['n']     = $bar['months'];
                    if (isset($p['types']) && is_array($p['types'])) {
                        $p = FsPlanModel::fill($p);   // new months get their head and price cells
                    }
                    $doc->forceFill(['payload' => json_encode($p, self::JSON_FLAGS), 'version' => $doc->version + 1, 'updated_by' => $userId])->save();
                }
            }

            return $s;
        });
    }

    /** A full copy: columns and every document. The copy is a draft and has a free name. */
    public function duplicate(FsStudy $s, ?int $userId): FsStudy
    {
        return DB::transaction(function () use ($s, $userId) {
            $copy = FsStudy::create([
                'company_id' => $s->company_id,
                'name'       => $this->copyName($s->company_id, $s->name),
                'notes'      => $s->notes,
                'start_ym'   => $s->start_ym,
                'months'     => $s->months,
                'scenario'   => $s->scenario,
                'status'     => 'draft',
                'created_by' => $userId,
            ]);
            foreach (FsStudyDoc::where('study_id', $s->id)->get() as $d) {
                FsStudyDoc::create(['study_id' => $copy->id, 'doc' => $d->doc, 'payload' => $d->payload, 'version' => 1, 'updated_by' => $userId]);
            }

            return $copy;
        });
    }

    public function delete(FsStudy $s): void
    {
        DB::transaction(function () use ($s) {
            FsStudyDoc::where('study_id', $s->id)->delete();
            FsShareLink::where('study_id', $s->id)->delete();   // its share links go with it
            $s->delete();
        });
    }

    // ── Documents ─────────────────────────────────────────────────

    /** ['version' => n, 'payload' => array] or null when nothing has been saved yet. */
    public function docGet(FsStudy $s, string $doc): ?array
    {
        $this->assertDoc($doc);
        $row = FsStudyDoc::where('study_id', $s->id)->where('doc', $doc)->first();

        return $row ? ['version' => (int) $row->version, 'payload' => json_decode($row->payload, true)] : null;
    }

    /**
     * Saves a document and returns its new version.
     * $expected = the version the page loaded (null = the page believes nothing was saved yet).
     * A different stored version → FsStaleVersionException and nothing is written.
     */
    public function docSave(FsStudy $s, string $doc, array $payload, ?int $expected, ?int $userId = null): int
    {
        $this->assertDoc($doc);
        $json = json_encode($payload, self::JSON_FLAGS);
        if ($json === false) {
            throw ValidationException::withMessages(['payload' => 'The data could not be saved.']);
        }
        if (strlen($json) > self::MAX_DOC_BYTES) {
            throw ValidationException::withMessages(['payload' => 'The data is too large to save.']);
        }

        return DB::transaction(function () use ($s, $doc, $payload, $json, $expected, $userId) {
            // The study row is locked first, so two saves of the same study never run together.
            FsStudy::whereKey($s->id)->lockForUpdate()->first();
            $row = FsStudyDoc::where('study_id', $s->id)->where('doc', $doc)->first();

            if ($row === null) {
                if ($expected !== null && $expected !== 0) {
                    throw new FsStaleVersionException(0);
                }
                $version = 1;
                FsStudyDoc::create(['study_id' => $s->id, 'doc' => $doc, 'payload' => $json, 'version' => $version, 'updated_by' => $userId]);
            } else {
                if ($expected === null || (int) $row->version !== $expected) {
                    throw new FsStaleVersionException((int) $row->version);
                }
                $version = $row->version + 1;
                $row->forceFill(['payload' => $json, 'version' => $version, 'updated_by' => $userId])->save();
            }

            // The plan document carries the plan bar: the columns follow it.
            if ($doc === 'plan') {
                $sync = [];
                if (isset($payload['scen']) && in_array($payload['scen'], FsStudy::SCENARIOS, true)) {
                    $sync['scenario'] = $payload['scen'];
                }
                if (isset($payload['start']) && is_string($payload['start']) && $this->validYm($payload['start'])) {
                    $sync['start_ym'] = $payload['start'];
                }
                if (isset($payload['n']) && is_numeric($payload['n']) && (int) $payload['n'] >= 1 && (int) $payload['n'] <= 120) {
                    $sync['months'] = (int) $payload['n'];
                }
                if ($sync) {
                    FsStudy::whereKey($s->id)->update($sync);
                }
            }
            FsStudy::whereKey($s->id)->update(['updated_at' => now()]);

            return $version;
        });
    }

    // ── Private ───────────────────────────────────────────────────

    private function assertDoc(string $doc): void
    {
        if (! in_array($doc, FsStudyDoc::DOCS, true)) {
            abort(404);
        }
    }

    private function cleanName($name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the study a name.']);
        }
        if (mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => 'The name is too long (150 characters at most).']);
        }

        return $name;
    }

    private function cleanNotes($notes): ?string
    {
        $notes = trim((string) $notes);
        if ($notes === '') {
            return null;
        }
        if (mb_strlen($notes) > 2000) {
            throw ValidationException::withMessages(['notes' => 'The notes are too long (2000 characters at most).']);
        }

        return $notes;
    }

    private function assertNameFree(int $companyId, string $name, ?int $exceptId = null): void
    {
        $q = FsStudy::where('company_id', $companyId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);
        if ($exceptId) {
            $q->where('id', '!=', $exceptId);
        }
        if ($q->exists()) {
            throw ValidationException::withMessages(['name' => 'Another study already has this name.']);
        }
    }

    private function copyName(int $companyId, string $name): string
    {
        $base = mb_substr($name, 0, 130);
        $try  = $base . ' (copy)';
        for ($i = 2; FsStudy::where('company_id', $companyId)->whereRaw('LOWER(name) = ?', [mb_strtolower($try)])->exists(); $i++) {
            $try = $base . ' (copy ' . $i . ')';
        }

        return $try;
    }

    /** scenario, start_ym, months — each checked; anything else is refused. */
    private function cleanBar(array $in): array
    {
        $err = [];
        $scen = $in['scenario'] ?? null;
        $ym = $in['start_ym'] ?? null;
        $n = $in['months'] ?? null;
        if (! in_array($scen, FsStudy::SCENARIOS, true)) {
            $err['scenario'] = 'Choose Low, Base or High.';
        }
        if (! is_string($ym) || ! $this->validYm($ym)) {
            $err['start_ym'] = 'Choose the first month of the plan.';
        }
        if (! is_numeric($n) || ! in_array((int) $n, FsStudy::LENGTHS, true)) {
            $err['months'] = 'Choose 12, 18, 24, 36, 48 or 60 months.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['scenario' => $scen, 'start_ym' => $ym, 'months' => (int) $n];
    }

    private function validYm(string $ym): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym);
    }

    private function nextMonth(): string
    {
        return Carbon::now()->startOfMonth()->addMonth()->format('Y-m');
    }

    private function addMonths(string $ym, int $n): string
    {
        return Carbon::createFromFormat('Y-m-d', $ym . '-01')->addMonthsNoOverflow($n)->format('Y-m');
    }
}
