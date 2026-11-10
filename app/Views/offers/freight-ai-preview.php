<?php declare(strict_types=1);
// A distinct GET URL leaves the POST preview; a fragment-only link stays in it.
$back='/system/offers/freight/?offer_id='.(int)$offerId.'&block_instance_id='.(int)$blockInstanceId.'&freight_import_return=1&detail_full=1#freight-excel-import';
page_back_action($back,'Zurück zum Frachtimport',['data-detail-pane-disabled'=>'1']);
page_start('Frachtmatrix · KI-Vorschau','Erkannte Werte prüfen, bevor die Angebotsmatrix ersetzt wird.');
?>
<?php if($error!==''): ?>
<div class="uk-alert-danger" role="alert" data-w-toast-ignore="1"><?= e($error) ?></div>
<p>Es wurden keine Matrixdaten gespeichert. Die Eingaben bleiben im Frachtimport erhalten.</p>
<?php if($imageSelected??false): ?><p>Bitte den Screenshot beim erneuten Versuch wieder auswählen; die Dateiauswahl wird vom Browser nicht gespeichert.</p><?php endif; ?>
<?php elseif($result!==null): $preview=$result['preview'];$isLayout=($result['price_contract_version']??null)===3;$mapping=$result['mapping']??['matrix_type'=>'','zones'=>[],'tiers'=>[]];$isPalletToll=$mapping['matrix_type']===\App\Services\FreightMatrixPalletToll::SCHEMA;$priceDisplay=\App\Services\FreightMatrixAiPricePreview::build($result,$post['matrix_import_price_basis']); ?>
<div class="uk-alert-warning" role="status" data-w-toast-ignore="1"><strong>Noch nicht importiert.</strong> Die Bestätigung ersetzt die bestehende Frachtmatrix dieses Angebotsbausteins.</div>
<div class="wc-form-grid uk-margin-bottom">
    <div class="wc-field"><span>Preisbasis</span><div class="wc-field__value"><?= e(['FP'=>'Palettenpreise','VP'=>'Sendungspreise','PP'=>'Paketpreise','GW'=>'Gewichtsabhängige Frachtmatrix'][$post['matrix_import_price_basis']]) ?></div></div>
    <div class="wc-field"><span>Absender</span><div class="wc-field__value"><?= e(\App\Services\CountryDisplayService::name($post['freight_sender_country']).' '.$post['freight_sender_zip'].' '.$post['freight_sender_city']) ?></div></div>
    <div class="wc-field"><span><?= $mapping['matrix_type']==='parcel_countries'?'Länder / Preise':'Staffeln / Preise' ?></span><div class="wc-field__value"><?= (int)$preview['row_count'] ?> / <?= (int)$preview['price_count'] ?></div></div>
    <div class="wc-field"><span>Lademittel</span><div class="wc-field__value"><?= e($post['freight_load_unit_code']) ?></div></div>
</div>
<?php if($preview['warnings']): ?><div class="uk-alert-warning" data-w-toast-ignore="1"><ul><?php foreach($preview['warnings'] as $warning): ?><li><?= e($warning) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if(isset($result['source_image'])): $sourceImage=$result['source_image']; ?>
<details class="wc-accordion uk-margin" open><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="image" aria-hidden="true"></span><span class="wc-accordion__title">Screenshot zum Vergleich</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><p class="w-small w-muted">Alle Preise, Staffeln und Zonen vor dem Import mit dem Bild vergleichen. Große Screenshots können seitlich gescrollt werden.</p><div class="uk-overflow-auto" tabindex="0" aria-label="Screenshot der Frachtmatrix"><img class="uk-preserve-width" src="<?= e($sourceImage['data_url']) ?>" width="<?= (int)$sourceImage['width'] ?>" height="<?= (int)$sourceImage['height'] ?>" alt="Hochgeladener Screenshot der Frachtmatrix"></div></div></details>
<?php endif; ?>
<div data-freight-ai-prices>
<?php if($priceDisplay['switchable']): ?>
<div role="radiogroup" aria-labelledby="freight-ai-price-display-label" data-freight-ai-price-switch hidden>
    <span id="freight-ai-price-display-label" class="uk-form-label">Preisanzeige in der Vorschau</span>
    <div class="wc-form-grid uk-margin-small-top uk-margin-bottom">
        <label class="wc-radio"><input class="wc-radio__control" type="radio" name="freight_ai_price_display" value="shipment"<?= $priceDisplay['mode']==='shipment'?' checked':'' ?>><span class="wc-radio__text">Sendungspreise <small>je Sendung</small></span></label>
        <label class="wc-radio"><input class="wc-radio__control" type="radio" name="freight_ai_price_display" value="unit"<?= $priceDisplay['mode']==='unit'?' checked':'' ?>><span class="wc-radio__text">Palettenpreise <small>je Lademittel</small></span></label>
    </div>
</div>
<?php endif; ?>
<p class="w-small w-muted"><?= $isPalletToll ? 'Fracht und Maut gelten je Palette. Gesamt wird aus beiden Beträgen berechnet.' : 'Der Import übernimmt die Quellpreise unverändert mit der gewählten Preisbasis. Die Preisanzeige ändert ausschließlich die Vorschau.' ?></p>
<div class="w-matrix-scroll uk-margin-bottom" tabindex="0" aria-label="Geprüfte Importpreise"><table class="uk-table uk-table-divider uk-table-hover"><caption data-freight-ai-price-caption aria-live="polite"><?= $priceDisplay['switchable']?($priceDisplay['mode']==='shipment'?'Sendungspreise in EUR':'Palettenpreise in EUR · je Lademittel'):'Geprüfte Importpreise in EUR' ?></caption><thead><tr><th><?= $isPalletToll ? 'Pal.' : ($mapping['matrix_type']==='parcel_countries'?'Land':'Staffel') ?></th>
<?php foreach($preview['zone_numbers'] as $zone):
$geo=[];if($isLayout){$position=array_search($zone,$preview['zone_numbers'],true);$geo=isset($preview['metadata']['zone_labels'][$zone])?[$preview['metadata']['zone_labels'][$zone]]:array_values(array_filter(array_map(static fn($plzRow)=>(string)($plzRow[$position]??''),$preview['metadata']['plz_rows']??[]),static fn($cell)=>$cell!==''));}
elseif($mapping['matrix_type']!=='parcel_countries')foreach($mapping['zones'] as $sourceZone)if($sourceZone['zone_number']===$zone)$geo=array_column($sourceZone['geo_cells'],'t');
$columnLabel=$preview['metadata']['component_labels'][$zone]??$preview['metadata']['parcel_country_layout']['columns'][$zone]['label']??('Zone '.$zone);
?><th class="uk-text-right"><?= e($columnLabel) ?><div class="w-small w-muted"><?= e(implode(' / ',$geo)) ?></div></th><?php endforeach; ?>
<?php if($isPalletToll): ?><th scope="col" class="uk-text-right">Gesamt</th><?php endif; ?>
</tr></thead><tbody>
<?php foreach($preview['rows'] as $rowIndex=>$row): ?><tr><th scope="row"><?= e((string)($row['label']??$row['row_key'])) ?></th>
<?php foreach($preview['zone_numbers'] as $zone): $amounts=$priceDisplay['prices'][$rowIndex][$zone];$value=$amounts[$priceDisplay['mode']]; ?><td class="uk-text-right uk-text-nowrap" data-freight-ai-price data-unit-price="<?= $amounts['unit']===null?'':e(number_format($amounts['unit'],2,'.','')) ?>" data-shipment-price="<?= $amounts['shipment']===null?'':e(number_format($amounts['shipment'],2,'.','')) ?>"><?= $value===null?'—':e(number_format((float)$value,2,',','.')).' €' ?></td><?php endforeach; ?><?php if($isPalletToll): ?><td class="uk-text-right"><strong><?= e(number_format($row['total'],2,',','.')) ?> €</strong></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div></div>
<details class="wc-accordion uk-margin"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="table" aria-hidden="true"></span><span class="wc-accordion__title">Quelltabelle</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><div class="uk-overflow-auto"><pre><?= e($post['excel_matrix_data']) ?></pre></div></div></details>
<p class="w-small">Importpreisbasis: <strong><?= e(\App\Services\FreightMatrixImportPriceBasis::label($post['matrix_import_price_basis'])) ?></strong> · <?= $isPalletToll ? 'Fracht und Maut unverändert; Gesamt berechnet' : 'Quellpreise unverändert' ?></p>
<form method="post" action="/system/offers/freight/?offer_id=<?= (int)$offerId ?>&amp;block_instance_id=<?= (int)$blockInstanceId ?>">
<?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$offerId ?>"><input type="hidden" name="block_instance_id" value="<?= (int)$blockInstanceId ?>"><input type="hidden" name="freight_ai_token" value="<?= e($token) ?>">
<button class="uk-button w-primary" name="freight_ai_action" value="confirm"><span uk-icon="check" aria-hidden="true"></span> Geprüfte Matrix importieren</button>
</form>
<?php if($priceDisplay['switchable']): $priceAsset=dirname(__DIR__,3).'/public/assets/admin/freight-matrix-ai-preview.js';$priceAssetVersion=is_file($priceAsset)?substr(hash_file('sha256',$priceAsset),0,16):'unavailable'; ?>
<script src="/assets/admin/freight-matrix-ai-preview.js?v=<?= e($priceAssetVersion) ?>" defer></script>
<?php endif; ?>
<?php endif; ?>
<?php page_end(); ?>
