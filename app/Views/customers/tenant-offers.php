<?php
use App\Admin\Ui;
?>
<p class="wc-field__help">Angebote des aktiven Mandanten gemäß deinen Angebotsrechten. Höchstens 100 Einträge; der Zähler umfasst alle für dich sichtbaren Angebote dieses Unternehmens.</p>
<?php if(!$customerOffers): ?>
<?= Ui::emptyState('Keine sichtbaren Angebote','Für dieses Unternehmen sind im aktiven Mandanten keine Angebote für dich sichtbar.','file-text') ?>
<?php else: ?>
<?= Ui::textField('customer_offer_search','Angebote durchsuchen','',['id'=>'customerOfferLiveSearch','type'=>'search','autocomplete'=>'off'],'Angebotsnummer, Titel oder Status der geladenen Angebote.') ?>
<?php // Gemeinsamer Tabellenbaustein mit der Mandanten-Angebotsliste (Nutzerauftrag 04.11.2026); nur der Kundenname entfällt. ?>
<?= (new \App\Views\ViewRenderer())->render('offers/list-table-assets').(new \App\Views\ViewRenderer())->render('offers/list-table',['offers'=>$customerOffers,'canViewOfferSalesPotential'=>!empty($customerCanViewOfferSalesPotential),'tenantId'=>(int)$offerContext['tenant'],'statusOptions'=>$customerOfferStatusLabels,'showCustomer'=>false,'rowIdPrefix'=>'customer-offer-','rowClass'=>'w-customer-offer-row']) ?>
<p class="wc-field__help" id="customerOfferFilterCount"></p>
<p id="customerOfferNoMatches" hidden>Keine passenden Angebote gefunden.</p>
<?php endif; ?>
