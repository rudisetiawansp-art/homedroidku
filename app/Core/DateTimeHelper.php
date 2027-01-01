<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

final class DateTimeHelper
{
    public const UTC_FORMAT = 'Y-m-d\TH:i:s\Z';

    public static function nowUtc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(self::UTC_FORMAT);
    }

    public static function utcFromOffsetSeconds(int $offsetSeconds): string
    {
        $ts = time() + $offsetSeconds;
        return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('UTC'))->format(self::UTC_FORMAT);
    }

    /**
     * Parse user-submitted local datetime (e.g. from <input type="datetime-local"> or "Y-m-d H:i")
     * and normalize to ISO-8601 UTC string. Returns null if invalid.
     */
    public static function localInputToUtc(?string $value, string $timezone = 'Asia/Jakarta'): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $tz = self::safeTimezone($timezone);
        $formats = [
            'Y-m-d\TH:i',
            'Y-m-d\TH:i:s',
            'Y-m-d H:i',
            'Y-m-d H:i:s',
            'Y-m-d',
        ];

        foreach ($formats as $fmt) {
            $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $trimmed, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            if ($dt !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $dt->setTimezone(new DateTimeZone('UTC'))->format(self::UTC_FORMAT);
            }
        }

        try {
            $dt = new DateTimeImmutable($trimmed, $tz);
            return $dt->setTimezone(new DateTimeZone('UTC'))->format(self::UTC_FORMAT);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Convert stored UTC string to value suitable for <input type="datetime-local"> (Y-m-d\TH:i).
     */
    public static function utcToLocalInput(?string $utcValue, string $timezone = 'Asia/Jakarta'): string
    {
        $dt = self::parseUtc($utcValue);
        if ($dt === null) {
            return '';
        }
        return $dt->setTimezone(self::safeTimezone($timezone))->format('Y-m-d\TH:i');
    }

    /**
     * Format stored UTC datetime for UI display in configured timezone & date format.
     */
    public static function formatDisplay(
        ?string $utcValue,
        string $timezone = 'Asia/Jakarta',
        string $dateFormat = 'd/m/Y',
        bool $includeTime = true
    ): string {
        $dt = self::parseUtc($utcValue);
        if ($dt === null) {
            return '—';
        }
        $local = $dt->setTimezone(self::safeTimezone($timezone));
        $fmt = $includeTime ? ($dateFormat . ' H:i') : $dateFormat;
        return $local->format($fmt);
    }

    /**
     * Start and end of "today" in the user's timezone, returned as UTC ISO-8601 bounds.
     *
     * @return array{0: string, 1: string}
     */
    public static function todayUtcBounds(string $timezone = 'Asia/Jakarta'): array
    {
        $tz = self::safeTimezone($timezone);
        $nowLocal = new DateTimeImmutable('now', $tz);
        $start = $nowLocal->setTime(0, 0, 0)->setTimezone(new DateTimeZone('UTC'))->format(self::UTC_FORMAT);
        $end = $nowLocal->setTime(23, 59, 59)->setTimezone(new DateTimeZone('UTC'))->format(self::UTC_FORMAT);
        return [$start, $end];
    }

    public static function parseUtc(?string $utcValue): ?DateTimeImmutable
    {
        if ($utcValue === null || trim($utcValue) === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($utcValue, new DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function safeTimezone(string $timezone): DateTimeZone
    {
        try {
            return new DateTimeZone($timezone);
        } catch (\Throwable) {
            return new DateTimeZone('Asia/Jakarta');
        }
    }
}
