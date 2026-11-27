<?php
declare(strict_types=1);
// Testseite für den Abschnitt „Zahlungsbedingungen“ im Angebotsformular (Nutzerauftrag 10.11.2026).
// Rendert die echte Teilansicht im Raster des Abschnitts „Notizen“ mit den Stylesheets des Layouts.
require_once dirname(__DIR__, 2).'/vendor/autoload.php';
require_once dirname(__DIR__, 2).'/app/Helpers/helpers.php';
if (!function_exists('selected')) { function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; } }
if (!function_exists('checked')) { function checked(mixed $value): string { return $value ? ' checked' : ''; } }

$mode = $argv[1] ?? 'standard';
$offer = ['customer_id'=>10, 'load_securing_mode'=>'customer', 'show_load_securing'=>0, 'payment_override_mode'=>'customer'];
$offerPaymentStandard = '2 % Skonto in 7 Tagen, netto 21 Tage · Fakturenlauf: alle 14 Tage';
$offerFormMessage = '';
if ($mode === 'custom' || $mode === 'error') {
    $offer = ['payment_override_mode'=>'custom', 'payment_override_net_days'=>60, 'payment_override_invoice_cycle'=>'jeweils zum Monatsende, gesammelt für alle Niederlassungen der Unternehmensgruppe',
        'payment_override_tiers_json'=>'[{"days":10,"discount_percent":3.0},{"days":20,"discount_percent":1.5}]'] + $offer;
}
if ($mode === 'error') {
    $offerFormMessage = 'Zahlungsbedingungen: Skonto: Der Prozentsatz muss mit jeder späteren Stufe sinken. Ihre Eingaben bleiben erhalten.';
}
if ($mode === 'new') { $offerPaymentStandard = ''; $offer['customer_id'] = 0; }
// Nutzerauftrag 25.11.2026: Zusatztext je Angebot (Migration 549).
$offerPaymentNoteEnabled = true;
$offerPaymentNoteStandard = $mode === 'note-none' ? '' : 'Rechnungsversand: ausschließlich elektronisch per Mail';
if ($mode === 'note-custom' || $mode === 'note-error') { $offer['payment_note_mode'] = 'custom'; $offer['payment_note_text'] = 'Rechnung per Post an die Buchhaltung der gesamten Unternehmensgruppe mit allen Niederlassungen'; }
if ($mode === 'note-error') { $offerFormMessage = 'Zahlungsbedingungen: Der Zusatztext für die Zahlungsbedingungen darf nur eine Zeile enthalten. Ihre Eingaben bleiben erhalten.'; }
$asset = static fn(string $path): string => '/'.$path;
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    .'<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css">'
    .'<link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system">'
    .'<main class="w-main"><div class="uk-container"><form method="post" action="/save" class="w-card uk-card uk-card-default uk-card-body">';
if ($offerFormMessage !== '') echo '<div class="uk-alert-danger" role="alert">'.e($offerFormMessage).'</div>';
echo '<select name="customer_id" id="offer-customer-select" hidden><option value="10"'.((int)$offer['customer_id']===10?' selected':'').'>Synthetische Kunde GmbH</option><option value="11">Andere AG</option><option value="0"'.((int)$offer['customer_id']===0?' selected':'').'></option></select>';
echo '<div class="w-form-section"><h3 class="w-section-title">Notizen</h3><div class="uk-grid-small" uk-grid>';
echo '<div class="uk-width-1-2@m"><label>Kundennotiz</label><textarea class="uk-textarea" rows="5" name="customer_note"></textarea></div>';
echo '<div class="uk-width-1-2@m"><label>Interne Notiz</label><textarea class="uk-textarea" rows="5" name="internal_note"></textarea></div>';
echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted uk-margin-small-bottom">Unternehmensstandard übernehmen, für dieses Angebot abweichend definieren oder deaktivieren.</div></div>';
echo '<div class="uk-width-1-2@m"><label>Vorgabe</label><select class="uk-select" name="load_securing_mode"><option value="customer" selected>Unternehmensstandard übernehmen</option></select></div>';
echo '<div class="uk-width-1-2@m"><label>Darstellung</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="show_load_securing" value="1"> Im Angebots-PDF darstellen</label></div>';
require dirname(__DIR__, 2).'/app/Views/offers/payment-terms-field.php';
echo '</div></div><div class="uk-margin-top"><button class="uk-button w-primary" type="submit">Angebot speichern</button></div></form></div></main>'
    .'<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
