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
        int $manualInitialAmount,
        int $discountAmount,
        float $taxPercent,
    ): array {
        $discount = max(0, $discountAmount);
        $taxRate = max(0.0, min(100.0, $taxPercent));

        if ($items !== []) {
            $subtotal = 0;
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $subtotal += self::calculateSubtotal(
                    $item['quantity'] ?? 1,
                    (int) ($item['unit_price'] ?? 0),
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

        $manual = max(0, $manualInitialAmount);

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
