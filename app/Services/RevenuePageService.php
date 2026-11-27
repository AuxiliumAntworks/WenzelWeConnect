<?php
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Services\RevenueReportingService;
use App\Services\CustomerExternalMappingService;

final class RevenuePageService
{
    public static function overview(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        
        $range = RevenueReportingService::periodRange(
            (string)($input['period'] ?? 'year'),
            (string)($input['from'] ?? ''),
            (string)($input['to'] ?? ''),
            (int)($input['year'] ?? 0) ?: null,
            (int)($input['month'] ?? 0) ?: null,
            (int)($input['quarter'] ?? 0) ?: null,
            (int)($input['week'] ?? 0) ?: null
        );
        $source = RevenueReportingService::normalizeSource((string)($input['source'] ?? ''));
        $customerId = max(0, (int)($input['customer_id'] ?? 0));
        $groupCustomerId = max(0, (int)($input['group_customer_id'] ?? 0));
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
        if ($tenantScope !== null) { $filters['tenant_scope'] = $tenantScope; }
        $scopeTitle = 'Gesamtübersicht';
        $selectedCustomer = null;
        if ($groupCustomerId > 0) {
            $ids = RevenueReportingService::customerGroupIds($pdo, $groupCustomerId);
            $filters['customer_ids'] = $ids;
            $filters['group_customer_id'] = $groupCustomerId;
            $selectedCustomer = self::customerById($pdo, $groupCustomerId);
            $scopeTitle = 'Konzern: ' . ($selectedCustomer['name'] ?? ('#'.$groupCustomerId));
        } elseif ($customerId > 0) {
            $filters['customer_id'] = $customerId;
            $selectedCustomer = self::customerById($pdo, $customerId);
            $scopeTitle = 'Unternehmen: ' . ($selectedCustomer['name'] ?? ('#'.$customerId));
        }

        $totals = RevenueReportingService::totals($pdo, $filters);
        $bySource = RevenueReportingService::aggregate($pdo, $filters, 'source');
        $sourceComparison = $bySource;
        if ((int)$totals['booking_count'] > 0) {
            $sourceComparison[] = [
                'group_key'=>'total','booking_count'=>(int)$totals['booking_count'],
                'revenue'=>(float)$totals['revenue'],'costs'=>(float)$totals['costs'],
                'contribution_margin'=>(float)$totals['contribution_margin'],
                'contribution_margin_percent'=>$totals['contribution_margin_percent'],
            ];
        }
        $byMonth = RevenueReportingService::aggregate($pdo, $filters, 'month');
        $byCustomer = RevenueReportingService::aggregate($pdo, $filters, 'customer');
        $byAddress = RevenueReportingService::aggregate($pdo, $filters, 'address');
        $byTeam = RevenueReportingService::aggregate($pdo, $filters, 'team');

                $availableYears = RevenueReportingService::availableYears($pdo, $filters);
        return compact('range', 'source', 'customerId', 'groupCustomerId', 'selectedCustomer', 'scopeTitle', 'totals', 'sourceComparison', 'byMonth', 'byCustomer', 'byTeam', 'filters', 'availableYears');
    }

    public static function bookings(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        
        $range = RevenueReportingService::periodRange(
            (string)($input['period'] ?? 'year'),
            (string)($input['from'] ?? ''),
            (string)($input['to'] ?? ''),
            (int)($input['year'] ?? 0) ?: null,
            (int)($input['month'] ?? 0) ?: null,
            (int)($input['quarter'] ?? 0) ?: null,
            (int)($input['week'] ?? 0) ?: null
        );
        $groupCustomerId = max(0, (int)($input['group_customer_id'] ?? 0));
        $filters = [
            'from'=>$range['from'],'to'=>$range['to'],'granularity'=>$range['granularity'] ?? 'month','source'=>(string)($input['source'] ?? ''),'customer_id'=>(int)($input['customer_id'] ?? 0),
            'external_address_id'=>(string)($input['external_address_id'] ?? ''),'team'=>(string)($input['team'] ?? ''),'dispatcher'=>(string)($input['dispatcher'] ?? ''),
            'q'=>(string)($input['q'] ?? ''),'unmatched'=>!empty($input['unmatched']),'warnings'=>!empty($input['warnings']),'import_file_id'=>(int)($input['import_file_id'] ?? 0),
        ];
        if ($tenantScope !== null) { $filters['tenant_scope'] = $tenantScope; }
        if ($groupCustomerId > 0) {
            $filters['customer_id'] = 0;
            $filters['customer_ids'] = RevenueReportingService::customerGroupIds($pdo, $groupCustomerId);
            $filters['group_customer_id'] = $groupCustomerId;
        }
        $total=RevenueReportingService::bookingCount($pdo,$filters);$page=max(1,(int)($input['page']??1));$perPage=(int)($input['per_page']??50);if(!in_array($perPage,[25,50,100],true))$perPage=50;$pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);$offset=($page-1)*$perPage;
        $rows=RevenueReportingService::bookings($pdo,$filters,$perPage,$offset);
        $totals=RevenueReportingService::totals($pdo,$filters);
        // Firmen-Livesuche im Buchungsfilter (Nutzerauftrag 20.11.2026): angezeigter Name der Auswahl.
        $selectedCustomer = self::customerById($pdo, $groupCustomerId > 0 ? $groupCustomerId : (int)$filters['customer_id']);
                return compact('range', 'groupCustomerId', 'filters', 'total', 'page', 'perPage', 'rows', 'totals', 'selectedCustomer');
    }

    public static function bookingShow(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        $id=(int)($input['id']??0);$stmt=$pdo->prepare('SELECT rf.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name,rif.original_filename,rif.archive_path,rif.profile_id,rip.name AS profile_name,rip.version_no FROM revenue_facts rf LEFT JOIN customers c ON c.id=rf.customer_id LEFT JOIN customer_addresses ca ON ca.id=rf.customer_address_id LEFT JOIN revenue_import_files rif ON rif.id=rf.import_file_id LEFT JOIN revenue_import_profiles rip ON rip.id=rif.profile_id WHERE rf.id=:id'.($tenantScope!==null?' AND '.$tenantScope['where']:'').' LIMIT 1');$stmt->execute([':id'=>$id]+($tenantScope['params']??[]));$row=$stmt->fetch();if(!$row){return null;}
        // Kennzahlen als Diagramm, Quelldaten gegliedert (Nutzerauftrag 20.11.2026): Detailwerte aus den Translogica-Rohdaten.
        $translogicaDetail = (string)$row['source'] === 'translogica' ? \App\Services\TranslogicaRevenueDetail::forOrderNo($pdo, (string)$row['external_revenue_id']) : null;
                return compact('id', 'row', 'translogicaDetail');
    }

    public static function customerMappings(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        
        $customerId = max(0, (int)($input['customer_id'] ?? 0));
        $customer = self::customerById($pdo, $customerId);
        if (!$customer) { return null; }
        $stmt = $pdo->prepare('SELECT cei.*,ca.label AS address_label,ca.name AS address_name,ca.street,ca.zip,ca.city FROM customer_external_ids cei LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id WHERE cei.customer_id=:customer_id ORDER BY cei.is_active DESC,cei.source,cei.customer_address_id,COALESCE(cei.external_address_id,""),COALESCE(cei.source_customer_number,"")');
        $stmt->execute([':customer_id'=>$customerId]);
        $rows = $stmt->fetchAll() ?: [];
        $addresses = [['id'=>0,'label'=>'Hauptadresse · '.trim((string)$customer['street'].' '.(string)$customer['zip'].' '.(string)$customer['city'])]];
        $addrStmt = $pdo->prepare('SELECT id,COALESCE(NULLIF(label,""),NULLIF(name,""),CONCAT(zip," ",city)) AS label,street,zip,city FROM customer_addresses WHERE customer_id=:customer_id ORDER BY is_default DESC,label,city');
        $addrStmt->execute([':customer_id'=>$customerId]);
        foreach ($addrStmt->fetchAll() ?: [] as $address) {
            $addresses[] = ['id'=>(int)$address['id'],'label'=>(string)$address['label'].' · '.trim((string)$address['street'].' '.(string)$address['zip'].' '.(string)$address['city'])];
        }

                return compact('customerId', 'customer', 'rows', 'addresses');
    }

    public static function mappings(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        $source=RevenueReportingService::normalizeSource((string)($input['source']??''));$rows=RevenueReportingService::unmatchedGroups($pdo,$source,1000,$tenantScope);
                return compact('source', 'rows');
    }

    public static function mappingEdit(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        
        $source=RevenueReportingService::normalizeSource((string)($input['source']??''));
        $external=trim((string)($input['external_address_id']??''));
        $sourceCustomerNumber=trim((string)($input['source_customer_number']??''));
        if($source==='')throw new RuntimeException('Quelle fehlt.');
        if(in_array($source,['shippingnet','translogica'],true) && $sourceCustomerNumber==='')throw new RuntimeException(RevenueReportingService::sourceLabel($source).'-Kundennummer fehlt.');
        $scopeSql=$tenantScope!==null?' AND '.$tenantScope['where']:'';$scopeParams=$tenantScope['params']??[];
        if(in_array($source,['shippingnet','translogica'],true)){
            $stmt=$pdo->prepare("SELECT source,MAX(external_address_id) external_address_id,MAX(source_customer_number) source_customer_number,MAX(source_customer_name) source_customer_name,GROUP_CONCAT(DISTINCT NULLIF(source_team,'') SEPARATOR ', ') teams,COUNT(*) booking_count,SUM(revenue) revenue,SUM(contribution_margin) contribution_margin FROM revenue_facts rf WHERE source=:source AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=UPPER(REPLACE(TRIM(:customer_number),' ',''))".$scopeSql." GROUP BY source");
            $stmt->execute([':source'=>$source,':customer_number'=>$sourceCustomerNumber]+$scopeParams);
        }else{
            $stmt=$pdo->prepare('SELECT source,external_address_id,MAX(source_customer_number) source_customer_number,MAX(source_customer_name) source_customer_name,GROUP_CONCAT(DISTINCT NULLIF(source_team,"") SEPARATOR ", ") teams,COUNT(*) booking_count,SUM(revenue) revenue,SUM(contribution_margin) contribution_margin FROM revenue_facts rf WHERE source=:source AND external_address_id=:external'.$scopeSql.' GROUP BY source,external_address_id');
            $stmt->execute([':source'=>$source,':external'=>$external]+$scopeParams);
        }
        $group=$stmt->fetch();if(!$group){return null;}
        $mapping=CustomerExternalMappingService::mappingForRevenue($pdo,$source,(string)($group['source_customer_number']??''),(string)($group['external_address_id']??''));
        $display='';if($mapping){$c=self::customerById($pdo,(int)$mapping['customer_id']);$display=(string)($c['name']??'');}
        return compact('source', 'group', 'mapping', 'display');
    }

    public static function checkFile(PDO $pdo, array $input, ?array $tenantScope = null): ?array
    {

        

        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($input['from'] ?? '')) ? (string)$input['from'] : '2022-01-01';
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($input['to'] ?? '')) ? (string)$input['to'] : '2025-12-31';
        if ($to < $from) { [$from, $to] = [$to, $from]; }
        $exclusiveTo = (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');

        $directory = RevenueFileComparisonService::revenueCheckDirectory();
        $files = RevenueFileComparisonService::revenueCheckFiles($directory);
        $selected = (string)($input['file'] ?? '');
        $selectedFile = '';
        foreach ($files as $file) {
            if ($selected !== '' && basename($file) === $selected) { $selectedFile = $file; break; }
        }
        if ($selectedFile === '' && $files) { $selectedFile = $files[0]; }

        $dbRows = RevenueFileComparisonService::revenueCheckDbSummary($pdo, $from, $exclusiveTo, $tenantScope);
        $fileResult = $selectedFile !== '' ? RevenueFileComparisonService::revenueCheckFileSummary($selectedFile, $from, $exclusiveTo) : [
            'rows'=>[], 'total'=>RevenueFileComparisonService::emptyRevenueCheckBucket(), 'read'=>0, 'skipped'=>0, 'malformed'=>0, 'error'=>'Keine passende Datei gefunden.',
        ];
        $fileRows = (array)($fileResult['rows'] ?? []);
        $months = array_values(array_unique(array_merge(array_keys($dbRows), array_keys($fileRows))));
        sort($months);

                return compact('from', 'to', 'directory', 'files', 'selectedFile', 'dbRows', 'fileResult', 'fileRows', 'months');
    }

    public static function customerById(PDO $pdo,int $id): ?array{if($id<=0)return null;$stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$id]);return $stmt->fetch()?:null;}

    public static function columnExists(PDO $pdo,string $table,string $column): bool{try{$stmt=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column LIMIT 1');$stmt->execute([':table'=>$table,':column'=>$column]);return (bool)$stmt->fetchColumn();}catch(Throwable){return false;}}

    public static function customerSearch(PDO $pdo, array $input): array
    {

        $q=trim((string)($input['q']??''));if(mb_strlen($q)<2){return [];}$quality=self::columnExists($pdo,'customers','address_quality_status')?',address_quality_status,address_quality_reason,address_quality_source':',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';$stmt=$pdo->prepare('SELECT id,name,main_customer_number,uid_number,zip,city'.$quality.' FROM customers WHERE status<>"archived" AND (name LIKE :q_name OR legal_name LIKE :q_legal OR main_customer_number LIKE :q_number OR uid_number LIKE :q_uid OR city LIKE :q_city) ORDER BY name LIMIT 20');$like='%'.$q.'%';$stmt->execute([':q_name'=>$like,':q_legal'=>$like,':q_number'=>$like,':q_uid'=>$like,':q_city'=>$like]);$rows=$stmt->fetchAll()?:[];foreach($rows as &$row){$warning=trim((string)($row['address_quality_status']??''))!==''?'ACHTUNG Adresse pruefen'.(trim((string)($row['address_quality_reason']??''))!==''?': '.trim((string)$row['address_quality_reason']):''):'';$row['address_quality_warning']=$warning;}unset($row);return $rows;
        }

    public static function customerAddresses(PDO $pdo, array $input): array
    {

        $id=(int)($input['customer_id']??0);$c=self::customerById($pdo,$id);if(!$c){return [];}$mainWarning=trim((string)($c['address_quality_status']??''))!==''?'ACHTUNG Adresse pruefen'.(trim((string)($c['address_quality_reason']??''))!==''?': '.trim((string)$c['address_quality_reason']):''):'';$rows=[['id'=>0,'label'=>($mainWarning!==''?$mainWarning.' · ':'').'Hauptadresse · '.trim((string)$c['street'].' '.(string)$c['zip'].' '.(string)$c['city']),'address_quality_warning'=>$mainWarning]];$quality=self::columnExists($pdo,'customer_addresses','address_quality_status')?',address_quality_status,address_quality_reason,address_quality_source':',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';$stmt=$pdo->prepare('SELECT id,COALESCE(NULLIF(label,""),NULLIF(name,""),CONCAT(zip," ",city)) label,street,zip,city'.$quality.' FROM customer_addresses WHERE customer_id=:id ORDER BY is_default DESC,label,city');$stmt->execute([':id'=>$id]);foreach($stmt->fetchAll()?:[] as $r){$warning=trim((string)($r['address_quality_status']??''))!==''?'ACHTUNG Adresse pruefen'.(trim((string)($r['address_quality_reason']??''))!==''?': '.trim((string)$r['address_quality_reason']):''):'';$rows[]=['id'=>(int)$r['id'],'label'=>($warning!==''?$warning.' · ':'').(string)$r['label'].' · '.trim((string)$r['street'].' '.(string)$r['zip'].' '.(string)$r['city']),'address_quality_warning'=>$warning];}return $rows;
        }

}
