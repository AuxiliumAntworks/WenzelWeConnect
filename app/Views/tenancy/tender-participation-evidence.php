<?php if(!empty($participationEvidence['submissions'])||!empty($participationEvidence['results'])): ?>
<section class="wc-section"><header class="wc-section__header"><h2 class="wc-section__title">Nachweise früherer Teilnahmen</h2></header><div class="wc-section__body">
<p>Diese Nachweise bleiben unverändert erhalten. Sie gelten nicht als Abgabe oder Ergebnis einer wieder aufgenommenen Teilnahme.</p>
<?php foreach($participationEvidence['submissions'] as $receipt): ?>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="icon: file-text" aria-hidden="true"></span><span class="wc-accordion__title">Abgabe #<?= (int)$receipt['id'] ?> · <?= e(date('d.m.Y H:i',strtotime($receipt['submitted_at']))) ?><?= $receipt['withdrawn_at']?' · Zurückgenommen':'' ?></span><span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
<dl class="uk-description-list"><dt>Kanal und Ziel</dt><dd><?= e(['email'=>'E-Mail','portal'=>'Kundenportal','other'=>'Sonstiger Weg'][$receipt['channel']]??$receipt['channel']) ?> · <?= e($receipt['destination']) ?></dd><dt>Externer Nachweis</dt><dd><?= e($receipt['external_reference']) ?></dd><dt>Notiz</dt><dd><?= nl2br(e($receipt['note']??'')) ?></dd><dt>Freigaberunde</dt><dd>#<?= (int)$receipt['approval_id'] ?></dd></dl>
</div></details>
<?php endforeach; ?>
<?php foreach($participationEvidence['results'] as $outcome): ?>
<p><strong><?= $outcome['outcome']==='won'?'Gewonnen':'Verloren' ?></strong> · <?= e(date('d.m.Y H:i',strtotime($outcome['decided_at']))) ?> · Abgabe #<?= (int)$outcome['submission_id'] ?><?= $outcome['withdrawn_at']?' · Zurückgenommen':'' ?><br><?= e($outcome['external_reference']) ?><br><?= nl2br(e($outcome['reason']??'')) ?><br><?= nl2br(e($outcome['note']??'')) ?></p>
<?php endforeach; ?>
</div></section>
<?php endif; ?>
