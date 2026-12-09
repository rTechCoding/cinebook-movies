<?php
declare(strict_types=1);

namespace CineBook\Core;

class Validator
{
    public static function requireFields(array $input, array $fields): array
    {
        $missing = [];
        foreach ($fields as $field) {
            if (!isset($input[$field]) || (is_string($input[$field]) && trim($input[$field]) === '')) {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    public static function email(string $email): bool
    {
        return filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function username(string $username): bool
    {
        return preg_match('/^[a-zA-Z0-9_]{3,32}$/', trim($username)) === 1;
    }

    public static function strongPassword(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Password must contain at least one letter and one number.';
        }
        return null;
    }

    public static function mediaType(string $type): bool
    {
        return in_array($type, ['movie', 'book'], true);
    }

    public static function externalId(string $id): bool
    {
        return preg_match('/^[a-zA-Z0-9_\-:]{1,120}$/', $id) === 1;
    }

    public static function intRange(mixed $value, int $min, int $max, int $default): int
    {
        if (!is_numeric($value)) {
            return $default;
        }
        $n = (int) $value;
        return max($min, min($max, $n));
    }
}
