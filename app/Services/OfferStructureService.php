<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferStructureService
{
    public static function schemaEnsure(PDO $pdo): void {
        self::mappingSchemaEnsure($pdo);
        try {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return; }
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'structure_area')) {
                $pdo->exec('ALTER TABLE offer_block_instances ADD COLUMN structure_area VARCHAR(80) NULL AFTER group_code');
            }
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'structure_parent_id')) {
                $pdo->exec('ALTER TABLE offer_block_instances ADD COLUMN structure_parent_id INT NULL AFTER structure_area');
            }
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'structure_manual_order')) {
                $pdo->exec('ALTER TABLE offer_block_instances ADD COLUMN structure_manual_order INT NULL AFTER structure_parent_id');
            }
        } catch (Throwable $e) {
            error_log('offer structure schema ensure failed: '.$e->getMessage());
        }
    }
    
    public static function lowerBlob(array $block): string {
        $parts = [
            $block['structure_area'] ?? '',
            $block['group_code'] ?? '',
            $block['resolved_group_code'] ?? '',
            $block['block_code'] ?? '',
            $block['library_code'] ?? '',
            $block['code'] ?? '',
            $block['block_type'] ?? '',
            $block['library_name'] ?? '',
            $block['name'] ?? '',
            $block['title'] ?? '',
        ];
        $dataRaw = (string)($block['data_json'] ?? '');
        if ($dataRaw !== '') { $parts[] = $dataRaw; }
        return mb_strtolower(implode(' ', array_map('strval', $parts)), 'UTF-8');
    }
    
    public static function defaultRules(): array {
        return [
            ['area_key'=>'front', 'label'=>'Deckblatt / Einleitung', 'parent_key'=>'', 'sort_order'=>0, 'numbering_enabled'=>0, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'logistics_container', 'label'=>'Logistik-Bausteine', 'parent_key'=>'', 'sort_order'=>100, 'numbering_enabled'=>1, 'is_superblock'=>1, 'is_active'=>1],
            ['area_key'=>'road_destination', 'label'=>'Destinationen', 'parent_key'=>'logistics_container', 'sort_order'=>110, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'road_freight', 'label'=>'Frachtkosten', 'parent_key'=>'logistics_container', 'sort_order'=>120, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'road_transit', 'label'=>'Laufzeiten', 'parent_key'=>'logistics_container', 'sort_order'=>130, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'road_additional', 'label'=>'Zusatzleistungen', 'parent_key'=>'logistics_container', 'sort_order'=>140, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'road_surcharge', 'label'=>'Zuschläge', 'parent_key'=>'logistics_container', 'sort_order'=>142, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'warehouse_logistics', 'label'=>'Lagerlogistik', 'parent_key'=>'logistics_container', 'sort_order'=>145, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'intermodal_delivery', 'label'=>'Intermodale Zustellung', 'parent_key'=>'logistics_container', 'sort_order'=>155, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'rail', 'label'=>'Schiene', 'parent_key'=>'logistics_container', 'sort_order'=>150, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'sea', 'label'=>'Seefracht', 'parent_key'=>'logistics_container', 'sort_order'=>160, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            // Nutzerauftrag 26.11.2026: eigener nummerierter Bereich unter den Logistik-Bausteinen.
            ['area_key'=>'special_transport', 'label'=>'Projekt- u. Sondertransporte', 'parent_key'=>'logistics_container', 'sort_order'=>165, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'air', 'label'=>'Luftfracht', 'parent_key'=>'logistics_container', 'sort_order'=>170, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'logistics_payment_terms', 'label'=>'Zahlungsbedingungen', 'parent_key'=>'logistics_container', 'sort_order'=>180, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>0],
            ['area_key'=>'charges_container', 'label'=>'Zuschläge & Mehrkosten', 'parent_key'=>'', 'sort_order'=>200, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>0],
            ['area_key'=>'charges_extra', 'label'=>'Mehrkosten', 'parent_key'=>'', 'sort_order'=>210, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'charges_surcharge', 'label'=>'Zuschläge', 'parent_key'=>'', 'sort_order'=>220, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'charges_insurance', 'label'=>'Versicherung', 'parent_key'=>'', 'sort_order'=>230, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'contact_container', 'label'=>'Kontakt', 'parent_key'=>'', 'sort_order'=>950, 'numbering_enabled'=>1, 'is_superblock'=>1, 'is_active'=>1],
            ['area_key'=>'contact_company', 'label'=>'Unternehmen', 'parent_key'=>'contact_container', 'sort_order'=>960, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'contact_persons', 'label'=>'Ansprechpartner', 'parent_key'=>'contact_container', 'sort_order'=>970, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'contact_booking', 'label'=>'Auftragskontakt', 'parent_key'=>'contact_container', 'sort_order'=>980, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'contact_acceptance', 'label'=>'Schriftliche Angebotsannahme', 'parent_key'=>'contact_container', 'sort_order'=>990, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'general', 'label'=>'Allgemein / Sonstige Bausteine', 'parent_key'=>'', 'sort_order'=>700, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
            ['area_key'=>'terms', 'label'=>'Bedingungen', 'parent_key'=>'', 'sort_order'=>800, 'numbering_enabled'=>1, 'is_superblock'=>0, 'is_active'=>1],
        ];
    }
    
    public static function rulesSchemaEnsure(PDO $pdo): void {
        try {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_structure_rules')) {
                $pdo->exec('CREATE TABLE offer_structure_rules (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    area_key VARCHAR(80) NOT NULL UNIQUE,
                    label VARCHAR(180) NOT NULL,
                    parent_key VARCHAR(80) NULL,
                    sort_order INT NOT NULL DEFAULT 100,
                    numbering_enabled TINYINT(1) NOT NULL DEFAULT 1,
                    is_superblock TINYINT(1) NOT NULL DEFAULT 0,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            }
    
            $stmt = $pdo->prepare('INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at)
                VALUES (:area_key,:label,:parent_key,:sort_order,:numbering_enabled,:is_superblock,:is_active,NOW(),NOW())
                ON DUPLICATE KEY UPDATE area_key=area_key');
            // 30.11.2026 (PDF-Laufzeit, alle Mandanten): vorhandene Bereiche bleiben wie bisher unverändert; nur fehlende
            // werden angelegt, ohne je Bereich eine wirkungslose Schreibanweisung abzusetzen.
            $existing = array_flip(array_map('strval', $pdo->query('SELECT area_key FROM offer_structure_rules')->fetchAll(PDO::FETCH_COLUMN) ?: []));
    
            foreach (self::defaultRules() as $rule) {
                if (isset($existing[(string)$rule['area_key']])) { continue; }
                // Migrations 463/476 place new rules after the actual sibling rules.
                // Do not seed it at the fallback position during a staged file upload.
                // special_transport: nur über Migration 560 (keine Datenänderung zur Laufzeit, Nutzerauftrag 09.11.2026).
                if (in_array($rule['area_key'], ['road_surcharge', 'contact_acceptance', 'special_transport'], true)) { continue; }
                $stmt->execute([
                    ':area_key'=>$rule['area_key'],
                    ':label'=>$rule['label'],
                    ':parent_key'=>$rule['parent_key'] !== '' ? $rule['parent_key'] : null,
                    ':sort_order'=>(int)$rule['sort_order'],
                    ':numbering_enabled'=>(int)$rule['numbering_enabled'],
                    ':is_superblock'=>(int)$rule['is_superblock'],
                    ':is_active'=>(int)$rule['is_active'],
                ]);
            }
        } catch (Throwable $e) {
            error_log('offer structure rules schema ensure failed: '.$e->getMessage());
        }
    }
    
    public static function rules(bool $forceRefresh = false): array {
        static $cache = null;
        if ($cache !== null && !$forceRefresh) { return $cache; }
    
        $rules = [];
        foreach (self::defaultRules() as $rule) {
            $rules[$rule['area_key']] = $rule;
        }
    
        try {
            $pdo = Database::pdo();
            self::rulesSchemaEnsure($pdo);
            // Die globale Angebotsstruktur ist die einzige Quelle für Reihenfolge
            // und Nummern. Auch direkte Aufrufe eines bestehenden Angebots arbeiten
            // deshalb stets mit einer validierten, hierarchischen Struktur.
            self::rulesNormalizeHierarchy($pdo);
            $stmt = $pdo->query('SELECT area_key,label,COALESCE(parent_key,"") AS parent_key,sort_order,numbering_enabled,is_superblock,is_active FROM offer_structure_rules WHERE is_active=1 ORDER BY sort_order,id');
            foreach (($stmt ? $stmt->fetchAll() : []) as $row) {
                $rules[(string)$row['area_key']] = [
                    'area_key'=>(string)$row['area_key'],
                    'label'=>(string)$row['label'],
                    'parent_key'=>(string)($row['parent_key'] ?? ''),
                    'sort_order'=>(int)$row['sort_order'],
                    'numbering_enabled'=>(int)$row['numbering_enabled'],
                    'is_superblock'=>(int)$row['is_superblock'],
                    'is_active'=>(int)$row['is_active'],
                ];
            }
        } catch (Throwable $e) {
            // Fail-safe: Default-Regeln verwenden, keine Angebotsseite beschädigen.
        }
    
        return $cache = self::canonicalRules($rules);
    }

    /** Pure normalization of explicitly supplied rules; does not add global defaults. */
    public static function canonicalRules(array $rules): array {
        // Die Sortierhierarchie bleibt auch dann erhalten, wenn ein Bereich im
        // Dokument keinen eigenen Überbaustein bekommt (z. B. Zuschläge).
        foreach ($rules as &$rule) {
            $rule['order_parent_key'] ??= (string)($rule['parent_key'] ?? '');
        }
        unset($rule);
        // Kritische Parent-Beziehungen kanonisieren. Historische DB-Regeln dürfen
        // Mehrkosten/Zuschläge nicht wieder einem Überbaustein zuordnen.
        foreach (['charges_extra','charges_surcharge','charges_insurance'] as $standaloneArea) {
            if (isset($rules[$standaloneArea])) { $rules[$standaloneArea]['parent_key'] = ''; }
        }
        if (isset($rules['charges_container'])) {
            $rules['charges_container']['is_superblock'] = 0;
            $rules['charges_container']['is_active'] = 0;
        }
        foreach ([
            'road_destination','road_freight','road_transit','road_additional','road_surcharge','warehouse_logistics','intermodal_delivery','rail','sea','special_transport','air','logistics_payment_terms'
        ] as $logisticsArea) {
            if (isset($rules[$logisticsArea])) { $rules[$logisticsArea]['parent_key'] = 'logistics_container'; }
        }
        if (isset($rules['payment_terms'])) { $rules['payment_terms']['is_active'] = 0; }
        if (isset($rules['logistics_payment_terms'])) { $rules['logistics_payment_terms']['is_active'] = 0; }
        foreach (['contact_company','contact_persons','contact_booking','contact_acceptance'] as $contactArea) {
            if (isset($rules[$contactArea])) { $rules[$contactArea]['parent_key'] = 'contact_container'; }
        }
    
        uasort($rules, static fn(array $a, array $b): int => ((int)$a['sort_order'] <=> (int)$b['sort_order']) ?: strcmp((string)$a['area_key'], (string)$b['area_key']));
        return $rules;
    }

    public static function rule(string $area): array {
        return (new OfferStructureLayout(self::rules()))->rule($area);
    }

    public static function numberForArea(string $area): string {
        $rule = self::rule($area);
        if ((int)($rule['numbering_enabled'] ?? 1) !== 1) { return ''; }
        $number = (int)($rule['sort_order'] ?? 0);
        return $number > 0 ? (string)$number : '';
    }
    
    public static function ruleMove(PDO $pdo, int $ruleId, string $direction): bool {
        $direction = strtolower(trim($direction));
        if ($ruleId <= 0 || !in_array($direction, ['up', 'down'], true)) { return false; }
    
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) { $pdo->beginTransaction(); }
    
        try {
            $ruleStmt = $pdo->prepare('SELECT COALESCE(parent_key, "") AS parent_key FROM offer_structure_rules WHERE id=:id LIMIT 1 FOR UPDATE');
            $ruleStmt->execute([':id'=>$ruleId]);
            $rule = $ruleStmt->fetch();
            if (!$rule) {
                if ($startedTransaction) { $pdo->commit(); }
                return false;
            }
    
            $parentKey = (string)($rule['parent_key'] ?? '');
            $siblingsStmt = $pdo->prepare('SELECT id FROM offer_structure_rules WHERE COALESCE(parent_key, "")=:parent_key ORDER BY sort_order ASC, id ASC FOR UPDATE');
            $siblingsStmt->execute([':parent_key'=>$parentKey]);
            $ids = array_map('intval', array_column($siblingsStmt->fetchAll() ?: [], 'id'));
            $currentIndex = array_search($ruleId, $ids, true);
            if ($currentIndex === false) {
                if ($startedTransaction) { $pdo->commit(); }
                return false;
            }
    
            $targetIndex = $direction === 'up' ? $currentIndex - 1 : $currentIndex + 1;
            if ($targetIndex < 0 || $targetIndex >= count($ids)) {
                if ($startedTransaction) { $pdo->commit(); }
                return false;
            }
    
            $movedId = $ids[$currentIndex];
            array_splice($ids, $currentIndex, 1);
            array_splice($ids, $targetIndex, 0, [$movedId]);
    
            $base = self::rulesOrderBase($pdo, $parentKey);
    
            $updateStmt = $pdo->prepare('UPDATE offer_structure_rules SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id');
            foreach ($ids as $index=>$id) {
                $updateStmt->execute([':sort_order'=>$base + ($index * 10), ':id'=>$id]);
            }
            if ($parentKey === '') {
                $childParents=$pdo->query('SELECT DISTINCT parent_key FROM offer_structure_rules WHERE COALESCE(parent_key,"")<>"" ORDER BY parent_key')->fetchAll(PDO::FETCH_COLUMN) ?: [];
                foreach ($childParents as $childParent) {
                    self::rulesNormalizeOrder($pdo,(string)$childParent);
                }
            }
    
            if ($startedTransaction) { $pdo->commit(); }
            self::rules(true);
            return true;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
    
    public static function rulesOrderBase(PDO $pdo, string $parentKey): int {
        if ($parentKey === '') { return 10; }
        $stmt=$pdo->prepare('SELECT sort_order FROM offer_structure_rules WHERE area_key=:area_key LIMIT 1');
        $stmt->execute([':area_key'=>$parentKey]);
        $parentOrder=(int)($stmt->fetchColumn() ?: 0);
        return max(1,$parentOrder)*10+10;
    }
    
    public static function rulesNormalizeOrder(PDO $pdo, string $parentKey = ''): void {
        $where = $parentKey === '' ? 'COALESCE(parent_key,"")=""' : 'COALESCE(parent_key,"")=:parent_key';
        $stmt = $pdo->prepare('SELECT id,area_key,sort_order FROM offer_structure_rules WHERE '.$where.' ORDER BY sort_order ASC, id ASC');
        $params = $parentKey === '' ? [] : [':parent_key'=>$parentKey];
        $stmt->execute($params);
        $rows = $stmt->fetchAll() ?: [];
    
        $base = self::rulesOrderBase($pdo,$parentKey);
    
        $pos = $base;
        $upd = $pdo->prepare('UPDATE offer_structure_rules SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id AND sort_order<>:sort_order_check');
        foreach ($rows as $row) {
            // The additive category occupies the gap after its predecessor. Existing
            // structure numbers must not shift when migration 463 adds this rule.
            $additive = $row['area_key'] === 'road_surcharge';
            $number = $additive ? $pos - 9 : $pos;
            // 30.11.2026 (PDF-Laufzeit): gleiche Wirkung wie die Bedingung sort_order<>:sort_order_check, aber ohne
            // Schreibanweisung für bereits korrekt nummerierte Bereiche.
            if ((int)$row['sort_order'] !== $number) {
                $upd->execute([':sort_order'=>$number,':sort_order_check'=>$number,':id'=>(int)$row['id']]);
            }
            if (!$additive) { $pos += 10; }
        }
    }
    
    public static function rulesSanitizeHierarchy(PDO $pdo): void {
        $rows=$pdo->query('SELECT id,area_key,COALESCE(parent_key,"") AS parent_key,is_superblock FROM offer_structure_rules ORDER BY id')->fetchAll() ?: [];
        $validParents=[];
        foreach($rows as $row){
            if((int)($row['is_superblock'] ?? 0)===1){
                $validParents[(string)($row['area_key'] ?? '')]=true;
            }
        }
    
        $detach=$pdo->prepare('UPDATE offer_structure_rules SET parent_key=NULL,updated_at=NOW() WHERE id=:id');
        foreach($rows as $row){
            $parentKey=(string)($row['parent_key'] ?? '');
            if($parentKey===''){continue;}
            $areaKey=(string)($row['area_key'] ?? '');
            $isInvalid=$parentKey===$areaKey
                || (int)($row['is_superblock'] ?? 0)===1
                || !isset($validParents[$parentKey]);
            if($isInvalid){
                $detach->execute([':id'=>(int)$row['id']]);
            }
        }
    }
    
    public static function rulesNormalizeHierarchy(PDO $pdo): void {
        self::rulesSanitizeHierarchy($pdo);
        self::rulesNormalizeOrder($pdo,'');
        $parentKeys=$pdo->query('SELECT DISTINCT parent_key FROM offer_structure_rules WHERE COALESCE(parent_key,"")<>"" ORDER BY parent_key')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($parentKeys as $parentKey) {
            self::rulesNormalizeOrder($pdo,(string)$parentKey);
        }
    }
    
    public static function rulesResetDefaults(PDO $pdo): void {
        self::rulesSchemaEnsure($pdo);
        $stmt = $pdo->prepare('UPDATE offer_structure_rules SET label=:label,parent_key=:parent_key,sort_order=:sort_order,numbering_enabled=:numbering_enabled,is_superblock=:is_superblock,is_active=:is_active,updated_at=NOW() WHERE area_key=:area_key');
        foreach (self::defaultRules() as $rule) {
            $stmt->execute([
                ':area_key'=>$rule['area_key'],
                ':label'=>$rule['label'],
                ':parent_key'=>$rule['parent_key'] !== '' ? $rule['parent_key'] : null,
                ':sort_order'=>(int)$rule['sort_order'],
                ':numbering_enabled'=>(int)$rule['numbering_enabled'],
                ':is_superblock'=>(int)$rule['is_superblock'],
                ':is_active'=>(int)$rule['is_active'],
            ]);
        }
        self::rulesNormalizeHierarchy($pdo);
        self::rules(true);
    }
    
    public static function superblockDefinitions(): array {
        return (new OfferStructureLayout(self::rules()))->superblockDefinitions();
    }

    public static function isSuperblockArea(string $area): bool {
        return (new OfferStructureLayout(self::rules()))->isSuperblockArea($area);
    }

    public static function superblockAreaForChild(string $childArea): string {
        // Fachlich verbindliche Hierarchie. Diese Zuordnung darf nicht durch alte oder
        // administrativ veränderte Strukturregeln erweitert werden, weil sonst z. B.
        // Mehrkosten/Zuschläge irrtümlich im Logistik-Überbaustein landen.
        static $parents = [
            'road_destination' => 'logistics_container',
            'road_freight' => 'logistics_container',
            'road_transit' => 'logistics_container',
            'road_additional' => 'logistics_container',
            'road_surcharge' => 'logistics_container',
            'warehouse_logistics' => 'logistics_container',
            'intermodal_delivery' => 'logistics_container',
            'rail' => 'logistics_container',
            'sea' => 'logistics_container',
            'special_transport' => 'logistics_container',
            'air' => 'logistics_container',
            'logistics_payment_terms' => 'logistics_container',
            'contact_company' => 'contact_container',
            'contact_persons' => 'contact_container',
            'contact_booking' => 'contact_container',
            'contact_acceptance' => 'contact_container',
        ];
        return $parents[$childArea] ?? '';
    }
    
    public static function superblockLabel(string $area): string {
        $def = self::superblockDefinitions()[$area] ?? null;
        return is_array($def) ? (string)($def['label'] ?? $area) : $area;
    }
    
    public static function superblockChildLabel(string $parentArea, string $childArea): string {
        $def = self::superblockDefinitions()[$parentArea] ?? [];
        $labels = $def['default_child_labels'] ?? [];
        return (string)($labels[$childArea] ?? self::childAreaLabel($childArea));
    }
    
    public static function findSuperblock(array $blocks, string $parentArea): ?array {
        foreach ($blocks as $block) {
            if (self::area($block) === $parentArea) {
                return $block;
            }
        }
        return null;
    }
    
    public static function adminNumberMapForSuperblock(array $blocks, string $parentArea, ?OfferStructureLayout $layout = null): array {
        $map = [];
    
        foreach (($layout !== null ? $layout->units($blocks) : self::units($blocks)) as $unit) {
            $parent = (array)($unit['parent'] ?? []);
            if (($layout !== null ? $layout->area($parent) : self::area($parent)) !== $parentArea) { continue; }
    
            $parentNumber = trim((string)($parent['display_number'] ?? ''));
            if ($parentNumber === '') {
                $parentNumber = trim((string)($parent['default_display_number'] ?? $parent['library_default_display_number'] ?? ''));
            }
            if ($parentNumber === '') { continue; }
    
            $sectionNo = 1;
            foreach ((array)($unit['children'] ?? []) as $child) {
                $id = (int)($child['id'] ?? 0);
                if ($id <= 0) { continue; }
                $number = $parentNumber.'.'.$sectionNo;
                $map[$id] = [
                    'parent_number' => $parentNumber,
                    'section_number' => $number,
                    'number' => $number,
                    'label' => $layout !== null
                        ? (string)($layout->rule($layout->area($child))['label'] ?? $layout->area($child))
                        : self::superblockChildLabel($parentArea, self::area($child)),
                ];
                $sectionNo++;
            }
        }
    
        return $map;
    }
    
    public static function area(array $block): string {
        return (new OfferStructureLayout(self::rules()))->area($block);
    }

    public static function areaWeight(string $area): int {
        return (new OfferStructureLayout(self::rules()))->areaWeight($area);
    }

    public static function childAreaLabel(string $area): string {
        return (string)(self::rule($area)['label'] ?? $area);
    }
    
    public static function parentAreaForChild(string $area): string {
        return (new OfferStructureLayout(self::rules()))->parentAreaForChild($area);
    }

    public static function effectiveRank(array $block): int {
        $manual = $block['structure_manual_order'] ?? null;
        if ($manual !== null && $manual !== '' && (int)$manual > 0) { return (int)$manual; }
        return (int)($block['document_sort_order'] ?? $block['sort_order'] ?? 999999);
    }
    
    public static function sortBlocks(array $blocks): array {
        return (new OfferStructureLayout(self::rules()))->sortBlocks($blocks);
    }

    public static function childRequiresExplicitParent(array $block): bool {
        // Hook fuer Bausteine, die nie per Positionslogik einem Ueberbaustein
        // zugeordnet werden duerfen. Tagespreis-Bausteine zaehlen nicht dazu:
        // vorhandene Instanzen werden automatisch unter Logistik eingeordnet,
        // fehlende Instanzen werden durch diese Strukturreparatur nicht erzeugt.
        return false;
    }
    
    public static function fetchBlocks(PDO $pdo, int $offerId): array {
        self::schemaEnsure($pdo);
        $stmt = $pdo->prepare('SELECT
                obi.*,
                obi.document_sort_order, obi.sort_order,
                obi.structure_area, obi.structure_parent_id, obi.structure_manual_order,
                COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS group_code,
                COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS resolved_group_code,
                ob.code AS library_code, ob.code AS block_code, ob.structure_area_key AS library_structure_area_key, ob.default_display_number AS library_default_display_number,
                ob.default_data_json AS library_default_data_json, ob.default_text_align, ob.config_json, ob.block_type, ob.name AS library_name
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
            WHERE obi.offer_id=:offer_id AND obi.is_enabled=1');
        $stmt->execute([':offer_id'=>$offerId]);
        return $stmt->fetchAll() ?: [];
    }
    
    public static function units(array $blocks): array {
        return (new OfferStructureLayout(self::rules()))->units($blocks);
    }

    public static function removeChildrenFromOtherGroupSelections(PDO $pdo, int $offerId, int $currentParentId, string $parentArea, array $selectedChildIds): void {
        $selected = [];
        foreach ($selectedChildIds as $id) {
            $id = (int)$id;
            if ($id > 0) { $selected[$id] = true; }
        }
        if (!$selected) { return; }
    
        $blocks = self::fetchBlocks($pdo, $offerId);
        $update = $pdo->prepare('UPDATE offer_block_instances SET data_json=:data_json, updated_at=NOW() WHERE offer_id=:offer_id AND id=:id');
    
        foreach ($blocks as $parent) {
            $parentId = (int)($parent['id'] ?? 0);
            if ($parentId <= 0 || $parentId === $currentParentId || OfferServiceGroupPolicy::isGroup($parent)) { continue; }
            if (self::area($parent) !== $parentArea) { continue; }
    
            $field = $parentArea === 'logistics_container' ? 'logistics_child_ids' : 'contact_child_ids';
            $touchedField = $field.'_touched';
            $raw = [];
            if (!empty($parent['data_json'])) {
                $decoded = json_decode((string)$parent['data_json'], true);
                if (is_array($decoded)) { $raw = $decoded; }
            }
            $ids = is_array($raw[$field] ?? null) ? $raw[$field] : [];
            $filtered = [];
            $changed = false;
            foreach ($ids as $id) {
                $id = (int)$id;
                if ($id > 0 && isset($selected[$id])) { $changed = true; continue; }
                if ($id > 0) { $filtered[$id] = true; }
            }
            if (!$changed) { continue; }
            $raw[$field] = array_keys($filtered);
            $raw[$touchedField] = true;
            $update->execute([
                ':data_json'=>json_encode($raw, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ':offer_id'=>$offerId,
                ':id'=>$parentId,
            ]);
        }
    }
    
    public static function syncSelectedChildren(PDO $pdo, int $offerId, int $parentId, string $parentArea, array $selectedChildIds): void {
        if (\App\Core\DatabaseSchema::hasColumn($pdo,'offer_block_instances','service_group_kind')) {
            $guard=$pdo->prepare('SELECT service_group_kind FROM offer_block_instances WHERE offer_id=? AND id=?');$guard->execute([$offerId,$parentId]);
            if (trim((string)$guard->fetchColumn())!=='') return; // Old open forms must not overwrite explicit memberships.
        }
        if ($offerId <= 0 || $parentId <= 0) { return; }
        self::schemaEnsure($pdo);
    
        $selected = [];
        foreach ($selectedChildIds as $id) {
            $id = (int)$id;
            if ($id > 0 && $id !== $parentId) { $selected[$id] = true; }
        }
    
        // Eine Auswahl in diesem Überbaustein ist verbindlich: dieselben Children
        // werden aus gespeicherten Legacy-Auswahlen anderer Überbausteine entfernt.
        self::removeChildrenFromOtherGroupSelections($pdo, $offerId, $parentId, $parentArea, array_keys($selected));
    
        // Bisher diesem Überbaustein zugeordnete, nun abgewählte Kinder lösen.
        $detach = $pdo->prepare('UPDATE offer_block_instances SET structure_parent_id=NULL, updated_at=NOW() WHERE offer_id=:offer_id AND structure_parent_id=:parent_id');
        $detach->execute([':offer_id'=>$offerId, ':parent_id'=>$parentId]);
    
        if (!$selected) { return; }
    
        $blocks = self::fetchBlocks($pdo, $offerId);
        $byId = [];
        foreach ($blocks as $block) { $byId[(int)($block['id'] ?? 0)] = $block; }
    
        $update = $pdo->prepare('UPDATE offer_block_instances SET structure_area=:area, structure_parent_id=:parent_id, updated_at=NOW() WHERE offer_id=:offer_id AND id=:id');
        foreach (array_keys($selected) as $childId) {
            $child = $byId[$childId] ?? null;
            if (!$child || (int)($child['service_group_id']??0)>0) { continue; }
            $area = self::area($child);
            if (self::parentAreaForChild($area) !== $parentArea) { continue; }
            $update->execute([':area'=>$area, ':parent_id'=>$parentId, ':offer_id'=>$offerId, ':id'=>$childId]);
        }
    }
    
    public static function applyAuto(PDO $pdo, int $offerId, bool $resetManualRanks = false): void {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return; }
        self::schemaEnsure($pdo);
    
        $blocks = self::fetchBlocks($pdo, $offerId);
        if (!$blocks) { return; }
        // Explicit service memberships and document order are rendered without repairing stored content.
        if (OfferServiceGroupLayout::hasGroups($blocks)) { return; }
    
        /*
         * v1063: Kanonische Parent-Reparatur für Lagerlogistik.
         * Historische/fehlerhaft angelegte Instanzen können trotz korrekter
         * structure_area_key-Zuordnung ohne structure_parent_id gespeichert sein.
         * Dann erscheinen sie in der Angebotsübersicht vor dem Logistik-Überbaustein
         * und ohne Nummer. Vor dem allgemeinen Strukturaufbau wird deshalb die
         * konkrete Parent-Instanz aus den vorhandenen logistics_container-Blöcken
         * ermittelt und dauerhaft gespeichert.
         */
        $logisticsParents = [];
        foreach ($blocks as $candidate) {
            if (self::area($candidate) === 'logistics_container') {
                $logisticsParents[] = $candidate;
            }
        }
        if ($logisticsParents) {
            $repair = $pdo->prepare('UPDATE offer_block_instances SET structure_area=:area, structure_parent_id=:parent_id, group_code=:group_code, updated_at=NOW() WHERE offer_id=:offer_id AND id=:id');
            foreach ($blocks as &$candidate) {
                if (self::area($candidate) !== 'warehouse_logistics') { continue; }
    
                $currentParentId = (int)($candidate['structure_parent_id'] ?? 0);
                $validParent = false;
                foreach ($logisticsParents as $parentCandidate) {
                    if ((int)($parentCandidate['id'] ?? 0) === $currentParentId) {
                        $validParent = true;
                        break;
                    }
                }
                if ($validParent) { continue; }
    
                $childPos = (int)($candidate['structure_manual_order'] ?? $candidate['document_sort_order'] ?? $candidate['sort_order'] ?? $candidate['id'] ?? 0);
                $chosenParent = null;
                $bestBefore = PHP_INT_MIN;
                foreach ($logisticsParents as $parentCandidate) {
                    $parentPos = (int)($parentCandidate['structure_manual_order'] ?? $parentCandidate['document_sort_order'] ?? $parentCandidate['sort_order'] ?? $parentCandidate['id'] ?? 0);
                    if ($parentPos <= $childPos && $parentPos >= $bestBefore) {
                        $bestBefore = $parentPos;
                        $chosenParent = $parentCandidate;
                    }
                }
                if ($chosenParent === null) {
                    $bestAfter = PHP_INT_MAX;
                    foreach ($logisticsParents as $parentCandidate) {
                        $parentPos = (int)($parentCandidate['structure_manual_order'] ?? $parentCandidate['document_sort_order'] ?? $parentCandidate['sort_order'] ?? $parentCandidate['id'] ?? 0);
                        if ($parentPos >= $childPos && $parentPos < $bestAfter) {
                            $bestAfter = $parentPos;
                            $chosenParent = $parentCandidate;
                        }
                    }
                }
                if ($chosenParent === null) { $chosenParent = $logisticsParents[0]; }
    
                $parentId = (int)($chosenParent['id'] ?? 0);
                if ($parentId <= 0) { continue; }
                $canonicalGroup = trim((string)($candidate['resolved_group_code'] ?? ''));
                if ($canonicalGroup === '' || $canonicalGroup === 'cover') { $canonicalGroup = 'logistics_services'; }
                $repair->execute([
                    ':area'=>'warehouse_logistics',
                    ':parent_id'=>$parentId,
                    ':group_code'=>$canonicalGroup,
                    ':offer_id'=>$offerId,
                    ':id'=>(int)$candidate['id'],
                ]);
                $candidate['structure_area'] = 'warehouse_logistics';
                $candidate['structure_parent_id'] = $parentId;
                $candidate['group_code'] = $canonicalGroup;
                $candidate['resolved_group_code'] = $canonicalGroup;
            }
            unset($candidate);
        }
    
        $units = self::units($blocks);
    
        // Sicherheitsnetz: Jeder aktive Baustein muss genau einmal in der linearen Struktur vorkommen.
        // So bleiben keine alten display_number-Werte stehen, die Doppelnummern oder Lücken erzeugen.
        $seen = [];
        foreach ($units as $unit) {
            $pid = (int)($unit['parent']['id'] ?? 0);
            if ($pid > 0) { $seen[$pid] = true; }
            foreach ((array)($unit['children'] ?? []) as $child) {
                $cid = (int)($child['id'] ?? 0);
                if ($cid > 0) { $seen[$cid] = true; }
            }
        }
        foreach (self::sortBlocks($blocks) as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id > 0 && !isset($seen[$id])) {
                // Zusatzleistungen dürfen fachlich niemals als eigener Hauptpunkt
                // erscheinen. Ohne sichtbaren Logistik-Überbaustein bleiben sie
                // unnummeriert, bis sie einer Logistikleistung zugeordnet werden.
                if (self::area($block) === 'road_additional') {
                    $seen[$id] = true;
                    continue;
                }
                $units[] = ['parent'=>$block, 'children'=>[], 'area'=>self::area($block)];
                $seen[$id] = true;
            }
        }
    
        // Die unter /system/settings/offer-structure gepflegte Strukturnummer ist
        // zugleich die sichtbare Bausteinnummer im Angebot. So bleiben bewusst
        // gesetzte Lücken (z. B. 510 und 530 ohne 520) auch im Angebot erhalten.
        $numbers = [];
        $parentsForChildren = [];
        foreach ($units as $unit) {
            $parent = (array)($unit['parent'] ?? []);
            $parentId = (int)($parent['id'] ?? 0);
            if ($parentId <= 0) { continue; }
            $area = self::area($parent);
            if ($area === 'front' || \App\Services\OfferBlockNumberingService::isUnnumbered($parent)) {
                $numbers[$parentId] = '';
                continue;
            }
            $numbers[$parentId] = self::numberForArea($area);
            foreach ((array)($unit['children'] ?? []) as $child) {
                $childId = (int)($child['id'] ?? 0);
                if ($childId <= 0) { continue; }
                $childArea = self::area($child);
                $numbers[$childId] = \App\Services\OfferBlockNumberingService::isUnnumbered($child)
                    ? ''
                    : self::numberForArea($childArea);
                $parentsForChildren[$childId] = $parentId;
            }
        }
    
        $hasDisplayNumber = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'display_number');
        $hasDocumentSort = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'document_sort_order');
        $hasSortOrder = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'sort_order');
        $hasGroupCode = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'group_code');
    
        $pdo->beginTransaction();
        try {
            // Alte Nummern zuerst löschen. Dadurch können niemals Restnummern wie doppelte 3 oder Sprung auf 12 bleiben.
            if ($hasDisplayNumber) {
                $pdo->prepare('UPDATE offer_block_instances SET display_number="" WHERE offer_id=:offer_id AND is_enabled=1')
                    ->execute([':offer_id'=>$offerId]);
            }
    
            $position = 1;
            foreach ($units as $unit) {
                $parentId = (int)($unit['parent']['id'] ?? 0);
                $entries = [['row'=>(array)$unit['parent'], 'parent_id'=>null]];
                foreach ((array)($unit['children'] ?? []) as $child) {
                    $entries[] = ['row'=>(array)$child, 'parent_id'=>$parentId > 0 ? $parentId : null];
                }
                foreach ($entries as $entry) {
                    $block = $entry['row'];
                    $id = (int)($block['id'] ?? 0);
                    if ($id <= 0) { continue; }
                    $set = ['updated_at=NOW()', 'structure_area=:structure_area', 'structure_parent_id=:structure_parent_id'];
                    $params = [
                        ':id'=>$id, ':offer_id'=>$offerId,
                        ':structure_area'=>self::area($block),
                        ':structure_parent_id'=>$entry['parent_id'],
                    ];
                    if ($resetManualRanks) {
                        $set[]='structure_manual_order=NULL';
                    } else {
                        $set[]='structure_manual_order=:structure_manual_order';
                        $params[':structure_manual_order']=$position*10;
                    }
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'updated_by')) { $set[]='updated_by=:uid'; $params[':uid']=current_user_id(); }
                    if ($hasGroupCode) { $set[]='group_code=:group_code'; $params[':group_code']=trim((string)($block['resolved_group_code'] ?? $block['group_code'] ?? '')) ?: null; }
                    if ($hasDisplayNumber) { $set[]='display_number=:display_number'; $params[':display_number']=(string)($numbers[$id] ?? ''); }
                    if ($hasDocumentSort) { $set[]='document_sort_order=:document_sort_order'; $params[':document_sort_order']=$position*10; }
                    if ($hasSortOrder) { $set[]='sort_order=:sort_order'; $params[':sort_order']=$position*10; }
                    $pdo->prepare('UPDATE offer_block_instances SET '.implode(', ', $set).' WHERE id=:id AND offer_id=:offer_id')->execute($params);
                    $position++;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
    
    public static function moveBlock(PDO $pdo, int $offerId, int $blockId, string $direction): bool {
        if ($offerId <= 0 || $blockId <= 0 || !in_array($direction, ['up','down'], true)) { return false; }
    
        // Vor der Bewegung ausschließlich ungültige Alt-Zuordnungen bereinigen. Die
        // kanonische Struktur lässt Mehrkosten/Zuschläge als eigenständige Haupt-Units stehen.
        // Danach wird genau die sichtbare Reihenfolge bewegt und gespeichert.
        self::applyAuto($pdo, $offerId, false);
        $blocks = self::fetchBlocks($pdo, $offerId);
        // The old arrows continue to order offer-wide / unassigned legacy blocks only.
        $blocks=array_values(array_filter($blocks,fn($b)=>!OfferServiceGroupPolicy::isGroup($b)&&(int)($b['service_group_id']??0)===0));
        $units = self::units($blocks);
        if (!$units) { return false; }
    
        $unitIndex = null;
        $childIndex = null;
        foreach ($units as $idx => $unit) {
            if ((int)(($unit['parent']['id'] ?? 0)) === $blockId) {
                $unitIndex = $idx;
                break;
            }
            foreach ((array)($unit['children'] ?? []) as $cidx => $child) {
                if ((int)($child['id'] ?? 0) === $blockId) {
                    $unitIndex = $idx;
                    $childIndex = $cidx;
                    break 2;
                }
            }
        }
        if ($unitIndex === null) { return false; }
    
        if ($childIndex !== null) {
            // Subbausteine ausschließlich innerhalb ihres Überbausteins verschieben.
            $children = array_values((array)($units[$unitIndex]['children'] ?? []));
            $swapIndex = $direction === 'up' ? $childIndex - 1 : $childIndex + 1;
            if (!isset($children[$swapIndex])) { return false; }
            [$children[$childIndex], $children[$swapIndex]] = [$children[$swapIndex], $children[$childIndex]];
            $units[$unitIndex]['children'] = $children;
        } else {
            // Überbausteine werden als komplette Einheit inklusive Children verschoben.
            $swapIndex = $direction === 'up' ? $unitIndex - 1 : $unitIndex + 1;
            if (!isset($units[$swapIndex])) { return false; }
            $currentArea = self::area($units[$unitIndex]['parent'] ?? []);
            $swapArea = self::area($units[$swapIndex]['parent'] ?? []);
            if ($currentArea === 'front' || $swapArea === 'front') { return false; }
            [$units[$unitIndex], $units[$swapIndex]] = [$units[$swapIndex], $units[$unitIndex]];
        }
    
        $pdo->beginTransaction();
        try {
            $set = ['structure_manual_order=:manual_order', 'structure_parent_id=:parent_id', 'updated_at=NOW()'];
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'document_sort_order')) { $set[] = 'document_sort_order=:doc_order'; }
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'sort_order')) { $set[] = 'sort_order=:sort_order'; }
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'updated_by')) { $set[] = 'updated_by=:uid'; }
            $upd = $pdo->prepare('UPDATE offer_block_instances SET '.implode(', ', $set).' WHERE offer_id=:offer_id AND id=:id');
            $pos = 10;
            foreach ($units as $unit) {
                $parentId = (int)(($unit['parent']['id'] ?? 0));
                $rows = array_merge([['row'=>$unit['parent'], 'parent_id'=>null]], array_map(static fn(array $c): array => ['row'=>$c, 'parent_id'=>$parentId], (array)($unit['children'] ?? [])));
                foreach ($rows as $entry) {
                    $id = (int)($entry['row']['id'] ?? 0);
                    if ($id <= 0) { continue; }
                    $params = [
                        ':manual_order'=>$pos,
                        ':parent_id'=>$entry['parent_id'],
                        ':offer_id'=>$offerId,
                        ':id'=>$id,
                    ];
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'document_sort_order')) { $params[':doc_order'] = $pos; }
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'sort_order')) { $params[':sort_order'] = $pos; }
                    if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'updated_by')) { $params[':uid'] = current_user_id(); }
                    $upd->execute($params);
                    $pos += 10;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    
        self::applyAuto($pdo, $offerId, false);
        return true;
    }
    
    public static function detectProfiles(array $blocks, ?OfferStructureLayout $layout = null): array {
        $profiles = ['general'=>true];
        foreach ($blocks as $block) {
            $area = $layout !== null ? $layout->area($block) : self::area($block);
            $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? $block['library_code'] ?? '')));
            $editor = strtolower(trim((string)(\App\Services\OfferBlockDataService::config($block)['editor'] ?? '')));
    
            if (str_starts_with($area, 'road_')) { $profiles['road'] = true; }
            if ($area === 'road_freight') { $profiles['road_freight'] = true; }
    
            // v1077: Stückgut ist kein Synonym für jeden Straßen-/Frachtbaustein.
            // Ansprechpartner aus dem Bereich Stückgut dürfen nur erscheinen, wenn
            // das Angebot tatsächlich einen ausdrücklich als Stückgut klassifizierten
            // Baustein enthält. Generische Destinationen, Laufzeiten, Spot-Fracht oder
            // Zusatzleistungen aktivieren daher nicht automatisch das Stückgut-Profil.
            $profileBlob = mb_strtolower(implode(' ', array_map('strval', [
                $area,
                $code,
                $block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '',
                $block['sector_code'] ?? $block['library_sector_code'] ?? '',
                $block['name'] ?? $block['library_name'] ?? $block['title'] ?? '',
            ])), 'UTF-8');
            if (
                str_contains($profileBlob, 'stückgut')
                || str_contains($profileBlob, 'stueckgut')
                || str_contains($profileBlob, 'piece goods')
                || str_contains($profileBlob, 'groupage')
                || str_contains($profileBlob, 'sammelgut')
            ) {
                $profiles['piece_goods'] = true;
                $profiles['stueckgut'] = true;
            }
            if ($area === 'rail') { $profiles['rail'] = true; }
            if ($area === 'sea') { $profiles['sea'] = true; }
            if ($area === 'air') { $profiles['air'] = true; }
    
            // v1076: Lagerlogistik ist ein eigener fachlicher Angebotsbereich.
            // Die Erkennung erfolgt nicht nur über structure_area, sondern zusätzlich
            // über den kanonischen Bausteincode und den Spezialeditor. Dadurch werden
            // auch ältere Angebotsinstanzen sicher erkannt.
            if (
                in_array($area, ['warehouse_logistics', 'warehouse'], true)
                || in_array($code, ['warehouse.logistics', 'warehouse_logistics'], true)
                || $editor === 'warehouse_logistics'
            ) {
                $profiles['warehouse'] = true;
                $profiles['warehouse_logistics'] = true;
            }
    
            // v1277: Tagespreise/Spot-Angebote sind ein eigener Kontaktkontext.
            // Damit kann eine eigene allgemeine Kontaktadresse für Auftragsbuchungen
            // Tagespreise gepflegt und im Auftragskontakt-Baustein nur bei passenden
            // Angeboten ausgegeben werden.
            if (
                in_array($area, ['freight_spot', 'spot', 'spot_rates'], true)
                || in_array($code, ['freight.spot', 'freight_costs.spot'], true)
                || in_array($editor, ['freight_spot', 'spot_freight', 'spot'], true)
                || str_contains($profileBlob, 'tagespreis')
                || str_contains($profileBlob, 'spot')
            ) {
                $profiles['freight_spot'] = true;
                $profiles['spot_rates'] = true;
                $profiles['road_freight'] = true;
            }
        }
        return $profiles;
    }
    
    public static function profilesForOffer(PDO $pdo, int $offerId): array {
        if ($offerId <= 0) { return ['general'=>true]; }
    
        try {
            if (true) {
                self::applyAuto($pdo, $offerId, false);
            }
    
            $blocks = true ? self::fetchBlocks($pdo, $offerId) : [];
            if (!$blocks && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) {
                $stmt = $pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=:offer_id AND is_enabled=1 ORDER BY COALESCE(document_sort_order, sort_order, id), id');
                $stmt->execute([':offer_id'=>$offerId]);
                $blocks = $stmt->fetchAll() ?: [];
            }
    
            if (true) {
                return self::detectProfiles($blocks);
            }
        } catch (Throwable $e) {
            error_log('offer_structure_profiles_for_offer failed: '.$e->getMessage());
        }
    
        return ['general'=>true];
    }
    
    /** Shared warehouse keywords for area/department labels (contact filter, booking fallback). */
    public const WAREHOUSE_LABEL_MARKERS = ['lagerlogistik','lager','warehouse','kontraktlogistik'];

    public static function isWarehouseLabel(string $label): bool {
        $label = mb_strtolower(trim($label), 'UTF-8');
        if ($label === '') { return false; }
        foreach (self::WAREHOUSE_LABEL_MARKERS as $marker) {
            if (str_contains($label, $marker)) { return true; }
        }
        return false;
    }

    public static function contactMatchesProfiles(array $row, array $profiles): bool {
        $areaBlob = mb_strtolower(trim((string)($row['area_name'] ?? '')), 'UTF-8');
        $fullBlob = mb_strtolower(implode(' ', array_map('strval', [
            $row['area_name'] ?? '',
            $row['department_name'] ?? '',
            $row['role_title'] ?? '',
            $row['contact_role_name'] ?? '',
            $row['profile_key'] ?? '',
            $row['sector_key'] ?? '',
            $row['sector'] ?? '',
            $row['department'] ?? '',
        ])), 'UTF-8');
    
        if ($fullBlob === '') { return true; }
    
        $containsAny = static function(string $haystack, array $needles): bool {
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($haystack, $needle)) { return true; }
            }
            return false;
        };
    
        $markers = [
            'warehouse' => self::WAREHOUSE_LABEL_MARKERS,
            'piece_goods' => ['stückgut','stueckgut','piece goods','groupage','sammelgut'],
            'rail' => ['schiene','rail'],
            'sea' => ['seefracht','see','sea','schiff'],
            'air' => ['luftfracht','luft','air','flug'],
            'road' => ['straße','strasse','road'],
            'spot_rates' => ['tagespreise','tagespreis','spot','spotpreis','spotpreise','freight spot'],
            'general' => ['allgemein','zentrale','geschäftsführung','geschaeftsfuehrung','office management'],
        ];
    
        // v1079: Die explizite Bereichszuordnung (area_name / area_id-Bezug) ist
        // maßgeblich. Rollenbezeichnungen wie „Disposition Nahverkehr“ dürfen einen
        // Kontakt aus dem Bereich STÜCKGUT niemals als allgemeinen Straßenkontakt
        // qualifizieren. Erst wenn keine Bereichszuordnung vorhanden ist, wird der
        // vollständige Text als Legacy-Fallback ausgewertet.
        $classificationSource = $areaBlob !== '' ? $areaBlob : $fullBlob;
    
        if ($containsAny($classificationSource, $markers['warehouse'])) {
            return !empty($profiles['warehouse']) || !empty($profiles['warehouse_logistics']);
        }
        if ($containsAny($classificationSource, $markers['piece_goods'])) {
            return !empty($profiles['piece_goods']) || !empty($profiles['stueckgut']);
        }
        if ($containsAny($classificationSource, $markers['rail'])) {
            return !empty($profiles['rail']);
        }
        if ($containsAny($classificationSource, $markers['sea'])) {
            return !empty($profiles['sea']);
        }
        if ($containsAny($classificationSource, $markers['air'])) {
            return !empty($profiles['air']);
        }
        if ($containsAny($classificationSource, $markers['spot_rates'])) {
            return !empty($profiles['freight_spot']) || !empty($profiles['spot_rates']);
        }
        if ($containsAny($classificationSource, $markers['road'])) {
            return !empty($profiles['road']) || !empty($profiles['road_freight']);
        }
        if ($containsAny($classificationSource, $markers['general'])) {
            return true;
        }
    
        // Kontakte ohne eindeutige Fachbereichszuordnung bleiben als Legacy-/Zentral-
        // Kontakte sichtbar. Sobald eine spezifische Bereichsbezeichnung vorhanden ist,
        // wird dagegen strikt gefiltert.
        return $areaBlob === '';
    }
    
    public static function groupIsAlternativeOptional(string $groupCode, array $presentGroups, array $profiles): bool {
        $groupCode = strtolower(trim($groupCode));
        if ($groupCode === '') { return false; }
    
        $freightGroups = ['freight_costs','freight','freight_table','frachtkosten','freight_spot','spot','frachtkosten_spot'];
        if (in_array($groupCode, $freightGroups, true)) {
            foreach ($freightGroups as $g) { if (!empty($presentGroups[$g])) { return true; } }
            return empty($profiles['road_freight']);
        }
        if (str_contains($groupCode, 'rail') || str_contains($groupCode, 'schiene')) { return empty($profiles['rail']); }
        if (str_contains($groupCode, 'sea') || str_contains($groupCode, 'ship') || str_contains($groupCode, 'schiff')) { return empty($profiles['sea']); }
        if (str_contains($groupCode, 'air') || str_contains($groupCode, 'flug')) { return empty($profiles['air']); }
        return false;
    }
    
    public static function nextBlockId(PDO $pdo, int $offerId, int $currentBlockId): int {
        return self::adjacentBlockId($pdo, $offerId, $currentBlockId, 1);
    }

    public static function previousBlockId(PDO $pdo, int $offerId, int $currentBlockId): int {
        return self::adjacentBlockId($pdo, $offerId, $currentBlockId, -1);
    }

    private static function adjacentBlockId(PDO $pdo, int $offerId, int $currentBlockId, int $direction): int {
        if ($offerId <= 0 || $currentBlockId <= 0) { return 0; }
    
        try {
            self::applyAuto($pdo, $offerId, false);
        } catch (Throwable $e) {
            error_log('offer_structure_next_block_id apply failed: '.$e->getMessage());
        }
    
        $blocks = [];
        try {
            $blocks = self::fetchBlocks($pdo, $offerId);
        } catch (Throwable $e) {
            error_log('offer_structure_next_block_id fetch failed: '.$e->getMessage());
        }
    
        $orderedIds = [];
    
        if ($blocks) {
            try {
                $units = self::units($blocks);
                foreach ($units as $unit) {
                    if (!empty($unit['parent']['id'])) { $orderedIds[] = (int)$unit['parent']['id']; }
                    foreach ((array)($unit['children'] ?? []) as $child) {
                        if (!empty($child['id'])) { $orderedIds[] = (int)$child['id']; }
                    }
                }
            } catch (Throwable $e) {
                error_log('offer_structure_next_block_id units failed: '.$e->getMessage());
            }
        }
    
        if (!$orderedIds && $blocks) {
            try {
                foreach (self::sortBlocks($blocks) as $block) {
                    if (!empty($block['id'])) { $orderedIds[] = (int)$block['id']; }
                }
            } catch (Throwable $e) {
                error_log('offer_structure_next_block_id sort failed: '.$e->getMessage());
            }
        }
    
        if (!$orderedIds) {
            $stmt = $pdo->prepare('SELECT id FROM offer_block_instances
                WHERE offer_id=:offer_id AND is_enabled=1
                ORDER BY COALESCE(document_sort_order, sort_order, id), id');
            $stmt->execute([':offer_id'=>$offerId]);
            $orderedIds = array_map('intval', array_column($stmt->fetchAll() ?: [], 'id'));
        }
    
        $orderedIds = array_values(array_unique(array_filter($orderedIds, static fn(int $id): bool => $id > 0)));
        $idx = array_search($currentBlockId, $orderedIds, true);
        if ($idx === false) { return 0; }
    
        for ($i = $idx + $direction; $i >= 0 && $i < count($orderedIds); $i += $direction) {
            $nextId = (int)$orderedIds[$i];
            if ($nextId > 0 && $nextId !== $currentBlockId) { return $nextId; }
        }
    
        return 0;
    }
    
    public static function mappingSchemaEnsure(PDO $pdo): void {
        try {
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) { return; }
            if (!\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'structure_area_key')) {
                $pdo->exec("ALTER TABLE offer_blocks ADD COLUMN structure_area_key VARCHAR(80) NULL AFTER group_code");
            }
        } catch (Throwable $e) {
            error_log('offer block structure mapping schema ensure failed: '.$e->getMessage());
        }
    }
}
