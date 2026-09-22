<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

page_start('UID-/VAT-Prüfberichte','Eigenständige Übersicht aller monatlichen und manuellen Prüfungen über EU-VIES und HMRC.');
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Prüfberichte</h2><p class="w-card-subtitle">Prüfläufe und Berichte je Prüfplan.</p></div><a class="uk-button uk-button-default" href="/system/settings/monthly-vat-check">Einstellungen</a></div><form method="post" action="/system/settings/monthly-vat-check/run" class="uk-margin-bottom">'.csrf_field();
    require __DIR__.'/monthly-vat-plan-select.php';
    echo '<button class="uk-button w-primary">Neue Prüfung</button></form>';
    $cancelRunId=0; require __DIR__.'/monthly-vat-cancel.php';
    if(!$vatChecksReady){
        echo '<div class="uk-alert-warning" uk-alert>Migration <code>173_monthly_vat_check_reports.sql</code> muss zuerst ausgeführt werden.</div>';
    }
    echo '<div class="uk-card uk-card-default w-card w-table-card"><div class="w-table-wrap"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Zeitraum</th><th>Status</th><th>Geprüft</th><th>Ergebnis</th><th>Gestartet</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach($runs as $r){
        $issues=(int)$r['invalid_count']+(int)$r['unavailable_count']+(int)$r['not_supported_count']+(int)$r['warning_count']+(int)$r['critical_count']+(int)$r['limited_count']+(int)$r['error_count'];
        $status=(string)$r['status'];
        $badge=match($status){'completed'=>'w-badge-active','completed_with_warnings'=>'w-badge-disabled','failed'=>'w-badge-locked',default=>'w-badge-inactive'};
        $checkedDisplay=min(max(0,(int)$r['checked_customers']),max(0,(int)$r['total_customers']));
        echo '<tr><td><strong>'.e((string)$r['run_month']).'</strong><div>'.e(\App\Services\MonthlyVatScopeService::label($r)).'</div><div class="w-small w-muted">Lauf #'.(int)$r['id'].' · '.e((string)$r['trigger_source']).'</div></td><td><span class="uk-label '.$badge.'">'.e(MonthlyVatCheckService::statusLabel($status)).'</span></td><td>'.(int)$checkedDisplay.' / '.(int)$r['total_customers'].'</td><td><strong>'.(int)$r['valid_count'].' gültig</strong><div class="w-small '.($issues>0?'':'w-muted').'">'.(int)$issues.' Auffälligkeiten</div></td><td>'.e(date('d.m.Y H:i',strtotime((string)$r['started_at']))).'</td><td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/system/vat-checks/report?id='.(int)$r['id'].'"><span uk-icon="search"></span> Bericht öffnen</a>';
        if($status==='running'){$cancelRunId=(int)$r['id'];require __DIR__.'/monthly-vat-cancel.php';}
        echo '</td></tr>';
    }
    if(!$runs)echo '<tr><td colspan="6" class="w-muted">Noch keine UID-/VAT-Prüfberichte vorhanden.</td></tr>';
    echo '</tbody></table></div></div>';
    page_end();
