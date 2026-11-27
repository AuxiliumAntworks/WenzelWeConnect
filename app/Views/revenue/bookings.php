<?php
use App\Admin\Layout;
use App\Admin\Ui;
use App\Views\RevenueRenderer as R;
use App\Services\RevenueReportingService;

Layout::pageStart('Umsatzbuchungen','Alle importierten Buchungen bis zur Quelldatei nachvollziehen.',$user,'Controlling');
        R::moduleNav('bookings', $flash ?? []);
        // Firmen-Livesuche „Unternehmen / Konzern“ ganz vorne, danach Auswertungsebene (Nutzerauftrag 20.11.2026).
        echo '<form class="wc-revenue-filter" method="get"><input type="hidden" name="period" value="'.(($range['preset'] ?? '') === 'week' ? 'week' : 'custom').'"><input type="hidden" name="group_customer_id" id="revenueGroupCustomerId" value="'.(int)$groupCustomerId.'">'.(!empty($filters['import_file_id'])?'<input type="hidden" name="import_file_id" value="'.(int)$filters['import_file_id'].'">':'').'<div class="wc-revenue-filter__grid">';
        echo R::customerField((string)($selectedCustomer['name'] ?? ''), (int)$filters['customer_id'], (int)$groupCustomerId).R::scopeField((int)$groupCustomerId);
        if (($range['preset'] ?? '') === 'week' && (int)$totals['booking_count'] === 0) { echo Ui::alert('Wochenwerte sind nur verfügbar, wenn das verwendete Importprofil ein Leistungsdatum oder eine Kalenderwoche liefert. Die aktuelle Monatsdatei enthält diese Information nicht.', 'info', 'Keine Wochendaten vorhanden'); }
        echo R::select('source','Quelle',[''=>'Alle Quellen','shippingnet'=>'Shipping.net','translogica'=>'Translogica'],RevenueReportingService::normalizeSource((string)$filters['source']));
        echo R::input('from','Von',$range['from'],'date').R::input('to','Bis',$range['to'],'date').R::input('q','Suche',(string)$filters['q'],'search','Umsatz-ID, Kunde, Team, Disponent …');
        echo R::input('external_address_id','Adressnummer',(string)$filters['external_address_id'],'text');
        echo R::input('team','Team',(string)$filters['team'],'text').R::input('dispatcher','Disponent',(string)$filters['dispatcher'],'text');
        echo '<label class="wc-check"><input class="wc-check__control" type="checkbox" name="unmatched" value="1"'.(!empty($filters['unmatched'])?' checked':'').'><span class="wc-check__text"><strong>Nur nicht zugeordnet</strong></span></label>';
        echo '<label class="wc-check"><input class="wc-check__control" type="checkbox" name="warnings" value="1"'.(!empty($filters['warnings'])?' checked':'').'><span class="wc-check__text"><strong>Nur Datenwarnungen</strong></span></label>';
        echo '</div><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Filtern</span></button><a class="wc-button wc-button--ghost" href="/system/revenue/bookings">Zurücksetzen</a></div></form>'.R::customerSearchScript((int)($filters['customer_id'] ?: $groupCustomerId),0,true);
        echo '<div class="wc-revenue-booking-summary"><strong>'.number_format($total,0,',','.').' Buchungen</strong><span>Umsatz '.R::money((float)$totals['revenue']).'</span><span>DB '.R::money((float)$totals['contribution_margin']).'</span><span>DB % '.R::percent($totals['contribution_margin_percent']).'</span></div>';
        echo '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Periode</th><th>Quelle</th><th>Kunde Quelle</th><th>Zuordnung</th><th>Team / Disponent</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th><th></th></tr></thead><tbody>';
        foreach($rows as $row){
            $flags=R::flags((string)($row['quality_flags_json']??''));
            echo '<tr><td>'.\e(date('m/Y',strtotime((string)$row['period_month']))).'</td><td>'.Ui::badge(RevenueReportingService::sourceLabel((string)$row['source']),'info').'</td>'; // Externe IDs nur in den Details (Nutzerauftrag 20.11.2026)
            echo '<td><strong>'.\e((string)($row['source_customer_name']?:'—')).'</strong><div class="w-small w-muted">'.\e((string)($row['source_customer_number']?:'')).'</div></td>';
            echo '<td>'.($row['customer_id']?'<a href="/system/customers/show?id='.(int)$row['customer_id'].'" target="_blank" rel="noopener"><strong>'.\e((string)$row['customer_name']).'</strong></a><div class="w-small w-muted">'.\e((string)($row['address_label']?:$row['address_name']?:'Hauptadresse')).'</div>':Ui::badge('Nicht zugeordnet','warning','link')).'</td>';
            echo '<td>'.\e((string)($row['source_team']?:'—')).'<div class="w-small w-muted">'.\e((string)($row['source_dispatcher']?:'')).'</div></td>';
            echo '<td class="uk-text-right">'.R::money((float)$row['revenue']).'</td><td class="uk-text-right">'.R::money((float)$row['costs']).'</td><td class="uk-text-right"><strong>'.R::money((float)$row['contribution_margin']).'</strong>'.($flags?'<div>'.Ui::badge(count($flags).' Warnung'.(count($flags)===1?'':'en'),'danger','warning').'</div>':'').'</td><td class="uk-text-right">'.R::percent(((float)$row['revenue']!==0.0?(float)$row['contribution_margin']/(float)$row['revenue']*100:null)).'</td><td><a class="wc-button wc-button--ghost wc-button--small" href="/system/revenue/bookings/show?id='.(int)$row['id'].'"><span uk-icon="search"></span><span>Details</span></a></td></tr>';
        }
        if(!$rows)echo '<tr><td colspan="10">'.Ui::emptyState('Keine Buchungen gefunden','Filter oder Zeitraum anpassen.','database').'</td></tr>';
        echo '</tbody></table></div>'.R::pagination($total,$page,$perPage,$query).'';
        Layout::pageEnd();
    