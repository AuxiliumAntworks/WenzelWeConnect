<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class PublicRequestRepository
{
    public static function ensureSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS public_lead_requests (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token VARCHAR(80) NOT NULL UNIQUE, lead_id BIGINT UNSIGNED NULL, request_kind VARCHAR(20) NOT NULL DEFAULT 'request', company_name VARCHAR(255) NOT NULL, contact_name VARCHAR(255) NOT NULL, email VARCHAR(255) NOT NULL, phone VARCHAR(120) NOT NULL, street VARCHAR(255) NULL, zip VARCHAR(30) NULL, city VARCHAR(120) NULL, country_code VARCHAR(5) NULL, uid_number VARCHAR(60) NULL, service_type VARCHAR(80) NOT NULL, pickup_company VARCHAR(255) NULL, pickup_street VARCHAR(255) NULL, pickup_zip VARCHAR(30) NOT NULL, pickup_city VARCHAR(120) NOT NULL, pickup_country VARCHAR(5) NOT NULL, pickup_equipment VARCHAR(80) NULL, pickup_date DATE NULL, pickup_time_window VARCHAR(120) NULL, delivery_customer_type VARCHAR(20) NOT NULL DEFAULT 'company', delivery_company VARCHAR(255) NULL, delivery_phone VARCHAR(120) NULL, delivery_aviso_requested TINYINT(1) NOT NULL DEFAULT 0, delivery_aviso_type VARCHAR(20) NOT NULL DEFAULT 'none', delivery_street VARCHAR(255) NULL, delivery_zip VARCHAR(30) NOT NULL, delivery_city VARCHAR(120) NOT NULL, delivery_country VARCHAR(5) NOT NULL, delivery_equipment VARCHAR(80) NULL, delivery_date_mode VARCHAR(20) NOT NULL DEFAULT 'specific', delivery_date DATE NULL, delivery_time_window VARCHAR(120) NULL, package_count INT UNSIGNED NOT NULL DEFAULT 1, package_type VARCHAR(80) NOT NULL, weight_kg DECIMAL(12,2) NOT NULL DEFAULT 0, stackable VARCHAR(20) NOT NULL DEFAULT 'unknown', dangerous_goods TINYINT(1) NOT NULL DEFAULT 0, length_cm DECIMAL(12,2) NULL, width_cm DECIMAL(12,2) NULL, height_cm DECIMAL(12,2) NULL, loading_meter DECIMAL(12,3) NULL, volume_m3 DECIMAL(12,3) NULL, goods_value DECIMAL(12,2) NULL, goods_description TEXT NULL, frequency VARCHAR(80) NULL, target_price VARCHAR(120) NULL, current_forwarder VARCHAR(255) NULL, notes LONGTEXT NULL, privacy_accepted TINYINT(1) NOT NULL DEFAULT 0, phone_contact_requested TINYINT(1) NOT NULL DEFAULT 0, remote_ip VARCHAR(64) NULL, user_agent VARCHAR(255) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_public_lead_requests_lead (lead_id), INDEX idx_public_lead_requests_kind_created (request_kind, created_at), INDEX idx_public_lead_requests_created (created_at), INDEX idx_public_lead_requests_email (email)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS public_lead_request_files (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, lead_id BIGINT UNSIGNED NULL, original_name VARCHAR(255) NOT NULL, stored_name VARCHAR(255) NOT NULL, mime_type VARCHAR(150) NOT NULL, file_size BIGINT UNSIGNED NOT NULL DEFAULT 0, storage_path VARCHAR(500) NOT NULL, created_at DATETIME NOT NULL, INDEX idx_public_lead_request_files_request (request_id, created_at, id), INDEX idx_public_lead_request_files_lead (lead_id), CONSTRAINT fk_public_request_files_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $cols = \App\Core\DatabaseSchema::cachedColumns($pdo, 'public_lead_requests', true);
        $adds = [
            'customer_id' => 'INT UNSIGNED NULL',
            'customer_contact_id' => 'INT UNSIGNED NULL',
            'price_list_id' => 'BIGINT UNSIGNED NULL',
            'price_list_version' => 'INT UNSIGNED NULL',
            'selected_service_total' => 'DECIMAL(14,2) NULL',
            'selected_service_currency' => 'VARCHAR(3) NULL',
            'goods_return' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'request_kind' => "VARCHAR(20) NOT NULL DEFAULT 'request'",
            'pickup_equipment' => 'VARCHAR(80) NULL',
            'delivery_customer_type' => "VARCHAR(20) NOT NULL DEFAULT 'company'",
            'delivery_phone' => 'VARCHAR(120) NULL',
            'delivery_aviso_requested' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'delivery_aviso_type' => "VARCHAR(20) NOT NULL DEFAULT 'none'",
            'delivery_equipment' => 'VARCHAR(80) NULL',
            'delivery_date_mode' => "VARCHAR(20) NOT NULL DEFAULT 'specific'",
            'volume_m3' => 'DECIMAL(12,3) NULL',
            'goods_value' => 'DECIMAL(12,2) NULL',
            'target_price' => 'VARCHAR(120) NULL',
            'phone_contact_requested' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ];
        foreach ($adds as $col => $def) {
            if (!isset($cols[$col])) {
                try { $pdo->exec('ALTER TABLE public_lead_requests ADD COLUMN '.$col.' '.$def); }
                catch (Throwable $e) { error_log('public request add column '.$col.' failed: '.$e->getMessage()); }
            }
        }
        \App\Core\DatabaseSchema::cachedColumns($pdo, 'public_lead_requests', true);
        $pdo->exec("CREATE TABLE IF NOT EXISTS public_lead_request_services (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, price_list_id BIGINT UNSIGNED NULL, price_list_item_id BIGINT UNSIGNED NULL, service_code VARCHAR(120) NOT NULL, title VARCHAR(255) NOT NULL, description TEXT NULL, quantity DECIMAL(12,3) NOT NULL DEFAULT 1, unit_label VARCHAR(80) NULL, unit_price DECIMAL(14,2) NOT NULL DEFAULT 0, line_total DECIMAL(14,2) NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'EUR', sort_order INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, INDEX idx_public_request_services_request (request_id,sort_order,id), CONSTRAINT fk_public_request_services_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS public_lead_request_load_items (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, sort_order INT NOT NULL DEFAULT 0, quantity INT UNSIGNED NOT NULL DEFAULT 1, package_type VARCHAR(80) NOT NULL, custom_label VARCHAR(255) NULL, length_cm DECIMAL(12,2) NULL, width_cm DECIMAL(12,2) NULL, height_cm DECIMAL(12,2) NULL, weight_per_colli_kg DECIMAL(12,2) NOT NULL DEFAULT 0, total_weight_kg DECIMAL(14,2) NOT NULL DEFAULT 0, volume_per_colli_m3 DECIMAL(12,3) NULL, total_volume_m3 DECIMAL(14,3) NULL, loading_meter DECIMAL(12,3) NULL, stackable VARCHAR(20) NOT NULL DEFAULT 'unknown', dangerous_goods TINYINT(1) NOT NULL DEFAULT 0, un_number VARCHAR(40) NULL, goods_description TEXT NULL, created_at DATETIME NOT NULL, INDEX idx_public_request_load_items_request (request_id,sort_order,id), CONSTRAINT fk_public_request_load_items_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function storageRoot(): string { $root=dirname(__DIR__, 2).'/storage/public_requests'; if(!is_dir($root)){@mkdir($root,0775,true);} return $root; }

    public static function defaultUserId(PDO $pdo): int { $configured=(int)\App\Services\SettingsReader::offer($pdo, 'public_request_default_user_id','0'); if($configured>0){return $configured;} try{$st=$pdo->query("SELECT id FROM users WHERE COALESCE(status,'active')='active' ORDER BY id ASC LIMIT 1"); return (int)($st?($st->fetchColumn()?:0):0);}catch(Throwable){return 0;} }

    public static function inboxCustomerId(PDO $pdo): int { $cols=\App\Core\DatabaseSchema::cachedColumns($pdo,'customers'); if(isset($cols['main_customer_number'])){try{$st=$pdo->prepare('SELECT id FROM customers WHERE main_customer_number=:n LIMIT 1');$st->execute([':n'=>'PUBLIC-REQ']);$id=(int)($st->fetchColumn()?:0);if($id>0)return $id;}catch(Throwable){}} try{$st=$pdo->prepare('SELECT id FROM customers WHERE name=:n LIMIT 1');$st->execute([':n'=>'Öffentliche Anfragen']);$id=(int)($st->fetchColumn()?:0);if($id>0)return $id;}catch(Throwable){} $data=[];foreach(['name'=>'Öffentliche Anfragen','legal_name'=>'Öffentliche Anfragen','main_customer_number'=>'PUBLIC-REQ','status'=>'active','country_code'=>'AT','internal_note'=>'Sammelkunde für externe Anfrageformulare. Nicht als echter Kundenstamm verwenden.'] as $k=>$v){if(isset($cols[$k]))$data[$k]=$v;} if(isset($cols['created_at']))$data['created_at']=date('Y-m-d H:i:s'); if(isset($cols['updated_at']))$data['updated_at']=date('Y-m-d H:i:s'); if(!isset($data['name']))throw new RuntimeException('Kundentabelle nicht bereit.'); $fields=array_keys($data); $sql='INSERT INTO customers (`'.implode('`,`',$fields).'`) VALUES (:'.implode(',:',$fields).')'; $params=[]; foreach($data as $k=>$v){$params[':'.$k]=$v;} $pdo->prepare($sql)->execute($params); if(isset($cols['main_customer_number'])){$st=$pdo->prepare('SELECT id FROM customers WHERE main_customer_number=:n ORDER BY id DESC LIMIT 1');$st->execute([':n'=>'PUBLIC-REQ']);$id=(int)($st->fetchColumn()?:0);if($id>0){\App\Tenancy\TenantLegacyCustomerMirror::sync($pdo,[$id]);return $id;}} $st=$pdo->prepare('SELECT id FROM customers WHERE name=:n ORDER BY id DESC LIMIT 1');$st->execute([':n'=>'Öffentliche Anfragen']);$id=(int)($st->fetchColumn()?:0);if($id>0){\App\Tenancy\TenantLegacyCustomerMirror::sync($pdo,[$id]);return $id;} throw new RuntimeException('Sammelkunde für öffentliche Anfragen konnte nicht ermittelt werden.'); }

    /** @return array{token:string,request_id:int,lead_id:int} */
    public static function create(
        PDO $pdo,
        array $data,
        string $requestKind,
        string $requestKindLabel,
        int $accessCustomerId,
        int $accessContactId,
        ?array $attachments,
        ?int $internalActorId = null,
        ?int $internalResponsibleId = null,
        array $driverPhotos = [],
        ?TransportOrderSubmission $documentOrder = null
    ): array {
        $token = ($requestKind === 'order' ? 'ORD-' : 'REQ-').date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'public_lead_requests');
        if (!empty($data['goods_return']) && !isset($columns['goods_return'])) {
            throw new RuntimeException('Schema für Warenrückholung fehlt.');
        }
        if ($driverPhotos) { LeadSchemaService::ensureDocuments($pdo); }
        $photoPaths = [];
        $photosCommitted = false;
        $pdo->beginTransaction();
        try {
            $documentOrder?->authorize($pdo);
            $insertData = [];
            foreach ($data as $key => $value) {
                if (isset($columns[$key])) { $insertData[$key] = $value; }
            }
            $fields = array_keys($insertData);
            $params = [':token' => $token];
            foreach ($insertData as $key => $value) { $params[':'.$key] = $value; }
            $pdo->prepare('INSERT INTO public_lead_requests (token,'.implode(',', $fields).',created_at,updated_at) VALUES (:token,:'.implode(',:', $fields).',NOW(),NOW())')->execute($params);

            $requestLookup = $pdo->prepare('SELECT id FROM public_lead_requests WHERE token=:token ORDER BY id DESC LIMIT 1');
            $requestLookup->execute([':token' => $token]);
            $requestId = (int)($requestLookup->fetchColumn() ?: 0);
            if ($requestId < 1) { throw new RuntimeException('Anfrage-ID konnte nicht ermittelt werden.'); }
            self::storeLoadItems($pdo, $requestId, (array)($data['load_items'] ?? []));
            self::storeSelectedServices($pdo, $requestId, (array)($data['selected_services'] ?? []));

            $customerId = $accessCustomerId > 0 ? $accessCustomerId : self::inboxCustomerId($pdo);
            $userId = $internalActorId !== null ? ($internalResponsibleId ?: $internalActorId) : self::defaultUserId($pdo);
            $actorId = $internalActorId ?? $userId;
            try {
                $pdo->prepare("INSERT INTO lead_types (code,name,icon,sort_order,is_active,created_at,updated_at) VALUES ('request','Anfrage','file-edit',15,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name), icon=VALUES(icon), is_active=1, updated_at=NOW()")
                    ->execute();
            } catch (Throwable) {}

            $leadStatusCode = 'open';
            if ($requestKind === 'order') {
                $statusLookup = $pdo->prepare('SELECT code FROM lead_statuses WHERE LOWER(TRIM(name))=LOWER(:name) ORDER BY is_active DESC,sort_order,id LIMIT 1');
                $statusLookup->execute([':name' => 'Auftrag erhalten']);
                $leadStatusCode = trim((string)($statusLookup->fetchColumn() ?: ''));
                if ($leadStatusCode === '') {
                    $pdo->prepare("INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) VALUES ('order_received','Auftrag erhalten',27,0,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),is_active=1,updated_at=NOW()")
                        ->execute();
                    $leadStatusCode = 'order_received';
                } else {
                    $pdo->prepare('UPDATE lead_statuses SET is_active=1,updated_at=NOW() WHERE code=:code')->execute([':code' => $leadStatusCode]);
                }
            }

            $metadata = json_encode([
                'public_request_id' => $requestId,
                'token' => $token,
                'request_kind' => $requestKind,
                'service_type' => $data['service_type'],
                'customer_email' => $data['email'],
                'customer_access_used' => $internalActorId === null && $accessCustomerId > 0,
                'customer_contact_id' => $accessContactId ?: null,
                'request_origin' => $internalActorId !== null ? 'internal' : 'public',
                'internal_recipient' => $internalActorId !== null ? ($data['internal_recipient'] ?? null) : null,
                'transport_details' => $internalActorId !== null ? ($data['transport_details'] ?? []) : [],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $leadDescription = $documentOrder?->summary() ?? PublicRequestFormatter::summary($data);
            if (!empty($data['load_items'])) { $leadDescription .= "\n\nLadungspositionen\n".PublicRequestFormatter::loadItemsText((array)$data['load_items']); }
            if (!empty($data['selected_services'])) { $leadDescription .= "\n\nGewählte Leistungen (Preisliste Version ".(int)($data['price_list_version']??0).")\n".PublicRequestFormatter::selectedServicesText((array)$data['selected_services']); }
            $leadTenantInsert = \App\Tenancy\LeadCreationTenant::parts($pdo, $internalActorId !== null ? 'manual' : 'public_request');
            $pdo->prepare('INSERT INTO leads (customer_id'.$leadTenantInsert['column'].',customer_contact_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,description,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id'.$leadTenantInsert['value'].',:customer_contact_id,:user_id,:created_by,:updated_by,"request",:status_code,:subject,:description,"public_request",:source_reference,:metadata_json,NOW(),NOW())')->execute([
                ':customer_id' => $customerId,
                ':customer_contact_id' => $accessContactId ?: null,
                ':user_id' => $userId ?: 1,
                ':created_by' => $actorId ?: null,
                ':updated_by' => $actorId ?: null,
                ':status_code' => $leadStatusCode,
                ':subject' => ($internalActorId !== null ? 'Interne Anfrage – ' : $requestKindLabel.' über Website – ').$data['company_name'],
                ':description' => $leadDescription,
                ':metadata_json' => $metadata,
                ':source_reference' => $token,
            ]);
            $leadLookup = $pdo->prepare('SELECT id FROM leads WHERE source=:source AND source_reference=:reference LIMIT 1');
            $leadLookup->execute([':source' => 'public_request', ':reference' => $token]);
            $leadId = (int)($leadLookup->fetchColumn() ?: 0);
            if ($leadId < 1) { throw new RuntimeException('Lead konnte nicht ermittelt werden.'); }

            $pdo->prepare('UPDATE public_lead_requests SET lead_id=:lead_id WHERE id=:request_id')->execute([':lead_id' => $leadId, ':request_id' => $requestId]);
            $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NOW(),NOW())')->execute([':lead_id' => $leadId, ':user_id' => $actorId ?: null, ':entry_text' => $internalActorId !== null ? 'Interne Transportanfrage erfasst.' : $requestKindLabel.' über öffentliches Formular eingegangen.']);
            PublicRequestDriverPhotoService::store($pdo, $requestId, $leadId, $driverPhotos, $photoPaths);
            $files = self::storeFiles($pdo, $requestId, $leadId, $attachments);
            if ($files) {
                $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NOW(),NOW())')->execute([':lead_id' => $leadId, ':user_id' => $userId ?: null, ':entry_text' => 'Angehängte Dateien: '.implode(', ', $files)]);
            }
            $documentOrder?->store($pdo, $requestId, $leadId);
            $pdo->commit();
            $documentOrder?->committed();
            $photosCommitted = true;
            if ($internalActorId === null) { CustomerActivityNotificationService::notify($pdo,'customer_lead_created',$leadId); }
            return ['token' => $token, 'request_id' => $requestId, 'lead_id' => $leadId];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $documentOrder?->rollback();
            if (!$photosCommitted) { PublicRequestDriverPhotoService::remove($photoPaths); }
            throw $exception;
        }
    }

    public static function storeFiles(PDO $pdo,int $requestId,int $leadId,?array $files): array { if(!$files||empty($files['name']))return []; $names=is_array($files['name'])?$files['name']:[$files['name']];$tmp=is_array($files['tmp_name'])?$files['tmp_name']:[$files['tmp_name']];$errs=is_array($files['error'])?$files['error']:[$files['error']];$sizes=is_array($files['size'])?$files['size']:[$files['size']];$types=is_array($files['type'])?$files['type']:[$files['type']];$allowed=['pdf','xls','xlsx','csv','jpg','jpeg','png'];$root=\App\Services\PublicRequestRepository::storageRoot().'/'.$requestId;if(!is_dir($root))@mkdir($root,0775,true);$stored=[];foreach($names as $i=>$name){if(($errs[$i]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)continue;$original=basename((string)$name);$ext=strtolower(pathinfo($original,PATHINFO_EXTENSION));if(!in_array($ext,$allowed,true))continue;$size=(int)($sizes[$i]??0);if($size<=0||$size>12*1024*1024)continue;$storedName=date('YmdHis').'_'.bin2hex(random_bytes(5)).'.'.$ext;$target=$root.'/'.$storedName;if(!@move_uploaded_file((string)$tmp[$i],$target))continue;$rel=$requestId.'/'.$storedName;$mime=(string)($types[$i]??'application/octet-stream');$pdo->prepare('INSERT INTO public_lead_request_files (request_id,lead_id,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (:request_id,:lead_id,:original_name,:stored_name,:mime_type,:file_size,:storage_path,NOW())')->execute([':request_id'=>$requestId,':lead_id'=>$leadId,':original_name'=>$original,':stored_name'=>$storedName,':mime_type'=>$mime,':file_size'=>$size,':storage_path'=>$rel]);$stored[]=$original;} return $stored; }

    private static function storeLoadItems(PDO $pdo, int $requestId, array $items): void
    {
        if (!$items) { return; }
        $stmt = $pdo->prepare('INSERT INTO public_lead_request_load_items (request_id,sort_order,quantity,package_type,custom_label,length_cm,width_cm,height_cm,weight_per_colli_kg,total_weight_kg,volume_per_colli_m3,total_volume_m3,loading_meter,stackable,dangerous_goods,un_number,goods_description,created_at) VALUES (:request_id,:sort_order,:quantity,:package_type,:custom_label,:length_cm,:width_cm,:height_cm,:weight_per_colli_kg,:total_weight_kg,:volume_per_colli_m3,:total_volume_m3,:loading_meter,:stackable,:dangerous_goods,:un_number,:goods_description,NOW())');
        foreach ($items as $item) { $stmt->execute([':request_id'=>$requestId,':sort_order'=>$item['sort_order'],':quantity'=>$item['quantity'],':package_type'=>$item['package_type'],':custom_label'=>$item['custom_label'] ?: null,':length_cm'=>$item['length_cm'],':width_cm'=>$item['width_cm'],':height_cm'=>$item['height_cm'],':weight_per_colli_kg'=>$item['weight_per_colli_kg'],':total_weight_kg'=>$item['total_weight_kg'],':volume_per_colli_m3'=>$item['volume_per_colli_m3'],':total_volume_m3'=>$item['total_volume_m3'],':loading_meter'=>$item['loading_meter'],':stackable'=>$item['stackable'],':dangerous_goods'=>$item['dangerous_goods'],':un_number'=>$item['un_number'] ?: null,':goods_description'=>$item['goods_description'] ?: null]); }
    }

    private static function storeSelectedServices(PDO $pdo, int $requestId, array $services): void
    {
        if (!$services) { return; }
        $stmt = $pdo->prepare('INSERT INTO public_lead_request_services (request_id,price_list_id,price_list_item_id,service_code,title,description,quantity,unit_label,unit_price,line_total,currency,sort_order,created_at) VALUES (:request_id,:price_list_id,:price_list_item_id,:service_code,:title,:description,:quantity,:unit_label,:unit_price,:line_total,:currency,:sort_order,NOW())');
        foreach (array_values($services) as $index=>$item) { $stmt->execute([':request_id'=>$requestId,':price_list_id'=>$item['price_list_id'],':price_list_item_id'=>$item['price_list_item_id'],':service_code'=>$item['service_code'],':title'=>$item['title'],':description'=>$item['description'] ?: null,':quantity'=>$item['quantity'],':unit_label'=>$item['unit_label'] ?: null,':unit_price'=>$item['unit_price'],':line_total'=>$item['line_total'],':currency'=>$item['currency'],':sort_order'=>($index+1)*10]); }
    }

    public static function detail(PDO $pdo,int $leadId): ?array { try{ if(!\App\Core\DatabaseSchema::cachedTableExists($pdo,'public_lead_requests'))return null; $st=$pdo->prepare('SELECT * FROM public_lead_requests WHERE lead_id=:lead_id ORDER BY id DESC LIMIT 1');$st->execute([':lead_id'=>$leadId]);$r=$st->fetch(); if(!$r)return null; $requestId=(int)$r['id']; if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'public_lead_request_load_items')){$x=$pdo->prepare('SELECT * FROM public_lead_request_load_items WHERE request_id=:id ORDER BY sort_order,id');$x->execute([':id'=>$requestId]);$r['load_items']=$x->fetchAll()?:[];} if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'public_lead_request_services')){$x=$pdo->prepare('SELECT * FROM public_lead_request_services WHERE request_id=:id ORDER BY sort_order,id');$x->execute([':id'=>$requestId]);$r['selected_services']=$x->fetchAll()?:[];} return $r;}catch(Throwable){return null;} }
}
