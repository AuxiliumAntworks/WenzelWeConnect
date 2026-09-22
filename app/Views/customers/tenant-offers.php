<?php
use App\Admin\Ui;
?>
<p class="wc-field__help">Angebote des aktiven Mandanten gemäß deinen Angebotsrechten. Höchstens 100 Einträge; der Zähler umfasst alle für dich sichtbaren Angebote dieses Unternehmens.</p>
<?php if(!$customerOffers): ?>
<?= Ui::emptyState('Keine sichtbaren Angebote','Für dieses Unternehmen sind im aktiven Mandanten keine Angebote für dich sichtbar.','file-text') ?>
<?php else: ?>
<?= Ui::textField('customer_offer_search','Angebote durchsuchen','',['id'=>'customerOfferLiveSearch','type'=>'search','autocomplete'=>'off'],'Angebotsnummer, Titel oder Status der geladenen Angebote.') ?>
<div class="wc-table-wrap"><table class="wc-table"><thead><tr><th>Angebot</th><th>Titel</th><th>Status</th><th>Aktion</th></tr></thead><tbody>
<?php foreach($customerOffers as $offerRow): ?>
<tr class="w-customer-offer-row" data-search="<?= e(mb_strtolower(implode(' ',[$offerRow['offer_number'],$offerRow['title'],$offerRow['status_key'],$customerOfferStatusLabels[$offerRow['status_key']]??'']),'UTF-8')) ?>" id="customer-offer-<?= (int)$offerRow['id'] ?>"><td><?= e($offerRow['offer_number']) ?></td><td><?= e($offerRow['title']) ?></td><td><?= $offerRow['status_html'] ?></td><td><?= Ui::button('Details','/system/offers/show?id='.(int)$offerRow['id'].'&tenant='.(int)$offerContext['tenant'],'secondary','file-text') ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<p class="wc-field__help" id="customerOfferFilterCount"></p>
<p id="customerOfferNoMatches" hidden>Keine passenden Angebote gefunden.</p>
<?php endif; ?>
