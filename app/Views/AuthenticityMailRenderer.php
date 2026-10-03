<?php
declare(strict_types=1);
namespace App\Views;

final class AuthenticityMailRenderer
{
    /** Inline-safe fragment: the editor may place the variable inside a paragraph. */
    public static function compact(bool $html, array $proof): string
    {
        $notice = 'Versanddatum, Betreff und Absender vergleichen. Der Code bestätigt keinen unveränderten Mailinhalt.';
        if (!$html) {
            return 'E-Mail prüfen · '.$proof['tenant_name']."\nPrüfcode: ".$proof['code']."\n".$proof['url']."\n".$notice;
        }
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $button = SystemMailRenderer::withLinkButton('<a href="'.$e($proof['url']).'">E-Mail prüfen</a>',
            $proof['url'], 'E-Mail prüfen', $proof['primary']);
        return '<span style="display:inline-block;max-width:100%;'.\App\Services\MailStyleService::base('1.45').';font-size:smaller;">'
            .$button.' <strong>'.$e($proof['tenant_name']).'</strong><br>'
            .'Prüfcode: <strong style="overflow-wrap:anywhere;word-break:break-word;">'.$e($proof['code']).'</strong><br>'
            .$notice.'</span>';
    }

    public static function append(string $body, bool $html, array $proof): string
    {
        if (!$html) {
            return $body."\n\nE-Mail prüfen · ".$proof['tenant_name']."\nPrüfcode: ".$proof['code']."\n".$proof['url']."\nBitte Versanddatum, Betreff und Absender mit dieser Nachricht vergleichen. Ein gültiger Code allein bestätigt nicht den unveränderten Mailinhalt.";
        }
        $e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Existing shared mail typography and button pattern; do not reparse or restyle the original mail.
        $footer = '<div style="'.\App\Services\MailStyleService::signature().'"><p><strong>E-Mail prüfen · '.$e($proof['tenant_name']).'</strong></p>'
            .'<p>Prüfcode: <strong>'.$e($proof['code']).'</strong></p>'
            .SystemMailRenderer::offerPortalActions('', $proof['url'], $proof['primary'], \App\Services\MailStyleService::base())
            .'<p>Bitte Versanddatum, Betreff und Absender vergleichen. Ein gültiger Code allein bestätigt nicht den unveränderten Mailinhalt.</p></div>';
        $footer = str_replace('Angebot in WeConnect öffnen', 'E-Mail prüfen', $footer);
        $end = strripos($body, '</body>');
        return $end === false ? $body.$footer : substr($body, 0, $end).$footer.substr($body, $end);
    }
}
