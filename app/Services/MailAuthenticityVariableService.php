<?php
declare(strict_types=1);
namespace App\Services;

/** Resolve only at transport time, using the reserved proof for this exact message. */
final class MailAuthenticityVariableService
{
    public static function catalog(): array
    {
        return [['token'=>'{mail.pruefziffer}', 'label'=>'Prüfziffer', 'group'=>'Echtheitsprüfung',
            'description'=>'Prüfcode dieser E-Mail; wird beim Versand eingesetzt. Ohne verfügbare Echtheitsprüfung leer.'],
            ['token'=>'{mail.pruefhinweis}', 'label'=>'Kompakter Prüfhinweis', 'group'=>'Echtheitsprüfung',
                'description'=>'Kompakter Prüfbereich mit Button, Unternehmen und Prüfcode für die Fußzeile; wird ausschließlich an dieser Stelle beim Versand eingesetzt. Ohne verfügbare Echtheitsprüfung leer.']];
    }

    public static function replace(string $body, ?array $proof, bool $html = false): string
    {
        // Generated codes contain only hexadecimal digits and hyphens, safe in text and HTML.
        $code = (string)($proof['code'] ?? '');
        // Render only when requested; previews and stored templates retain their tokens.
        $compact = $proof !== null && str_contains($body, '{mail.pruefhinweis}')
            ? \App\Views\AuthenticityMailRenderer::compact($html, $proof) : '';
        return strtr($body, ['{{mail.pruefziffer}}'=>$code, '{mail.pruefziffer}'=>$code,
            '{{mail.pruefhinweis}}'=>$compact, '{mail.pruefhinweis}'=>$compact]);
    }
}
