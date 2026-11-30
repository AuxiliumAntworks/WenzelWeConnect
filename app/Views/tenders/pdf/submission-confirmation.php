<?php $withLetterhead=is_string($data['letterhead']??null); ?>
<table class="header<?= $withLetterhead ? ' header--letterhead' : '' ?>"><tr><td<?= $withLetterhead ? ' height="38mm"' : '' ?>>
<?php if(!$withLetterhead): ?><?php if($design['logo'] !== ''): ?><img src="<?= $e($design['logo']) ?>" height="30" alt=""><br><?php endif; ?>
<span class="brand"><?= $text($data['tenant_name']) ?></span><br><?php endif; ?>
<h1>Versandbestätigung</h1>
<p class="title"><?= $text($t['title']) ?></p>
<?php if($manual): ?><p class="kind">Manuell erfasste Abgabe</p><?php endif; ?>
</td></tr></table>

<h2>Ausschreibung</h2>
<table class="facts">
<tr><td class="label">Nummer</td><td>#<?= (int)$t['id'] ?></td></tr>
<tr><td class="label">Titel</td><td><?= $text($t['title']) ?></td></tr>
<tr><td class="label">Abgabefrist</td><td><?= $e($date($t['submission_deadline'] ?? null)) ?></td></tr>
</table>

<h2>Empfänger</h2>
<table class="facts">
<?php foreach($recipient as $label=>$value): ?><tr><td class="label"><?= $e($label) ?></td><td><?= $text($value) ?></td></tr><?php endforeach; ?>
</table>

<h2><?= $manual ? 'Abgabe' : 'Versand' ?></h2>
<table class="facts">
<?php foreach($dispatch as $label=>$value): ?><tr><td class="label"><?= $e($label) ?></td><td><?= $text($value) ?></td></tr><?php endforeach; ?>
</table>

<h2>Dokumente</h2>
<?php if(!$data['documents']): ?>
<p><?= $manual ? 'Das Ergebnispaket der Freigaberunde enthält keine Dokumente.' : 'Es wurden keine Dokumente bereitgestellt; versendet wurde nur die Nachricht.' ?></p>
<?php else: ?>
<p class="small"><?= $manual ? 'Ergebnisdokumente der Freigaberunde, die dieser Abgabe zugrunde liegt.' : 'Dateien, die dem Kunden über den Downloadlink bereitgestellt wurden.' ?></p>
<table class="documents"><thead><tr><th width="44%">DOKUMENT</th><th width="10%">VERSION</th><th width="12%" class="numeric">GRÖSSE</th><th width="34%">SHA-256</th></tr></thead><tbody>
<?php foreach($data['documents'] as $document): ?><tr><td><?= $text($document['name']) ?></td><td><?= (int)$document['version'] > 0 ? (int)$document['version'] : '–' ?></td><td class="numeric"><?= $e($size($document['size'])) ?></td><td class="hash"><?= $e($hash((string)$document['sha256'])) ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
<?php if(($data['package_sha256'] ?? '') !== '' && $data['has_package']): ?><p class="small">Prüfsumme des Gesamtpakets (SHA-256): <?= $e($hash((string)$data['package_sha256'])) ?></p><?php endif; ?>

<p class="note">Erstellt am <?= $e($date($data['created_at'])) ?> in WeConnect.<?php if(!empty($data['reconciled'])): ?> Der Ausgang dieses Versands wurde nachträglich als versendet geklärt.<?php endif; ?><?php if(!$manual && ($data['sender'] ?? null) === null): ?> Das Absenderpostfach wurde bei diesem Versand noch nicht gespeichert.<?php endif; ?></p>
