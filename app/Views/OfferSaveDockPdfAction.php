<?php
declare(strict_types=1);
namespace App\Views;

/**
 * Nutzerauftrag 12.11.2026: PDF-Icon in der Bausteinleiste (Bausteinbearbeitung und Frachtkosten).
 * Der Klick speichert wie „Baustein speichern“ und öffnet danach das gespeicherte Angebot als PDF
 * im selben benannten Tab wie „PDF öffnen“ auf der Angebotsseite.
 * Nutzerentscheidungen 12.11.2026: ganz links in der Leiste vor „Bearbeitungsstatus“;
 * auf dem Handy (bis 700 px) rechts neben der Status-Auswahl.
 */
final class OfferSaveDockPdfAction
{
    public const BESIDE_STATUS = 'status';
    public const IN_ACTIONS = 'actions';

    /** @param string $submitAttributes bereits escapte Attribute des bestehenden Speicherbefehls */
    public static function html(int $offerId, bool $savedNow, string $submitAttributes, string $placement = self::BESIDE_STATUS): string
    {
        $script = dirname(__DIR__, 2).'/public/assets/admin/offer-save-dock-pdf.js';
        $version = is_file($script) ? substr((string)hash_file('sha256', $script), 0, 12) : '0';
        return '<button class="uk-button wc-button--icon w-block-action w-block-action--pdf'.($placement === self::BESIDE_STATUS ? ' w-block-action--pdf-status' : '').'" type="submit" '.$submitAttributes
            .' data-offer-pdf-url="/system/offers/pdf?id='.$offerId.'" data-offer-pdf-target="wc-offer-pdf-'.$offerId.'"'
            .($savedNow ? ' data-offer-pdf-saved="1"' : '')
            .' title="Speichert und öffnet das Angebot als PDF in einem neuen Tab"><span aria-hidden="true" uk-icon="file-pdf"></span><span class="uk-hidden-visually">Speichern und PDF öffnen</span></button>'
            .'<script src="/assets/admin/offer-save-dock-pdf.js?v='.$version.'" defer></script>';
    }
}
