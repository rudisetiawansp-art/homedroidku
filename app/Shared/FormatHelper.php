<?php

declare(strict_types=1);

namespace App\Shared;

final class FormatHelper
{
    public static function rupiah(int $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        return $sign . 'Rp ' . number_format(abs($amount), 0, ',', '.');
    }

    /**
     * Parse user decimal/integer input (e.g. "2", "1.5", "1,25") into fixed-point milli integer (1000 = 1 unit).
     * Avoids floating-point drift by using pure string-to-integer math.
     */
    public static function parseQuantityToMilli(string $raw): ?int
    {
        $clean = trim(str_replace(',', '.', $raw));
        if ($clean === '' || preg_match('/^\d+(?:\.\d{1,3})?$/', $clean) !== 1) {
            return null;
        }

        $parts = explode('.', $clean, 2);
        $whole = (int) $parts[0];
        $fracStr = isset($parts[1]) ? str_pad($parts[1], 3, '0', STR_PAD_RIGHT) : '000';
        $frac = (int) $fracStr;

        if ($whole > 1000000) {
            return null;
        }

        $milli = ($whole * 1000) + $frac;
        return $milli > 0 ? $milli : null;
    }

    /**
     * Parse zero-allowed quantity (e.g. completed_quantity_milli).
     */
    public static function parseNonNegativeQuantityToMilli(string $raw): ?int
    {
        $clean = trim(str_replace(',', '.', $raw));
        if ($clean === '' || preg_match('/^\d+(?:\.\d{1,3})?$/', $clean) !== 1) {
            return null;
        }

        $parts = explode('.', $clean, 2);
        $whole = (int) $parts[0];
        $fracStr = isset($parts[1]) ? str_pad($parts[1], 3, '0', STR_PAD_RIGHT) : '000';
        $frac = (int) $fracStr;

        if ($whole > 1000000) {
            return null;
        }

        return ($whole * 1000) + $frac;
    }

    public static function formatMilli(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $abs = abs($milli);
        $whole = intdiv($abs, 1000);
        $frac = $abs % 1000;

        if ($frac === 0) {
            return $sign . number_format($whole, 0, ',', '.');
        }

        $fracTrimmed = rtrim(str_pad((string) $frac, 3, '0', STR_PAD_LEFT), '0');
        return $sign . number_format($whole, 0, ',', '.') . ',' . $fracTrimmed;
    }

    /**
     * Format milli quantity for HTML numeric input (dot decimal separator, no thousands separator).
     */
    public static function formatMilliInput(int $milli): string
    {
        $abs = max(0, $milli);
        $whole = intdiv($abs, 1000);
        $frac = $abs % 1000;
        if ($frac === 0) {
            return (string) $whole;
        }
        return $whole . '.' . rtrim(str_pad((string) $frac, 3, '0', STR_PAD_LEFT), '0');
    }

    /**
     * Exact integer calculation for line_total = round((quantity_milli * unit_price) / 1000).
     */
    public static function computeLineTotal(int $quantityMilli, int $unitPrice): int
    {
        return intdiv(($quantityMilli * $unitPrice) + 500, 1000);
    }

    /**
     * Parse Rupiah integer input (strips spaces, dots, commas, "Rp").
     */
    public static function parseRupiah(string $raw): ?int
    {
        $clean = preg_replace('/[Rp\s.,]/i', '', trim($raw));
        if ($clean === null || $clean === '' || !ctype_digit($clean)) {
            return null;
        }
        $val = (int) $clean;
        return $val >= 0 ? $val : null;
    }
}
