<?php declare(strict_types=1); page_start('Angebotsentwurf erstellt'); ?>
<div class="uk-alert-success" role="status">Der Angebotsentwurf mit den ausgewählten Bausteinen wurde erstellt. Prüfen und ergänzen Sie die Angaben vor dem Versand.</div>
<?php if(!empty($review['archive_warning'])): ?><div class="uk-alert-warning" role="alert"><?= e($review['archive_warning']) ?></div><?php endif ?>
<div class="w-actions"><a class="wc-button wc-button--primary" href="/system/offers/show?id=<?= (int)$review['offer_id'] ?>">Angebot öffnen</a></div>
<section class="w-form-section"><h2>Bei Bedarf Preis bei der Disposition anfragen</h2><p>Die bestehende WeConnect-Preisanfrage wird mit den erkannten Angaben vorbereitet. Bitte Transportdaten prüfen und den Disponenten manuell auswählen. Es wurde noch keine Preisanfrage versendet.</p>
<?php $types=array_values(array_unique(array_filter(array_column($review['analysis']['relations'],'type'),static fn($v)=>in_array($v,['ltl','ftl'],true))));if(!$types)$types=['ltl']; ?>
<?php if(count($types)>1): ?><p>Die Anfrage enthält Teilladung und Komplettladung. Bitte dafür getrennte Preisanfragen erstellen.</p><?php endif ?>
<div class="w-actions"><?php foreach($types as $type): ?><a class="wc-button wc-button--secondary" href="/system/offers/price-requests/create?mail_offer_token=<?= e($token) ?>&amp;mail_type=<?= e($type) ?>"><?= $type==='ftl'?'Komplettladung-Preisanfrage vorbereiten':'Teilladung-/Stückgut-Preisanfrage vorbereiten' ?></a><?php endforeach ?></div>
<p class="w-small w-muted">Nach der Dispo-Antwort können die Werte über die vorhandene Übernahmefunktion in den Frachtkosten-SPOT-Baustein übernommen werden. Andere Leistungstypen werden im jeweiligen Baustein bearbeitet.</p></section>
<?php page_end(); ?>
