<?php

namespace App\Services;

use App\Models\FsShareLink;
use App\Models\FsStudy;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  FsShareService — Financial Studies, phase F8 (share links)
//
//  No financial calculation lives here. It owns the life of a link:
//    create   a new link for one study (token, expiry day, sections, print)
//    list     the links of one study, newest first, each with its status
//    revoke   the owner deletes a link
//    resolve  a token from the address → the usable link, or null (see below)
//    recordView  count one open of the viewer page
//
//  📌 METHODOLOGY REFERENCE: StudyShareLinkLifecycle  (#69, docs/METHODOLOGY_69_StudyShareLinkLifecycle.md)
//
//  The one rule that protects the outsider's view: resolve() answers null for a token that
//  never existed, one that expired, one the owner deleted, and one whose study is gone.
//  The caller cannot tell them apart, so neither can the person holding the address.
// ══════════════════════════════════════════════════════════════════

class FsShareService
{
    public const TOKEN_LENGTH  = 48;    // 62^48 ≈ 2^285 possible tokens
    public const DEFAULT_DAYS  = 30;
    public const MAX_LINKS     = 50;    // active links per study
    public const LABEL_MAX     = 100;

    /** The furthest expiry the owner may choose, in days from today. Change it with config('fs.share_max_days'). */
    public function maxDays(): int
    {
        return max(1, (int) config('fs.share_max_days', 365));
    }

    // ── Creating ──────────────────────────────────────────────────

    /**
     * $in: label (text, optional) · expires_on ('YYYY-MM-DD', optional = today + 30 days)
     *      sections (list of fc | fp | var, at least one; default fc + fp) · allow_print (bool, default false)
     * Returns ['link' => the formatted row, 'token' => the clear token, shown once and also recoverable by the owner].
     */
    public function create(FsStudy $study, ?int $userId, array $in): array
    {
        $label    = $this->cleanLabel($in['label'] ?? null);
        $expires  = $this->cleanExpiry($in['expires_on'] ?? null);
        $sections = $this->cleanSections($in['sections'] ?? null);
        $print    = filter_var($in['allow_print'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return DB::transaction(function () use ($study, $userId, $label, $expires, $sections, $print) {
            // the study row is locked, so two requests cannot both pass the limit
            FsStudy::whereKey($study->id)->lockForUpdate()->first();
            $active = FsShareLink::where('study_id', $study->id)->whereNull('revoked_at')->where('expires_at', '>=', now())->count();
            if ($active >= self::MAX_LINKS) {
                throw ValidationException::withMessages(['label' => 'This study already has ' . self::MAX_LINKS . ' active links. Delete one first.']);
            }

            $token = Str::random(self::TOKEN_LENGTH);
            $link  = FsShareLink::create([
                'study_id'    => $study->id,
                'token_hash'  => $this->hash($token),
                'token_enc'   => Crypt::encryptString($token),
                'label'       => $label,
                'mode'        => 'live',
                'sections'    => json_encode($sections),
                'allow_print' => $print,
                'expires_at'  => $expires,
                'created_by'  => $userId,
            ]);

            return ['link' => $this->format($link, $token), 'token' => $token];
        });
    }

    // ── Reading ───────────────────────────────────────────────────

    /** Every link of the study, newest first (deleted ones stay in the list, marked deleted). */
    public function list(FsStudy $study): array
    {
        return FsShareLink::where('study_id', $study->id)->orderByDesc('id')->get()
            ->map(fn (FsShareLink $l) => $this->format($l))->all();
    }

    /** 'deleted' (the owner removed it), 'expired' (its last day has passed) or 'active'. */
    public function status(FsShareLink $l): string
    {
        if ($l->revoked_at !== null) {
            return 'deleted';
        }

        return $l->expires_at->lt(now()) ? 'expired' : 'active';
    }

    public function format(FsShareLink $l, ?string $token = null): array
    {
        $status = $this->status($l);
        $token ??= $status === 'active' ? $this->tokenOf($l) : null;

        return [
            'id'             => $l->id,
            'label'          => $l->label,
            'status'         => $status,
            'sections'       => $l->sectionList(),
            'allow_print'    => (bool) $l->allow_print,
            'mode'           => $l->mode,
            'expires_on'     => $l->expires_at->format('Y-m-d'),
            'created_at'     => $l->created_at?->toIso8601String(),
            'last_viewed_at' => $l->last_viewed_at?->toIso8601String(),
            'view_count'     => (int) $l->view_count,
            // a deleted or expired link is never handed out again
            'url'            => ($status === 'active' && $token !== null) ? route('shared.show', $token) : null,
        ];
    }

    // ── Deleting ──────────────────────────────────────────────────

    /** The owner deletes a link. A link of another study is not found. Deleting twice is harmless. */
    public function revoke(FsStudy $study, int $linkId): void
    {
        $link = FsShareLink::where('study_id', $study->id)->where('id', $linkId)->firstOrFail();
        if ($link->revoked_at === null) {
            $link->forceFill(['revoked_at' => now()])->save();
        }
    }

    // ── The viewer's side ─────────────────────────────────────────

    /**
     * The usable link for a token from an address, or null.
     * Null for: no such token · deleted · expired · its study no longer exists. (Same answer for all four.)
     */
    public function resolve(?string $token): ?FsShareLink
    {
        $token = (string) $token;
        if ($token === '' || strlen($token) > 200) {
            return null;
        }
        $link = FsShareLink::where('token_hash', $this->hash($token))->first();
        if ($link === null || $this->status($link) !== 'active') {
            return null;
        }
        $study = FsStudy::find($link->study_id);
        if ($study === null) {
            return null;
        }
        $link->setRelation('study', $study);

        return $link;
    }

    /** One more open of the viewer page. The count is raised inside the database, so two opens at once are both counted. */
    public function recordView(FsShareLink $l): void
    {
        FsShareLink::whereKey($l->id)->update([
            'view_count'     => DB::raw('view_count + 1'),
            'last_viewed_at' => now(),
        ]);
    }

    public function allows(FsShareLink $l, string $section): bool
    {
        return in_array($section, $l->sectionList(), true);
    }

    // ── Private ───────────────────────────────────────────────────

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function tokenOf(FsShareLink $l): ?string
    {
        try {
            return Crypt::decryptString($l->token_enc);
        } catch (DecryptException $e) {
            return null;   // the application key changed: the owner makes a new link
        }
    }

    private function cleanLabel($label): ?string
    {
        $label = preg_replace('/\s+/u', ' ', trim((string) $label));
        if ($label === '') {
            return null;
        }
        if (mb_strlen($label) > self::LABEL_MAX) {
            throw ValidationException::withMessages(['label' => 'The label can be up to ' . self::LABEL_MAX . ' characters.']);
        }

        return $label;
    }

    /** End of the chosen day. No date = today + 30 days. Not in the past, not beyond the maximum. */
    private function cleanExpiry($date): Carbon
    {
        if ($date === null || $date === '') {
            return now()->addDays(self::DEFAULT_DAYS)->endOfDay();
        }
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw ValidationException::withMessages(['expires_on' => 'Choose the last day the link works.']);
        }
        try {
            $day = Carbon::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable $e) {
            $day = false;
        }
        if (! $day || $day->format('Y-m-d') !== $date) {
            throw ValidationException::withMessages(['expires_on' => 'Choose the last day the link works.']);
        }
        if ($day->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['expires_on' => 'The last day cannot be in the past.']);
        }
        if ($day->gt(now()->startOfDay()->addDays($this->maxDays()))) {
            throw ValidationException::withMessages(['expires_on' => 'A link can last at most ' . $this->maxDays() . ' days.']);
        }

        return $day->endOfDay();
    }

    /** Only the known sections, in a fixed order, no repeats. At least one. Default: Forecast and Financial Planning (Variance is off). */
    private function cleanSections($sections): array
    {
        if ($sections === null) {
            return ['fc', 'fp'];
        }
        $picked = array_values(array_intersect(FsShareLink::SECTIONS, array_map('strval', (array) $sections)));
        if (! $picked) {
            throw ValidationException::withMessages(['sections' => 'Choose at least one part of the study to share.']);
        }

        return $picked;
    }
}
