<?php declare(strict_types=1); ?>
<table class="offer-acceptance-signature">
    <tbody>
        <tr><th class="acceptance-party">Kunde</th><td class="acceptance-gap"></td><th class="acceptance-party"><?= e($tenantParty ?? 'Mandant') ?></th></tr>
        <tr><td class="acceptance-signature-line"><hr class="acceptance-rule"></td><td></td><td class="acceptance-signature-line"><hr class="acceptance-rule"></td></tr>
        <tr><td class="acceptance-label">Unterschrift</td><td></td><td class="acceptance-label">Unterschrift</td></tr>
        <tr><td class="acceptance-writing-line"><hr class="acceptance-rule"></td><td></td><td class="acceptance-writing-line"><hr class="acceptance-rule"></td></tr>
        <tr><td class="acceptance-label">Ort</td><td></td><td class="acceptance-label">Ort</td></tr>
        <tr><td class="acceptance-writing-line"><hr class="acceptance-rule"></td><td></td><td class="acceptance-writing-line"><hr class="acceptance-rule"></td></tr>
        <tr><td class="acceptance-label">Datum</td><td></td><td class="acceptance-label">Datum</td></tr>
    </tbody>
</table>
