<?php

namespace App\Services;

use App\Models\DocumentSequence;
use App\Support\Brand;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Atomic, database-locked universal document numbering engine for Core System modules
 * (Purchase Orders, Invoices, Receipts, Delivery Notes, Service Tickets, Member IDs).
 *
 * Supported pattern placeholders:
 * - {PREFIX}    : Sanitized uppercase prefix (defaults to Brand::codePrefix())
 * - {YYYY}      : 4-digit year in configured site timezone
 * - {YY}        : 2-digit year in configured site timezone
 * - {MM}        : 2-digit month (01..12)
 * - {DD}        : 2-digit day (01..31)
 * - {ROMAN_MM}  : Roman numeral month (I..XII)
 * - {SEQ:N}     : Zero-padded sequence number of width N (1..12, default 4)
 * - {SEQ}       : Zero-padded 4-digit sequence number
 */
class SequenceGenerator
{
    public const RESET_YEARLY = 'yearly';

    public const RESET_MONTHLY = 'monthly';

    public const RESET_DAILY = 'daily';

    public const RESET_NEVER = 'never';

    private const ROMAN_MONTHS = [
        1 => 'I',
        2 => 'II',
        3 => 'III',
        4 => 'IV',
        5 => 'V',
        6 => 'VI',
        7 => 'VII',
        8 => 'VIII',
        9 => 'IX',
        10 => 'X',
        11 => 'XI',
        12 => 'XII',
    ];

    public function __construct(private SiteSettings $settings) {}

    /**
     * Atomically increments the counter for ($scopeKey, $reset period) under row-level lock
     * and returns the formatted document number.
     */
    public function next(
        string $scopeKey,
        string $pattern = '{PREFIX}/{YYYY}/{MM}/{SEQ:4}',
        string $reset = self::RESET_YEARLY,
        ?CarbonInterface $at = null,
        ?string $prefixOverride = null,
        int $minFloor = 0,
    ): string {
        $normalizedScope = $this->normalizeScope($scopeKey);
        $moment = $this->resolveMoment($at);
        $periodKey = $this->resolvePeriodKey($reset, $moment);
        $prefix = $this->normalizePrefix($prefixOverride);

        $number = DB::transaction(function () use ($normalizedScope, $periodKey, $minFloor): int {
            $row = $this->lockOrCreateRow($normalizedScope, $periodKey);
            $nextNumber = max((int) $row->last_number, max(0, $minFloor)) + 1;
            $row->update(['last_number' => $nextNumber]);

            return $nextNumber;
        });

        return $this->formatPattern($pattern, $number, $moment, $prefix);
    }

    /**
     * Read-only preview of what the next generated document number would look like without incrementing.
     */
    public function peek(
        string $scopeKey,
        string $pattern = '{PREFIX}/{YYYY}/{MM}/{SEQ:4}',
        string $reset = self::RESET_YEARLY,
        ?CarbonInterface $at = null,
        ?string $prefixOverride = null,
        int $minFloor = 0,
    ): string {
        $current = $this->current($scopeKey, $reset, $at);
        $moment = $this->resolveMoment($at);
        $prefix = $this->normalizePrefix($prefixOverride);

        return $this->formatPattern($pattern, max($current, max(0, $minFloor)) + 1, $moment, $prefix);
    }

    /**
     * Returns the last issued sequence integer for the given scope and reset bucket (0 if none yet).
     */
    public function current(
        string $scopeKey,
        string $reset = self::RESET_YEARLY,
        ?CarbonInterface $at = null,
    ): int {
        $normalizedScope = $this->normalizeScope($scopeKey);
        $periodKey = $this->resolvePeriodKey($reset, $this->resolveMoment($at));

        return (int) (DocumentSequence::query()
            ->where('scope_key', $normalizedScope)
            ->where('period_key', $periodKey)
            ->value('last_number') ?? 0);
    }

    public static function romanMonth(int $month): string
    {
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException("Month must be between 1 and 12, got [{$month}].");
        }

        return self::ROMAN_MONTHS[$month];
    }

    private function lockOrCreateRow(string $scopeKey, string $periodKey): DocumentSequence
    {
        $row = DocumentSequence::query()
            ->where('scope_key', $scopeKey)
            ->where('period_key', $periodKey)
            ->lockForUpdate()
            ->first();

        if ($row instanceof DocumentSequence) {
            return $row;
        }

        try {
            DB::transaction(function () use ($scopeKey, $periodKey): void {
                DocumentSequence::create([
                    'scope_key' => $scopeKey,
                    'period_key' => $periodKey,
                    'last_number' => 0,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Concurrent worker created the counter row first; re-read with lock below.
        }

        return DocumentSequence::query()
            ->where('scope_key', $scopeKey)
            ->where('period_key', $periodKey)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function normalizeScope(string $scopeKey): string
    {
        $trimmed = strtolower(trim($scopeKey));
        if ($trimmed === '' || preg_match('/^[a-z0-9][a-z0-9._:-]{0,95}$/', $trimmed) !== 1) {
            throw new InvalidArgumentException('Sequence scope_key must be 1-96 characters of [a-z0-9._:-].');
        }

        return $trimmed;
    }

    private function normalizePrefix(?string $prefixOverride): string
    {
        $raw = $prefixOverride !== null && trim($prefixOverride) !== ''
            ? trim($prefixOverride)
            : Brand::codePrefix();

        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9\/_-]/', '', $raw));

        return $clean !== '' ? substr($clean, 0, 24) : 'DOC';
    }

    private function resolveMoment(?CarbonInterface $at): CarbonImmutable
    {
        $zone = (string) ($this->settings->get('timezone', 'Asia/Jakarta') ?: 'Asia/Jakarta');

        return ($at ? CarbonImmutable::instance($at) : CarbonImmutable::now('UTC'))->setTimezone($zone);
    }

    private function resolvePeriodKey(string $reset, CarbonImmutable $moment): string
    {
        return match ($reset) {
            self::RESET_YEARLY => $moment->format('Y'),
            self::RESET_MONTHLY => $moment->format('Y-m'),
            self::RESET_DAILY => $moment->format('Y-m-d'),
            self::RESET_NEVER => 'global',
            default => throw new InvalidArgumentException("Unsupported sequence reset policy [{$reset}]."),
        };
    }

    private function formatPattern(string $pattern, int $number, CarbonImmutable $moment, string $prefix): string
    {
        $replaced = strtr($pattern, [
            '{PREFIX}' => $prefix,
            '{YYYY}' => $moment->format('Y'),
            '{YY}' => $moment->format('y'),
            '{MM}' => $moment->format('m'),
            '{DD}' => $moment->format('d'),
            '{ROMAN_MM}' => self::romanMonth((int) $moment->format('n')),
        ]);

        $replaced = (string) preg_replace_callback('/\{SEQ(?::(\d{1,2}))?\}/', static function (array $matches) use ($number): string {
            $width = isset($matches[1]) ? max(1, min(12, (int) $matches[1])) : 4;

            return str_pad((string) $number, $width, '0', STR_PAD_LEFT);
        }, $replaced);

        return $replaced;
    }
}
