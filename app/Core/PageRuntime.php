<?php

namespace App\Core;

final class PageRuntime
{
    private static bool $newStructure = false;

    public static function markNewStructure(): void
    {
        self::$newStructure = true;
    }

    public static function isNewStructure(): bool
    {
        return self::$newStructure;
    }

    public static function architectureLabel(): string
    {
        return self::$newStructure ? 'Neue Struktur' : 'Monolith';
    }
}
