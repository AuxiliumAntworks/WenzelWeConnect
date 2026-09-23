<?php
use App\Admin\Ui;
use App\Services\OfferStatusService;
$base=$listPath.'?tenant='.(int)$tenantId;
$labels=array_column(OfferStatusService::defaults(),1,0);
$types=['position'=>'Position','text'=>'Text','subtotal'=>'Zwischensumme','optional'=>'Optionale Position'];
$number=static fn(mixed $value,int $digits=2): string=>number_format((float)$value,$digits,',','.');
page_start('Angebot '.$offer['offer_number'], $offer['title']);
?>
<div class="wc-stack wc-stack--vertical">
<?= Ui::alert('Diese lokale Ansicht zeigt Angebotsdaten, Positionen, Bausteinübersicht und gespeicherte Frachtpositionen. Anlage, Grunddatenbearbeitung, Kopieren und Versionieren sind bei entsprechender Berechtigung möglich. PDF-Ausgabe, dokumentgebundene Freigabe und PDF-Versand stehen bei entsprechender Berechtigung zur Verfügung. Noch nicht unterstützte PDF-Inhalte werden vor der Ausgabe gemeldet.','info','Lokaler Mandantenpilot') ?>
<div class="wc-stack"><?= Ui::badge($tenant['name'],'neutral','world') ?><?= Ui::button('Zur Übersicht',$base,'secondary','arrow-left') ?></div>
<?php foreach(($tenantOperations??[]) as $path=>$label): ?><?= Ui::button($label,'/system/offers/'.$path.'?'.http_build_query(['id'=>$offer['id'],'tenant'=>$tenantId]),'secondary','file-text') ?><?php endforeach; ?>
<?php if(!empty($canViewTenantArchives)): ?><?= Ui::button('PDF-Archiv','/system/offers/pdf-archives?id='.(int)$offer['id'].'&tenant='.(int)$tenantId,'secondary','file-text') ?><?php endif; ?>
<?php if(!empty($canEditTenantOffer)): ?><?= Ui::button('Bearbeiten','/system/offers/edit?id='.(int)$offer['id'].'&tenant='.(int)$tenantId,'secondary','pencil') ?><?php endif; ?>
<?php foreach(($tenantCloneActions??[]) as $action=>$label): ?><?= Ui::button($label,'/system/offers/'.($action==='duplicate'?'duplicate':'create-version').'?source_id='.(int)$offer['id'].'&tenant='.(int)$tenantId,'secondary','copy') ?><?php endforeach; ?>
<?php if(!empty($statusFields)): require __DIR__.'/offer-status.php'; endif; ?>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Angebotsgrunddaten</h2></div></header>
<div class="wc-section__body">
<dl>
<?php foreach(['Angebotsnummer'=>$offer['offer_number'],'Titel'=>$offer['title'],'Kunde'=>$offer['customer_name'],'Kundennummer'=>$offer['main_customer_number'],'Projekt'=>$offer['project_name'],'Status'=>OfferStatusService::label($offer['status'],$labels),'Angebotsdatum'=>$offer['offer_date'],'Gültig bis'=>$offer['valid_until'],'Währung'=>$offer['currency']] as $label=>$value): ?>
<dt><?= e($label) ?></dt><dd><?= e($value !== null && $value !== '' ? $value : '—') ?></dd>
<?php endforeach; ?>
</dl>
</div></section>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Angebotspositionen</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if(!$items): ?>
<?= Ui::emptyState('Keine gespeicherten Positionen','Dieses Angebot enthält keine Positionen in diesem Bereich. Bausteine und Frachttarife können gesonderte Leistungen enthalten.','file-text') ?>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive">
<thead><tr><th>Position</th><th>Menge</th><th>Einzelpreis</th><th>Rabatt</th><th>USt.</th><th>Netto</th></tr></thead><tbody>
<?php foreach($items as $item): $isText=$item['item_type']==='text'; ?>
<tr>
<td data-label="Position"><strong><?= e($item['title']) ?></strong><p class="wc-field__help"><?= e($types[$item['item_type']] ?? 'Position') ?><?= $item['is_optional'] && $item['item_type']!=='optional' ? ' · Optional' : '' ?></p>
<?php if($item['description']): ?><p><?= nl2br(e($item['description'])) ?></p><?php endif; ?></td>
<td data-label="Menge"><?= $isText || $item['item_type']==='subtotal' ? '—' : e($number($item['quantity'],3).' '.($item['unit'] ?? '')) ?></td>
<td data-label="Einzelpreis"><?= $isText || $item['item_type']==='subtotal' ? '—' : e($number($item['unit_price']).' '.$offer['currency']) ?></td>
<td data-label="Rabatt"><?= $isText || $item['item_type']==='subtotal' ? '—' : e($number($item['discount_percent']).' %') ?></td>
<td data-label="USt."><?= $isText || $item['item_type']==='subtotal' ? '—' : e($number($item['tax_rate']).' %') ?></td>
<td data-label="Netto"><?= $isText ? '—' : e($number($item['net_total']).' '.$offer['currency']) ?></td>
</tr>
<?php endforeach; ?></tbody></table></div>
<p class="wc-field__help">Gespeicherte Positionswerte; keine Neuberechnung. Optionale Positionen, Bausteine und Frachttarife sind nicht zu einer Angebotssumme zusammengefasst.</p>
<?php endif; ?>
</div></section>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Angebotsbausteine</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if(!$blocks): ?>
<?= Ui::emptyState('Keine aktiven Bausteine','Für dieses Angebot sind keine aktiven Bausteine gespeichert.','file-text') ?>
<?php else: ?>
<ol><?php foreach($blocks as $block): ?><li><?= e(trim((string)$block['title']) ?: 'Baustein ohne Bezeichnung') ?></li><?php endforeach; ?></ol>
<p class="wc-field__help">Übersicht der aktiven Bausteine in Dokumentreihenfolge. Die vollständigen Inhalte werden noch angeschlossen.</p>
<?php endif; ?>
</div></section>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Frachtpositionen</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if(!$freight): ?>
<?= Ui::emptyState('Keine gespeicherten Frachtpositionen','In diesem Bereich sind keine zugänglichen Frachtpositionen vorhanden.','truck') ?>
<?php else: ?>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr><th>Route</th><th>Von</th><th>Nach</th><th>Paletten</th><th>Menge</th><th>Einzelpreis netto</th><th>Gesamt netto</th></tr></thead><tbody>
<?php foreach($freight as $line): ?><tr>
<td data-label="Route"><?= e($line['route_label'] ?: '—') ?></td>
<td data-label="Von"><?= e($line['from_text'] ?: '—') ?></td>
<td data-label="Nach"><?= e($line['to_text'] ?: '—') ?></td>
<td data-label="Paletten"><?= (int)$line['pallet_count'] ?></td>
<td data-label="Menge"><?= e($number($line['quantity'],3)) ?></td>
<td data-label="Einzelpreis netto"><?= e($number($line['net_price']).' '.$offer['currency']) ?></td>
<td data-label="Gesamt netto"><?= e($number($line['net_total']).' '.$offer['currency']) ?></td>
</tr><?php endforeach; ?></tbody></table></div>
<p class="wc-field__help">Gespeicherte Werte ohne Tarif-Neuberechnung. Positionen deaktivierter oder fremder Bausteine werden nicht angezeigt. Keine Zusammenrechnung mit anderen Angebotsbereichen.</p>
<?php endif; ?>
</div></section>
<section class="wc-section">
<header class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title" id="offer-comments">Kommentare</h2></div></header>
<div class="wc-section__body wc-stack wc-stack--vertical">
<?php if(!empty($commentFields)): require __DIR__.'/offer-comment-form.php'; endif; ?>
<?php if(!$comments['allowed']): ?>
<?= Ui::alert('Für diese Inhalte benötigen Sie das Recht „Kommentare ansehen“.','info','Kommentare nicht freigegeben') ?>
<?php elseif(!$comments['rows']): ?>
<?= Ui::emptyState('Keine Kommentare','Für dieses Angebot sind keine zugänglichen Angebotskommentare vorhanden.','comment') ?>
<?php else: ?>
<?php foreach($comments['rows'] as $comment): ?>
<article><p class="wc-field__help"><?= e($comment['created_at']) ?> · <?= e($comment['created_by'] ? 'Benutzer #'.(int)$comment['created_by'] : 'Verfasser nicht hinterlegt') ?></p><p><?= nl2br(e($comment['text'])) ?></p></article>
<?php endforeach; ?>
<?php if($comments['more']): ?><?= Ui::alert('Es werden die neuesten 50 Kommentare angezeigt. Weitere ältere Einträge sind vorhanden.','info','Weitere Kommentare') ?><?php endif; ?>
<?php endif; ?>
<p class="wc-field__help">Angezeigt werden zugängliche Angebotskommentare. Interne Notizen und weitere Lead-Aktivitäten sind nicht enthalten.</p>
</div></section>
<?php if(!empty($trashFields)): require __DIR__.'/offer-trash-form.php'; endif; ?>
</div>
<?php page_end(); ?>
