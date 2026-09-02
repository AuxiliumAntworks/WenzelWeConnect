<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use SplPriorityQueue;
use Throwable;

final class IntermodalOfferService
{
    public static function directionOptions(): array {
        return [
            'both' => 'beide Richtungen',
            'road_to_rail' => 'LKW → Schiene',
            'rail_to_road' => 'Schiene → LKW',
        ];
    }
    
    public static function schemaEnsure(PDO $pdo): void {
        try {
            if (!db_table_exists($pdo, 'offer_intermodal_terminals')) {
                $pdo->exec("CREATE TABLE offer_intermodal_terminals (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    code VARCHAR(80) NULL UNIQUE,
                    name VARCHAR(190) NOT NULL,
                    direction VARCHAR(40) NOT NULL DEFAULT 'both',
                    street VARCHAR(190) NULL,
                    zip VARCHAR(30) NULL,
                    city VARCHAR(120) NULL,
                    country_code VARCHAR(5) NULL,
                    latitude DECIMAL(10,7) NULL,
                    longitude DECIMAL(10,7) NULL,
                    notes TEXT NULL,
                    sort_order INT NOT NULL DEFAULT 100,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    INDEX idx_intermodal_terminals_direction (direction),
                    INDEX idx_intermodal_terminals_active (is_active, sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            } else {
                $cols = db_table_columns($pdo, 'offer_intermodal_terminals');
                $add = static function(string $sql) use ($pdo): void { try { $pdo->exec($sql); } catch (Throwable) {} };
                if (!isset($cols['code'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN code VARCHAR(80) NULL UNIQUE AFTER id"); }
                if (!isset($cols['direction'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN direction VARCHAR(40) NOT NULL DEFAULT 'both' AFTER name"); }
                if (!isset($cols['street'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN street VARCHAR(190) NULL AFTER direction"); }
                if (!isset($cols['zip'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN zip VARCHAR(30) NULL AFTER street"); }
                if (!isset($cols['city'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN city VARCHAR(120) NULL AFTER zip"); }
                if (!isset($cols['country_code'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN country_code VARCHAR(5) NULL AFTER city"); }
                if (!isset($cols['latitude'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN latitude DECIMAL(10,7) NULL AFTER country_code"); }
                if (!isset($cols['longitude'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude"); }
                if (!isset($cols['notes'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN notes TEXT NULL AFTER longitude"); }
                if (!isset($cols['sort_order'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN sort_order INT NOT NULL DEFAULT 100 AFTER notes"); }
                if (!isset($cols['is_active'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER sort_order"); }
                if (!isset($cols['created_at'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN created_at DATETIME NULL AFTER is_active"); }
                if (!isset($cols['updated_at'])) { $add("ALTER TABLE offer_intermodal_terminals ADD COLUMN updated_at DATETIME NULL AFTER created_at"); }
            }
            if (db_table_exists($pdo, 'offer_structure_rules')) {
                $pdo->exec("INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at)
                    VALUES ('intermodal_delivery','Intermodale Zustellung','logistics_container',155,1,0,1,NOW(),NOW())
                    ON DUPLICATE KEY UPDATE label=VALUES(label), parent_key=VALUES(parent_key), sort_order=VALUES(sort_order), numbering_enabled=1, is_superblock=0, is_active=1, updated_at=NOW()");
            }
            if (db_table_exists($pdo, 'offer_blocks')) {
                IntermodalOfferService::routeBlockSeed($pdo);
            }
        } catch (Throwable $e) {
            error_log('offer intermodal schema ensure failed: '.$e->getMessage());
        }
    }
    
    public static function routeBlockSeed(PDO $pdo): void {
        try {
            if (!db_table_exists($pdo, 'offer_blocks')) { return; }
            $cols = db_table_columns($pdo, 'offer_blocks');
            $stmt = $pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1');
            $stmt->execute([':code'=>'intermodal.delivery']);
            $id = (int)$stmt->fetchColumn();
            $cat = 0;
            try {
                if (db_table_exists($pdo, 'offer_block_categories')) {
                    $cat = (int)($pdo->query('SELECT id FROM offer_block_categories ORDER BY sort_order,id LIMIT 1')->fetchColumn() ?: 0);
                }
            } catch (Throwable) {}
            $data = [
                'category_id'=>$cat ?: null,
                'code'=>'intermodal.delivery',
                'name'=>'Intermodale Zustellung',
                'description'=>'Strukturierter Logistik-Baustein mit vier Stationen, zentral gepflegten Umschlagplätzen und PDF-Landkarte mit Straße-/Schiene-Segmenten.',
                'block_type'=>'custom',
                'group_code'=>'intermodal_delivery',
                'sector_code'=>'rail',
                'structure_area_key'=>'intermodal_delivery',
                'default_display_number'=>'',
                'default_title'=>'Intermodale Zustellung',
                'default_content'=>'',
                'default_text_align'=>'left',
                'default_data_json'=>json_encode(['editor'=>'intermodal_route','intermodal'=>IntermodalOfferService::emptyData()], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'config_json'=>json_encode(['editor'=>'intermodal_route'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'is_required'=>0,
                'is_repeatable'=>1,
                'sort_order'=>176,
                'is_active'=>1,
                'created_by'=>current_user_id(),
                'updated_by'=>current_user_id(),
                'created_at'=>date('Y-m-d H:i:s'),
                'updated_at'=>date('Y-m-d H:i:s'),
            ];
            if ($id) {
                $sets=[]; $params=[':id'=>$id];
                foreach ($data as $k=>$v) { if ($k !== 'code' && isset($cols[$k])) { $sets[]='`'.$k.'`=:'.$k; $params[':'.$k]=$v; } }
                if ($sets) { $pdo->prepare('UPDATE offer_blocks SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
            } else {
                $keys=array_values(array_filter(array_keys($data), static fn($k)=>isset($cols[$k])));
                if ($keys) { $params=[]; foreach($keys as $k){$params[':'.$k]=$data[$k];} $pdo->prepare('INSERT INTO offer_blocks (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')')->execute($params); }
            }
        } catch (Throwable $e) {
            error_log('offer intermodal block seed failed: '.$e->getMessage());
        }
    }
    
    public static function emptyStation(string $type): array {
        $labels = [
            'pickup'=>'Ladestelle',
            'road_to_rail'=>'Verladung LKW → Schiene',
            'rail_to_road'=>'Verladung Schiene → LKW',
            'delivery'=>'Abladeort',
        ];
        return [
            'type'=>$type,
            'terminal_id'=>0,
            'label'=>$labels[$type] ?? $type,
            'name'=>'',
            'street'=>'',
            'zip'=>'',
            'city'=>'',
            'country'=>in_array($type, ['pickup','road_to_rail','rail_to_road','delivery'], true) ? 'AT' : '',
            'latitude'=>'',
            'longitude'=>'',
            'notes'=>'',
        ];
    }
    
    public static function emptyData(): array {
        return [
            'title'=>'Intermodale Zustellung',
            'description'=>'',
            'stops'=>[
                'pickup'=>IntermodalOfferService::emptyStation('pickup'),
                'road_to_rail'=>IntermodalOfferService::emptyStation('road_to_rail'),
                'rail_to_road'=>IntermodalOfferService::emptyStation('rail_to_road'),
                'delivery'=>IntermodalOfferService::emptyStation('delivery'),
            ],
        ];
    }
    
    public static function normalizeStation($row, string $type): array {
        $base = IntermodalOfferService::emptyStation($type);
        if (!is_array($row)) { $row = []; }
        foreach ($base as $k=>$v) {
            if (array_key_exists($k, $row)) { $base[$k] = is_scalar($row[$k]) ? trim((string)$row[$k]) : $row[$k]; }
        }
        $base['terminal_id'] = (int)($row['terminal_id'] ?? 0);
        $base['country'] = strtoupper(substr(trim((string)($base['country'] ?? '')), 0, 5));
        return $base;
    }
    
    public static function effectiveData($raw): array {
        $data = is_array($raw) ? $raw : [];
        if (isset($data['intermodal']) && is_array($data['intermodal'])) { $data = $data['intermodal']; }
        $base = IntermodalOfferService::emptyData();
        $out = array_replace_recursive($base, $data);
        foreach (array_keys($base['stops']) as $type) {
            $out['stops'][$type] = IntermodalOfferService::normalizeStation($out['stops'][$type] ?? [], $type);
        }
        $out['title'] = trim((string)($out['title'] ?? 'Intermodale Zustellung')) ?: 'Intermodale Zustellung';
        $out['description'] = trim((string)($out['description'] ?? ''));
        return $out;
    }
    
    public static function terminalById(int $id): ?array {
        if ($id <= 0) { return null; }
        try {
            $pdo = Database::pdo();
            IntermodalOfferService::schemaEnsure($pdo);
            $stmt = $pdo->prepare('SELECT * FROM offer_intermodal_terminals WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (Throwable) { return null; }
    }
    
    public static function terminalOptions(string $direction = ''): array {
        try {
            $pdo = Database::pdo();
            IntermodalOfferService::schemaEnsure($pdo);
            $where = 'WHERE is_active=1';
            $params = [];
            if (in_array($direction, ['road_to_rail','rail_to_road'], true)) {
                $where .= ' AND (direction=:direction OR direction="both" OR direction="")';
                $params[':direction'] = $direction;
            }
            $stmt = $pdo->prepare('SELECT * FROM offer_intermodal_terminals '.$where.' ORDER BY sort_order,name');
            $stmt->execute($params);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable) { return []; }
    }
    
    public static function stationFromTerminal(array $terminal, string $type): array {
        $row = IntermodalOfferService::emptyStation($type);
        $row['terminal_id'] = (int)($terminal['id'] ?? 0);
        $row['name'] = trim((string)($terminal['name'] ?? ''));
        $row['street'] = trim((string)($terminal['street'] ?? ''));
        $row['zip'] = trim((string)($terminal['zip'] ?? ''));
        $row['city'] = trim((string)($terminal['city'] ?? ''));
        $row['country'] = strtoupper(trim((string)($terminal['country_code'] ?? '')));
        $row['latitude'] = trim((string)($terminal['latitude'] ?? ''));
        $row['longitude'] = trim((string)($terminal['longitude'] ?? ''));
        $row['notes'] = trim((string)($terminal['notes'] ?? ''));
        return $row;
    }
    
    public static function stationFromPost(string $prefix, string $type, array $existing = []): array {
        $row = IntermodalOfferService::normalizeStation($existing, $type);
        foreach (['name','street','zip','city','country','latitude','longitude','notes'] as $field) {
            if (isset($_POST[$prefix.'_'.$field])) { $row[$field] = trim((string)$_POST[$prefix.'_'.$field]); }
        }
        $row['country'] = strtoupper(substr((string)$row['country'], 0, 5));
        return $row;
    }
    
    public static function dataFromPost(array $existing = []): array {
        $data = IntermodalOfferService::effectiveData($existing);
        $data['title'] = trim((string)($_POST['intermodal_title'] ?? ($data['title'] ?? 'Intermodale Zustellung'))) ?: 'Intermodale Zustellung';
        $data['description'] = trim((string)($_POST['intermodal_description'] ?? ($data['description'] ?? '')));
        $data['stops']['pickup'] = IntermodalOfferService::stationFromPost('intermodal_pickup', 'pickup', $data['stops']['pickup'] ?? []);
        $data['stops']['delivery'] = IntermodalOfferService::stationFromPost('intermodal_delivery', 'delivery', $data['stops']['delivery'] ?? []);
        foreach (['road_to_rail'=>'intermodal_road_to_rail_terminal_id','rail_to_road'=>'intermodal_rail_to_road_terminal_id'] as $type=>$field) {
            $terminalId = (int)($_POST[$field] ?? 0);
            if ($terminalId > 0 && ($terminal = IntermodalOfferService::terminalById($terminalId))) {
                $station = IntermodalOfferService::stationFromTerminal($terminal, $type);
                $station['notes'] = trim((string)($_POST['intermodal_'.$type.'_notes'] ?? ($station['notes'] ?? '')));
                $data['stops'][$type] = $station;
            } else {
                $data['stops'][$type] = IntermodalOfferService::emptyStation($type);
            }
        }
        return $data;
    }
    
    public static function countryOptions(): array {
        return ['DE'=>'Deutschland','AT'=>'Österreich','PL'=>'Polen','RS'=>'Serbien'];
    }
}

