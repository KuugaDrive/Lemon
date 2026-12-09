<?php

namespace App\Support;

use Carbon\Carbon;

class InputSanitizer
{
    /**
     * Escape karakter wildcard SQL LIKE (\, %, _) agar input pencarian diperlakukan sebagai literal.
     */
    public static function escapeLike(?string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $value));
    }

    /**
     * Pastikan parameter bulan berada pada rentang valid 1..12.
     */
    public static function clampMonth(mixed $value, ?int $default = null): int
    {
        $fallback = $default ?? (int) now()->month;
        if (! is_numeric($value)) {
            return $fallback;
        }

        $month = (int) $value;

        return ($month >= 1 && $month <= 12) ? $month : $fallback;
    }

    /**
     * Pastikan parameter tahun berada pada rentang wajar 2000..2100.
     */
    public static function clampYear(mixed $value, ?int $default = null): int
    {
        $fallback = $default ?? (int) now()->year;
        if (! is_numeric($value)) {
            return $fallback;
        }

        $year = (int) $value;

        return ($year >= 2000 && $year <= 2100) ? $year : $fallback;
    }

    /**
     * Validasi tanggal format Y-m-d secara aman tanpa melempar exception.
     */
    public static function safeDate(mixed $value, ?string $default = null): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return $default;
        }

        $trimmed = trim($value);
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed);
        } catch (\Throwable) {
            return $default;
        }

        if (! $parsed || $parsed->format('Y-m-d') !== $trimmed) {
            return $default;
        }

        return $parsed->toDateString();
    }
}
