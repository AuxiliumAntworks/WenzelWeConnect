<?php declare(strict_types=1); ?>
<div data-spot-address-hours class="uk-margin-small-top">
    <label>
        <span><?= $side === 'sender' ? 'Ladezeiten' : 'Entladezeiten' ?> (optional)</span>
        <textarea class="uk-textarea" data-editorjs="off" data-spot-address-hours-input rows="3" name="<?= e($name) ?>[loading_schedule_hint]" placeholder="z. B. Montag: 06:00–13:00 Uhr&#10;Weitere Tage oder Hinweise bei Bedarf ergänzen"><?= e($stop['loading_schedule_hint']) ?></textarea>
    </label>
    <div class="w-small w-muted">Bekannte Zeiten ergänzen, möglichst ein Wochentag je Zeile. Gilt nur für diese Anfrage; bei Adressänderung werden die Angaben zurückgesetzt.</div>
</div>
