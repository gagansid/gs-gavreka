<?php

namespace App\Support;

/**
 * Formats and computes monetary values stored as BIGINT smallest units (IDR = Rupiah, USD = cents).
 * Avoids floating-point storage and currency formatting drift.
 */
final class Money
{
    public const CURRENCIES = ['IDR', 'USD'];

    public static function normalizeCurrency(?string $currency): string
    {
        $code = strtoupper(trim((string) $currency));

        return in_array($code, self::CURRENCIES, true) ? $code : 'IDR';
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
     * @param  array<int, array<string, mixed>>  $items
     * @return array{subtotal_items: int, discount_amount: int, after_discount: int, tax_percent: float, tax_amount: int, initial_amount: int}
     */
    public static function estimateBreakdown(
        array $items,
        int|string|null $manualInitialAmount,
        int|string|null $discountAmount,
        float|int|string|null $taxPercent,
    ): array {
        $discount = self::parseInput($discountAmount ?? 0);
        $taxRate = max(0.0, min(100.0, (float) ($taxPercent ?? 0)));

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
            $taxAmount = (int) round($afterDiscount * $taxRate / 100);
            $initial = $afterDiscount + $taxAmount;

            return [
                'subtotal_items' => $subtotal,
                'discount_amount' => $discount,
                'after_discount' => $afterDiscount,
                'tax_percent' => $taxRate,
                'tax_amount' => $taxAmount,
                'initial_amount' => $initial,
            ];
        }

        $manual = self::parseInput($manualInitialAmount ?? 0);

        return [
            'subtotal_items' => $manual,
            'discount_amount' => 0,
            'after_discount' => $manual,
            'tax_percent' => 0.0,
            'tax_amount' => 0,
            'initial_amount' => $manual,
        ];
    }
}
