<?php

declare(strict_types=1);

namespace App\Http;

use PDOStatement;

final class Row
{
    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $key, int $default = 0): int
    {
        $val = $row[$key] ?? $default;
        return is_int($val) || is_numeric($val) ? (int) $val : $default;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableInt(array $row, string $key): ?int
    {
        $val = $row[$key] ?? null;
        if ($val === null) {
            return null;
        }
        return is_int($val) || is_numeric($val) ? (int) $val : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function float(array $row, string $key, float $default = 0.0): float
    {
        $val = $row[$key] ?? $default;
        return is_float($val) || is_int($val) || is_numeric($val) ? (float) $val : $default;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableFloat(array $row, string $key): ?float
    {
        $val = $row[$key] ?? null;
        if ($val === null) {
            return null;
        }
        return is_float($val) || is_int($val) || is_numeric($val) ? (float) $val : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function str(array $row, string $key, string $default = ''): string
    {
        $val = $row[$key] ?? $default;
        return is_string($val) || is_int($val) || is_float($val) ? (string) $val : $default;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableStr(array $row, string $key): ?string
    {
        $val = $row[$key] ?? null;
        if ($val === null) {
            return null;
        }
        return is_string($val) || is_int($val) || is_float($val) ? (string) $val : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function fetchAssoc(PDOStatement $stmt): ?array
    {
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        /** @var array<string, mixed> $row */
        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function fetchAllAssoc(PDOStatement $stmt): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }
}
