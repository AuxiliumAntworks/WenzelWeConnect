<?php
$check=$target['vat_check'] ?? null;
$vatLabels=['valid'=>'UID gültig','invalid'=>'UID ungültig','failed'=>'Prüfung nicht erfolgreich'];
$vatFields=['checked_at'=>'Geprüft am','uid'=>'Geprüfte UID','name_score'=>'Firmenname – Übereinstimmung','address_score'=>'Adresse – Übereinstimmung','vies_name'=>'Firmenname laut UID-Prüfung','vies_address'=>'Adresse laut UID-Prüfung'];
$normalizeUid=static fn($value)=>strtoupper(preg_replace('/[^a-z0-9]/i','',(string)$value));
$checkedUid=$normalizeUid($check['uid'] ?? '');
$uidMismatch=$check && (($source['uid_number']!=='' && $normalizeUid($source['uid_number'])!==$checkedUid) || (!empty($target['fields']['uid_number']) && $normalizeUid($target['fields']['uid_number'])!==$checkedUid));
?>
<section class="sn-vat-check uk-margin-top" aria-label="Letzte UID-Prüfung des Unternehmens">
<h4>Letzte UID-Prüfung des Unternehmens</h4>
<p class="sn-vat-empty"<?= $check ? ' hidden' : '' ?>><?= $target ? 'Keine gespeicherte UID-Prüfung vorhanden.' : 'Bitte ein Unternehmen zum Vergleich auswählen.' ?></p>
<div class="sn-vat-result"<?= $check ? '' : ' hidden' ?>>
<p><strong class="sn-vat-status"><?= e($vatLabels[$check['status'] ?? ''] ?? '') ?></strong></p>
<p class="sn-vat-uid-warning uk-text-warning"<?= $uidMismatch ? '' : ' hidden' ?>>Die geprüfte UID weicht von der UID im Import oder in den aktuellen WeConnect-Stammdaten ab.</p>
<dl class="sn-vat-fields">
<?php foreach ($vatFields as $key=>$label): ?><div><dt><?= e($label) ?></dt><dd data-vat-field="<?= e($key) ?>"><?php if (str_ends_with($key,'_score')): ?><?= isset($check[$key]) ? (int)$check[$key].' %' : 'nicht prüfbar' ?><?php else: ?><?= e(($check[$key] ?? '') ?: '—') ?><?php endif; ?></dd></div><?php endforeach; ?>
</dl>
<p class="w-small" data-vat-field="message"><?= e($check['message'] ?? '') ?></p>
<p class="w-small">Die Prozentwerte beziehen sich auf die Unternehmensdaten zum Prüfzeitpunkt. Sie sind keine separate Prüfung der Import- oder Niederlassungsadresse.</p>
<details><summary>Damals geprüfte WeConnect-Stammdaten</summary>
<p data-vat-field="system_name"><?= e(($check['system_name'] ?? '') ?: '—') ?></p>
<p data-vat-field="system_address"><?= e(($check['system_address'] ?? '') ?: '—') ?></p>
<p data-vat-field="comparison_summary"><?= e($check['comparison_summary'] ?? '') ?></p>
</details>
</div>
</section>
