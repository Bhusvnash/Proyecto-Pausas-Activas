<?php

declare(strict_types=1);

namespace App\Http;

final class InputValidator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    public static function requiredString(
        array $data,
        string $field,
        array &$errors,
        int $maxLen = 255
    ): string {
        $value = $data[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            $errors[$field] = 'Campo obligatorio.';
            return '';
        }
        $trimmed = trim($value);
        if (mb_strlen($trimmed) > $maxLen) {
            $errors[$field] = "Máximo {$maxLen} caracteres.";
        }
        return $trimmed;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    public static function optionalString(
        array $data,
        string $field,
        array &$errors,
        int $maxLen = 255
    ): ?string {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            return null;
        }
        if (!is_string($data[$field])) {
            $errors[$field] = 'Debe ser texto.';
            return null;
        }
        $trimmed = trim($data[$field]);
        if (mb_strlen($trimmed) > $maxLen) {
            $errors[$field] = "Máximo {$maxLen} caracteres.";
        }
        return $trimmed;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    public static function requiredInt(
        array $data,
        string $field,
        array &$errors,
        int $min = 0,
        int $max = PHP_INT_MAX
    ): int {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            $errors[$field] = 'Campo obligatorio.';
            return $min;
        }
        $raw = $data[$field];
        if (!is_int($raw) && !(is_string($raw) && preg_match('/^-?\d+$/', $raw) === 1)) {
            $errors[$field] = 'Debe ser un número entero.';
            return $min;
        }
        $val = (int) $raw;
        if ($val < $min || $val > $max) {
            $errors[$field] = "Debe estar entre {$min} y {$max}.";
        }
        return $val;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    public static function optionalInt(
        array $data,
        string $field,
        array &$errors,
        int $min = 1,
        int $max = PHP_INT_MAX
    ): ?int {
        if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
            return null;
        }
        return self::requiredInt($data, $field, $errors, $min, $max);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function boolValue(array $data, string $field, bool $default = true): bool
    {
        if (!array_key_exists($field, $data) || $data[$field] === null) {
            return $default;
        }
        $val = $data[$field];
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val)) {
            return $val !== 0;
        }
        if (is_string($val)) {
            return in_array(strtolower(trim($val)), ['1', 'true', 'si', 'sí'], true);
        }
        return $default;
    }

    public static function positiveIdParam(string $raw, string $label = 'id'): int
    {
        if (preg_match('/^\d+$/', $raw) !== 1 || (int) $raw <= 0) {
            throw new ValidationException([$label => 'Identificador inválido.']);
        }
        return (int) $raw;
    }
}
