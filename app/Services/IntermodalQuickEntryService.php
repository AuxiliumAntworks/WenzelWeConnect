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
        foreach (array_slice(is_array($raw)?$raw:[],0,51) as $row) {
            if (!is_array($row)) { continue; }
            $relation=[];
            foreach (['quantity','trailer','loading_type','loading_type_other','description','price','adr','b2c','aviso','pallet_exchange','from_terminal_id','to_terminal_id'] as $key) {
                $relation[$key]=is_scalar($row[$key] ?? null)?mb_substr(trim((string)$row[$key]),0,1000):'';
            }
            foreach (['sender','recipient'] as $side) {
                $stops=is_array($row[$side.'_stops'] ?? null)?$row[$side.'_stops']:[];
                $relation[$side.'_stops']=SpotPriceRequestService::relationStops([$side.'_stops'=>array_slice($stops,0,51)],$side,true);
            }
            $relations[]=$relation;
        }
        $data['ftl_relations']=$relations;
        $data['entry_mode']='ftl_terminals';
        return $data;
    }

    public static function save(PDO $pdo, array $existing, array $post): array
    {
        $data=self::formData($existing,$post);
        if (!$data['ftl_relations'] || count($data['ftl_relations'])>50) { throw new DomainException('Bitte 1 bis 50 Komplettladung-Relationen erfassen.'); }
        $terminals=array_column(self::terminals($pdo),null,'id');
        $old=self::relations($existing);
        foreach ($data['ftl_relations'] as $index=>&$relation) {
            foreach (['sender_stops','recipient_stops'] as $key) {
                if (count($relation[$key])>50) { throw new DomainException('Höchstens 50 Adressen je Relation und Seite sind möglich.'); }
            }
            if ((int)$relation['from_terminal_id']<=0 || (int)$relation['to_terminal_id']<=0 || (int)$relation['from_terminal_id']===(int)$relation['to_terminal_id']) {
                throw new DomainException('Relation '.($index+1).': Bitte zwei unterschiedliche Start- und Zielterminals auswählen.');
            }
            foreach (['from'=>'road_to_rail','to'=>'rail_to_road'] as $side=>$type) {
                $id=(int)$relation[$side.'_terminal_id'];
                $row=$terminals[$id] ?? null;
                $saved=$old[$index][$side.'_terminal'] ?? [];
                if ($row) { $relation[$side.'_terminal']=IntermodalOfferService::stationFromTerminal($row,$type); }
                elseif ((int)($saved['terminal_id'] ?? 0)===$id) { $relation[$side.'_terminal']=$saved; }
                else { throw new DomainException('Relation '.($index+1).': Das gewählte Terminal ist nicht mehr verfügbar.'); }
            }
        }
        unset($relation);
        // Keep historical rail snapshots untouched; quick-entry output does not use them.
        return $data;
    }

    public static function freightData(array $data): array
    {
        $result=IntermodalFtlService::freightData($data);
        $result['spot_rows']=OfferFreightSpotService::rowsFromPost(['spot_ftl_relations'=>self::relations($data)],[]);
        return $result;
    }
}
