<?php

namespace App\Support;

/**
 * Formats and computes monetary values stored as BIGINT smallest units (IDR = Rupiah, USD = cents).
 * Avoids floating-point storage and currency formatting drift.
 */
final class Money
{
    public const CURRENCIES = ['IDR', 'USD'];

    public const TAX_MODE_EXCLUDE = 'exclude';

    public const TAX_MODE_INCLUDE = 'include';

    public const TAX_MODES = [self::TAX_MODE_EXCLUDE, self::TAX_MODE_INCLUDE];

    public static function normalizeCurrency(?string $currency): string
    {
        $code = strtoupper(trim((string) $currency));

        return in_array($code, self::CURRENCIES, true) ? $code : 'IDR';
    }

    public static function normalizeTaxMode(?string $mode): string
    {
        $clean = strtolower(trim((string) $mode));

        return in_array($clean, self::TAX_MODES, true) ? $clean : self::TAX_MODE_EXCLUDE;
    }

    public static function decimals(string $currency): int
    {
        return self::normalizeCurrency($currency) === 'USD' ? 2 : 0;
    }

    public static function prefix(string $currency): string
    {
        return match (self::normalizeCurrency($currency)) {
            'USD' => 'USD (¢)',
            default => 'Rp',
        };
    }

    /**
     * Parses a formatted or raw monetary input string (e.g. "3.000.000", "-500.000", 3000000) into integer smallest units.
     */
    public static function parseInput(mixed $value, bool $allowNegative = false): int
    {
        if (is_int($value)) {
            return $allowNegative ? $value : max(0, $value);
        }

        if (is_float($value)) {
            $int = (int) round($value);

            return $allowNegative ? $int : max(0, $int);
        }

        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return 0;
        }

        $isNegative = str_starts_with($raw, '-');
        if ($isNegative && ! $allowNegative) {
            return 0;
        }

        $digits = preg_replace('/[^0-9]/', '', $raw) ?? '';
        if ($digits === '') {
            return 0;
        }

        $amount = (int) $digits;

        return $isNegative ? -$amount : $amount;
    }

    /**
     * Formats an integer or numeric string for display inside a masked money input (e.g. 3000000 -> "3.000.000").
     */
    public static function formatInput(mixed $value, bool $allowNegative = false): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        $int = self::parseInput($value, $allowNegative);
        $sign = $allowNegative && $int < 0 ? '-' : '';

        return $sign.number_format(abs($int), 0, ',', '.');
    }

    public static function format(int $amount, string $currency = 'IDR', bool $signed = false): string
    {
        $currency = self::normalizeCurrency($currency);
        $sign = '';
        if ($amount < 0) {
            $sign = '-';
        } elseif ($signed && $amount > 0) {
            $sign = '+';
        }

        $abs = abs($amount);

        if ($currency === 'USD') {
            $dollars = intdiv($abs, 100);
            $cents = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

            return $sign.'$'.number_format($dollars, 0, '.', ',').'.'.$cents;
        }

        return $sign.'Rp '.number_format($abs, 0, ',', '.');
    }

    public static function calculateSubtotal(float|int|string $quantity, int $unitPrice): int
    {
        $qty = max(0.0, (float) $quantity);
        $price = max(0, $unitPrice);

        return (int) round($qty * $price);
    }

    /**
     * Computes taxable base, tax amount, and final total for either exclusive (added on top)
     * or inclusive (extracted from already-taxed prices) tax modes using integer smallest units.
     *
     * @return array{tax_mode: string, taxable_base: int, tax_percent: float, tax_amount: int, total: int}
     */
    public static function calculateTax(
        int $afterDiscount,
        float|int|string|null $taxPercent,
        ?string $taxMode = self::TAX_MODE_EXCLUDE,
    ): array {
        $base = max(0, $afterDiscount);
        $taxRate = max(0.0, min(100.0, (float) ($taxPercent ?? 0)));
        $mode = self::normalizeTaxMode($taxMode);

        if ($taxRate <= 0.0) {
            return [
                'tax_mode' => $mode,
                'taxable_base' => $base,
                'tax_percent' => 0.0,
                'tax_amount' => 0,
                'total' => $base,
            ];
        }

        if ($mode === self::TAX_MODE_INCLUDE) {
            $taxableBase = (int) round($base / (1 + ($taxRate / 100)));
            $taxAmount = max(0, $base - $taxableBase);

            return [
                'tax_mode' => $mode,
                'taxable_base' => $taxableBase,
                'tax_percent' => $taxRate,
                'tax_amount' => $taxAmount,
                'total' => $base,
            ];
        }

        $taxAmount = (int) round($base * $taxRate / 100);

        return [
            'tax_mode' => $mode,
            'taxable_base' => $base,
            'tax_percent' => $taxRate,
            'tax_amount' => $taxAmount,
            'total' => $base + $taxAmount,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{subtotal_items: int, discount_amount: int, after_discount: int, tax_mode: string, taxable_base: int, tax_percent: float, tax_amount: int, initial_amount: int}
     */
    public static function estimateBreakdown(
        array $items,
        int|string|null $manualInitialAmount,
        int|string|null $discountAmount,
        float|int|string|null $taxPercent,
        ?string $taxMode = self::TAX_MODE_EXCLUDE,
    ): array {
        $discount = self::parseInput($discountAmount ?? 0);
        $mode = self::normalizeTaxMode($taxMode);

        if ($items !== []) {
            $subtotal = 0;
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $subtotal += self::calculateSubtotal(
                    $item['quantity'] ?? 1,
                    self::parseInput($item['unit_price'] ?? 0),
                );
            }
            $afterDiscount = max(0, $subtotal - $discount);
            $tax = self::calculateTax($afterDiscount, $taxPercent, $mode);

            return [
                'subtotal_items' => $subtotal,
                'discount_amount' => $discount,
                'after_discount' => $afterDiscount,
                'tax_mode' => $tax['tax_mode'],
                'taxable_base' => $tax['taxable_base'],
                'tax_percent' => $tax['tax_percent'],
                'tax_amount' => $tax['tax_amount'],
                'initial_amount' => $tax['total'],
            ];
        }

        $manual = self::parseInput($manualInitialAmount ?? 0);

        return [
            'subtotal_items' => $manual,
            'discount_amount' => 0,
            'after_discount' => $manual,
            'tax_mode' => $mode,
            'taxable_base' => $manual,
            'tax_percent' => 0.0,
            'tax_amount' => 0,
            'initial_amount' => $manual,
        ];
    }
}
