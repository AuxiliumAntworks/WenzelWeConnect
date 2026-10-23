<?php
use App\Admin\Ui;
use App\Admin\Layout;
$customerBack=['id'=>$priceBase['id']];
if(isset($priceBase['tenant']))$customerBack['tenant']=$priceBase['tenant'];
page_back_action('/system/customers/show?'.http_build_query($customerBack).'#customer-tab-leads','Zurück zum Kunden');
Layout::pageStart('Transportpreisliste',$customerName,\App\Auth\Auth::user(),'Unternehmen');
$priceUrl=static fn(int $page):string=>'/system/customers/transport-prices?'.http_build_query($priceBase+['transport_page'=>$page]);
?>
<div id="customer-transport-prices" data-transport-prices>
<?php if(!$prices['ready']): ?>
<p class="wc-field__help">Die Transportpreisliste ist noch nicht eingerichtet.</p>
<?php elseif(!$prices['rows']): ?>
<?= Ui::emptyState('Keine Transportaufträge','Für diesen Kunden sind keine Transportaufträge in deinem Zugriffsbereich vorhanden.','truck') ?>
<?php else: ?>
<div class="wc-pagination uk-margin-bottom">
<div class="wc-pagination__meta"><?= ($prices['page']-1)*$prices['size']+1 ?>–<?= min($prices['page']*$prices['size'],$prices['total']) ?> von <?= $prices['total'] ?></div>
<form method="get" action="/system/customers/transport-prices" class="wc-pagination__size">
<?php foreach($priceBase as $key=>$value): if($key==='transport_size')continue; ?><input type="hidden" name="<?= e($key) ?>" value="<?= (int)$value ?>"><?php endforeach ?>
<label for="transport-size">Einträge pro Seite</label><select class="uk-select uk-form-small wc-pagination__select" id="transport-size" name="transport_size" data-transport-size><?php foreach([25,50,100] as $size): ?><option value="<?= $size ?>" <?= $size===$prices['size']?'selected':'' ?>><?= $size ?></option><?php endforeach ?></select>
<noscript><button class="wc-button wc-button--secondary" type="submit">Anzeigen</button></noscript>
</form>
<nav class="wc-pagination__links" aria-label="Seiten der Transportpreisliste">
<?php if($prices['page']>1): ?><a class="wc-pagination__link" href="<?= e($priceUrl($prices['page']-1)) ?>">Zurück</a><?php else: ?><button class="wc-pagination__link" disabled>Zurück</button><?php endif ?>
<span class="wc-pagination__link" aria-current="page"><?= $prices['page'] ?> / <?= $prices['pages'] ?></span>
<?php if($prices['page']<$prices['pages']): ?><a class="wc-pagination__link" href="<?= e($priceUrl($prices['page']+1)) ?>">Weiter</a><?php else: ?><button class="wc-pagination__link" disabled>Weiter</button><?php endif ?>
</nav></div>
<div class="wc-table-wrap"><table class="wc-table wc-table--responsive"><thead><tr>
<?php foreach(['Auftragsnummer|des Kunden','PLZ Ort|Ladestelle','PLZ Ort|Entladestelle','Interne|Auftragsnummer','Preis (€)','Aktionen'] as $heading): ?><th scope="col" class="<?= $heading==='Aktionen'?'uk-text-right':'uk-text-left' ?>"><?= str_replace('|','<br>',e($heading)) ?></th><?php endforeach ?>
</tr></thead><tbody>
<?php foreach($prices['rows'] as $row): $formId='transport-price-'.(int)$row['id']; ?>
<tr id="<?= $formId ?>-row" data-transport-row data-row-link="<?= e($row['url']) ?>">
<?php foreach(['reference','pickup','delivery'] as $column): ?>
<td data-label="<?= e(['reference'=>'Auftragsnummer des Kunden','pickup'=>'PLZ Ort Ladestelle','delivery'=>'PLZ Ort Entladestelle'][$column]) ?>">
<?php foreach($row['stops'] as $i=>$stop): ?>
<div<?= $i<count($row['stops'])-1?' class="uk-margin-small-bottom"':'' ?>><?php if(count($row['stops'])>1): ?><span class="wc-field__help"><?= $i+1 ?>.</span> <?php endif ?>
<?php if($column==='reference'): ?><?= e(($stop['reference']??'')!==''?$stop['reference']:'—') ?><div class="wc-field__help" title="Datum des Leads">Auftragsdatum: <?= e($row['order_date_display']) ?></div>
<?php else: ?><?= e(trim($stop[$column.'_zip']??'')?:'—') ?><br><?= e(trim($stop[$column.'_city']??'')?:'—') ?><?php endif ?></div>
<?php endforeach ?></td>
<?php endforeach ?>
<?php foreach(['internal_order_number'=>'Interne Auftragsnummer','price_eur'=>'Preis (€)'] as $field=>$label): $value=$row[$field]??'';if($field==='price_eur' && $value!=='')$value=str_replace('.',',',(string)$value); ?>
<td data-label="<?= e($label) ?>">
<?php if($prices['editable']): ?>
<div class="wc-field"><input class="wc-input" form="<?= $formId ?>" id="<?= $formId.'-'.$field ?>" name="<?= $field ?>" value="<?= e($value) ?>" aria-label="<?= e($label.' für Auftrag '.($row['stops'][0]['reference']?:'#'.$row['id'])) ?>" aria-describedby="<?= $formId.'-'.$field ?>-error" <?= $field==='price_eur'?'inputmode="decimal" maxlength="20"':'maxlength="120"' ?>><p id="<?= $formId.'-'.$field ?>-error" class="wc-field__error" data-transport-error="<?= $field ?>" hidden></p></div>
<?php else: ?><?= e($value!==''?$value:'—') ?><?php endif ?>
</td><?php endforeach ?>
<td data-label="Aktionen" class="uk-text-right"><div class="wc-actions uk-flex-right"><div class="wc-actions uk-flex-nowrap uk-flex-right">
<?php if($prices['editable']): ?>
<form id="<?= $formId ?>" method="post" action="/system/customers/transport-price" data-transport-form>
<input type="hidden" name="_csrf" value="<?= e($priceCsrf) ?>"><input type="hidden" name="context" value="<?= e($row['form']['context']) ?>"><input type="hidden" name="signature" value="<?= e($row['form']['signature']) ?>">
<button type="submit" class="wc-button wc-button--primary wc-button--icon" title="Speichern" aria-label="Auftrag <?= e($row['stops'][0]['reference']?:'#'.$row['id']) ?> speichern"><svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/></svg></button>
</form><?php endif ?>
<?= Ui::button('', $row['url'], 'secondary', 'search', ['title'=>'Details','aria-label'=>'Details zu Auftrag '.($row['stops'][0]['reference']?:'#'.$row['id'])]) ?>
</div><?php foreach($row['stops'] as $stop): if(!$stop['documents'])continue; ?><div class="wc-actions uk-flex-nowrap uk-flex-right"><?php foreach($stop['documents'] as $document): ?>
<?= Ui::button('', $document['url'], 'secondary', $document['icon'], ['title'=>$document['label'],'aria-label'=>$document['label']]) ?>
<?php endforeach ?></div><?php endforeach ?>
</div><?php if($prices['editable']): ?><p class="wc-field__help uk-margin-remove" data-transport-status role="status" aria-live="polite"></p><?php endif ?>
</td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
</div>
<script src="/assets/admin/customer-transport-prices.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/customer-transport-prices.js'),0,16) ?>" defer></script>

<?php Layout::pageEnd(); ?>
