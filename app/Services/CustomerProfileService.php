<?php
declare(strict_types=1);

namespace App\Services;


final class CustomerProfileService
{
    public static function industries(): array {
        return [
            '' => 'Bitte wählen',
            'Automotive' => 'Automotive',
            'Bau / Baustoffe' => 'Bau / Baustoffe',
            'Chemie / Pharma' => 'Chemie / Pharma',
            'E-Commerce / Handel' => 'E-Commerce / Handel',
            'Elektronik / Technik' => 'Elektronik / Technik',
            'Industrie / Produktion' => 'Industrie / Produktion',
            'Lebensmittel' => 'Lebensmittel',
            'Maschinenbau' => 'Maschinenbau',
            'Metall / Stahl' => 'Metall / Stahl',
            'Papier / Verpackung' => 'Papier / Verpackung',
            'Textil' => 'Textil',
            'Transport / Logistik' => 'Transport / Logistik',
            'Sonstige' => 'Sonstige',
        ];
    }

    public static function plainText(mixed $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value) && function_exists('editorjs_plain_text')) {
            return trim((string)editorjs_plain_text($value));
        }
        return $value;
    }

    public static function registerNumber(mixed $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        $value = preg_replace('/^fn[\s\.\-:]*/i', '', $value) ?? $value;
        $value = preg_replace('/\s+/', '', $value) ?? $value;
        return trim($value);
    }

    public static function zvrNumber(mixed $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
        $value = preg_replace('/^(zvr|zvr-zahl|vereinsregisternummer)[\s\.\-:]*/i', '', $value) ?? $value;
        $value = preg_replace('/\D+/', '', $value) ?? $value;
        return trim($value);
    }

    public static function casNotes(mixed $value): string {
        $text = trim((string)($value ?? ''));
        if ($text === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($text) && function_exists('editorjs_plain_text')) {
            return trim((string)editorjs_plain_text($text));
        }
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && array_key_exists('blocks', $decoded) && empty($decoded['blocks'])) {
            return '';
        }
        return $text;
    }
}
