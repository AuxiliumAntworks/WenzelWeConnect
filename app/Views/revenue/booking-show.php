<?php
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\RevenueRenderer as R;
use App\Services\RevenueReportingService;

Layout::pageStart('Umsatzbuchung #'.$id,'Vollständige Rückverfolgung bis zur Importdatei.',$user,'Controlling');R::moduleNav('bookings', $flash ?? []);
        $flags=R::flags((string)($row['quality_flags_json']??''));
        echo '<div class="uk-grid-small uk-child-width-1-2@l" uk-grid><div><div class="wc-card"><h3>Buchung</h3><dl class="uk-description-list"><dt>Quelle</dt><dd>'.\e(RevenueReportingService::sourceLabel((string)$row['source'])).'</dd><dt>Periode</dt><dd>'.\e(date('m/Y',strtotime((string)$row['period_month']))).'</dd><dt>Externe Umsatz-ID</dt><dd><code>'.\e((string)$row['external_revenue_id']).'</code></dd><dt>SN/TL-Kundennummer</dt><dd><code>'.\e((string)($row['source_customer_number']?:'—')).'</code></dd><dt>Adressnummer</dt><dd><code>'.\e((string)($row['external_address_id']?:'—')).'</code> '.(in_array((string)$row['source'],['shippingnet','translogica'],true)?'<span class="w-small w-muted">(Referenz)</span>':'').'</dd><dt>Kunde Quelle</dt><dd>'.\e((string)($row['source_customer_name']?:'—')).' · '.\e((string)($row['source_customer_number']?:'—')).'</dd><dt>Team / Disponent</dt><dd>'.\e((string)($row['source_team']?:'—')).' / '.\e((string)($row['source_dispatcher']?:'—')).'</dd></dl></div></div>';
        echo R::bookingFigures($row, $translogicaDetail ?? null);
        echo '<div class="uk-grid-small uk-child-width-1-2@l uk-margin-top" uk-grid><div><div class="wc-card"><h3>Interne Zuordnung</h3>'.($row['customer_id']?'<p><a href="/system/customers/show?id='.(int)$row['customer_id'].'" target="_blank" rel="noopener"><strong>'.\e((string)$row['customer_name']).'</strong></a><br>'.\e((string)($row['address_label']?:$row['address_name']?:'Hauptadresse')).'</p>':'<p>'.Ui::badge('Nicht zugeordnet','warning').'</p><a class="wc-button wc-button--primary" href="/system/revenue/mapping-edit?source='.rawurlencode((string)$row['source']).'&external_address_id='.rawurlencode((string)$row['external_address_id']).'&source_customer_number='.rawurlencode((string)($row['source_customer_number']??'')).'">Jetzt zuordnen</a>').'</div></div>';
        echo '<div><div class="wc-card"><h3>Import</h3><dl class="uk-description-list"><dt>Datei</dt><dd>'.\e((string)$row['original_filename']).'</dd><dt>Importlauf</dt><dd>#'.(int)$row['import_file_id'].'</dd><dt>Profil</dt><dd>'.\e((string)($row['profile_name']?:'—')).' v'.(int)($row['version_no']??0).'</dd></dl></div></div></div>';
        if($flags){echo '<div class="wc-card uk-margin-top"><h3>Datenqualitätswarnungen</h3><div class="wc-revenue-quality">';foreach($flags as $flag)echo Ui::badge(R::flagLabel($flag),'danger','warning');echo '</div></div>';}
        echo R::bookingSourceData((string)($row['raw_json'] ?? ''), $translogicaDetail ?? null);
        Layout::pageEnd();
    