<?php
declare(strict_types=1);
namespace App\Services;

/** Rejoin a token split by identical, attribute-free editor formatting runs. */
final class EditorVariableTokenService
{
    public static function joinFormattingRuns(string $html): string
    {
        if (!str_contains($html, '{') || !str_contains($html, '</')) return $html;
        $boundaries = [];
        foreach (['small', 'strong', 'b', 'em', 'i', 'u', 's', 'strike'] as $tag) {
            $boundaries[] = '</'.$tag.'><'.$tag.'>';
        }
        $boundary = '(?:'.implode('|', array_map(static fn(string $v): string => preg_quote($v, '~'), $boundaries)).')';
        // Skip complete tags/comments so their attribute values never become text tokens.
        $markup = '<!--.*?-->|<(?:[^\'"<>]|"[^"]*"|\'[^\']*\')*>';
        $token = '\\{\\{?[A-Za-z_](?:[A-Za-z0-9_.]|'.$boundary.')*\\}\\}?';
        return preg_replace_callback('~(?:'.$markup.')(*SKIP)(*F)|'.$token.'~s', static function (array $match) use ($boundaries): string {
            $joined = str_replace($boundaries, '', $match[0]);
            // Do not reinterpret malformed braces, changed styles, whitespace or line breaks.
            return preg_match('/^(?:\\{[A-Za-z_][A-Za-z0-9_.]*\\}|\\{\\{[A-Za-z_][A-Za-z0-9_.]*\\}\\})$/D', $joined)
                ? $joined : $match[0];
        }, $html) ?? $html;
    }
}
