<?php
declare(strict_types=1);

namespace App\Services;


final class PersonNameService
{
    public static function parts(string $name): array {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if ($name === '') { return ['first_name'=>'', 'last_name'=>'']; }
        $parts = explode(' ', $name);
        if (count($parts) === 1) { return ['first_name'=>$name, 'last_name'=>'']; }
        $lastName = array_pop($parts);
        return ['first_name'=>trim(implode(' ', $parts)), 'last_name'=>trim((string)$lastName)];
    }

    public static function display(string $firstName, string $lastName, string $fallback = ''): string {
        $name = trim(preg_replace('/\s+/', ' ', trim($firstName).' '.trim($lastName)) ?? '');
        $fallback = trim(preg_replace('/\s+/', ' ', $fallback) ?? $fallback);
        return $name !== '' ? $name : $fallback;
    }

    public static function admin(array $row, string $fallbackKey = 'name'): string {
        $firstName = trim((string)($row['first_name'] ?? ''));
        $lastName = trim((string)($row['last_name'] ?? ''));
        $fallback = trim((string)($row[$fallbackKey] ?? $row['name'] ?? ''));
        if ($firstName === '' && $lastName === '' && $fallback !== '') {
            $parts = \App\Services\PersonNameService::parts($fallback);
            $firstName = $parts['first_name'];
            $lastName = $parts['last_name'];
        }
        if ($lastName !== '' && $firstName !== '') { return $lastName.', '.$firstName; }
        if ($lastName !== '') { return $lastName; }
        if ($firstName !== '') { return $firstName; }
        return $fallback;
    }
}
