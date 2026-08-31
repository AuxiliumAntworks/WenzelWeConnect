<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();
    if (!current_user_is_superadmin()) { http_response_code(403); exit('Nicht berechtigt.'); }
    $pdo=Database::pdo(); $runId=(int)($_GET['id']??0);
    $run=MonthlyVatCheckService::runData($pdo,$runId);
    if(!$run){http_response_code(404);exit('Prüfbericht nicht gefunden.');}
    $correctionReady=MonthlyVatCheckService::correctionSchemaReady($pdo);
    $filter=trim((string)($_GET['filter']??($correctionReady?'correction':'all')));
    $page=max(1,(int)($_GET['page']??1));
    $paged=MonthlyVatCheckService::rowsPage($pdo,$runId,$filter,$page,30);
    $rows=$paged['rows'];
    $filter=(string)$paged['filter'];
    $page=(int)$paged['page'];
    page_start('UID-/VAT-Prüfbericht '.$run['run_month'],'Prüfbericht aus EU-VIES und HMRC mit adressbezogener Korrekturverwaltung.');
    echo '<style>
    .w-vat-report-hero{background:#111429;color:#fff;border-radius:20px;padding:24px 26px;margin-bottom:18px;box-shadow:0 18px 45px rgba(17,20,41,.16)}
    .w-vat-report-hero h2{color:#fff;margin:0}.w-vat-report-hero p{color:rgba(255,255,255,.72);margin:5px 0 0}.w-vat-report-hero__row{display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap}
    .w-vat-report-kpis{display:grid;grid-template-columns:repeat(5,minmax(110px,1fr));gap:10px;margin:16px 0}.w-vat-report-kpi{background:#fff;border:1px solid rgba(17,20,41,.08);border-radius:15px;padding:14px 16px}.w-vat-report-kpi span{display:block;color:#6d7280;font-size:.76rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em}.w-vat-report-kpi strong{display:block;color:#111429;font-size:1.35rem;margin-top:3px}
    .w-vat-filterbar{display:flex;gap:7px;flex-wrap:wrap;margin:16px 0}.w-vat-filterbar a{border:1px solid rgba(17,20,41,.12);background:#fff;color:#111429;border-radius:999px;padding:8px 13px;font-size:.82rem;font-weight:700;text-decoration:none}.w-vat-filterbar a.is-active{background:#111429;color:#fff;border-color:#111429}
    .w-vat-result-card{background:#fff;border:1px solid rgba(17,20,41,.09);border-radius:18px;margin-bottom:13px;overflow:hidden;box-shadow:0 7px 20px rgba(17,20,41,.04)}.w-vat-result-card__head{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;padding:16px 18px;border-bottom:1px solid rgba(17,20,41,.07)}.w-vat-result-card__body{padding:17px 18px}.w-vat-address-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.w-vat-address-box{border:1px solid rgba(17,20,41,.09);border-radius:14px;padding:14px;background:#f7f8fa}.w-vat-address-box.is-vies{background:#f7fbf1;border-color:rgba(130,188,33,.35)}.w-vat-address-box__label{font-size:.73rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#687080;margin-bottom:7px}.w-vat-address-box__match{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin:-1px 0 10px}.w-vat-address-box__match span{display:inline-flex;align-items:center;border-radius:999px;padding:4px 8px;font-size:.72rem;font-weight:800}.w-vat-address-box__match .is-ok{background:#eaf5da;color:#315b00}.w-vat-address-box__match .is-warning{background:#fff4cf;color:#765600}.w-vat-address-box__match .is-critical{background:#fde8e6;color:#96241c}.w-vat-address-box__match .is-unknown{background:#eceef2;color:#5d6472}.w-vat-address-box__match small{color:#687080;font-size:.76rem;font-weight:700}.w-vat-address-box address{font-style:normal;white-space:pre-line;color:#111429;font-weight:600;line-height:1.55;margin:0}.w-vat-correction{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:13px;padding-top:13px;border-top:1px solid rgba(17,20,41,.07)}.w-vat-correction__buttons{display:flex;gap:8px;flex-wrap:wrap}.w-vat-correction form{margin:0}.w-vat-report-pagination{display:flex;justify-content:center;gap:5px;flex-wrap:wrap;margin-top:18px}.w-vat-report-pagination a,.w-vat-report-pagination span{min-width:36px;text-align:center;padding:7px 9px;border:1px solid rgba(17,20,41,.12);border-radius:9px;text-decoration:none}.w-vat-report-pagination span{background:#111429;color:#fff}
    @media(max-width:900px){.w-vat-report-kpis{grid-template-columns:repeat(2,1fr)}.w-vat-address-grid{grid-template-columns:1fr}}
    </style>';
    if(isset($_GET['mail_sent']))echo '<div class="uk-alert-success" uk-alert>Prüfbericht wurde per E-Mail versendet.</div>';
    if(isset($_GET['corrected']))echo '<div class="uk-alert-success" uk-alert><strong>Adresskorrektur durchgeführt.</strong><br>'.e((string)($_GET['message']??'')).'</div>';
    if(isset($_GET['error'])&&trim((string)$_GET['error'])!=='')echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_GET['error']).'</div>';
    if(!$correctionReady)echo '<div class="uk-alert-warning" uk-alert><strong>Adresskorrektur noch nicht verfügbar.</strong><br>Bitte Migration <code>175_monthly_vat_address_corrections.sql</code> ausführen.</div>';
    $statusLabel=MonthlyVatCheckService::statusLabel((string)$run['status']);
    $checkedDisplay=min(max(0,(int)$run['checked_customers']),max(0,(int)$run['total_customers']));
    echo '<section class="w-vat-report-hero"><div class="w-vat-report-hero__row"><div><div class="w-page-kicker" style="color:#82BC21">UID-/VAT-Prüfbericht #'.(int)$runId.'</div><h2>'.e((string)$run['run_month']).' · '.e($statusLabel).'</h2><p>Gestartet '.e(date('d.m.Y H:i',strtotime((string)$run['started_at']))).' · '.(int)$checkedDisplay.' von '.(int)$run['total_customers'].' Unternehmen geprüft</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/vat-checks"><span uk-icon="arrow-left"></span> Alle Berichte</a><a class="uk-button uk-button-default" href="/admin/vat-checks/report.csv?id='.(int)$runId.'"><span uk-icon="download"></span> CSV</a><form method="post" action="/admin/vat-checks/resend" style="display:inline">'.csrf_field().'<input type="hidden" name="run_id" value="'.(int)$runId.'"><button class="uk-button w-primary"><span uk-icon="mail"></span> Bericht senden</button></form></div></div></section>';
    echo '<div class="w-vat-report-kpis">';
    foreach([['Geprüft',(int)$checkedDisplay.' / '.(int)$run['total_customers']],['Gültig',(int)$run['valid_count']],['Ungültig',(int)$run['invalid_count']],['Warnungen',(int)$run['warning_count']+(int)$run['critical_count']],['Register/Technik',(int)$run['unavailable_count']+(int)$run['not_supported_count']+(int)$run['error_count']]] as [$label,$value])echo '<div class="w-vat-report-kpi"><span>'.e((string)$label).'</span><strong>'.e((string)$value).'</strong></div>';
    echo '</div>';
    $filters=['correction'=>'Adresskorrekturen','deviations'=>'Alle Abweichungen','invalid'=>'Ungültige UIDs','technical'=>'Register / Technik','corrected'=>'Korrigiert','ok'=>'Ohne Abweichung','all'=>'Alle Ergebnisse'];
    echo '<nav class="w-vat-filterbar" aria-label="Prüfergebnisse filtern">';
    foreach($filters as $key=>$label)echo '<a class="'.($filter===$key?'is-active':'').'" href="/admin/vat-checks/report?id='.(int)$runId.'&filter='.rawurlencode($key).'">'.e($label).'</a>';
    echo '</nav><div class="w-small w-muted uk-margin-small-bottom">'.(int)$paged['total'].' Ergebnis'.((int)$paged['total']===1?'':'se').' im gewählten Filter</div>';
    foreach($rows as $row){
        $checkedUid=strtoupper(trim((string)($row['uid_checked']?:$row['uid_input'])));
        $registryLabel=str_starts_with($checkedUid,'GB')?'HMRC':'VIES';
        $checkBadge=match((string)$row['check_status']){
            'valid'=>'<span class="uk-label w-badge-active">VAT/UID gültig · '.e($registryLabel).'</span>',
            'invalid','format_invalid'=>'<span class="uk-label w-badge-locked">VAT/UID ungültig · '.e($registryLabel).'</span>',
            'hmrc_not_configured'=>'<span class="uk-label w-badge-inactive">HMRC nicht konfiguriert</span>',
            'not_supported'=>'<span class="uk-label w-badge-inactive">kein Prüfdienst</span>',
            'hmrc_unavailable'=>'<span class="uk-label w-badge-disabled">HMRC nicht erreichbar</span>',
            default=>'<span class="uk-label w-badge-disabled">VIES nicht erreichbar</span>'
        };
        $correctionStatus=(string)($row['address_correction_status']??'');
        $corrected=$correctionStatus==='completed';
        $correctionType=(string)($row['address_correction_type']??'');
        $correctionLabel=match($correctionType){'main'=>'Hauptadresse direkt korrigiert','project'=>'Projektadresse','branch'=>'Niederlassungsadresse','none'=>'keine Sicherung erforderlich',default=>'Adresse'};
        $addressMismatch=in_array((string)($row['address_match_status']??''),['warning','critical'],true);
        $correctable=$correctionReady && !str_starts_with($checkedUid,'GB') && (string)$row['check_status']==='valid' && !empty($row['is_valid']) && $addressMismatch && trim((string)($row['vies_address']??''))!=='' && !$corrected;
        $parsed=$correctable?MonthlyVatCheckService::parsedViesAddress($row):['ok'=>false,'message'=>''];
        echo '<article class="w-vat-result-card"><div class="w-vat-result-card__head"><div><a href="/admin/customers/show?id='.(int)$row['customer_id'].'"><strong>'.e((string)$row['customer_name']).'</strong></a><div class="w-small w-muted">'.e((string)($row['customer_number']?:'')).' · <code>'.e((string)($row['uid_checked']?:$row['uid_input'])).'</code></div></div><div class="uk-flex uk-flex-wrap" style="gap:6px">'.$checkBadge.customer_vat_comparison_overall_badge((string)($row['comparison_status']??'')).($corrected?'<span class="uk-label w-badge-active">korrigiert</span>':'').'</div></div><div class="w-vat-result-card__body">';
        $addressStatus=(string)($row['address_match_status']??'unknown');
        $addressStatusClass=match($addressStatus){'ok'=>'is-ok','warning'=>'is-warning','critical'=>'is-critical',default=>'is-unknown'};
        $systemAddressDisplay=customer_vat_report_format_address((string)($row['system_address']??''),(string)($row['country_code']??''));
        $viesAddressDisplay=customer_vat_report_format_address((string)($row['vies_address']??''),(string)($row['country_code']??''));
        echo '<div class="w-vat-address-grid"><div class="w-vat-address-box"><div class="w-vat-address-box__label">Hauptadresse zum Prüfzeitpunkt</div><div class="w-vat-address-box__match"><span class="'.$addressStatusClass.'">'.e(customer_vat_compare_status_label($addressStatus)).'</span>'.($row['address_match_score']!==null?'<small>'.(int)$row['address_match_score'].' % Übereinstimmung</small>':'').'</div><address>'.e($systemAddressDisplay).'</address></div><div class="w-vat-address-box is-vies"><div class="w-vat-address-box__label">'.e($registryLabel).'-Registeradresse</div><address>'.e($viesAddressDisplay).'</address></div></div>';
        echo '<div class="w-small w-muted uk-margin-small-top"><strong>'.e($registryLabel).'-Firmenname:</strong> '.e((string)($row['vies_name']?:'—')).' · <strong>Meldung:</strong> '.e((string)($row['message']?:'—')).'</div>';
        if(str_starts_with($checkedUid,'GB') && (string)$row['check_status']==='valid'){
            echo '<div class="uk-alert-primary uk-margin-small-top" uk-alert><strong>Eingeschränkte HMRC-Adressdaten.</strong><br>Die HMRC-Lookup-API liefert Adresszeile, Postcode und Land, aber keinen separat strukturierten Ort. Daher wird keine automatische Hauptadresskorrektur angeboten.</div>';
        }
        if($corrected){
            $correctionSummary=$correctionType==='main'
                ? 'Hauptadresse direkt aus dem Register korrigiert; keine zusätzliche Adresse angelegt'
                : ($correctionType==='none'
                    ? 'Keine zusätzliche Sicherung erforderlich'
                    : 'Bisherige Hauptadresse als '.$correctionLabel.' gesichert');
            echo '<div class="w-vat-correction"><div><strong>Adresskorrektur abgeschlossen</strong><div class="w-small w-muted">'.e($correctionSummary).' · '.(!empty($row['address_corrected_at'])?e(date('d.m.Y H:i',strtotime((string)$row['address_corrected_at']))):'Zeitpunkt nicht verfügbar').'</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/customers/show?id='.(int)$row['customer_id'].'">Kundenakt öffnen</a></div>';
        } elseif($correctable){
            if(!empty($parsed['ok'])){
                $parsedText=trim((string)$parsed['street'])."\n".trim((string)$parsed['zip'].' '.(string)$parsed['city'])."\n".trim((string)$parsed['country_code']);
                echo '<div class="w-vat-correction"><div><strong>Hauptadresse aus dem Register übernehmen</strong><div class="w-small w-muted">Erkannt: '.nl2br(e($parsedText)).'</div></div><div class="w-vat-correction__buttons"><form method="post" action="/admin/vat-checks/address-correct" onsubmit="return confirm(\'Die bestehende Hauptadresse direkt durch die Registeradresse ersetzen? Es wird keine zusätzliche Projekt- oder Niederlassungsadresse angelegt.\')">'.csrf_field().'<input type="hidden" name="row_id" value="'.(int)$row['id'].'"><input type="hidden" name="target_type" value="main"><input type="hidden" name="return_filter" value="'.e($filter).'"><input type="hidden" name="return_page" value="'.(int)$page.'"><button class="uk-button w-primary uk-button-small"><span uk-icon="check"></span> Hauptadresse korrigieren</button></form><form method="post" action="/admin/vat-checks/address-correct" onsubmit="return confirm(\'Die bisherige Hauptadresse als Projektadresse sichern und die Registeradresse als neue Hauptadresse übernehmen?\')">'.csrf_field().'<input type="hidden" name="row_id" value="'.(int)$row['id'].'"><input type="hidden" name="target_type" value="project"><input type="hidden" name="return_filter" value="'.e($filter).'"><input type="hidden" name="return_page" value="'.(int)$page.'"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="copy"></span> Als Projektadresse korrigieren</button></form><form method="post" action="/admin/vat-checks/address-correct" onsubmit="return confirm(\'Die bisherige Hauptadresse als Niederlassungsadresse sichern und die Registeradresse als neue Hauptadresse übernehmen?\')">'.csrf_field().'<input type="hidden" name="row_id" value="'.(int)$row['id'].'"><input type="hidden" name="target_type" value="branch"><input type="hidden" name="return_filter" value="'.e($filter).'"><input type="hidden" name="return_page" value="'.(int)$page.'"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="location"></span> Als Niederlassungsadresse korrigieren</button></form></div></div>';
            } else {
                echo '<div class="uk-alert-warning uk-margin-small-top" uk-alert><strong>Automatische Korrektur nicht möglich.</strong><br>'.e((string)($parsed['message']??'Registeradresse konnte nicht strukturiert gelesen werden.')).'</div>';
            }
        } elseif($correctionStatus==='failed'){
            echo '<div class="uk-alert-danger uk-margin-small-top" uk-alert><strong>Letzte Korrektur fehlgeschlagen.</strong><br>'.e((string)($row['address_correction_error']??'Unbekannter Fehler')).'</div>';
        }
        echo '</div></article>';
    }
    if(!$rows)echo '<div class="wc-empty"><span uk-icon="check"></span><strong class="wc-empty__title">Keine Ergebnisse in diesem Filter</strong><span>Für den gewählten Bereich sind keine Datensätze vorhanden.</span></div>';
    if((int)$paged['pages']>1){echo '<nav class="w-vat-report-pagination" aria-label="Seitennavigation">';for($i=1;$i<=(int)$paged['pages'];$i++){if($i===$page)echo '<span>'.$i.'</span>';else echo '<a href="/admin/vat-checks/report?id='.(int)$runId.'&filter='.rawurlencode($filter).'&page='.$i.'">'.$i.'</a>';}echo '</nav>';}
    echo '<details class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><summary><strong>Mailversand und technische Berichtsdaten</strong></summary><dl class="uk-description-list uk-margin-top"><dt>Status</dt><dd>'.e((string)($run['report_mail_status']?:'—')).'</dd><dt>Empfänger</dt><dd>'.e((string)($run['report_mail_recipients']?:'—')).'</dd><dt>Versendet</dt><dd>'.e((string)($run['report_mail_sent_at']?:'—')).'</dd><dt>Fehler</dt><dd>'.e((string)($run['report_mail_error']?:'—')).'</dd></dl></details>';
    page_end(); exit;

};
