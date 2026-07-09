<?php
namespace App\Admin;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\RevenueService;
use App\Services\ShippingnetCompanyImportService;
use App\Views\ViewRenderer;
use PDO;
use RuntimeException;
use Throwable;

final class RevenueModule
{
    public static function handle(string $path): bool
    {
        if (!str_starts_with($path, '/admin/revenue')) { return false; }
        Auth::requireLogin();
        $pdo = Database::pdo();

        $postOnly = [
            '/admin/revenue/mapping-save',
            '/admin/revenue/customer-mapping-save',
            '/admin/revenue/customer-mapping-disable',
            '/admin/revenue/import-now',
            '/admin/revenue/import-reprocess',
            '/admin/revenue/encoding-repair',
            '/admin/revenue/cron-key-save',
            '/admin/revenue/profile-save',
            '/admin/revenue/company-import-reprocess',
            '/admin/revenue/company-import-report-send',
        ];
        if (in_array($path, $postOnly, true) && (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST')) {
            http_response_code(405);
            header('Allow: POST');
            echo 'Method Not Allowed';
            return true;
        }

        if ($path === '/admin/revenue/customer-search') { self::customerSearch($pdo); return true; }
        if ($path === '/admin/revenue/customer-addresses') { self::customerAddresses($pdo); return true; }

        if (!RevenueService::isReady($pdo)) {
            Auth::requirePermission('revenue.view');
            Layout::pageStart('Umsätze & Deckungsbeiträge', 'Shipping.net und Translogica gemeinsam auswerten.', Auth::user(), 'Controlling');
            echo Ui::alert('Die Datenbankmigration 164_revenue_import_and_reporting.sql wurde noch nicht ausgeführt.', 'danger', 'Modul noch nicht bereit');
            echo '<p><code>_database/migrations/164_revenue_import_and_reporting.sql</code></p>';
            Layout::pageEnd();
            return true;
        }

        return match ($path) {
            '/admin/revenue', '/admin/revenue/overview' => self::overview($pdo),
            '/admin/revenue/bookings' => self::bookings($pdo),
            '/admin/revenue/bookings/show' => self::bookingShow($pdo),
            '/admin/revenue/mappings' => self::mappings($pdo),
            '/admin/revenue/mapping-edit' => self::mappingEdit($pdo),
            '/admin/revenue/mapping-save' => self::mappingSave($pdo),
            '/admin/revenue/customer-mappings' => self::customerMappings($pdo),
            '/admin/revenue/customer-mapping-save' => self::customerMappingSave($pdo),
            '/admin/revenue/customer-mapping-disable' => self::customerMappingDisable($pdo),
            '/admin/revenue/check-file' => self::checkFile($pdo),
            '/admin/revenue/imports' => self::imports($pdo),
            '/admin/revenue/imports/show' => self::importShow($pdo),
            '/admin/revenue/import-now' => self::importNow($pdo),
            '/admin/revenue/import-reprocess' => self::importReprocess($pdo),
            '/admin/revenue/encoding-repair' => self::encodingRepair($pdo),
            '/admin/revenue/cron-key-save' => self::cronKeySave($pdo),
            '/admin/revenue/profiles' => self::profiles($pdo),
            '/admin/revenue/profile-edit' => self::profileEdit($pdo),
            '/admin/revenue/profile-save' => self::profileSave($pdo),
            '/admin/revenue/profile-preview' => self::profilePreview($pdo),
            '/admin/revenue/company-imports' => self::companyImports($pdo),
            '/admin/revenue/company-imports/show' => self::companyImportShow($pdo),
            '/admin/revenue/company-import-reprocess' => self::companyImportReprocess($pdo),
            '/admin/revenue/company-import-report-send' => self::companyImportReportSend($pdo),
            default => self::notFound(),
        };
    }

    private static function overview(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.view');
        $range = RevenueService::periodRange(
            (string)($_GET['period'] ?? 'year'),
            (string)($_GET['from'] ?? ''),
            (string)($_GET['to'] ?? ''),
            (int)($_GET['year'] ?? 0) ?: null,
            (int)($_GET['month'] ?? 0) ?: null,
            (int)($_GET['quarter'] ?? 0) ?: null,
            (int)($_GET['week'] ?? 0) ?: null
        );
        $source = RevenueService::normalizeSource((string)($_GET['source'] ?? ''));
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        $groupCustomerId = max(0, (int)($_GET['group_customer_id'] ?? 0));
        $filters = [
            'from'=>$range['from'],
            'to'=>$range['to'],
            'source'=>$source,
            'granularity'=>$range['granularity'] ?? 'month',
            'period'=>$range['preset'] ?? 'year',
            'year'=>(int)($range['year'] ?? date('Y')),
            'month'=>(int)($range['month'] ?? 0),
            'quarter'=>(int)($range['quarter'] ?? 0),
            'week'=>(int)($range['week'] ?? 0),
        ];
        $scopeTitle = 'Gesamtübersicht';
        $selectedCustomer = null;
        if ($groupCustomerId > 0) {
            $ids = RevenueService::customerGroupIds($pdo, $groupCustomerId);
            $filters['customer_ids'] = $ids;
            $filters['group_customer_id'] = $groupCustomerId;
            $selectedCustomer = self::customerById($pdo, $groupCustomerId);
            $scopeTitle = 'Konzern: ' . ($selectedCustomer['name'] ?? ('#'.$groupCustomerId));
        } elseif ($customerId > 0) {
            $filters['customer_id'] = $customerId;
            $selectedCustomer = self::customerById($pdo, $customerId);
            $scopeTitle = 'Unternehmen: ' . ($selectedCustomer['name'] ?? ('#'.$customerId));
        }

        $totals = RevenueService::totals($pdo, $filters);
        $bySource = RevenueService::aggregate($pdo, $filters, 'source');
        $sourceComparison = $bySource;
        if ((int)$totals['booking_count'] > 0) {
            $sourceComparison[] = [
                'group_key'=>'total','booking_count'=>(int)$totals['booking_count'],
                'revenue'=>(float)$totals['revenue'],'costs'=>(float)$totals['costs'],
                'contribution_margin'=>(float)$totals['contribution_margin'],
                'contribution_margin_percent'=>$totals['contribution_margin_percent'],
            ];
        }
        $byMonth = RevenueService::aggregate($pdo, $filters, 'month');
        $byCustomer = RevenueService::aggregate($pdo, $filters, 'customer');
        $byAddress = RevenueService::aggregate($pdo, $filters, 'address');
        $byTeam = RevenueService::aggregate($pdo, $filters, 'team');

        Layout::pageStart('Umsätze & Deckungsbeiträge', $scopeTitle . ' · getrennt nach Quelle und kumuliert.', Auth::user(), 'Controlling');
        self::moduleNav('overview');
        $availableYears = RevenueService::availableYears($pdo, $filters);
        self::filterForm($range, $source, $customerId, $groupCustomerId, $selectedCustomer, $availableYears);

        echo '<section class="wc-revenue-kpis">';
        self::kpi('Umsatz', self::money((float)$totals['revenue']), (int)$totals['booking_count'].' Buchungen', 'database');
        self::kpi('Kosten', self::money((float)$totals['costs']), 'Importierte Gesamtkosten', 'credit-card');
        self::kpi('Deckungsbeitrag', self::money((float)$totals['contribution_margin']), 'Absoluter DB', 'trending-up');
        self::kpi('Deckungsbeitrag %', self::percent($totals['contribution_margin_percent']), 'DB / Umsatz', 'tag');
        echo '</section>';

        if ((int)$totals['unmatched_count'] > 0 || (int)$totals['warning_count'] > 0) {
            echo '<div class="wc-revenue-quality">';
            if ((int)$totals['unmatched_count'] > 0) echo '<a href="/admin/revenue/mappings">'.Ui::badge((int)$totals['unmatched_count'].' nicht zugeordnete Buchungen','warning','link').'</a>';
            if ((int)$totals['warning_count'] > 0) echo '<a href="/admin/revenue/bookings?warnings=1">'.Ui::badge((int)$totals['warning_count'].' Datenwarnungen','danger','warning').'</a>';
            echo '</div>';
        }

        self::overviewCharts($byMonth, $byTeam, $range, $scopeTitle, (int)$totals['booking_count']);

        echo '<div class="uk-grid-column-medium uk-grid-row-medium uk-child-width-1-2@l uk-margin-top" uk-grid>';
        echo '<div class="uk-width-1-1">'.self::summaryTable('Quellenvergleich', $sourceComparison, static fn($r)=>(string)$r['group_key']==='total'?'Gesamt / kumuliert':RevenueService::sourceLabel((string)$r['group_key'])).'</div>';
        echo '<div class="uk-width-1-1">'.self::summaryTable('Monatliche Entwicklung', $byMonth, static fn($r)=>date('m/Y', strtotime((string)$r['group_key']))).'</div>';

        if ($groupCustomerId > 0 || (!$customerId && !$groupCustomerId)) {
            echo '<div class="uk-width-1-1">'.self::summaryTable('Unternehmen', $byCustomer, static fn($r)=>(string)($r['group_label'] ?: 'Nicht zugeordnet'), 'customer').'</div>';
        }
        echo '<div class="uk-width-1-1">'.self::summaryTable('Teams', array_slice($byTeam,0,100), static fn($r)=>(string)$r['group_key']).'</div>';
        echo '<div class="uk-width-1-1"><a class="wc-button wc-button--primary" href="'.\e(self::bookingsUrl($filters)).'"><span uk-icon="list"></span><span>Alle Buchungen öffnen</span></a></div>';
        echo '</div>';
        Layout::pageEnd();
        return true;
    }

    private static function bookings(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.view');
        $range = RevenueService::periodRange(
            (string)($_GET['period'] ?? 'year'),
            (string)($_GET['from'] ?? ''),
            (string)($_GET['to'] ?? ''),
            (int)($_GET['year'] ?? 0) ?: null,
            (int)($_GET['month'] ?? 0) ?: null,
            (int)($_GET['quarter'] ?? 0) ?: null,
            (int)($_GET['week'] ?? 0) ?: null
        );
        $groupCustomerId = max(0, (int)($_GET['group_customer_id'] ?? 0));
        $filters = [
            'from'=>$range['from'],'to'=>$range['to'],'granularity'=>$range['granularity'] ?? 'month','source'=>(string)($_GET['source'] ?? ''),'customer_id'=>(int)($_GET['customer_id'] ?? 0),
            'external_address_id'=>(string)($_GET['external_address_id'] ?? ''),'team'=>(string)($_GET['team'] ?? ''),'dispatcher'=>(string)($_GET['dispatcher'] ?? ''),
            'q'=>(string)($_GET['q'] ?? ''),'unmatched'=>!empty($_GET['unmatched']),'warnings'=>!empty($_GET['warnings']),'import_file_id'=>(int)($_GET['import_file_id'] ?? 0),
        ];
        if ($groupCustomerId > 0) {
            $filters['customer_id'] = 0;
            $filters['customer_ids'] = RevenueService::customerGroupIds($pdo, $groupCustomerId);
            $filters['group_customer_id'] = $groupCustomerId;
        }
        $total=RevenueService::bookingCount($pdo,$filters);$page=max(1,(int)($_GET['page']??1));$perPage=(int)($_GET['per_page']??50);if(!in_array($perPage,[25,50,100],true))$perPage=50;$pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);$offset=($page-1)*$perPage;
        $rows=RevenueService::bookings($pdo,$filters,$perPage,$offset);
        $totals=RevenueService::totals($pdo,$filters);
        Layout::pageStart('Umsatzbuchungen','Alle importierten Buchungen bis zur Quelldatei nachvollziehen.',Auth::user(),'Controlling');
        self::moduleNav('bookings');
        echo '<form class="wc-revenue-filter" method="get"><input type="hidden" name="period" value="'.(($range['preset'] ?? '') === 'week' ? 'week' : 'custom').'">'.(!empty($filters['customer_id'])?'<input type="hidden" name="customer_id" value="'.(int)$filters['customer_id'].'">':'').($groupCustomerId>0?'<input type="hidden" name="group_customer_id" value="'.$groupCustomerId.'">':'').(!empty($filters['import_file_id'])?'<input type="hidden" name="import_file_id" value="'.(int)$filters['import_file_id'].'">':'').'<div class="wc-revenue-filter__grid">';
        if (($range['preset'] ?? '') === 'week' && (int)$totals['booking_count'] === 0) { echo Ui::alert('Wochenwerte sind nur verfügbar, wenn das verwendete Importprofil ein Leistungsdatum oder eine Kalenderwoche liefert. Die aktuelle Monatsdatei enthält diese Information nicht.', 'info', 'Keine Wochendaten vorhanden'); }
        echo self::select('source','Quelle',[''=>'Alle Quellen','shippingnet'=>'Shipping.net','translogica'=>'Translogica'],RevenueService::normalizeSource((string)$filters['source']));
        echo self::input('from','Von',$range['from'],'date').self::input('to','Bis',$range['to'],'date').self::input('q','Suche',(string)$filters['q'],'search','Umsatz-ID, Kunde, Team, Disponent …');
        echo self::input('external_address_id','Adressnummer',(string)$filters['external_address_id'],'text');
        echo self::input('team','Team',(string)$filters['team'],'text').self::input('dispatcher','Disponent',(string)$filters['dispatcher'],'text');
        echo '<label class="wc-check"><input class="wc-check__control" type="checkbox" name="unmatched" value="1"'.(!empty($filters['unmatched'])?' checked':'').'><span class="wc-check__text"><strong>Nur nicht zugeordnet</strong></span></label>';
        echo '<label class="wc-check"><input class="wc-check__control" type="checkbox" name="warnings" value="1"'.(!empty($filters['warnings'])?' checked':'').'><span class="wc-check__text"><strong>Nur Datenwarnungen</strong></span></label>';
        echo '</div><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Filtern</span></button><a class="wc-button wc-button--ghost" href="/admin/revenue/bookings">Zurücksetzen</a></div></form>';
        echo '<div class="wc-revenue-booking-summary"><strong>'.number_format($total,0,',','.').' Buchungen</strong><span>Umsatz '.self::money((float)$totals['revenue']).'</span><span>DB '.self::money((float)$totals['contribution_margin']).'</span><span>DB % '.self::percent($totals['contribution_margin_percent']).'</span></div>';
        echo '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Periode</th><th>Quelle / externe ID</th><th>Kunde Quelle</th><th>Zuordnung</th><th>Team / Disponent</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th><th></th></tr></thead><tbody>';
        foreach($rows as $row){
            $flags=self::flags((string)($row['quality_flags_json']??''));
            echo '<tr><td>'.\e(date('m/Y',strtotime((string)$row['period_month']))).'</td><td>'.Ui::badge(RevenueService::sourceLabel((string)$row['source']),'info').'<div class="w-small"><code>'.\e((string)$row['external_address_id']).'</code></div><div class="w-small w-muted">'.\e((string)$row['external_revenue_id']).'</div></td>';
            echo '<td><strong>'.\e((string)($row['source_customer_name']?:'—')).'</strong><div class="w-small w-muted">'.\e((string)($row['source_customer_number']?:'')).'</div></td>';
            echo '<td>'.($row['customer_id']?'<a href="/admin/customers/show?id='.(int)$row['customer_id'].'" target="_blank" rel="noopener"><strong>'.\e((string)$row['customer_name']).'</strong></a><div class="w-small w-muted">'.\e((string)($row['address_label']?:$row['address_name']?:'Hauptadresse')).'</div>':Ui::badge('Nicht zugeordnet','warning','link')).'</td>';
            echo '<td>'.\e((string)($row['source_team']?:'—')).'<div class="w-small w-muted">'.\e((string)($row['source_dispatcher']?:'')).'</div></td>';
            echo '<td class="uk-text-right">'.self::money((float)$row['revenue']).'</td><td class="uk-text-right">'.self::money((float)$row['costs']).'</td><td class="uk-text-right"><strong>'.self::money((float)$row['contribution_margin']).'</strong>'.($flags?'<div>'.Ui::badge(count($flags).' Warnung'.(count($flags)===1?'':'en'),'danger','warning').'</div>':'').'</td><td class="uk-text-right">'.self::percent(((float)$row['revenue']!==0.0?(float)$row['contribution_margin']/(float)$row['revenue']*100:null)).'</td><td><a class="wc-button wc-button--ghost wc-button--small" href="/admin/revenue/bookings/show?id='.(int)$row['id'].'"><span uk-icon="search"></span><span>Details</span></a></td></tr>';
        }
        if(!$rows)echo '<tr><td colspan="10">'.Ui::emptyState('Keine Buchungen gefunden','Filter oder Zeitraum anpassen.','database').'</td></tr>';
        echo '</tbody></table></div>'.self::pagination($total,$page,$perPage).'';
        Layout::pageEnd();return true;
    }

    private static function bookingShow(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.view');$id=(int)($_GET['id']??0);$stmt=$pdo->prepare('SELECT rf.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name,rif.original_filename,rif.archive_path,rif.profile_id,rip.name AS profile_name,rip.version_no FROM revenue_facts rf LEFT JOIN customers c ON c.id=rf.customer_id LEFT JOIN customer_addresses ca ON ca.id=rf.customer_address_id LEFT JOIN revenue_import_files rif ON rif.id=rf.import_file_id LEFT JOIN revenue_import_profiles rip ON rip.id=rif.profile_id WHERE rf.id=:id LIMIT 1');$stmt->execute([':id'=>$id]);$row=$stmt->fetch();if(!$row){http_response_code(404);return self::notFound();}
        Layout::pageStart('Umsatzbuchung #'.$id,'Vollständige Rückverfolgung bis zur Importdatei.',Auth::user(),'Controlling');self::moduleNav('bookings');
        $flags=self::flags((string)($row['quality_flags_json']??''));
        echo '<div class="uk-grid-small uk-child-width-1-2@l" uk-grid><div><div class="wc-card"><h3>Buchung</h3><dl class="uk-description-list"><dt>Quelle</dt><dd>'.\e(RevenueService::sourceLabel((string)$row['source'])).'</dd><dt>Periode</dt><dd>'.\e(date('m/Y',strtotime((string)$row['period_month']))).'</dd><dt>Externe Umsatz-ID</dt><dd><code>'.\e((string)$row['external_revenue_id']).'</code></dd><dt>SN/TL-Kundennummer</dt><dd><code>'.\e((string)($row['source_customer_number']?:'—')).'</code></dd><dt>Adressnummer</dt><dd><code>'.\e((string)($row['external_address_id']?:'—')).'</code> '.(in_array((string)$row['source'],['shippingnet','translogica'],true)?'<span class="w-small w-muted">(Referenz)</span>':'').'</dd><dt>Kunde Quelle</dt><dd>'.\e((string)($row['source_customer_name']?:'—')).' · '.\e((string)($row['source_customer_number']?:'—')).'</dd><dt>Team / Disponent</dt><dd>'.\e((string)($row['source_team']?:'—')).' / '.\e((string)($row['source_dispatcher']?:'—')).'</dd></dl></div></div>';
        echo '<div><div class="wc-card"><h3>Kennzahlen</h3><dl class="uk-description-list"><dt>Umsatz</dt><dd>'.self::money((float)$row['revenue']).'</dd><dt>Kosten</dt><dd>'.self::money((float)$row['costs']).'</dd><dt>Deckungsbeitrag importiert</dt><dd><strong>'.self::money((float)$row['contribution_margin']).'</strong></dd><dt>Deckungsbeitrag berechnet</dt><dd>'.self::money((float)$row['contribution_margin_calculated']).'</dd><dt>DB % importiert</dt><dd>'.self::percent($row['contribution_margin_percent_imported']).'</dd><dt>DB % kumulationsfähig</dt><dd>'.self::percent(((float)$row['revenue']!==0.0?(float)$row['contribution_margin']/(float)$row['revenue']*100:null)).'</dd></dl></div></div></div>';
        echo '<div class="uk-grid-small uk-child-width-1-2@l uk-margin-top" uk-grid><div><div class="wc-card"><h3>Interne Zuordnung</h3>'.($row['customer_id']?'<p><a href="/admin/customers/show?id='.(int)$row['customer_id'].'" target="_blank" rel="noopener"><strong>'.\e((string)$row['customer_name']).'</strong></a><br>'.\e((string)($row['address_label']?:$row['address_name']?:'Hauptadresse')).'</p>':'<p>'.Ui::badge('Nicht zugeordnet','warning').'</p><a class="wc-button wc-button--primary" href="/admin/revenue/mapping-edit?source='.rawurlencode((string)$row['source']).'&external_address_id='.rawurlencode((string)$row['external_address_id']).'&source_customer_number='.rawurlencode((string)($row['source_customer_number']??'')).'">Jetzt zuordnen</a>').'</div></div>';
        echo '<div><div class="wc-card"><h3>Import</h3><dl class="uk-description-list"><dt>Datei</dt><dd>'.\e((string)$row['original_filename']).'</dd><dt>Importlauf</dt><dd><a href="/admin/revenue/imports#run-'.(int)$row['import_file_id'].'">#'.(int)$row['import_file_id'].'</a></dd><dt>Profil</dt><dd>'.\e((string)($row['profile_name']?:'—')).' v'.(int)($row['version_no']??0).'</dd></dl></div></div></div>';
        if($flags){echo '<div class="wc-card uk-margin-top"><h3>Datenqualitätswarnungen</h3><div class="wc-revenue-quality">';foreach($flags as $flag)echo Ui::badge(self::flagLabel($flag),'danger','warning');echo '</div></div>';}
        $raw=json_decode((string)($row['raw_json']??''),true);echo '<div class="wc-card uk-margin-top"><h3>Quelldaten</h3><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><tbody>';foreach((array)$raw as $key=>$value)echo '<tr><th>'.\e((string)$key).'</th><td>'.\e(is_scalar($value)?(string)$value:json_encode($value,JSON_UNESCAPED_UNICODE)).'</td></tr>';echo '</tbody></table></div></div>';
        Layout::pageEnd();return true;
    }

    private static function customerMappings(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.manage');
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        $customer = self::customerById($pdo, $customerId);
        if (!$customer) { return self::notFound(); }
        $stmt = $pdo->prepare('SELECT cei.*,ca.label AS address_label,ca.name AS address_name,ca.street,ca.zip,ca.city FROM customer_external_ids cei LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id WHERE cei.customer_id=:customer_id ORDER BY cei.is_active DESC,cei.source,cei.customer_address_id,COALESCE(cei.external_address_id,""),COALESCE(cei.source_customer_number,"")');
        $stmt->execute([':customer_id'=>$customerId]);
        $rows = $stmt->fetchAll() ?: [];
        $addresses = [['id'=>0,'label'=>'Hauptadresse · '.trim((string)$customer['street'].' '.(string)$customer['zip'].' '.(string)$customer['city'])]];
        $addrStmt = $pdo->prepare('SELECT id,COALESCE(NULLIF(label,""),NULLIF(name,""),CONCAT(zip," ",city)) AS label,street,zip,city FROM customer_addresses WHERE customer_id=:customer_id ORDER BY is_default DESC,label,city');
        $addrStmt->execute([':customer_id'=>$customerId]);
        foreach ($addrStmt->fetchAll() ?: [] as $address) {
            $addresses[] = ['id'=>(int)$address['id'],'label'=>(string)$address['label'].' · '.trim((string)$address['street'].' '.(string)$address['zip'].' '.(string)$address['city'])];
        }

        Layout::pageStart('Externe Kundennummern & Adressnummern', (string)$customer['name'].' · Shipping.net und Translogica je Adresse verwalten.', Auth::user(), 'Controlling');
        self::moduleNav('mappings');
        self::flash();
        echo '<div class="wc-actionbar"><div><p>Je Kundenadresse können eine Kundennummer und/oder eine Adressnummer hinterlegt werden. Für Shipping.net und Translogica ist die jeweilige Kundennummer maßgeblich. Adressnummern sind ausschließlich Referenz-/Prüfinformation.</p></div><div><a class="wc-button wc-button--secondary" href="/admin/customers/show?id='.(int)$customerId.'#customer-tab-panel-revenue"><span uk-icon="arrow-left"></span><span>Zur Kundenakte</span></a></div></div>';
        echo '<form class="wc-card" method="post" action="/admin/revenue/customer-mapping-save">'.\csrf_field().'<input type="hidden" name="customer_id" value="'.(int)$customerId.'"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-5@m">'.self::select('source','Quelle',['shippingnet'=>'Shipping.net','translogica'=>'Translogica'],'shippingnet').'</div>';
        echo '<div class="uk-width-1-4@m">'.self::input('source_customer_number','Kundennummer','','text','z. B. SN- oder TL-Kundennummer').'<div class="wc-field__help">Primärschlüssel für den Umsatzabgleich der gewählten Quelle; je Adresse pflegen.</div></div>';
        echo '<div class="uk-width-1-4@m">'.self::input('external_address_id','Adressnummer','','text','z. B. SN-/TL-Adressreferenz').'<div class="wc-field__help">Nur Referenz-/Prüfinformation; keine automatische Zuordnungswirkung.</div></div>';
        echo '<div class="uk-width-expand@m"><div class="wc-field"><label class="wc-field__label" for="revenue-customer-address">Kundenadresse</label><select class="wc-select" id="revenue-customer-address" name="customer_address_id">';
        foreach ($addresses as $address) { echo '<option value="'.(int)$address['id'].'">'.\e((string)$address['label']).'</option>'; }
        echo '</select></div></div><div class="uk-width-auto@m uk-flex uk-flex-bottom"><button class="wc-button wc-button--primary"><span uk-icon="plus"></span><span>Zuordnung hinzufügen</span></button></div></div><p class="w-small w-muted uk-margin-small-top">Die Nummern werden je Haupt-, Projekt- oder Subadresse gepflegt. Bei Shipping.net und Translogica muss die Kundennummer als eindeutiger Umsatzschlüssel verwendet werden; die Adressnummer ist nur Referenzinformation.</p></form>';

        echo '<div class="wc-table-wrap uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Quelle</th><th>Kundennummer</th><th>Adressnummer</th><th>Interne Adresse</th><th>Umsatzabgleich</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $address = (int)($row['customer_address_id'] ?? 0) > 0 ? trim((string)($row['address_label'] ?: $row['address_name'] ?: '').' · '.(string)($row['street'] ?? '').' '.(string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')) : 'Hauptadresse';
            $customerNumber = trim((string)($row['source_customer_number'] ?? ''));
            $addressNumber = trim((string)($row['external_address_id'] ?? ''));
            echo '<tr><td>'.\e(RevenueService::sourceLabel((string)$row['source'])).'</td><td>'.($customerNumber !== ''?'<code>'.\e($customerNumber).'</code>':'—').'</td><td>'.($addressNumber !== ''?'<code>'.\e($addressNumber).'</code>':'—').'</td><td>'.\e($address).'</td><td>'.(in_array((string)$row['source'],['shippingnet','translogica'],true)?($customerNumber!==''?Ui::badge(RevenueService::sourceLabel((string)$row['source']).'-Kundennummer aktiv','success'):Ui::badge('Keine Umsatzzuordnung','warning')):($addressNumber!==''?Ui::badge('Adressnummer aktiv','success'):Ui::badge('Keine Umsatzzuordnung','warning'))).'</td><td>'.Ui::badge(!empty($row['is_active'])?'Aktiv':'Inaktiv',!empty($row['is_active'])?'success':'neutral').'</td><td>';
            if (!empty($row['is_active'])) {
                echo '<form method="post" action="/admin/revenue/customer-mapping-disable">'.\csrf_field().'<input type="hidden" name="id" value="'.(int)$row['id'].'"><input type="hidden" name="customer_id" value="'.(int)$customerId.'"><button class="wc-button wc-button--danger wc-button--small" type="submit"><span uk-icon="ban"></span><span>Deaktivieren</span></button></form>';
            }
            echo '</td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="7">'.Ui::emptyState('Keine externen Nummern','Shipping.net- oder Translogica-Kundennummer beziehungsweise Adressnummer einer Adresse zuordnen.','link').'</td></tr>'; }
        echo '</tbody></table></div>';
        Layout::pageEnd();
        return true;
    }

    private static function customerMappingSave(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.manage');
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        try {
            $customer = self::customerById($pdo, $customerId);
            if (!$customer) { throw new RuntimeException('Unternehmen nicht gefunden.'); }
            RevenueService::saveMapping(
                $pdo,
                (string)($_POST['source'] ?? ''),
                trim((string)($_POST['external_address_id'] ?? '')),
                $customerId,
                ((int)($_POST['customer_address_id'] ?? 0) > 0 ? (int)$_POST['customer_address_id'] : null),
                trim((string)($_POST['source_customer_number'] ?? '')),
                '',
                (int)(Auth::user()['id'] ?? 0),
                false
            );
            $_SESSION['revenue_flash'] = 'Externe Kunden-/Adressnummer gespeichert.';
        } catch (Throwable $e) {
            $_SESSION['revenue_error'] = $e->getMessage();
        }
        
        \redirect('/admin/revenue/customer-mappings?customer_id='.$customerId);
    }

    private static function customerMappingDisable(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.manage');
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        try {
            RevenueService::disableMapping($pdo, (int)($_POST['id'] ?? 0), $customerId, (int)(Auth::user()['id'] ?? 0));
            $_SESSION['revenue_flash'] = 'Externe Zuordnung deaktiviert. Buchungen mit diesem Umsatzschlüssel sind wieder offen zur Zuordnung.';
        } catch (Throwable $e) {
            $_SESSION['revenue_error'] = $e->getMessage();
        }
        
        \redirect('/admin/revenue/customer-mappings?customer_id='.$customerId);
    }

    private static function mappings(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.manage');$source=RevenueService::normalizeSource((string)($_GET['source']??''));$rows=RevenueService::unmatchedGroups($pdo,$source,1000);
        Layout::pageStart('Umsatz-Zuordnungen','Nicht erkannte Shipping.net- und Translogica-Kundennummern manuell zuordnen.',Auth::user(),'Controlling');self::moduleNav('mappings');
        echo '<form class="wc-revenue-filter" method="get"><div class="wc-revenue-filter__grid">'.self::select('source','Quelle',[''=>'Alle Quellen','shippingnet'=>'Shipping.net','translogica'=>'Translogica'],$source).'</div><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary">Filtern</button></div></form>';
        echo '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Quelle / Umsatzschlüssel</th><th>Kunde laut Quelle</th><th>Teams</th><th>Zeitraum</th><th class="uk-text-right">Buchungen</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">DB</th><th class="uk-text-right">DB %</th><th></th></tr></thead><tbody>';
        foreach($rows as $row){$usesCustomerNumber=in_array((string)$row['source'],['shippingnet','translogica'],true);$primaryKey=$usesCustomerNumber?(string)($row['source_customer_number']??''):(string)($row['external_address_id']??'');$link='/admin/revenue/mapping-edit?source='.rawurlencode((string)$row['source']).'&external_address_id='.rawurlencode((string)($row['external_address_id']??'')).'&source_customer_number='.rawurlencode((string)($row['source_customer_number']??''));echo '<tr><td>'.Ui::badge(RevenueService::sourceLabel((string)$row['source']),'info').'<div><code>'.\e($primaryKey).'</code></div>'.($usesCustomerNumber&&trim((string)($row['external_address_id']??''))!==''?'<div class="w-small w-muted">Adressnr. '.\e((string)$row['external_address_id']).' · informativ</div>':'').'</td><td><strong>'.\e((string)($row['source_customer_name']?:'—')).'</strong><div class="w-small w-muted">'.($usesCustomerNumber?RevenueService::sourceLabel((string)$row['source']).'-Kundennummer ist Umsatzschlüssel':'Adressnummer ist Zuordnungsschlüssel').'</div></td><td>'.\e((string)($row['teams']?:'—')).'</td><td>'.\e(date('m/Y',strtotime((string)$row['first_period']))).'–'.\e(date('m/Y',strtotime((string)$row['last_period']))).'</td><td class="uk-text-right">'.(int)$row['booking_count'].'</td><td class="uk-text-right">'.self::money((float)$row['revenue']).'</td><td class="uk-text-right"><strong>'.self::money((float)$row['contribution_margin']).'</strong></td><td class="uk-text-right">'.self::percent($row['contribution_margin_percent']).'</td><td><a class="wc-button wc-button--primary wc-button--small" href="'.\e($link).'">Zuordnen</a></td></tr>';}
        if(!$rows)echo '<tr><td colspan="9">'.Ui::emptyState('Keine offenen Zuordnungen','Alle externen Umsatzschlüssel sind zugeordnet.','check').'</td></tr>';echo '</tbody></table></div>';
        Layout::pageEnd();return true;
    }

    private static function mappingEdit(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.manage');
        $source=RevenueService::normalizeSource((string)($_GET['source']??''));
        $external=trim((string)($_GET['external_address_id']??''));
        $sourceCustomerNumber=trim((string)($_GET['source_customer_number']??''));
        if($source==='')throw new RuntimeException('Quelle fehlt.');
        if(in_array($source,['shippingnet','translogica'],true) && $sourceCustomerNumber==='')throw new RuntimeException(RevenueService::sourceLabel($source).'-Kundennummer fehlt.');
        if(in_array($source,['shippingnet','translogica'],true)){
            $stmt=$pdo->prepare("SELECT source,MAX(external_address_id) external_address_id,MAX(source_customer_number) source_customer_number,MAX(source_customer_name) source_customer_name,GROUP_CONCAT(DISTINCT NULLIF(source_team,'') SEPARATOR ', ') teams,COUNT(*) booking_count,SUM(revenue) revenue,SUM(contribution_margin) contribution_margin FROM revenue_facts WHERE source=:source AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=UPPER(REPLACE(TRIM(:customer_number),' ','')) GROUP BY source");
            $stmt->execute([':source'=>$source,':customer_number'=>$sourceCustomerNumber]);
        }else{
            $stmt=$pdo->prepare('SELECT source,external_address_id,MAX(source_customer_number) source_customer_number,MAX(source_customer_name) source_customer_name,GROUP_CONCAT(DISTINCT NULLIF(source_team,"") SEPARATOR ", ") teams,COUNT(*) booking_count,SUM(revenue) revenue,SUM(contribution_margin) contribution_margin FROM revenue_facts WHERE source=:source AND external_address_id=:external GROUP BY source,external_address_id');
            $stmt->execute([':source'=>$source,':external'=>$external]);
        }
        $group=$stmt->fetch();if(!$group){return self::notFound();}
        $mapping=RevenueService::mappingForRevenue($pdo,$source,(string)($group['source_customer_number']??''),(string)($group['external_address_id']??''));
        Layout::pageStart(in_array($source,['shippingnet','translogica'],true)?RevenueService::sourceLabel($source).'-Kundennummer zuordnen':'Externe Adresse zuordnen',RevenueService::sourceLabel($source).' · '.(in_array($source,['shippingnet','translogica'],true)?(string)$group['source_customer_number']:(string)$group['external_address_id']),Auth::user(),'Controlling');self::moduleNav('mappings');
        echo '<div class="uk-grid-small uk-child-width-1-2@l" uk-grid><div><div class="wc-card"><h3>Quelldaten</h3><dl class="uk-description-list"><dt>Kunde</dt><dd>'.\e((string)($group['source_customer_name']?:'—')).'</dd><dt>Kundennummer</dt><dd><code>'.\e((string)($group['source_customer_number']?:'—')).'</code>'.(in_array($source,['shippingnet','translogica'],true)?'<div class="w-small w-muted">Primärschlüssel für die Umsatzzuordnung</div>':'').'</dd><dt>Adressnummer</dt><dd><code>'.\e((string)($group['external_address_id']?:'—')).'</code>'.(in_array($source,['shippingnet','translogica'],true)?'<div class="w-small w-muted">Nur Referenz-/Prüfinformation</div>':'').'</dd><dt>Teams</dt><dd>'.\e((string)($group['teams']?:'—')).'</dd><dt>Buchungen</dt><dd>'.(int)$group['booking_count'].'</dd><dt>Umsatz</dt><dd>'.self::money((float)$group['revenue']).'</dd><dt>Deckungsbeitrag</dt><dd>'.self::money((float)$group['contribution_margin']).'</dd></dl></div></div>';
        echo '<div><form class="wc-card" method="post" action="/admin/revenue/mapping-save">'.\csrf_field().'<input type="hidden" name="source" value="'.\e($source).'"><input type="hidden" name="external_address_id" value="'.\e((string)($group['external_address_id']??'')).'"><input type="hidden" name="source_customer_number" value="'.\e((string)($group['source_customer_number']??'')).'"><input type="hidden" name="source_customer_name" value="'.\e((string)($group['source_customer_name']??'')).'"><h3>Interne Zuordnung</h3><p class="w-small w-muted">'.(in_array($source,['shippingnet','translogica'],true)?'Die '.RevenueService::sourceLabel($source).'-Kundennummer wird bei der gewählten Haupt-, Projekt- oder Subadresse gespeichert. Die Adressnummer bleibt Referenzinformation.':'Die externe Adressnummer wird der gewählten internen Adresse zugeordnet.').'</p>';
        $display='';if($mapping){$c=self::customerById($pdo,(int)$mapping['customer_id']);$display=(string)($c['name']??'');}
        echo '<div class="wc-field"><label class="wc-field__label">Unternehmen</label><div class="wc-live-select"><input class="wc-input" id="revenueCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen, Kundennummer, UID oder Ort suchen" value="'.\e($display).'"><input type="hidden" name="customer_id" id="revenueCustomerId" value="'.(int)($mapping['customer_id']??0).'"><div id="revenueCustomerResults" class="wc-live-select__results"></div></div></div>';
        echo '<div class="wc-field"><label class="wc-field__label" for="revenueAddressId">Adresse</label><select class="wc-select" name="customer_address_id" id="revenueAddressId"><option value="0">Hauptadresse aus Kundenstamm</option></select><div class="wc-field__help">Die Nummern werden direkt bei dieser Adresse geführt.</div></div><button class="wc-button wc-button--primary" type="submit"><span uk-icon="check"></span><span>Zuordnung speichern</span></button></form></div></div>';
        echo self::customerSearchScript((int)($mapping['customer_id']??0),(int)($mapping['customer_address_id']??0));
        Layout::pageEnd();return true;
    }

    private static function mappingSave(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.manage');
        try{RevenueService::saveMapping($pdo,(string)($_POST['source']??''),(string)($_POST['external_address_id']??''),(int)($_POST['customer_id']??0),((int)($_POST['customer_address_id']??0)>0?(int)$_POST['customer_address_id']:null),(string)($_POST['source_customer_number']??''),(string)($_POST['source_customer_name']??''),(int)(Auth::user()['id']??0));$_SESSION['revenue_flash']='Zuordnung gespeichert. Historische Buchungen wurden aktualisiert.';}
        catch(Throwable $e){$_SESSION['revenue_error']=$e->getMessage();}
        \redirect('/admin/revenue/mappings');
    }

    private static function imports(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');$runs=RevenueService::importRuns($pdo,300);$root=RevenueService::rootDirectory();
        Layout::pageStart('Umsatzimporte','Automatische CSV-Verarbeitung, Importprotokolle und Fehlerkontrolle.',Auth::user(),'Controlling');self::moduleNav('imports');self::flash();
        $cronKey=''; try{$stmt=$pdo->prepare("SELECT setting_value FROM offer_settings WHERE setting_key='revenue_import_cron_key' AND is_active=1 LIMIT 1");$stmt->execute();$cronKey=(string)($stmt->fetchColumn()?:'');}catch(Throwable){}
        echo '<div class="wc-card"><div class="wc-actionbar"><div><h3>Automatischer Import</h3><p>Überwacht <code>'.\e($root).'</code>. Erfolgreiche Dateien werden archiviert; unbekannte Strukturen angehalten.</p></div><div class="wc-actions"><form method="post" action="/admin/revenue/import-now">'.\csrf_field().'<button class="wc-button wc-button--primary"><span uk-icon="refresh"></span><span>Import jetzt ausführen</span></button></form><form method="post" action="/admin/revenue/encoding-repair" onsubmit="return confirm(\'Bereits importierte Kunden-, Team- und Disponentennamen auf fehlerhafte Zeichenkodierung prüfen und reparieren?\')">'.\csrf_field().'<button class="wc-button wc-button--secondary"><span uk-icon="warning"></span><span>Zeichenkodierung reparieren</span></button></form></div></div><form method="post" action="/admin/revenue/cron-key-save" class="uk-margin-top">'.\csrf_field().'<div class="uk-grid-small" uk-grid><div class="uk-width-expand@m">'.self::input('revenue_import_cron_key','Cron-Schlüssel',$cronKey,'text','Sicherer, zufälliger Schlüssel').'</div><div class="uk-width-auto@m uk-flex uk-flex-bottom"><button class="wc-button wc-button--secondary"><span uk-icon="check"></span><span>Schlüssel speichern</span></button></div></div></form><p class="w-small w-muted">Cron: <code>/cron/revenue-import?key='.\e($cronKey !== '' ? $cronKey : 'CRON_KEY').'</code> · Empfohlen alle 15 Minuten.</p></div>';
        echo '<div class="wc-table-wrap uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Import</th><th>Datei / Profil</th><th>Status</th><th class="uk-text-right">Zeilen</th><th class="uk-text-right">Neu</th><th class="uk-text-right">Aktualisiert</th><th class="uk-text-right">Unverändert</th><th class="uk-text-right">Nicht zugeordnet</th><th class="uk-text-right">Warnungen</th><th>Fehler</th><th></th></tr></thead><tbody>';
        foreach($runs as $run){$status=(string)$run['status'];$badge=$status==='imported'?'success':($status==='failed'?'danger':($status==='profile_unknown'?'warning':'info'));echo '<tr id="run-'.(int)$run['id'].'"><td><a href="/admin/revenue/imports/show?id='.(int)$run['id'].'"><strong>#'.(int)$run['id'].'</strong></a><div class="w-small w-muted">'.\e((string)($run['started_at']?:$run['created_at'])).'</div></td><td><strong>'.\e((string)$run['original_filename']).'</strong><div class="w-small w-muted">'.\e((string)($run['profile_name']?:'Kein Profil')).' v'.(int)($run['profile_version']??0).'</div></td><td>'.Ui::badge(self::importStatusLabel($status),$badge).'</td><td class="uk-text-right">'.(int)$run['total_rows'].'</td><td class="uk-text-right">'.(int)$run['inserted_rows'].'</td><td class="uk-text-right">'.(int)$run['updated_rows'].'</td><td class="uk-text-right">'.(int)$run['unchanged_rows'].'</td><td class="uk-text-right">'.(int)$run['unmatched_rows'].'</td><td class="uk-text-right">'.(int)$run['warning_rows'].'</td><td>'.($run['error_message']?'<strong>'.\e((string)$run['error_reference']).'</strong><div class="w-small">'.\e((string)$run['error_message']).'</div>':'—').'</td><td><div class="wc-table-actions"><a class="wc-button wc-button--ghost wc-button--small" href="/admin/revenue/imports/show?id='.(int)$run['id'].'"><span uk-icon="search"></span><span>Details</span></a>'.(in_array($status,['failed','profile_unknown'],true)?'<form method="post" action="/admin/revenue/import-reprocess">'.\csrf_field().'<input type="hidden" name="id" value="'.(int)$run['id'].'"><button class="wc-button wc-button--ghost wc-button--small"><span uk-icon="refresh"></span><span>Erneut</span></button></form>':'').'</div></td></tr>';}
        if(!$runs)echo '<tr><td colspan="11">'.Ui::emptyState('Noch keine Importläufe','CSV-Dateien in das Importverzeichnis legen oder manuell starten.','upload').'</td></tr>';echo '</tbody></table></div>';
        Layout::pageEnd();return true;
    }

    private static function importShow(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        $id = max(0, (int)($_GET['id'] ?? 0));
        $stmt = $pdo->prepare('SELECT rif.*,rip.name AS profile_name,rip.version_no AS current_profile_version FROM revenue_import_files rif LEFT JOIN revenue_import_profiles rip ON rip.id=rif.profile_id WHERE rif.id=:import_id LIMIT 1');
        $stmt->execute([':import_id'=>$id]);
        $run = $stmt->fetch();
        if (!$run) { return self::notFound(); }
        $errorsStmt = $pdo->prepare('SELECT * FROM revenue_import_errors WHERE import_file_id=:import_file_id ORDER BY source_row_number,id LIMIT 500');
        $errorsStmt->execute([':import_file_id'=>$id]);
        $errors = $errorsStmt->fetchAll() ?: [];
        $header = json_decode((string)($run['header_json'] ?? ''), true);
        if (!is_array($header)) { $header = []; }
        Layout::pageStart('Importlauf #'.$id, (string)$run['original_filename'].' · vollständige Importnachverfolgung.', Auth::user(), 'Controlling');
        self::moduleNav('imports');
        echo '<div class="wc-actionbar"><div><p>Status: '.Ui::badge(self::importStatusLabel((string)$run['status']),((string)$run['status']==='imported'?'success':((string)$run['status']==='failed'?'danger':'warning'))).'</p></div><div><a class="wc-button wc-button--primary" href="/admin/revenue/bookings?period=custom&from=1900-01-01&to=2999-12-31&import_file_id='.$id.'"><span uk-icon="list"></span><span>Neu/aktualisiert aus diesem Import</span></a><a class="wc-button wc-button--secondary" href="/admin/revenue/imports"><span uk-icon="arrow-left"></span><span>Zurück</span></a></div></div>';
        echo '<div class="uk-grid-small uk-child-width-1-2@l" uk-grid><div><div class="wc-card"><h3>Datei und Profil</h3><dl class="uk-description-list"><dt>Datei</dt><dd>'.\e((string)$run['original_filename']).'</dd><dt>SHA-256</dt><dd><code>'.\e((string)$run['sha256']).'</code></dd><dt>Dateigröße</dt><dd>'.number_format((int)$run['file_size'],0,',','.').' Byte</dd><dt>Profil</dt><dd>'.\e((string)($run['profile_name'] ?: 'Kein Profil')).' · Version '.(int)($run['profile_version'] ?? 0).'</dd><dt>Quelle erkannt</dt><dd>'.\e((string)($run['detected_source'] ?: '—')).'</dd><dt>Start / Ende</dt><dd>'.\e((string)($run['started_at'] ?: '—')).' / '.\e((string)($run['finished_at'] ?: '—')).'</dd></dl></div></div>';
        echo '<div><div class="wc-card"><h3>Importstatistik</h3><dl class="uk-description-list"><dt>Zeilen</dt><dd>'.(int)$run['total_rows'].'</dd><dt>Neu</dt><dd>'.(int)$run['inserted_rows'].'</dd><dt>Aktualisiert</dt><dd>'.(int)$run['updated_rows'].'</dd><dt>Unverändert</dt><dd>'.(int)$run['unchanged_rows'].'</dd><dt>Nicht zugeordnet</dt><dd>'.(int)$run['unmatched_rows'].'</dd><dt>Datenwarnungen</dt><dd>'.(int)$run['warning_rows'].'</dd><dt>Zeilenfehler</dt><dd>'.(int)$run['error_rows'].'</dd></dl></div></div></div>';
        if (!empty($run['error_message'])) { echo Ui::alert(((string)$run['error_reference'] !== '' ? (string)$run['error_reference'].' · ' : '').(string)$run['error_message'],'danger','Importfehler'); }
        echo '<div class="wc-card uk-margin-top"><h3>Erkannte Kopfzeile</h3><div class="wc-code-list">';
        foreach ($header as $column) { echo '<code>'.\e((string)$column).'</code>'; }
        if (!$header) { echo '<span class="w-muted">Keine Kopfzeile gespeichert.</span>'; }
        echo '</div></div>';
        echo '<div class="wc-card uk-margin-top"><h3>Zeilenfehler</h3><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Zeile</th><th>Code</th><th>Meldung</th><th>Quelldaten</th></tr></thead><tbody>';
        foreach ($errors as $error) { echo '<tr><td>'.(int)$error['source_row_number'].'</td><td><code>'.\e((string)$error['error_code']).'</code></td><td>'.\e((string)$error['error_message']).'</td><td><details><summary>Anzeigen</summary><pre class="wc-code-block">'.\e(self::prettyJson((string)$error['row_json'])).'</pre></details></td></tr>'; }
        if (!$errors) { echo '<tr><td colspan="4">'.Ui::emptyState('Keine Zeilenfehler','Der Import enthält keine protokollierten ungültigen Datenzeilen.','check').'</td></tr>'; }
        echo '</tbody></table></div></div>';
        Layout::pageEnd();
        return true;
    }

    private static function importReprocess(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');$id=(int)($_POST['id']??0);
        try{$stmt=$pdo->prepare('SELECT * FROM revenue_import_files WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$id]);$run=$stmt->fetch();if(!$run)throw new RuntimeException('Importlauf nicht gefunden.');$file=(string)($run['stored_path']??'');if($file===''||!is_file($file))throw new RuntimeException('Die ursprüngliche Importdatei ist nicht mehr verfügbar.');RevenueService::importFile($pdo,$file,(int)(Auth::user()['id']??0),true,RevenueService::ensureDirectories(),true);$_SESSION['revenue_flash']='Datei wurde erneut verarbeitet.';}catch(Throwable $e){$_SESSION['revenue_error']=$e->getMessage();}
        \redirect('/admin/revenue/imports');
    }

    private static function encodingRepair(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        try {
            $result = RevenueService::repairStoredTextEncoding($pdo);
            $_SESSION['revenue_flash'] = 'Zeichenkodierung geprüft: '
                .(int)$result['facts_updated'].' Buchung(en) und '
                .(int)$result['mappings_updated'].' Zuordnung(en) repariert · '
                .(int)$result['values_repaired'].' Textwert(e) korrigiert.';
        } catch (Throwable $e) {
            $_SESSION['revenue_error'] = 'Kodierungsreparatur fehlgeschlagen: '.$e->getMessage();
        }
        \redirect('/admin/revenue/imports');
    }

    private static function importNow(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        try {
            $results = RevenueService::scanAndImport($pdo, (int)(Auth::user()['id'] ?? 0));
            $processed = count(array_filter($results, static fn($r)=>!empty($r['ok']) && empty($r['skipped'])));
            $skipped = count(array_filter($results, static fn($r)=>!empty($r['skipped'])));
            $failedRows = array_values(array_filter($results, static fn($r)=>empty($r['ok'])));
            $failed = count($failedRows);
            $_SESSION['revenue_flash'] = $processed.' Datei(en) verarbeitet'.($skipped?' · '.$skipped.' zurückgestellt':'').($failed?' · '.$failed.' Fehler':'').'.';
            if ($failedRows) {
                $messages = [];
                foreach ($failedRows as $row) {
                    $messages[] = ((string)($row['file'] ?? '') !== '' ? (string)$row['file'].': ' : '') . (string)($row['error'] ?? 'Import fehlgeschlagen.');
                }
                $_SESSION['revenue_error'] = implode(' | ', $messages);
            }
        } catch(Throwable $e) {
            $_SESSION['revenue_error'] = $e->getMessage();
        }
        \redirect('/admin/revenue/imports');
    }

    private static function cronKeySave(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        $key=trim((string)($_POST['revenue_import_cron_key']??''));
        if($key==='' || mb_strlen($key)<24){$_SESSION['revenue_error']='Der Cron-Schlüssel muss mindestens 24 Zeichen lang sein.';\redirect('/admin/revenue/imports');}
        try{$stmt=$pdo->prepare("INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES ('revenue_import_cron_key',:value,'text','Umsatzimport Cron-Schlüssel','Cron-Schlüssel für den automatischen Umsatzimport',1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),is_active=1,updated_at=NOW()");$stmt->execute([':value'=>$key]);$_SESSION['revenue_flash']='Cron-Schlüssel gespeichert.';}catch(Throwable $e){$_SESSION['revenue_error']=$e->getMessage();}
        \redirect('/admin/revenue/imports');
    }

    private static function profiles(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');$profiles=RevenueService::profiles($pdo,false);
        Layout::pageStart('Umsatz-Importprofile','Unterschiedliche CSV-Strukturen sicher in ein gemeinsames Datenmodell normalisieren.',Auth::user(),'Controlling');self::moduleNav('profiles');self::flash();
        echo '<div class="wc-actionbar"><div><p>Unbekannte Dateistrukturen werden nicht automatisch importiert.</p></div><div><a class="wc-button wc-button--primary" href="/admin/revenue/profile-edit"><span uk-icon="plus"></span><span>Profil anlegen</span></a><a class="wc-button wc-button--secondary" href="/admin/revenue/profile-preview"><span uk-icon="upload"></span><span>Datei testen</span></a></div></div>';
        echo '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Profil</th><th>Quellenmodus</th><th>Parser</th><th>Dateimuster</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach($profiles as $p){echo '<tr><td><strong>'.\e((string)$p['name']).'</strong><div class="w-small w-muted">Version '.(int)$p['version_no'].'</div></td><td>'.\e((string)$p['source_mode']).($p['fixed_source']?' · '.\e(RevenueService::sourceLabel((string)$p['fixed_source'])):'').'</td><td>'.\e((string)$p['parser_mode']).($p['parser_mode']==='tail'?' · letzte '.(int)$p['tail_field_count'].' Felder':'').'</td><td><code>'.\e((string)($p['filename_pattern']?:'—')).'</code></td><td>'.Ui::badge(!empty($p['is_active'])?'Aktiv':'Inaktiv',!empty($p['is_active'])?'success':'neutral').'</td><td><a class="wc-button wc-button--ghost wc-button--small" href="/admin/revenue/profile-edit?id='.(int)$p['id'].'"><span uk-icon="pencil"></span><span>Bearbeiten</span></a></td></tr>';}
        echo '</tbody></table></div>';Layout::pageEnd();return true;
    }

    private static function profileEdit(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');$id=(int)($_GET['id']??0);$p=$id?RevenueService::profileById($pdo,$id):null;$p=$p?:['id'=>0,'name'=>'','source_mode'=>'column','fixed_source'=>'','version_no'=>1,'filename_pattern'=>'','delimiter_char'=>',','encoding_name'=>'auto','has_header'=>1,'parser_mode'=>'header','tail_field_count'=>'','tail_headers_json'=>'[]','mapping_json'=>'{}','required_fields_json'=>'[]','detection_json'=>'{}','is_active'=>1];
        Layout::pageStart($id?'Importprofil bearbeiten':'Importprofil anlegen','Spaltenmapping, Erkennung und Parserstrategie definieren.',Auth::user(),'Controlling');self::moduleNav('profiles');
        echo '<form class="wc-card" method="post" action="/admin/revenue/profile-save">'.\csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m">'.self::input('name','Profilname',(string)$p['name'],'text','',true).'</div><div class="uk-width-1-4@m">'.self::select('source_mode','Quellenmodus',['column'=>'Quelle aus Spalte','fixed'=>'Feste Quelle'],(string)$p['source_mode']).'</div><div class="uk-width-1-4@m">'.self::select('fixed_source','Feste Quelle',[''=>'—','shippingnet'=>'Shipping.net','translogica'=>'Translogica'],(string)$p['fixed_source']).'</div>';
        echo '<div class="uk-width-1-2@m">'.self::input('filename_pattern','Dateinamensmuster (Regex)',(string)$p['filename_pattern'],'text','z. B. ^S_UMSATZ.*\\.csv$').'</div><div class="uk-width-1-4@m">'.self::input('delimiter_char','Trennzeichen',(string)$p['delimiter_char'],'text').'</div><div class="uk-width-1-4@m">'.self::input('encoding_name','Encoding',(string)$p['encoding_name'],'text','auto, UTF-8, Windows-1252').'</div>';
        echo '<div class="uk-width-1-4@m">'.self::select('parser_mode','Parser',['header'=>'Kopfzeilen-Mapping','tail'=>'Letzte N Fachspalten'],(string)$p['parser_mode']).'</div><div class="uk-width-1-4@m">'.self::input('tail_field_count','Tail-Feldanzahl',(string)$p['tail_field_count'],'number').'</div><div class="uk-width-1-4@m"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="has_header" value="1"'.(!empty($p['has_header'])?' checked':'').'><span class="wc-check__text"><strong>Kopfzeile vorhanden</strong></span></label></div><div class="uk-width-1-4@m"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="is_active" value="1"'.(!empty($p['is_active'])?' checked':'').'><span class="wc-check__text"><strong>Profil aktiv</strong></span></label></div>';
        foreach(['tail_headers_json'=>'Tail-Spaltennamen als JSON','mapping_json'=>'Spaltenmapping als JSON','required_fields_json'=>'Pflichtfelder als JSON','detection_json'=>'Profilerkennung als JSON'] as $field=>$label){echo '<div class="uk-width-1-1"><div class="wc-field"><label class="wc-field__label" for="'.$field.'">'.\e($label).'</label><textarea class="wc-textarea" id="'.$field.'" name="'.$field.'" rows="'.($field==='mapping_json'?10:5).'">'.\e(self::prettyJson((string)$p[$field])).'</textarea></div></div>';}
        if($id)echo '<div class="uk-width-1-1"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="create_new_version" value="1"><span class="wc-check__text"><strong>Als neue Profilversion speichern</strong><small>Bestehende Importläufe behalten ihre ursprüngliche Profilversion.</small></span></label></div>';
        echo '<div class="uk-width-1-1"><button class="wc-button wc-button--primary"><span uk-icon="check"></span><span>Profil speichern</span></button></div></div></form>';Layout::pageEnd();return true;
    }

    private static function profileSave(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        $id = (int)($_POST['id'] ?? 0);
        try {
            $jsonFields = ['tail_headers_json','mapping_json','required_fields_json','detection_json'];
            foreach ($jsonFields as $field) {
                $value = trim((string)($_POST[$field] ?? ''));
                if ($value === '') { $value = $field === 'mapping_json' ? '{}' : '[]'; }
                if (!is_array(json_decode($value, true))) {
                    throw new RuntimeException($field . ' enthält kein gültiges JSON.');
                }
                $_POST[$field] = $value;
            }

            $userId = (int)(Auth::user()['id'] ?? 0) ?: null;
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') { throw new RuntimeException('Profilname fehlt.'); }
            $sourceMode = (string)($_POST['source_mode'] ?? 'column');
            if (!in_array($sourceMode, ['column','fixed'], true)) { throw new RuntimeException('Ungültiger Quellenmodus.'); }
            $fixedSource = RevenueService::normalizeSource((string)($_POST['fixed_source'] ?? '')) ?: null;
            if ($sourceMode === 'fixed' && $fixedSource === null) { throw new RuntimeException('Bei fester Quelle muss Shipping.net oder Translogica gewählt werden.'); }
            $parserMode = (string)($_POST['parser_mode'] ?? 'header');
            if (!in_array($parserMode, ['header','tail'], true)) { throw new RuntimeException('Ungültiger Parsermodus.'); }
            $delimiter = (string)($_POST['delimiter_char'] ?? ',');
            if ($delimiter === '\\t') { $delimiter = "\t"; }
            if (strlen($delimiter) !== 1) { throw new RuntimeException('Das Trennzeichen muss genau ein Zeichen sein.'); }
            $filenamePattern = trim((string)($_POST['filename_pattern'] ?? ''));
            if ($filenamePattern !== '') {
                $regex = '~' . str_replace('~','\\~',$filenamePattern) . '~i';
                if (@preg_match($regex, '') === false) { throw new RuntimeException('Das Dateinamensmuster ist kein gültiger regulärer Ausdruck.'); }
            }
            $tailFieldCount = (int)($_POST['tail_field_count'] ?? 0);
            $tailHeaders = json_decode((string)$_POST['tail_headers_json'], true) ?: [];
            if ($parserMode === 'tail' && ($tailFieldCount <= 0 || count($tailHeaders) !== $tailFieldCount)) {
                throw new RuntimeException('Beim Tail-Parser müssen Feldanzahl und Anzahl der Tail-Spaltennamen übereinstimmen.');
            }

            $base = [
                ':name' => $name,
                ':source_mode' => $sourceMode,
                ':fixed_source' => $fixedSource,
                ':filename_pattern' => $filenamePattern !== '' ? $filenamePattern : null,
                ':delimiter_char' => $delimiter,
                ':enclosure_char' => '"',
                ':escape_char' => '\\',
                ':encoding_name' => trim((string)($_POST['encoding_name'] ?? 'auto')) ?: 'auto',
                ':has_header' => !empty($_POST['has_header']) ? 1 : 0,
                ':parser_mode' => $parserMode,
                ':tail_field_count' => $tailFieldCount > 0 ? $tailFieldCount : null,
                ':tail_headers_json' => (string)$_POST['tail_headers_json'],
                ':mapping_json' => (string)$_POST['mapping_json'],
                ':required_fields_json' => (string)$_POST['required_fields_json'],
                ':detection_json' => (string)$_POST['detection_json'],
                ':is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];

            if ($id > 0 && empty($_POST['create_new_version'])) {
                $params = $base + [':updated_by' => $userId, ':id' => $id];
                $sql = 'UPDATE revenue_import_profiles SET
                    name=:name,source_mode=:source_mode,fixed_source=:fixed_source,filename_pattern=:filename_pattern,
                    delimiter_char=:delimiter_char,enclosure_char=:enclosure_char,escape_char=:escape_char,
                    encoding_name=:encoding_name,has_header=:has_header,parser_mode=:parser_mode,
                    tail_field_count=:tail_field_count,tail_headers_json=:tail_headers_json,mapping_json=:mapping_json,
                    required_fields_json=:required_fields_json,detection_json=:detection_json,is_active=:is_active,
                    updated_by=:updated_by,updated_at=NOW() WHERE id=:id';
                $pdo->prepare($sql)->execute($params);
            } else {
                if ($id > 0 && !RevenueService::profileById($pdo, $id)) {
                    throw new RuntimeException('Profil nicht gefunden.');
                }
                $versionStmt = $pdo->prepare('SELECT COALESCE(MAX(version_no),0)+1 FROM revenue_import_profiles WHERE name=:profile_name');
                $versionStmt->execute([':profile_name' => $name]);
                $version = (int)$versionStmt->fetchColumn();
                $params = $base + [
                    ':version_no' => $version,
                    ':created_by' => $userId,
                    ':updated_by' => $userId,
                ];
                $sql = 'INSERT INTO revenue_import_profiles (
                    name,source_mode,fixed_source,version_no,filename_pattern,delimiter_char,enclosure_char,escape_char,
                    encoding_name,has_header,parser_mode,tail_field_count,tail_headers_json,mapping_json,
                    required_fields_json,detection_json,is_active,created_by,updated_by,created_at,updated_at
                ) VALUES (
                    :name,:source_mode,:fixed_source,:version_no,:filename_pattern,:delimiter_char,:enclosure_char,:escape_char,
                    :encoding_name,:has_header,:parser_mode,:tail_field_count,:tail_headers_json,:mapping_json,
                    :required_fields_json,:detection_json,:is_active,:created_by,:updated_by,NOW(),NOW()
                )';
                $pdo->prepare($sql)->execute($params);
                if ($id > 0 && (int)$base[':is_active'] === 1) {
                    $deactivate = $pdo->prepare('UPDATE revenue_import_profiles SET is_active=0,updated_by=:deactivated_by,updated_at=NOW() WHERE id=:old_profile_id');
                    $deactivate->execute([':deactivated_by'=>$userId, ':old_profile_id'=>$id]);
                }
            }
            $_SESSION['revenue_flash'] = 'Importprofil gespeichert.';
        } catch (Throwable $e) {
            $_SESSION['revenue_error'] = $e->getMessage();
        }
        \redirect('/admin/revenue/profiles');
    }

    private static function profilePreview(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');$preview=null;$error='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            try{if(empty($_FILES['csv_file']['tmp_name'])||!is_uploaded_file($_FILES['csv_file']['tmp_name']))throw new RuntimeException('CSV-Datei auswählen.');$preview=RevenueService::previewFile($pdo,(string)$_FILES['csv_file']['tmp_name'],(int)($_POST['profile_id']??0)?:null,10);}catch(Throwable $e){$error=$e->getMessage();}}
        Layout::pageStart('Importprofil testen','Datei analysieren und normalisierte Beispielzeilen anzeigen – ohne Speicherung.',Auth::user(),'Controlling');self::moduleNav('profiles');if($error)echo Ui::alert($error,'danger');
        echo '<form class="wc-card" method="post" enctype="multipart/form-data">'.\csrf_field().'<div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><div class="wc-field"><label class="wc-field__label">CSV-Datei</label><input class="wc-input" type="file" name="csv_file" accept=".csv,text/csv" required></div></div><div class="uk-width-1-2@m">'.self::select('profile_id','Profil',[''=>'Automatisch erkennen']+array_column(RevenueService::profiles($pdo,true),'name','id'),(string)($_POST['profile_id']??'')).'</div><div class="uk-width-1-1"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Testlauf starten</span></button></div></div></form>';
        if($preview){echo '<div class="wc-card uk-margin-top"><h3>Erkennung</h3><p>Profil: <strong>'.\e((string)($preview['profile']['name']??'Keines')).'</strong> · Trennzeichen <code>'.\e((string)$preview['delimiter']).'</code> · Encoding '.\e((string)$preview['encoding']).'</p>';if(empty($preview['ok']))echo Ui::alert((string)$preview['error'],'warning');else{echo '<div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Zeile</th><th>Quelle</th><th>Externe Adresse</th><th>Kunde</th><th>Periode</th><th class="uk-text-right">Umsatz</th><th class="uk-text-right">DB</th><th>Ergebnis</th></tr></thead><tbody>';foreach($preview['rows'] as $r){$n=$r['normalized']??null;echo '<tr><td>'.(int)$r['row'].'</td><td>'.\e((string)($n['source']??'—')).'</td><td>'.\e((string)($n['external_address_id']??'—')).'</td><td>'.\e((string)($n['source_customer_name']??'—')).'</td><td>'.\e((string)($n['period_month']??'—')).'</td><td class="uk-text-right">'.($n?self::money((float)$n['revenue']):'—').'</td><td class="uk-text-right">'.($n?self::money((float)$n['contribution_margin']):'—').'</td><td>'.(!empty($r['error'])?Ui::badge((string)$r['error'],'danger'):Ui::badge('OK','success')).'</td></tr>';}echo '</tbody></table></div>';}echo '</div>';}
        Layout::pageEnd();return true;
    }

    private static function companyImports(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        Layout::pageStart('Shipping.net-Firmenimporte', 'Automatischer OrgUnits-Import mit UID-Prüfung und Projektadressen.', Auth::user(), 'Controlling');
        self::moduleNav('companies');
        self::flash();
        if (!ShippingnetCompanyImportService::isReady($pdo)) {
            echo Ui::alert('Die Datenbankmigration 172_shippingnet_company_import_automation.sql wurde noch nicht ausgeführt.', 'danger', 'Firmenimport noch nicht bereit');
            echo '<p><code>_database/migrations/172_shippingnet_company_import_automation.sql</code></p>';
            Layout::pageEnd();
            return true;
        }

        $runs = ShippingnetCompanyImportService::importRuns($pdo, 300);
        $root = RevenueService::rootDirectory();
        echo '<div class="wc-card"><div class="wc-actionbar"><div><h3>Verbindliche Importregeln</h3><p>Automatisch importiert werden ausschließlich OrgUnits mit <code>VATID ≠ NULL</code>, <code>IsCustomer = 1</code> und <code>Active = 1</code>.</p></div><div class="wc-actions"><a class="wc-button wc-button--secondary" href="/admin/settings/shippingnet-company-import"><span uk-icon="settings"></span><span>Berichtsempfänger</span></a><form method="post" action="/admin/revenue/import-now">'.\csrf_field().'<button class="wc-button wc-button--primary"><span uk-icon="refresh"></span><span>Import jetzt ausführen</span></button></form></div></div>';
        echo '<div class="uk-grid-small uk-child-width-1-3@m uk-margin-top" uk-grid>';
        echo '<div><div class="w-soft uk-padding-small"><strong>UID als Firmenschlüssel</strong><div class="w-small w-muted">Mehrere OrgUnits mit derselben UID werden zu genau einem Unternehmen konsolidiert.</div></div></div>';
        echo '<div><div class="w-soft uk-padding-small"><strong>Keine UID</strong><div class="w-small w-muted">Kein automatischer Import. Diese Unternehmen werden ausschließlich manuell für interne Konzernstrukturen angelegt.</div></div></div>';
        echo '<div><div class="w-soft uk-padding-small"><strong>Weitere SN-Nummern</strong><div class="w-small w-muted">Nicht zugeordnete BusinessPartnerNumber erzeugen automatisch Projektadressen mit den Daten der Hauptadresse.</div></div></div>';
        echo '</div><p class="w-small w-muted uk-margin-top">Überwachtes Verzeichnis: <code>'.\e($root).'</code> · <code>BusinessPartnerNumber</code> = SN-Kundennummer/Umsatzschlüssel · <code>ID</code> = informative OrgUnit-/Adressnummer.</p></div>';

        echo '<div class="wc-table-wrap uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Import</th><th>Datei</th><th>Status</th><th class="uk-text-right">Zeilen</th><th class="uk-text-right">Importfähig</th><th class="uk-text-right">UIDs</th><th class="uk-text-right">Firmen neu</th><th class="uk-text-right">Firmen aktualisiert</th><th class="uk-text-right">Projektadressen</th><th class="uk-text-right">Ohne UID</th><th class="uk-text-right">Fehler</th><th>Bericht-Mail</th><th></th></tr></thead><tbody>';
        foreach ($runs as $run) {
            [$label,$badge] = self::companyImportStatus((string)$run['status']);
            echo '<tr><td><a href="/admin/revenue/company-imports/show?id='.(int)$run['id'].'"><strong>#'.(int)$run['id'].'</strong></a><div class="w-small w-muted">'.\e((string)($run['started_at'] ?: $run['created_at'])).'</div></td>';
            echo '<td><strong>'.\e((string)$run['original_filename']).'</strong><div class="w-small w-muted"><code>'.\e(substr((string)$run['sha256'],0,12)).'…</code></div></td>';
            echo '<td>'.Ui::badge($label,$badge).'</td>';
            echo '<td class="uk-text-right">'.(int)$run['total_rows'].'</td><td class="uk-text-right">'.(int)$run['eligible_rows'].'</td><td class="uk-text-right">'.(int)$run['unique_uid_count'].'</td>';
            echo '<td class="uk-text-right">'.(int)$run['companies_created'].'</td><td class="uk-text-right">'.(int)$run['companies_updated'].'</td><td class="uk-text-right">'.(int)$run['project_addresses_created'].'</td><td class="uk-text-right">'.(int)$run['skipped_no_uid'].'</td>';
            [$mailLabel,$mailBadge] = self::companyReportMailStatus((string)($run['report_mail_status'] ?? 'not_configured'));
            echo '<td class="uk-text-right">'.(int)$run['error_rows'].'</td><td>'.Ui::badge($mailLabel,$mailBadge).'</td><td><a class="wc-button wc-button--ghost wc-button--small" href="/admin/revenue/company-imports/show?id='.(int)$run['id'].'"><span uk-icon="search"></span><span>Bericht</span></a></td></tr>';
        }
        if (!$runs) { echo '<tr><td colspan="13">'.Ui::emptyState('Noch keine Firmenimporte','OrgUnits.csv in das überwachte Importverzeichnis legen und den Import starten.','users').'</td></tr>'; }
        echo '</tbody></table></div>';
        Layout::pageEnd();
        return true;
    }

    private static function companyImportShow(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        if (!ShippingnetCompanyImportService::isReady($pdo)) { return self::companyImports($pdo); }
        $id = max(0, (int)($_GET['id'] ?? 0));
        $run = ShippingnetCompanyImportService::importRun($pdo, $id);
        if (!$run) { return self::notFound(); }
        $rows = ShippingnetCompanyImportService::importRows($pdo, $id, 10000);
        [$statusLabel,$statusBadge] = self::companyImportStatus((string)$run['status']);
        Layout::pageStart('Firmenimport #'.$id, (string)$run['original_filename'].' · UID- und Zuordnungsbericht.', Auth::user(), 'Controlling');
        self::moduleNav('companies');
        self::flash();
        echo '<div class="wc-actionbar"><div><p>Status: '.Ui::badge($statusLabel,$statusBadge).'</p></div><div class="wc-actions"><a class="wc-button wc-button--secondary" href="/admin/revenue/company-imports"><span uk-icon="arrow-left"></span><span>Zurück</span></a>';
        if ((string)$run['status'] !== 'processing') {
            echo '<form method="post" action="/admin/revenue/company-import-report-send">'.\csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button class="wc-button wc-button--secondary"><span uk-icon="mail"></span><span>Bericht per Mail senden</span></button></form>';
        }
        if ((string)$run['status'] === 'failed' && (is_file((string)($run['archive_path'] ?? '')) || is_file((string)($run['stored_path'] ?? '')))) {
            echo '<form method="post" action="/admin/revenue/company-import-reprocess">'.\csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button class="wc-button wc-button--primary"><span uk-icon="refresh"></span><span>Erneut verarbeiten</span></button></form>';
        }
        echo '</div></div>';

        if (!empty($run['error_message'])) { echo Ui::alert(((string)($run['error_reference'] ?? '') !== '' ? (string)$run['error_reference'].' · ' : '').(string)$run['error_message'],'danger','Importhinweis'); }

        [$mailStatusLabel,$mailStatusBadge] = self::companyReportMailStatus((string)($run['report_mail_status'] ?? 'not_configured'));
        echo '<div class="wc-card uk-margin-bottom"><div class="wc-actionbar"><div><h3>Automatischer Importbericht</h3><p>Status: '.Ui::badge($mailStatusLabel,$mailStatusBadge).'</p></div><div class="wc-actions"><a class="wc-button wc-button--ghost wc-button--small" href="/admin/settings/shippingnet-company-import"><span uk-icon="settings"></span><span>Empfänger konfigurieren</span></a></div></div><dl class="uk-description-list uk-margin-remove"><dt>Empfänger</dt><dd>'.\e((string)(($run['report_mail_recipients'] ?? '') !== '' ? $run['report_mail_recipients'] : '—')).'</dd><dt>Versendet am</dt><dd>'.\e((string)(($run['report_mail_sent_at'] ?? '') !== '' ? $run['report_mail_sent_at'] : '—')).'</dd></dl>';
        if ((string)($run['report_mail_error'] ?? '') !== '') { echo Ui::alert((string)$run['report_mail_error'],'warning','Mailversand'); }
        echo '</div>';

        echo '<section class="wc-revenue-kpis">';
        self::kpi('Quelldatensätze', number_format((int)$run['total_rows'],0,',','.'), (int)$run['eligible_rows'].' importfähig', 'database');
        self::kpi('Eindeutige UIDs', number_format((int)$run['unique_uid_count'],0,',','.'), 'ein Unternehmen je UID', 'tag');
        self::kpi('Firmen neu', number_format((int)$run['companies_created'],0,',','.'), (int)$run['companies_updated'].' aktualisiert · '.(int)$run['companies_existing'].' manuell vorhanden', 'users');
        self::kpi('Projektadressen', number_format((int)$run['project_addresses_created'],0,',','.'), (int)$run['mappings_created'].' neue SN-Zuordnungen', 'location');
        echo '</section>';

        echo '<div class="uk-grid-small uk-child-width-1-2@l" uk-grid><div><div class="wc-card"><h3>Ausschlüsse</h3><dl class="uk-description-list"><dt>Ohne UID</dt><dd>'.(int)$run['skipped_no_uid'].' – niemals automatisch importiert</dd><dt>IsCustomer ≠ 1</dt><dd>'.(int)$run['skipped_not_customer'].'</dd><dt>Active ≠ 1</dt><dd>'.(int)$run['skipped_inactive'].'</dd></dl></div></div>';
        echo '<div><div class="wc-card"><h3>UID- und Datenqualität</h3><dl class="uk-description-list"><dt>Ungültige UID</dt><dd>'.(int)$run['invalid_uid_rows'].'</dd><dt>VIES technisch nicht erreichbar</dt><dd>'.(int)$run['vies_unavailable_rows'].'</dd><dt>Warnungen</dt><dd>'.(int)$run['warning_rows'].'</dd><dt>Zeilenfehler</dt><dd>'.(int)$run['error_rows'].'</dd></dl></div></div></div>';

        echo '<div class="wc-card uk-margin-top"><div class="wc-actionbar"><div><h3>Importbericht je OrgUnit</h3><p>Jeder übersprungene, importierte oder fehlerhafte Quelldatensatz bleibt nachvollziehbar.</p></div></div><div class="wc-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Zeile</th><th>Unternehmen / UID</th><th>SN-Kundennummer</th><th>OrgUnit-ID</th><th>Aktion</th><th>UID-Prüfung</th><th>Ziel</th><th>Meldung</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $rowStatus=(string)$row['row_status'];$badge=$rowStatus==='success'?'success':($rowStatus==='error'?'danger':($rowStatus==='warning'?'warning':'info'));
            $action=self::companyImportActionLabel((string)$row['action_code']);
            echo '<tr><td>'.(int)$row['source_row_number'].'</td><td><strong>'.\e((string)($row['source_name'] ?: '—')).'</strong><div class="w-small"><code>'.\e((string)($row['uid_normalized'] ?: $row['uid_input'] ?: '—')).'</code></div></td>';
            echo '<td>'.((string)$row['business_partner_number']!==''?'<code>'.\e((string)$row['business_partner_number']).'</code>':'—').'</td><td>'.((string)$row['orgunit_id']!==''?'<code>'.\e((string)$row['orgunit_id']).'</code>':'—').'</td>';
            echo '<td>'.Ui::badge($action,$badge).'</td><td>'.\e(self::companyViesStatusLabel((string)$row['vies_status'])).'</td><td>';
            if ((int)$row['customer_id']>0) { echo '<a href="/admin/customers/show?id='.(int)$row['customer_id'].'">'.\e((string)($row['customer_name'] ?: 'Kunde #'.$row['customer_id'])).'</a>'; if((int)$row['customer_address_id']>0){echo '<div class="w-small w-muted">'.\e((string)($row['address_label'] ?: 'Projektadresse #'.$row['customer_address_id'])).'</div>';} }
            else { echo '—'; }
            echo '</td><td>'.\e((string)($row['message'] ?: '—')).'<details class="uk-margin-small-top"><summary class="w-small">Quelldaten</summary><pre class="wc-code-block">'.\e(self::prettyJson((string)$row['source_json'])).'</pre></details></td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="8">'.Ui::emptyState('Kein Zeilenbericht vorhanden','','info').'</td></tr>'; }
        echo '</tbody></table></div></div>';
        Layout::pageEnd();
        return true;
    }

    private static function companyImportReprocess(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        $id=(int)($_POST['id']??0);
        try {
            $run=ShippingnetCompanyImportService::importRun($pdo,$id);
            if(!$run){throw new RuntimeException('Firmenimport nicht gefunden.');}
            $source='';
            foreach([(string)($run['archive_path']??''),(string)($run['stored_path']??'')] as $candidate){if($candidate!==''&&is_file($candidate)){$source=$candidate;break;}}
            if($source===''){throw new RuntimeException('Die ursprüngliche OrgUnits-Datei ist nicht mehr verfügbar.');}
            $paths=RevenueService::ensureDirectories();
            $copy=$paths['root'].'/reprocess_'.date('Ymd_His').'_'.basename((string)$run['original_filename']);
            if(!@copy($source,$copy)){throw new RuntimeException('Die OrgUnits-Datei konnte nicht für die Wiederholung vorbereitet werden.');}
            $result=ShippingnetCompanyImportService::importFile($pdo,$copy,(int)(Auth::user()['id']??0),true,$paths,true);
            $_SESSION['revenue_flash']='Firmenimport wurde erneut verarbeitet.';
            if(!empty($result['import_id'])){\redirect('/admin/revenue/company-imports/show?id='.(int)$result['import_id']);}
        } catch(Throwable $e) { $_SESSION['revenue_error']=$e->getMessage(); }
        \redirect('/admin/revenue/company-imports');
    }

    private static function companyImportReportSend(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.import');
        $id=(int)($_POST['id']??0);
        try {
            if($id<=0){throw new RuntimeException('Firmenimport fehlt.');}
            $result=ShippingnetCompanyImportService::sendImportReport($pdo,$id,true);
            if(empty($result['ok'])){throw new RuntimeException((string)($result['message']??'Importbericht konnte nicht versendet werden.'));}
            $_SESSION['revenue_flash']=(string)($result['message']??'Importbericht wurde per E-Mail versendet.');
        } catch(Throwable $e) { $_SESSION['revenue_error']=$e->getMessage(); }
        \redirect($id > 0 ? '/admin/revenue/company-imports/show?id='.$id : '/admin/revenue/company-imports');
    }

    private static function customerSearch(PDO $pdo): void
    {
        Auth::requirePermission('revenue.view');header('Content-Type: application/json; charset=utf-8');$q=trim((string)($_GET['q']??''));if(mb_strlen($q)<2){echo '[]';return;}$quality=self::columnExists($pdo,'customers','address_quality_status')?',address_quality_status,address_quality_reason,address_quality_source':',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';$stmt=$pdo->prepare('SELECT id,name,main_customer_number,uid_number,zip,city'.$quality.' FROM customers WHERE status<>"archived" AND (name LIKE :q_name OR legal_name LIKE :q_legal OR main_customer_number LIKE :q_number OR uid_number LIKE :q_uid OR city LIKE :q_city) ORDER BY name LIMIT 20');$like='%'.$q.'%';$stmt->execute([':q_name'=>$like,':q_legal'=>$like,':q_number'=>$like,':q_uid'=>$like,':q_city'=>$like]);$rows=$stmt->fetchAll()?:[];foreach($rows as &$row){$warning=trim((string)($row['address_quality_status']??''))!==''?'ACHTUNG Adresse pruefen'.(trim((string)($row['address_quality_reason']??''))!==''?': '.trim((string)$row['address_quality_reason']):''):'';$row['address_quality_warning']=$warning;}unset($row);echo json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
    }
    private static function customerAddresses(PDO $pdo): void
    {
        Auth::requirePermission('revenue.view');header('Content-Type: application/json; charset=utf-8');$id=(int)($_GET['customer_id']??0);$c=self::customerById($pdo,$id);if(!$c){echo '[]';exit;}$mainWarning=trim((string)($c['address_quality_status']??''))!==''?'ACHTUNG Adresse pruefen'.(trim((string)($c['address_quality_reason']??''))!==''?': '.trim((string)$c['address_quality_reason']):''):'';$rows=[['id'=>0,'label'=>($mainWarning!==''?$mainWarning.' · ':'').'Hauptadresse · '.trim((string)$c['street'].' '.(string)$c['zip'].' '.(string)$c['city']),'address_quality_warning'=>$mainWarning]];$quality=self::columnExists($pdo,'customer_addresses','address_quality_status')?',address_quality_status,address_quality_reason,address_quality_source':',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';$stmt=$pdo->prepare('SELECT id,COALESCE(NULLIF(label,""),NULLIF(name,""),CONCAT(zip," ",city)) label,street,zip,city'.$quality.' FROM customer_addresses WHERE customer_id=:id ORDER BY is_default DESC,label,city');$stmt->execute([':id'=>$id]);foreach($stmt->fetchAll()?:[] as $r){$warning=trim((string)($r['address_quality_status']??''))!==''?'ACHTUNG Adresse pruefen'.(trim((string)($r['address_quality_reason']??''))!==''?': '.trim((string)$r['address_quality_reason']):''):'';$rows[]=['id'=>(int)$r['id'],'label'=>($warning!==''?$warning.' · ':'').(string)$r['label'].' · '.trim((string)$r['street'].' '.(string)$r['zip'].' '.(string)$r['city']),'address_quality_warning'=>$warning];}echo json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
    }

    private static function checkFile(PDO $pdo): bool
    {
        Auth::requirePermission('revenue.view');
        if (function_exists('set_time_limit')) { @set_time_limit(0); }

        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : '2022-01-01';
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : '2025-12-31';
        if ($to < $from) { [$from, $to] = [$to, $from]; }
        $exclusiveTo = (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');

        $directory = self::revenueCheckDirectory();
        $files = self::revenueCheckFiles($directory);
        $selected = (string)($_GET['file'] ?? '');
        $selectedFile = '';
        foreach ($files as $file) {
            if ($selected !== '' && basename($file) === $selected) { $selectedFile = $file; break; }
        }
        if ($selectedFile === '' && $files) { $selectedFile = $files[0]; }

        $dbRows = self::revenueCheckDbSummary($pdo, $from, $exclusiveTo);
        $fileResult = $selectedFile !== '' ? self::revenueCheckFileSummary($selectedFile, $from, $exclusiveTo) : [
            'rows'=>[], 'total'=>self::emptyRevenueCheckBucket(), 'read'=>0, 'skipped'=>0, 'malformed'=>0, 'error'=>'Keine passende Datei gefunden.',
        ];
        $fileRows = (array)($fileResult['rows'] ?? []);
        $months = array_values(array_unique(array_merge(array_keys($dbRows), array_keys($fileRows))));
        sort($months);

        Layout::pageStart('Umsatzprüfung gegen Importdatei', 'Bestehende Umsätze im Zeitraum gegen Datei unter /import/import_adressen prüfen.', Auth::user(), 'Controlling');
        self::moduleNav('check');

        echo '<form class="wc-revenue-filter" method="get"><div class="wc-revenue-filter__grid">';
        echo self::input('from', 'Von', $from, 'date');
        echo self::input('to', 'Bis', $to, 'date');
        echo '<div class="wc-field"><label class="wc-field__label" for="rev-file">Datei</label><select class="wc-select" id="rev-file" name="file">';
        foreach ($files as $file) {
            $base = basename($file);
            $label = $base . ' · ' . number_format((float)filesize($file) / 1024 / 1024, 1, ',', '.') . ' MB · ' . date('d.m.Y H:i', (int)filemtime($file));
            echo '<option value="'.\e($base).'"'.($file === $selectedFile ? ' selected' : '').'>'.\e($label).'</option>';
        }
        echo '</select></div></div><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Prüfen</span></button></div></form>';

        echo '<div class="wc-card uk-margin-top"><h3>Prüfgrundlage</h3><dl class="uk-description-list">';
        echo '<dt>Importverzeichnis</dt><dd><code>'.\e($directory).'</code></dd>';
        echo '<dt>Ausgewählte Datei</dt><dd>'.($selectedFile !== '' ? '<code>'.\e(basename($selectedFile)).'</code>' : '—').'</dd>';
        echo '<dt>Datei gelesen</dt><dd>'.number_format((int)($fileResult['read'] ?? 0), 0, ',', '.').' Zeilen · '.number_format((int)($fileResult['skipped'] ?? 0), 0, ',', '.').' außerhalb Zeitraum · '.number_format((int)($fileResult['malformed'] ?? 0), 0, ',', '.').' nicht lesbar</dd>';
        echo '</dl></div>';

        if (!empty($fileResult['error'])) {
            echo Ui::alert((string)$fileResult['error'], 'warning', 'Datei konnte nicht vollständig geprüft werden');
        }

        $dbTotal = self::sumRevenueCheckBuckets($dbRows);
        $fileTotal = (array)($fileResult['total'] ?? self::emptyRevenueCheckBucket());
        echo '<section class="wc-revenue-kpis uk-margin-top">';
        self::kpi('DB Umsatz', self::money((float)$dbTotal['revenue']), number_format((int)$dbTotal['count'],0,',','.').' Buchungen', 'database');
        self::kpi('Datei Umsatz', self::money((float)$fileTotal['revenue']), number_format((int)$fileTotal['count'],0,',','.').' Zeilen', 'upload');
        self::kpi('Differenz Umsatz', self::money((float)$dbTotal['revenue'] - (float)$fileTotal['revenue']), 'DB minus Datei', 'search');
        self::kpi('Differenz DB', self::money((float)$dbTotal['margin'] - (float)$fileTotal['margin']), 'DB minus Datei', 'trending-up');
        echo '</section>';

        echo '<div class="wc-table-wrap uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle wc-table"><thead><tr><th>Monat</th><th class="uk-text-right">DB Anzahl</th><th class="uk-text-right">Datei Anzahl</th><th class="uk-text-right">DB Umsatz</th><th class="uk-text-right">Datei Umsatz</th><th class="uk-text-right">Diff Umsatz</th><th class="uk-text-right">DB Kosten</th><th class="uk-text-right">Datei Kosten</th><th class="uk-text-right">DB</th><th class="uk-text-right">Datei DB</th><th class="uk-text-right">Diff DB</th></tr></thead><tbody>';
        foreach ($months as $month) {
            $db = $dbRows[$month] ?? self::emptyRevenueCheckBucket();
            $file = $fileRows[$month] ?? self::emptyRevenueCheckBucket();
            $diffRevenue = (float)$db['revenue'] - (float)$file['revenue'];
            $diffMargin = (float)$db['margin'] - (float)$file['margin'];
            $class = (abs($diffRevenue) >= 0.01 || abs($diffMargin) >= 0.01 || (int)$db['count'] !== (int)$file['count']) ? ' uk-text-danger' : '';
            echo '<tr><td><strong>'.\e(date('m/Y', strtotime($month.'-01'))).'</strong></td>';
            echo '<td class="uk-text-right">'.number_format((int)$db['count'],0,',','.').'</td><td class="uk-text-right">'.number_format((int)$file['count'],0,',','.').'</td>';
            echo '<td class="uk-text-right">'.self::money((float)$db['revenue']).'</td><td class="uk-text-right">'.self::money((float)$file['revenue']).'</td><td class="uk-text-right'.$class.'">'.self::money($diffRevenue).'</td>';
            echo '<td class="uk-text-right">'.self::money((float)$db['costs']).'</td><td class="uk-text-right">'.self::money((float)$file['costs']).'</td>';
            echo '<td class="uk-text-right">'.self::money((float)$db['margin']).'</td><td class="uk-text-right">'.self::money((float)$file['margin']).'</td><td class="uk-text-right'.$class.'">'.self::money($diffMargin).'</td></tr>';
        }
        if (!$months) { echo '<tr><td colspan="11">'.Ui::emptyState('Keine prüfbaren Umsatzdaten gefunden', 'Zeitraum oder Datei prüfen.', 'database').'</td></tr>'; }
        echo '</tbody></table></div>';
        Layout::pageEnd();
        return true;
    }

    private static function moduleNav(string $active): void
    {
        self::flash();$items=['overview'=>['Übersicht','/admin/revenue','database'],'bookings'=>['Buchungen','/admin/revenue/bookings','list'],'mappings'=>['Zuordnungen','/admin/revenue/mappings','link'],'check'=>['Prüfung Datei','/admin/revenue/check-file','search'],'imports'=>['Umsatzimporte','/admin/revenue/imports','upload'],'companies'=>['Firmenimporte','/admin/revenue/company-imports','users'],'profiles'=>['Importprofile','/admin/revenue/profiles','settings']];echo '<nav class="wc-revenue-nav" aria-label="Umsatzmodul">';foreach($items as $key=>[$label,$href,$icon]){if(($key==='mappings'&&!Auth::can('revenue.manage'))||(($key==='imports'||$key==='companies'||$key==='profiles')&&!Auth::can('revenue.import')))continue;echo '<a class="'.($active===$key?'is-active':'').'" href="'.$href.'"><span uk-icon="'.$icon.'"></span><span>'.$label.'</span></a>';}echo '</nav>';
    }
    private static function filterForm(array $range,string $source,int $customerId,int $groupCustomerId,?array $selectedCustomer,array $availableYears=[]): void
    {
        $display = (string)($selectedCustomer['name'] ?? '');
        $preset = (string)($range['preset'] ?? 'year');
        $selectedYear = (int)($range['year'] ?? date('Y'));
        $selectedMonth = min(12, max(1, (int)($range['month'] ?? date('n'))));
        $selectedQuarter = min(4, max(1, (int)($range['quarter'] ?? (int)ceil((int)date('n') / 3))));
        $selectedWeek = min(53, max(1, (int)($range['week'] ?? date('W'))));
        $years = array_values(array_unique(array_filter(array_map('intval', array_merge($availableYears, [$selectedYear, (int)date('Y')])), static fn(int $year): bool => $year >= 1900 && $year <= 2200)));
        rsort($years, SORT_NUMERIC);
        $yearOptions = [];
        foreach ($years as $year) { $yearOptions[(string)$year] = (string)$year; }

        $monthOptions = [
            '1'=>'Jänner','2'=>'Februar','3'=>'März','4'=>'April','5'=>'Mai','6'=>'Juni',
            '7'=>'Juli','8'=>'August','9'=>'September','10'=>'Oktober','11'=>'November','12'=>'Dezember',
        ];
        $quarterOptions = ['1'=>'Q1','2'=>'Q2','3'=>'Q3','4'=>'Q4'];
        $maxWeek = (int)(new \DateTimeImmutable($selectedYear.'-12-28'))->format('W');
        $selectedWeek = min($selectedWeek, $maxWeek);
        $weekOptions = [];
        for ($week = 1; $week <= $maxWeek; $week++) {
            $weekOptions[(string)$week] = 'KW '.str_pad((string)$week, 2, '0', STR_PAD_LEFT);
        }

        $usesYear = in_array($preset, ['week','month','quarter','year'], true);
        $fieldState = static function (bool $visible): array {
            return [$visible ? '' : ' hidden', $visible ? '' : ' disabled'];
        };
        [$yearHidden, $yearDisabled] = $fieldState($usesYear);
        [$monthHidden, $monthDisabled] = $fieldState($preset === 'month');
        [$quarterHidden, $quarterDisabled] = $fieldState($preset === 'quarter');
        [$weekHidden, $weekDisabled] = $fieldState($preset === 'week');
        [$customHidden, $customDisabled] = $fieldState($preset === 'custom');

        $renderPeriodSelect = static function (string $name, string $label, array $options, string $value, string $hidden, string $disabled): string {
            $html = '<div class="wc-field wc-revenue-period-field" data-revenue-period-field="'.\e($name).'"'.$hidden.'>';
            $html .= '<label class="wc-field__label" for="rev-'.\e($name).'">'.\e($label).'</label>';
            $html .= '<select class="wc-select" id="rev-'.\e($name).'" name="'.\e($name).'"'.$disabled.'>';
            foreach ($options as $optionValue => $optionLabel) {
                $html .= '<option value="'.\e((string)$optionValue).'"'.((string)$optionValue === $value ? ' selected' : '').'>'.\e((string)$optionLabel).'</option>';
            }
            return $html.'</select></div>';
        };

        echo '<form class="wc-revenue-filter" method="get" data-revenue-period-form>';
        echo '<div class="wc-revenue-filter__grid">';
        echo self::select('period','Zeitraum',['week'=>'Woche','month'=>'Monat','quarter'=>'Quartal','halfyear'=>'Halbjahr','year'=>'Jahr','custom'=>'Benutzerdefiniert'],$preset);
        echo $renderPeriodSelect('year', 'Jahr', $yearOptions, (string)$selectedYear, $yearHidden, $yearDisabled);
        echo $renderPeriodSelect('quarter', 'Quartal', $quarterOptions, (string)$selectedQuarter, $quarterHidden, $quarterDisabled);
        echo $renderPeriodSelect('month', 'Monat', $monthOptions, (string)$selectedMonth, $monthHidden, $monthDisabled);
        echo $renderPeriodSelect('week', 'Kalenderwoche', $weekOptions, (string)$selectedWeek, $weekHidden, $weekDisabled);
        echo '<div class="wc-field wc-revenue-period-field" data-revenue-period-field="custom"'.$customHidden.'><label class="wc-field__label" for="rev-from">Von</label><input class="wc-input" id="rev-from" name="from" type="date" value="'.\e((string)$range['from']).'"'.$customDisabled.'></div>';
        echo '<div class="wc-field wc-revenue-period-field" data-revenue-period-field="custom"'.$customHidden.'><label class="wc-field__label" for="rev-to">Bis</label><input class="wc-input" id="rev-to" name="to" type="date" value="'.\e((string)$range['to']).'"'.$customDisabled.'></div>';
        echo self::select('source','Quelle',[''=>'Kumuliert / alle','shippingnet'=>'Shipping.net','translogica'=>'Translogica'],$source);
        echo '<div class="wc-field"><label class="wc-field__label">Unternehmen / Konzern</label><div class="wc-live-select"><input class="wc-input" id="revenueCustomerSearch" type="search" autocomplete="off" placeholder="Unternehmen suchen" value="'.\e($display).'"><input type="hidden" name="customer_id" id="revenueCustomerId" value="'.($customerId ?: $groupCustomerId).'"><div id="revenueCustomerResults" class="wc-live-select__results"></div></div></div>';
        echo self::select('scope','Auswertungsebene',['company'=>'Unternehmen','group'=>'Konzern'],($groupCustomerId>0?'group':'company'));
        echo '</div><input type="hidden" name="group_customer_id" id="revenueGroupCustomerId" value="'.$groupCustomerId.'"><div class="wc-revenue-filter__actions"><button class="wc-button wc-button--primary"><span uk-icon="search"></span><span>Auswerten</span></button><a class="wc-button wc-button--ghost" href="/admin/revenue">Zurücksetzen</a></div></form>';
        echo self::periodFilterScript().self::customerSearchScript($customerId?:$groupCustomerId,0,true);
    }

    private static function periodFilterScript(): string
    {
        return '<script>(function(){const form=document.querySelector("form[data-revenue-period-form]");if(!form)return;const period=form.querySelector("select[name=period]"),year=form.querySelector("select[name=year]"),week=form.querySelector("select[name=week]");if(!period)return;const fields={year:form.querySelector("[data-revenue-period-field=year]"),quarter:form.querySelector("[data-revenue-period-field=quarter]"),month:form.querySelector("[data-revenue-period-field=month]"),week:form.querySelector("[data-revenue-period-field=week]"),custom:Array.from(form.querySelectorAll("[data-revenue-period-field=custom]"))};function setVisible(field,visible){if(!field)return;field.hidden=!visible;field.querySelectorAll("input,select").forEach(control=>{control.disabled=!visible;});}function isoWeeksInYear(value){const y=Number(value);if(!Number.isInteger(y))return 52;const date=new Date(Date.UTC(y,11,28));const day=date.getUTCDay()||7;date.setUTCDate(date.getUTCDate()+4-day);const yearStart=new Date(Date.UTC(date.getUTCFullYear(),0,1));return Math.ceil((((date-yearStart)/86400000)+1)/7);}function syncWeeks(){if(!year||!week)return;const current=Math.max(1,Number(week.value)||1),max=isoWeeksInYear(year.value);week.innerHTML="";for(let value=1;value<=max;value++){const option=document.createElement("option");option.value=String(value);option.textContent="KW "+String(value).padStart(2,"0");if(value===Math.min(current,max))option.selected=true;week.appendChild(option);}}function sync(){const mode=period.value;setVisible(fields.year,["week","month","quarter","year"].includes(mode));setVisible(fields.quarter,mode==="quarter");setVisible(fields.month,mode==="month");setVisible(fields.week,mode==="week");fields.custom.forEach(field=>setVisible(field,mode==="custom"));if(mode==="week")syncWeeks();}period.addEventListener("change",sync);if(year)year.addEventListener("change",()=>{if(period.value==="week")syncWeeks();});sync();})();</script>';
    }

    private static function customerSearchScript(int $selectedCustomerId=0,int $selectedAddressId=0,bool $withScope=false): string
    {
        return '<script>(function(){const search=document.getElementById("revenueCustomerSearch"),id=document.getElementById("revenueCustomerId"),box=document.getElementById("revenueCustomerResults"),address=document.getElementById("revenueAddressId"),group=document.getElementById("revenueGroupCustomerId"),scope=document.querySelector("select[name=scope]");if(!search||!id||!box)return;let timer=null;function esc(v){return String(v||"").replace(/[&<>\"]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[c]));}function loadAddresses(cid,selected){if(!address)return;fetch("/admin/revenue/customer-addresses?customer_id="+encodeURIComponent(cid),{credentials:"same-origin"}).then(r=>r.json()).then(rows=>{address.innerHTML="";rows.forEach(r=>{const o=document.createElement("option");o.value=r.id;o.textContent=r.label;if(String(r.id)===String(selected))o.selected=true;address.appendChild(o);});});}search.addEventListener("input",()=>{id.value="";if(group)group.value="";clearTimeout(timer);const q=search.value.trim();if(q.length<2){box.innerHTML="";box.classList.remove("is-open");return;}timer=setTimeout(()=>fetch("/admin/revenue/customer-search?q="+encodeURIComponent(q),{credentials:"same-origin"}).then(r=>r.json()).then(rows=>{box.innerHTML=rows.map(r=>`<button type="button" data-id="${r.id}" data-name="${esc(r.name)}"><strong>${esc(r.name)}</strong><span>${esc(r.main_customer_number)} · ${esc(r.zip)} ${esc(r.city)}</span></button>`).join("");box.classList.toggle("is-open",rows.length>0);}),220);});box.addEventListener("click",e=>{const b=e.target.closest("button[data-id]");if(!b)return;id.value=b.dataset.id;search.value=b.dataset.name;box.classList.remove("is-open");if(group)group.value=(scope&&scope.value==="group")?b.dataset.id:"";loadAddresses(b.dataset.id,'.(int)$selectedAddressId.');});if(scope&&group){scope.addEventListener("change",()=>{group.value=scope.value==="group"?id.value:"";});}if('.(int)$selectedCustomerId.'>0)loadAddresses('.(int)$selectedCustomerId.','.(int)$selectedAddressId.');document.addEventListener("click",e=>{if(!box.contains(e.target)&&e.target!==search)box.classList.remove("is-open");});})();</script>';
    }
    private static function overviewCharts(array $byMonth, array $byTeam, array $range, string $scopeTitle, int $bookingCount): void
    {
        $settings = Layout::settings();
        $validColor = static function (mixed $value, string $fallback): string {
            $candidate = strtoupper(trim((string)$value));
            return preg_match('/^#[0-9A-F]{6}$/', $candidate) ? $candidate : $fallback;
        };
        $revenueColor = $validColor($settings['chart_revenue_color'] ?? '', '#82BC21');
        $marginColor = $validColor($settings['chart_margin_color'] ?? '', '#111429');
        $teamDefaults = ['#82BC21','#111429','#2F6FA3','#E7A73D','#8B5FBF','#2A9D8F','#D96C6C','#65758B','#4B8BBE','#C56B9B','#6E8F3D','#B55A30','#3B7C7E','#8A6BBE','#9B7A2F','#5F7F95'];
        $teamPalette = [];
        foreach ($teamDefaults as $index => $fallback) {
            $teamPalette[] = $validColor($settings['chart_team_color_'.($index + 1)] ?? '', $fallback);
        }

        $chartSeries = RevenueService::adaptiveChartSeries(
            $byMonth,
            (string)($range['from'] ?? ''),
            (string)($range['to'] ?? '')
        );
        $chartGranularityLabel = (string)($chartSeries['granularity_label'] ?? 'Monatliche');
        $lineConfig = [
            'labels'=>$chartSeries['labels'] ?? [],
            'series'=>[
                ['label'=>'Umsatz','color'=>$revenueColor,'values'=>$chartSeries['revenue'] ?? []],
                ['label'=>'Deckungsbeitrag','color'=>$marginColor,'values'=>$chartSeries['margin'] ?? []],
            ],
            'currency'=>'EUR',
            'granularity'=>$chartSeries['granularity'] ?? 'month',
            'ariaLabel'=>'Liniendiagramm mit Umsatz und Deckungsbeitrag für '.self::chartPeriodLabel($range),
        ];

        $positiveTeams = [];
        $nonPositiveTeams = [];
        foreach ($byTeam as $row) {
            $value = round((float)($row['revenue'] ?? 0), 2);
            $label = trim((string)($row['group_key'] ?? ''));
            if ($label === '' || $label === '—') { $label = 'Ohne Team'; }
            if ($value <= 0) {
                $nonPositiveTeams[] = $label;
                continue;
            }
            $positiveTeams[] = ['label'=>$label,'value'=>$value];
        }
        $pieItems = [];
        foreach ($positiveTeams as $index => $row) {
            $pieItems[] = [
                'label'=>(string)$row['label'],
                'value'=>(float)$row['value'],
                'color'=>$teamPalette[$index % count($teamPalette)],
            ];
        }
        $pieConfig = [
            'items'=>$pieItems,
            'currency'=>'EUR',
            'ariaLabel'=>'Tortendiagramm der Umsätze nach Teams für '.self::chartPeriodLabel($range),
        ];

        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $lineJson = json_encode($lineConfig, $jsonFlags) ?: '{}';
        $pieJson = json_encode($pieConfig, $jsonFlags) ?: '{}';
        $periodLabel = self::chartPeriodLabel($range);
        $scopeDescription = $scopeTitle === 'Gesamtübersicht' ? 'in der gefilterten Gesamtübersicht' : 'für '.$scopeTitle;

        echo '<div class="wc-revenue-chart-grid uk-margin-top">';
        echo '<section class="wc-card wc-chart-card" aria-labelledby="revenue-overview-line-title"><div class="wc-chart-card__header"><div><h4 id="revenue-overview-line-title">Umsatz und Deckungsbeitrag · '.\e($periodLabel).'</h4><p>'.\e($chartGranularityLabel).' Entwicklung '.\e($scopeDescription).'.</p></div></div>';
        if ($bookingCount > 0 && $byMonth) {
            echo '<div class="wc-chart-host" data-wc-chart="line" data-chart-config="revenueOverviewLineChart"></div><script type="application/json" id="revenueOverviewLineChart">'.$lineJson.'</script>';
        } else {
            echo '<div class="wc-chart-empty">Für '.\e($periodLabel).' sind keine Monatswerte vorhanden.</div>';
        }
        echo '</section>';

        echo '<section class="wc-card wc-chart-card" aria-labelledby="revenue-overview-team-title"><div class="wc-chart-card__header"><div><h4 id="revenue-overview-team-title">Umsatz nach Teams · '.\e($periodLabel).'</h4><p>Anteil der Teams am positiven Nettoumsatz '.\e($scopeDescription).'.</p></div></div>';
        if ($pieItems) {
            echo '<div class="wc-chart-host" data-wc-chart="pie" data-chart-config="revenueOverviewTeamChart"></div><script type="application/json" id="revenueOverviewTeamChart">'.$pieJson.'</script>';
            if ($nonPositiveTeams) {
                $shown = array_slice($nonPositiveTeams, 0, 8);
                $suffix = count($nonPositiveTeams) > count($shown) ? ' und '.(count($nonPositiveTeams) - count($shown)).' weitere' : '';
                echo '<div class="wc-chart-note">Nicht im Anteilsdiagramm, weil kein positiver Nettoumsatz vorhanden ist: '.\e(implode(', ', $shown).$suffix).'.</div>';
            }
        } else {
            echo '<div class="wc-chart-empty">Für '.\e($periodLabel).' sind keine positiven Teamumsätze vorhanden.</div>';
        }
        echo '</section></div><script src="/assets/admin/revenue-charts.js?v=1385" defer></script>';
    }

    private static function chartPeriodLabel(array $range): string
    {
        $preset = (string)($range['preset'] ?? 'custom');
        $from = new \DateTimeImmutable((string)($range['from'] ?? 'now'));
        $to = new \DateTimeImmutable((string)($range['to'] ?? 'now'));
        if ($preset === 'year') { return (string)($range['year'] ?? $from->format('Y')); }
        if ($preset === 'month') {
            $months = [1=>'Jänner',2=>'Februar',3=>'März',4=>'April',5=>'Mai',6=>'Juni',7=>'Juli',8=>'August',9=>'September',10=>'Oktober',11=>'November',12=>'Dezember'];
            return $months[(int)($range['month'] ?? $from->format('n'))].' '.(string)($range['year'] ?? $from->format('Y'));
        }
        if ($preset === 'quarter') {
            return 'Q'.(int)($range['quarter'] ?? (int)ceil((int)$from->format('n') / 3)).' '.(string)($range['year'] ?? $from->format('Y'));
        }
        if ($preset === 'week') {
            return 'KW '.str_pad((string)(int)($range['week'] ?? $from->format('W')), 2, '0', STR_PAD_LEFT).' · '.(string)($range['year'] ?? $from->format('o'));
        }
        return $from->format('d.m.Y').'–'.$to->format('d.m.Y');
    }

    private static function revenueCheckDirectory(): string
    {
        $configured = trim((string)($_ENV['REVENUE_ADDRESS_IMPORT_DIR'] ?? getenv('REVENUE_ADDRESS_IMPORT_DIR') ?: ''));
        if ($configured !== '') { return rtrim($configured, '/\\'); }
        return dirname(__DIR__, 2) . '/import/import_adressen';
    }

    private static function revenueCheckFiles(string $directory): array
    {
        if (!is_dir($directory)) { return []; }
        $files = glob($directory . '/*.{sql,SQL,csv,CSV}', GLOB_BRACE) ?: [];
        $files = array_values(array_filter($files, static fn(string $file): bool => is_file($file) && filesize($file) > 0));
        usort($files, static fn(string $a, string $b): int => ((int)filemtime($b) <=> (int)filemtime($a)) ?: strnatcasecmp(basename($a), basename($b)));
        return $files;
    }

    private static function revenueCheckDbSummary(PDO $pdo, string $from, string $exclusiveTo): array
    {
        $stmt = $pdo->prepare('SELECT DATE_FORMAT(period_month, "%Y-%m") AS period_key, COUNT(*) AS row_count, COALESCE(SUM(revenue),0) AS revenue, COALESCE(SUM(costs),0) AS costs, COALESCE(SUM(contribution_margin),0) AS margin FROM revenue_facts WHERE period_month >= :from AND period_month < :to GROUP BY DATE_FORMAT(period_month, "%Y-%m") ORDER BY period_key');
        $stmt->execute([':from'=>$from, ':to'=>$exclusiveTo]);
        $rows = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $rows[(string)$row['period_key']] = [
                'count'=>(int)$row['row_count'],
                'revenue'=>(float)$row['revenue'],
                'costs'=>(float)$row['costs'],
                'margin'=>(float)$row['margin'],
            ];
        }
        return $rows;
    }

    private static function revenueCheckFileSummary(string $file, string $from, string $exclusiveTo): array
    {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        try {
            return $extension === 'sql'
                ? self::revenueCheckSqlFileSummary($file, $from, $exclusiveTo)
                : self::revenueCheckCsvFileSummary($file, $from, $exclusiveTo);
        } catch (Throwable $e) {
            return ['rows'=>[], 'total'=>self::emptyRevenueCheckBucket(), 'read'=>0, 'skipped'=>0, 'malformed'=>0, 'error'=>$e->getMessage()];
        }
    }

    private static function revenueCheckSqlFileSummary(string $file, string $from, string $exclusiveTo): array
    {
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('Datei konnte nicht geöffnet werden.'); }
        $columns = [];
        $index = [];
        $rows = [];
        $read = 0;
        $skipped = 0;
        $malformed = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                if (str_starts_with($line, 'INSERT INTO ')) {
                    $columns = self::parseRevenueSqlColumns($line);
                    $index = array_flip($columns);
                    continue;
                }
                if ($columns === [] || !str_starts_with(ltrim($line), '(')) { continue; }
                $values = self::parseRevenueSqlTuple($line);
                if ($values === null || count($values) !== count($columns)) { $malformed++; continue; }
                $record = static function (string $name) use ($values, $index): string {
                    $position = $index[$name] ?? null;
                    return $position === null ? '' : (string)($values[$position] ?? '');
                };
                $date = $record('S_DATE');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $malformed++; continue; }
                $read++;
                if ($date < $from || $date >= $exclusiveTo) { $skipped++; continue; }
                self::addRevenueCheckRow($rows, $date, [
                    'revenue'=>(float)$record('S_TOTAL_SALES'),
                    'costs'=>(float)$record('S_TOTAL_COSTS'),
                    'margin'=>(float)$record('S_CONTRIBUTIONMARGIN'),
                ]);
            }
        } finally {
            fclose($handle);
        }
        return ['rows'=>$rows, 'total'=>self::sumRevenueCheckBuckets($rows), 'read'=>$read, 'skipped'=>$skipped, 'malformed'=>$malformed, 'error'=>''];
    }

    private static function revenueCheckCsvFileSummary(string $file, string $from, string $exclusiveTo): array
    {
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('Datei konnte nicht geöffnet werden.'); }
        $rows = [];
        $read = 0;
        $skipped = 0;
        $malformed = 0;
        try {
            $header = fgetcsv($handle, 0, ',', '"', '\\') ?: [];
            $header = array_map(static fn(mixed $value): string => trim((string)$value, "\xEF\xBB\xBF \t\r\n"), $header);
            $index = array_flip($header);
            $tailHeaders = ['S_DISPATCHER','S_CONTRIBUTIONMARGIN','S_TOTAL_COSTS','S_TOTAL_SALES','S_CONTRIBUTIONMARGIN_PERCENT','S_TEAM','S_DATE','S_CUSTOMERNO','S_KUNDE','S_UMSATZ_ID','S_ID_TRANSLOGICA_ADR','S_SOURCE','S_ID_SHIPPINGNET_ADR','S_DATEMONTH'];
            while (($line = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                if ($line === [null] || (count($line) === 1 && trim((string)$line[0]) === '')) { continue; }
                $record = [];
                if (isset($index['S_DATE'])) {
                    foreach ($header as $i => $name) { $record[(string)$name] = (string)($line[$i] ?? ''); }
                } elseif (count($line) >= count($tailHeaders)) {
                    $tail = array_slice($line, -count($tailHeaders));
                    foreach ($tailHeaders as $i => $name) { $record[$name] = (string)($tail[$i] ?? ''); }
                } else {
                    $malformed++;
                    continue;
                }
                $date = (string)($record['S_DATE'] ?? '');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $malformed++; continue; }
                $read++;
                if ($date < $from || $date >= $exclusiveTo) { $skipped++; continue; }
                self::addRevenueCheckRow($rows, $date, [
                    'revenue'=>(float)str_replace(',', '.', (string)($record['S_TOTAL_SALES'] ?? '0')),
                    'costs'=>(float)str_replace(',', '.', (string)($record['S_TOTAL_COSTS'] ?? '0')),
                    'margin'=>(float)str_replace(',', '.', (string)($record['S_CONTRIBUTIONMARGIN'] ?? '0')),
                ]);
            }
        } finally {
            fclose($handle);
        }
        return ['rows'=>$rows, 'total'=>self::sumRevenueCheckBuckets($rows), 'read'=>$read, 'skipped'=>$skipped, 'malformed'=>$malformed, 'error'=>''];
    }

    private static function parseRevenueSqlColumns(string $line): array
    {
        if (!preg_match('/\((.*)\)\s+VALUES\s*$/i', trim($line), $match)) { return []; }
        return array_map(static fn(string $column): string => trim($column, " \t\r\n[]`\""), explode(',', $match[1]));
    }

    private static function parseRevenueSqlTuple(string $line): ?array
    {
        $line = rtrim(trim($line), ",;\r\n\t ");
        if ($line === '' || $line[0] !== '(' || substr($line, -1) !== ')') { return null; }
        $inner = substr($line, 1, -1);
        $values = [];
        $token = '';
        $inString = false;
        $length = strlen($inner);
        for ($i = 0; $i < $length; $i++) {
            $char = $inner[$i];
            if ($inString) {
                if ($char === "'") {
                    if ($i + 1 < $length && $inner[$i + 1] === "'") { $token .= "''"; $i++; continue; }
                    $inString = false;
                }
                $token .= $char;
                continue;
            }
            if ($char === "'") { $inString = true; $token .= $char; continue; }
            if ($char === ',') { $values[] = self::decodeRevenueSqlValue($token); $token = ''; continue; }
            $token .= $char;
        }
        if ($inString) { return null; }
        $values[] = self::decodeRevenueSqlValue($token);
        return $values;
    }

    private static function decodeRevenueSqlValue(string $token): string
    {
        $token = trim($token);
        if ($token === '' || strcasecmp($token, 'NULL') === 0) { return ''; }
        if ((str_starts_with($token, "N'") || str_starts_with($token, "n'")) && str_ends_with($token, "'")) { return str_replace("''", "'", substr($token, 2, -1)); }
        if (str_starts_with($token, "'") && str_ends_with($token, "'")) { return str_replace("''", "'", substr($token, 1, -1)); }
        return $token;
    }

    private static function addRevenueCheckRow(array &$rows, string $date, array $values): void
    {
        $period = substr($date, 0, 7);
        $rows[$period] ??= self::emptyRevenueCheckBucket();
        $rows[$period]['count']++;
        $rows[$period]['revenue'] += (float)$values['revenue'];
        $rows[$period]['costs'] += (float)$values['costs'];
        $rows[$period]['margin'] += (float)$values['margin'];
    }

    private static function emptyRevenueCheckBucket(): array
    {
        return ['count'=>0, 'revenue'=>0.0, 'costs'=>0.0, 'margin'=>0.0];
    }

    private static function sumRevenueCheckBuckets(array $rows): array
    {
        $total = self::emptyRevenueCheckBucket();
        foreach ($rows as $row) {
            $total['count'] += (int)($row['count'] ?? 0);
            $total['revenue'] += (float)($row['revenue'] ?? 0);
            $total['costs'] += (float)($row['costs'] ?? 0);
            $total['margin'] += (float)($row['margin'] ?? 0);
        }
        return $total;
    }

    private static function summaryTable(string $title,array $rows,callable $label,string $type=''): string
    {
        return self::view('revenue/summary-table', [
            'title' => $title,
            'rows' => $rows,
            'label' => $label,
            'type' => $type,
            'moneyFormatter' => static fn(float $value): string => self::money($value),
            'percentFormatter' => static fn(mixed $value): string => self::percent($value),
        ]);
    }
    private static function view(string $view, array $data = []): string{static $renderer=null;$renderer ??= new ViewRenderer();return $renderer->render($view,$data);}
    private static function kpi(string $label,string $value,string $meta,string $icon): void{echo self::view('revenue/kpi-card',['label'=>$label,'value'=>$value,'meta'=>$meta,'icon'=>$icon]);}
    private static function select(string $name,string $label,array $options,string $value): string{$html='<div class="wc-field"><label class="wc-field__label" for="rev-'.\e($name).'">'.\e($label).'</label><select class="wc-select" id="rev-'.\e($name).'" name="'.\e($name).'">';foreach($options as $v=>$l)$html.='<option value="'.\e((string)$v).'"'.((string)$v===(string)$value?' selected':'').'>'.\e((string)$l).'</option>';return $html.'</select></div>';}
    private static function input(string $name,string $label,string $value,string $type='text',string $placeholder='',bool $required=false): string{return '<div class="wc-field"><label class="wc-field__label" for="rev-'.\e($name).'">'.\e($label).($required?' *':'').'</label><input class="wc-input" id="rev-'.\e($name).'" name="'.\e($name).'" type="'.\e($type).'" value="'.\e($value).'" placeholder="'.\e($placeholder).'"'.($required?' required':'').'></div>';}
    private static function pagination(int $total,int $page,int $perPage): string{$pages=max(1,(int)ceil($total/$perPage));$html='<div class="wc-pagination"><div class="wc-pagination__meta">'.($total?((($page-1)*$perPage)+1):0).'–'.min($total,$page*$perPage).' von '.$total.'</div><nav class="wc-pagination__links">';for($i=max(1,$page-2);$i<=min($pages,$page+2);$i++){$q=$_GET;$q['page']=$i;$q['per_page']=$perPage;$html.=$i===$page?'<span class="wc-pagination__link is-active">'.$i.'</span>':'<a class="wc-pagination__link" href="?'.\e(http_build_query($q)).'">'.$i.'</a>'; }return $html.'</nav></div>';}
    private static function bookingsUrl(array $filters): string{$q=['period'=>(($filters['granularity']??'')==='week'?'week':'custom'),'from'=>$filters['from']??'','to'=>$filters['to']??'','source'=>$filters['source']??''];if(!empty($filters['customer_id']))$q['customer_id']=$filters['customer_id'];if(!empty($filters['group_customer_id']))$q['group_customer_id']=$filters['group_customer_id'];return '/admin/revenue/bookings?'.http_build_query($q);}
    private static function money(float $value): string{return number_format($value,2,',','.').' €';}
    private static function percent(mixed $value): string{return $value===null||$value===''?'—':number_format((float)$value,2,',','.').' %';}
    private static function flags(string $json): array{$v=json_decode($json,true);return is_array($v)?array_values(array_filter(array_map('strval',$v))):[];}
    private static function flagLabel(string $flag): string{return ['margin_mismatch'=>'DB weicht von Umsatz − Kosten ab','margin_percent_mismatch'=>'Importierter DB-%-Wert weicht ab','future_period'=>'Zukünftige Periode','negative_margin'=>'Negativer Deckungsbeitrag','negative_revenue'=>'Negativer Umsatz','missing_customer_number'=>'Shipping.net-Kundennummer fehlt','ambiguous_customer_number_mapping'=>'SN-Kundennummer ist mehrfach hinterlegt','informational_address_number_mismatch'=>'Informative SN-Adressnummer weicht ab','ambiguous_address_mapping'=>'Adressnummer ist mehrfach hinterlegt','customer_number_mismatch'=>'Kundennummer der Buchung weicht von der hinterlegten Kundennummer ab','customer_number_mapping_available'=>'Kundennummer ist bereits hinterlegt; Adressnummer muss noch zugeordnet werden'][$flag]??$flag;}
    private static function companyImportStatus(string $status): array
    {
        return match($status){
            'imported'=>['Importiert','success'],
            'imported_with_warnings'=>['Importiert mit Hinweisen','warning'],
            'failed'=>['Fehlgeschlagen','danger'],
            'processing'=>['Wird verarbeitet','info'],
            'duplicate'=>['Bereits verarbeitet','info'],
            default=>[$status!==''?$status:'Unbekannt','info'],
        };
    }
    private static function companyReportMailStatus(string $status): array
    {
        return match($status){
            'sent'=>['Versendet','success'],
            'failed'=>['Versand fehlgeschlagen','danger'],
            'disabled'=>['Automatik deaktiviert','info'],
            'no_recipients'=>['Keine Empfänger','warning'],
            'not_configured'=>['Nicht konfiguriert','info'],
            default=>[$status!==''?$status:'Unbekannt','info'],
        };
    }

    private static function companyImportActionLabel(string $action): string
    {
        return [
            'skipped_no_uid'=>'Ohne UID übersprungen','skipped_not_customer'=>'Kein Kunde','skipped_inactive'=>'Inaktiv',
            'rejected_uid_format'=>'UID-Format ungültig','rejected_uid_invalid'=>'UID laut VIES ungültig','rejected_vies_unavailable'=>'VIES nicht erreichbar',
            'rejected_existing_uid_duplicate'=>'UID-Dublette im System','rejected_customer_missing'=>'Kunde nicht gefunden',
            'missing_sn_customer_number'=>'SN-Nummer fehlt','mapping_conflict_multiple'=>'SN-Zuordnung mehrdeutig','mapping_conflict_other_customer'=>'SN bei anderem Kunden',
            'main_mapping_created'=>'Hauptadresse zugeordnet','project_address_created'=>'Projektadresse angelegt','mapping_updated'=>'Zuordnung aktualisiert','mapping_save_failed'=>'Zuordnung fehlgeschlagen',
        ][$action]??($action!==''?$action:'—');
    }
    private static function companyViesStatusLabel(string $status): string
    {
        return [
            'valid'=>'VIES gültig','cached_valid'=>'VIES gültig (Cache)','invalid'=>'VIES ungültig','cached_invalid'=>'VIES ungültig (Cache)',
            'unavailable'=>'VIES nicht erreichbar','format_only'=>'formale Prüfung (nicht VIES)','format_invalid'=>'Format ungültig','not_checked'=>'nicht geprüft',
        ][$status]??($status!==''?$status:'—');
    }
    private static function importStatusLabel(string $status): string{return ['queued'=>'Wartet','processing'=>'Wird verarbeitet','imported'=>'Importiert','failed'=>'Fehlgeschlagen','profile_unknown'=>'Profil unbekannt'][$status]??$status;}
    private static function customerById(PDO $pdo,int $id): ?array{if($id<=0)return null;$stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$id]);return $stmt->fetch()?:null;}
    private static function columnExists(PDO $pdo,string $table,string $column): bool{try{$stmt=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column LIMIT 1');$stmt->execute([':table'=>$table,':column'=>$column]);return (bool)$stmt->fetchColumn();}catch(Throwable){return false;}}
    private static function prettyJson(string $json): string{$d=json_decode($json,true);return is_array($d)?(json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?:$json):$json;}
    private static function flash(): void{if(!empty($_SESSION['revenue_flash'])){Ui::toast((string)$_SESSION['revenue_flash'],'success');unset($_SESSION['revenue_flash']);}if(!empty($_SESSION['revenue_error'])){Ui::toast((string)$_SESSION['revenue_error'],'danger');unset($_SESSION['revenue_error']);}}
    private static function notFound(): bool{http_response_code(404);Layout::pageStart('Nicht gefunden','Die angeforderte Umsatzseite existiert nicht.',Auth::user(),'Controlling');echo Ui::emptyState('Seite nicht gefunden','','warning');Layout::pageEnd();return true;}
}
