<?php declare(strict_types=1);
page_start('Angebot aus Mail','Kundenanfrage analysieren und den Angebotsentwurf vorbereiten.');
$mail=$review['mail'];$analysis=$review['analysis'];
$back='/mail?'.http_build_query(array_intersect_key($mail,array_flip(['connection_id','mailbox_id','folder_id','message_id'])));
$answer=is_string($_POST['clarification']??null)?$_POST['clarification']:$review['clarification'];
$selectedTemplate=is_scalar($_POST['block_template_id']??null)?(int)$_POST['block_template_id']:(int)($review['block_template_id']??0);
$suggested=$analysis?array_values(array_filter(array_column($analysis['services'],'block_id'))):[];
$templateMismatch=isset($templates[$selectedTemplate]) && (bool)array_diff($suggested,array_map('intval',array_column($templates[$selectedTemplate]['blocks'],'id')));
$needsClarification=$analysis && ($analysis['questions'] || trim($answer)!==trim($review['clarification']) || $templateMismatch);
?>
<link rel="stylesheet" href="/assets/admin/mail-offer.css?v=1">
<div class="w-actionbar"><div><h2 class="w-card-title">Angebot aus Mail</h2><p><?= e($mail['subject']) ?></p></div><a class="wc-button wc-button--secondary" href="<?= e($back) ?>">Zurück zur Mail</a></div>
<?php if($error!==''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<section class="wc-section"><div class="wc-section__body">
<p><strong>Absender:</strong> <?= e($mail['sender']['email']) ?></p><p><?= e($mail['match']['label']) ?></p>
<details class="wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="mail"></span><span class="wc-accordion__title">Originalen Mailtext ansehen</span><span class="wc-accordion__chevron" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body mail-offer-text"><?= e($mail['text']) ?></div></details>
<p class="w-small w-muted">Die KI erhält den Mailtext, Ihre Klarstellung, die Vorlagen-/Bausteinbezeichnungen und den Lademittelkatalog. Kundendatenbank und Preise werden nicht übermittelt. <?= $mail['has_attachments']?'Anhänge sind vorhanden; deren Inhalt wird nicht analysiert. Bitte gesondert prüfen.':'' ?></p>
</div></section>
<form method="post" class="w-form-panel" data-mail-offer-form>
<?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
<?php if($analysis): ?>
<section class="w-form-section"><h3>Erkannte Anfrage</h3><div class="mail-offer-text"><?= e(\App\Services\MailOfferDataService::note($review)) ?></div>
<?php if($analysis['services']): ?><ul><?php foreach($analysis['services'] as $service): ?><li><strong><?= e($service['description']) ?></strong><br><span class="w-small">Beleg: <?= e($service['source']) ?></span></li><?php endforeach ?></ul><?php endif ?>
</section>
<?php if($analysis['questions']): ?><section class="w-form-section uk-alert-warning" role="status"><h3>Bitte klären</h3><ul><?php foreach($analysis['questions'] as $question): ?><li><?= e($question) ?></li><?php endforeach ?></ul><p>Beantworten Sie die Rückfragen unten und analysieren Sie erneut. Alternativ können Sie die Leistung manuell zuordnen und die Klärung bestätigen.</p></section><?php endif ?>
<?php endif ?>
<section class="w-form-section"><label for="mail-offer-clarification">Klarstellung / Antworten auf Rückfragen</label><textarea class="uk-textarea" data-editorjs="off" id="mail-offer-clarification" name="clarification" data-mail-offer-original="<?= e($review['clarification']) ?>" rows="5" maxlength="6000"><?= e($answer) ?></textarea>
<button class="wc-button wc-button--primary uk-margin-small-top" type="submit" name="action" value="analyse"><?= $analysis?'Mit Klarstellung erneut analysieren':'Mail mit KI analysieren' ?></button><span class="uk-margin-small-left" data-mail-offer-status role="status"></span></section>
<?php if($analysis): ?>
<section class="w-form-section"><h3>Angebotsvorlage auswählen</h3><p>Das Angebot wird ausschließlich aus einer vollständigen Vorlage erstellt. Alle enthaltenen Bausteine und die verbindlichen Vorlagen-Pflichtbausteine werden übernommen. Die KI schlägt die fachliche Zuordnung vor; Sie bestätigen die Vorlage.</p>
<label for="mail-offer-block-search">Vorlagen filtern</label><input class="uk-input" type="search" id="mail-offer-block-search" placeholder="Leistung oder Vorlage suchen …" data-mail-offer-filter>
<?php if(!$templates): ?><div class="uk-alert-warning">Keine aktive Angebotsvorlage vorhanden. Bitte zuerst eine vollständige Vorlage in der Angebotsverwaltung anlegen.</div><?php endif ?>
<div class="mail-offer-blocks"><?php foreach($templates as $template): ?>
<label class="mail-offer-block"><input class="uk-radio" type="radio" name="block_template_id" value="<?= (int)$template['id'] ?>" data-mail-offer-mismatch="<?= array_diff($suggested,array_map('intval',array_column($template['blocks'],'id')))?'1':'0' ?>"<?= (int)$template['id']===$selectedTemplate?' checked':'' ?><?= !$template['available']?' disabled':'' ?>>
<span><strong><?= e($template['name']) ?></strong>
<?php if($template['available']&&$suggested&&!array_diff($suggested,array_map('intval',array_column($template['blocks'],'id')))): ?><small>Enthält die erkannten Leistungsbausteine – fachliche Eignung prüfen.</small><?php endif ?>
<small><?= e(implode(' · ',array_column($template['blocks'],'name'))) ?></small>
<?php if(!$template['available']): ?><small>Nicht verwendbar: Vorlage leer oder Bausteine fehlen bzw. sind deaktiviert.</small><?php endif ?>
</span></label><?php endforeach ?></div>
<div data-mail-offer-clarification-confirmation data-mail-offer-questions="<?= $analysis['questions']?'1':'0' ?>"<?= !$needsClarification?' hidden':'' ?>>
<p><label><input class="uk-checkbox" type="checkbox" name="resolved" value="1"<?= !$needsClarification?' disabled':'' ?>> Meine Ergänzungen klären die offenen Fragen.</label></p>
<p class="w-small w-muted">Nur bestätigen, wenn Sie die Rückfragen, Ihre Änderungen oder eine abweichende Vorlagenzuordnung selbst geklärt haben und ohne erneute KI-Analyse fortfahren möchten.</p>
</div>
<p><label><input class="uk-checkbox" type="checkbox" name="reviewed" value="1"> Angaben und Angebotsvorlage sind korrekt.</label></p>
<button class="wc-button wc-button--primary" type="submit" name="action" value="prepare">Weiter zu den Angebotsdaten</button></section>
<?php endif ?>
</form><script src="/assets/admin/mail-offer.js?v=2" defer></script>
<?php page_end(); ?>
