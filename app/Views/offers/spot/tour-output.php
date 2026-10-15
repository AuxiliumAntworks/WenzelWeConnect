<?php
use App\Services\OfferFreightTourService as Tours;
use App\Views\OfferFreightSpotRenderer as Freight;
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$features = [];
$descriptionHtml = editorjs_html($tour['description']);
foreach (Tours::FLAGS as $key => $label) $features[] = $label.': '.($tour[$key] === '1' ? 'Ja' : 'Nein');
$cell = 'border-bottom:0.25mm solid #f0f3f6;padding:8px 7px;vertical-align:top;color:#202634;font-size:10pt;line-height:1.42;';
$header = 'padding:5px 7px;vertical-align:bottom;text-align:left;color:#7a8491;font-size:8.1pt;font-weight:bold;text-transform:uppercase;letter-spacing:.25px;';
?>
<div style="margin:14px 0 9px 0;page-break-inside:avoid;">
    <table style="width:100%;border-collapse:separate;border-spacing:0;margin:0;font-size:10pt;border-top:0.9mm solid #82BC21;page-break-inside:avoid;">
        <tr><td style="width:72%;padding:7px 9px;vertical-align:middle;"><span style="font-size:7.6pt;color:#6d7785;text-transform:uppercase;letter-spacing:.45px;font-weight:bold;">Fracht Tour</span><br><span style="font-size:11.2pt;color:#111429;font-weight:700;line-height:1.3;"><?= $escape($heading) ?></span></td><td style="width:28%;padding:7px 9px;text-align:right;vertical-align:middle;"><span style="display:inline-block;padding:3px 8px;background:#111429;color:#ffffff;font-size:8pt;font-weight:bold;letter-spacing:.3px;">Tour</span></td></tr>
    </table>
    <table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 7px 0;font-size:10pt;border-left:0.2mm solid #cbd2da;">
        <tr><td style="padding:8px 9px;vertical-align:top;"><span style="color:#6d7785;font-size:7.8pt;font-weight:bold;">Startpunkt</span><br><?= $escape(trim((string)($tour['start_location'] ?? '')) ?: 'Nicht angegeben') ?></td></tr>
    </table>
    <table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 7px 0;font-size:8.9pt;line-height:1.38;border-left:0.2mm solid #cbd2da;">
        <?php for ($i = 0, $count = max(count($tour['loading']), count($tour['unloading'])); $i < $count; $i++): ?>
        <tr>
            <?php foreach (['loading'=>'Ladestelle', 'unloading'=>'Entladestelle'] as $side => $label): ?>
            <?php if ($side === 'unloading'): ?><td style="width:8%;padding:8px 2px;text-align:center;color:#82BC21;font-size:15pt;">&#8594;</td><?php endif; ?>
            <td style="width:46%;padding:8px 9px;vertical-align:top;">
                <?php if (isset($tour[$side][$i])): $stop = $tour[$side][$i]; ?>
                <span style="font-size:7.4pt;color:#6d7785;text-transform:uppercase;font-weight:bold;letter-spacing:.35px;"><?= $escape($label.' '.($i+1).' · '.($stop['kind'] === 'area' ? 'Bereich' : 'Adresse')) ?></span><br>
                <span style="color:#111429;font-weight:600;"><?= nl2br($escape($stop['kind'] === 'area' ? $stop['area'] : Tours::addressText($stop))) ?><br><?= $escape(\App\Services\CountryDisplayService::name($stop['country'], $countryOptions ?? [])) ?></span>
                <?php endif; ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <?php endfor; ?>
    </table>
    <table style="width:100%;border-collapse:separate;border-spacing:0;margin:0 0 7px 0;font-size:10pt;border-left:0.2mm solid #cbd2da;">
        <tr><td style="padding:8px 9px;vertical-align:top;"><span style="color:#6d7785;font-size:7.8pt;font-weight:bold;">Endpunkt</span><br><?= $escape(trim((string)($tour['end_location'] ?? '')) ?: 'Nicht angegeben') ?></td></tr>
    </table>
    <table style="width:100%;border-collapse:collapse;border-spacing:0;margin:0;font-size:10pt;border-bottom:0.2mm solid #cbd2da;">
        <thead><tr><th style="<?= $header ?>width:40%;padding-left:0;">Abrechnung</th><th style="<?= $header ?>width:35%;">Leistungsmerkmale</th><th style="<?= $header ?>width:25%;text-align:right;padding-right:0;">Tarif</th></tr></thead>
    </table>
    <table style="width:100%;border-collapse:collapse;border-spacing:0;margin:0;font-size:10pt;">
        <tbody><tr>
            <td style="<?= $cell ?>width:40%;padding-left:0;">
                <?= $escape(Tours::UNITS[$tour['unit']]) ?>
                <?php if ($quote && $quote['units'] !== null): ?>
                <br><?= $escape((string)$quote['units']) ?> Abrechnungseinheiten<br>
                <?= $escape(str_replace('T', ' ', $tour['start_at'])) ?> bis <?= $escape(str_replace('T', ' ', $tour['end_at'])) ?> (Europe/Vienna)
                <?php else: ?><br>Abrechnung nach tatsächlichem Zeitaufwand.<?php endif; ?>
            </td>
            <td style="<?= $cell ?>width:35%;"><?= nl2br($escape(implode("\n", $features))) ?></td>
            <td style="<?= $cell ?>width:25%;padding-right:0;text-align:right;color:#111429;font-weight:700;white-space:nowrap;"><?= $quote ? $escape(Freight::moneyText($quote['rate_cents']/100, $currencyPrefix)) : '—' ?></td>
        </tr>
        <?php if ($descriptionHtml !== ''): ?><tr><td colspan="3" style="<?= $cell ?>padding-left:0;"><span style="color:#6d7785;font-size:7.8pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">Beschreibung</span><br><?= $descriptionHtml ?></td></tr><?php endif; ?>
        <?php if (!$quote): ?><tr><td colspan="3" style="<?= $cell ?>">Tourtarif / Zeitraum unvollständig – bitte prüfen.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php if ($quote && $quote['total_cents'] !== null): ?>
    <table style="width:100%;border-collapse:separate;border-spacing:0;margin:12px 0 2px 0;font-size:10pt;border-top:0.45mm solid #111429;"><tr><td style="width:65%;padding:8px 0 0;text-align:left;color:#111429;font-size:9.5pt;font-weight:600;">Gesamtpreis Tour</td><td style="width:35%;padding:8px 0 0 7px;text-align:right;color:#111429;white-space:nowrap;"><span style="color:#6d7785;font-size:7.7pt;font-weight:bold;text-transform:uppercase;letter-spacing:.35px;">Gesamtpreis</span><br><strong style="font-size:12.4pt;"><?= $escape(Freight::moneyText($quote['total_cents']/100, $currencyPrefix)) ?></strong></td></tr></table>
    <?php endif; ?>
</div>
