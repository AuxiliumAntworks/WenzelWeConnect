<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;

/** FTL input with terminal assignments only: no connection lookup or external routing. */
final class IntermodalQuickEntryService
{
    public static function terminals(PDO $pdo): array
    {
        return $pdo->query('SELECT id,name,street,zip,city,country_code FROM offer_intermodal_terminals WHERE is_active=1 ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function relations(array $data): array
    {
        if (isset($data['ftl_relations']) && is_array($data['ftl_relations'])) { return $data['ftl_relations']; }
        $ftl=IntermodalFtlService::fields($data);
        return [$ftl+[
            'sender_stops'=>IntermodalFtlService::roadStops($data,'pickup'),
            'recipient_stops'=>IntermodalFtlService::roadStops($data,'delivery'),
            'from_terminal_id'=>(int)($data['stops']['road_to_rail']['terminal_id'] ?? 0),
            'to_terminal_id'=>(int)($data['stops']['rail_to_road']['terminal_id'] ?? 0),
            'from_terminal'=>$data['stops']['road_to_rail'] ?? [],'to_terminal'=>$data['stops']['rail_to_road'] ?? [],
        ]];
    }

    public static function formData(array $data, array $post): array
    {
        $raw=$post['spot_request_ftl_relations'] ?? [];
        $relations=[];
        $variant=IntermodalRelationData::variantFromPost($post,$data);
        foreach (array_slice(is_array($raw)?$raw:[],0,51) as $row) {
            if (!is_array($row)) { continue; }
            $relation=[];
            foreach (['quantity','trailer','loading_type','loading_type_other','description','price','adr','b2c','aviso','pallet_exchange','from_terminal_id','to_terminal_id'] as $key) {
                $relation[$key]=is_scalar($row[$key] ?? null)?mb_substr(trim((string)$row[$key]),0,1000):'';
            }
            foreach (['sender','recipient'] as $side) {
                $stops=is_array($row[$side.'_stops'] ?? null)?$row[$side.'_stops']:[];
                // Neutral: Terminal zu Terminal, Vor- und Nachlauf entfallen vollständig.
                $relation[$side.'_stops']=$variant==='neutral' ? [] : SpotPriceRequestService::relationStops([$side.'_stops'=>array_slice($stops,0,51)],$side,true);
            }
            $relations[]=$relation+IntermodalRelationData::fromPost($row);
        }
        $data['ftl_relations']=$relations;
        $data['entry_mode']='ftl_terminals';
        $data['variant']=$variant;
        // Ausgabe im PDF (Nutzerauftrag 26.11.2026); ohne Formularfeld bleibt der gespeicherte Wert.
        $data['pdf_layout']=IntermodalRelationData::pdfLayoutFromPost($post,$data);
        // „Mögliche Relationen im PDF“ (Nutzerauftrag 25.11.2026); ohne Formularfeld bleibt der gespeicherte Wert.
        if (isset($post['intermodal_catalog_relations_present'])) {
            $data['catalog_relations_pdf']=isset($post['intermodal_catalog_relations_pdf']);
            // Seitenumbruch für „Mögliche Relationen“ wie je Relation (Nutzerauftrag 25.11.2026); fehlend = „Kein Umbruch“.
            $data['catalog_relations_page_break']=OfferFreightSpotService::relationPageBreak($post['intermodal_catalog_relations_page_break'] ?? null);
        }
        return $data;
    }

    public static function save(PDO $pdo, array $existing, array $post): array
    {
        $data=self::formData($existing,$post);
        if (!$data['ftl_relations'] || count($data['ftl_relations'])>50) { throw new DomainException('Bitte 1 bis 50 Komplettladung-Relationen erfassen.'); }
        $terminals=array_column(self::terminals($pdo),null,'id');
        $equipment=array_column(LoadEquipmentCatalogService::optionsForCategory($pdo,'rail_intermodal'),null,'code');
        $old=self::relations($existing);
        // Lademittel und Start-/Zielterminal nur bei Neutral Pflicht, bei Direkt (Tabelle und Detail) nicht
        // (Nutzerentscheidungen 27.11.2026, alle Mandanten).
        $equipmentRequired=IntermodalRelationData::variant($data)==='neutral';
        foreach ($data['ftl_relations'] as $index=>&$relation) {
            IntermodalRelationData::validate($relation,$index);
            $code=(string)$relation['load_equipment_code'];
            $saved=self::savedEquipment($old,$code);
            if ($code!=='' && isset($equipment[$code])) {
                $relation['load_equipment_label']=(string)$equipment[$code]['name'];
            } elseif ($code!=='' && $saved!==null) {
                $relation['load_equipment_label']=$saved; // inzwischen deaktiviert: gespeicherte Zuordnung bleibt speicherbar
            } elseif ($code!=='') {
                throw new DomainException('Relation '.($index+1).': Das gewählte Lademittel ist nicht mehr verfügbar.');
            } elseif ($equipmentRequired && trim((string)($relation['trailer'] ?? ''))==='') {
                throw new DomainException('Relation '.($index+1).': Bitte ein Lademittel auswählen.');
            } else {
                $relation['load_equipment_label']='';
            }
            // Lademittel je Preiszeile (Nutzerentscheidung 27.11.2026): Bezeichnung wie bei der Relation als Snapshot.
            foreach ($relation['prices'] as &$price) {
                $priceCode=(string)($price['load_equipment_code'] ?? '');
                $savedPrice=self::savedEquipment($old,$priceCode);
                if ($priceCode==='') { $price['load_equipment_label']=''; }
                elseif (isset($equipment[$priceCode])) { $price['load_equipment_label']=(string)$equipment[$priceCode]['name']; }
                elseif ($savedPrice!==null) { $price['load_equipment_label']=$savedPrice; }
                else { throw new DomainException('Relation '.($index+1).': Das gewählte Lademittel einer Preiszeile ist nicht mehr verfügbar.'); }
            }
            unset($price);
            // Bisherige Felder für einen Rückweg lesbar mitschreiben; die neue Ausgabe nutzt sie nicht.
            $relation['price']=(string)($relation['prices'][0]['price'] ?? '');
            if ($relation['load_equipment_label']!=='') { $relation['trailer']=$relation['load_equipment_label']; }
            foreach (['sender_stops','recipient_stops'] as $key) {
                if (count($relation[$key])>50) { throw new DomainException('Höchstens 50 Adressen je Relation und Seite sind möglich.'); }
            }
            // Start-/Zielterminal bei Direkt nicht Pflicht (Nutzerentscheidung 27.11.2026); gewählte Terminals
            // werden wie bisher geprüft und müssen verschieden sein.
            $fromId=(int)$relation['from_terminal_id'];$toId=(int)$relation['to_terminal_id'];
            if ($equipmentRequired ? ($fromId<=0 || $toId<=0 || $fromId===$toId) : ($fromId>0 && $fromId===$toId)) {
                throw new DomainException('Relation '.($index+1).': Bitte zwei unterschiedliche Start- und Zielterminals auswählen.');
            }
            foreach (['from'=>'road_to_rail','to'=>'rail_to_road'] as $side=>$type) {
                $id=(int)$relation[$side.'_terminal_id'];
                if ($id<=0) { $relation[$side.'_terminal_id']='';$relation[$side.'_terminal']=[];continue; }
                $row=$terminals[$id] ?? null;
                $saved=$old[$index][$side.'_terminal'] ?? [];
                if ($row) { $relation[$side.'_terminal']=IntermodalOfferService::stationFromTerminal($row,$type); }
                elseif ((int)($saved['terminal_id'] ?? 0)===$id) { $relation[$side.'_terminal']=$saved; }
                else { throw new DomainException('Relation '.($index+1).': Das gewählte Terminal ist nicht mehr verfügbar.'); }
            }
        }
        unset($relation);
        // Abbild der aktiven Katalog-Relationen beim Speichern (Nutzerentscheidung 25.11.2026: kein Live-Lesen im PDF).
        $data['catalog_relations']=IntermodalTerminalRelationCatalog::snapshot($pdo);
        $data['catalog_relations_saved_at']=date('Y-m-d H:i:s');
        // Keep historical rail snapshots untouched; quick-entry output does not use them.
        return $data;
    }

    /** Gespeicherte Lademittelbezeichnung einer bisherigen Relation mit demselben Code. */
    private static function savedEquipment(array $old, string $code): ?string
    {
        if ($code==='') { return null; }
        foreach ($old as $relation) {
            if (!is_array($relation)) { continue; }
            // Relation und Preiszeilen (Lademittel je Preiszeile, 27.11.2026) als Quelle gespeicherter Bezeichnungen.
            foreach (array_merge([$relation],is_array($relation['prices'] ?? null) ? $relation['prices'] : []) as $item) {
                if (is_array($item) && strtoupper((string)($item['load_equipment_code'] ?? ''))===$code && trim((string)($item['load_equipment_label'] ?? ''))!=='') {
                    return (string)$item['load_equipment_label'];
                }
            }
        }
        return null;
    }

    public static function freightData(array $data): array
    {
        $result=IntermodalFtlService::freightData($data);
        $result['spot_rows']=OfferFreightSpotService::rowsFromPost(['spot_ftl_relations'=>self::relations($data)],[]);
        return $result;
    }
}
