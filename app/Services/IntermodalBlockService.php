<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use DomainException;

final class IntermodalBlockService
{
    /** Address form values only; never accept coordinates or rail geometry from the offer form. */
    public static function formData(array $existing, array $post): array
    {
        $data=IntermodalOfferService::effectiveData($existing);
        foreach (['title','description'] as $key) {
            if (isset($post['intermodal_'.$key]) && is_scalar($post['intermodal_'.$key])) { $data[$key]=trim((string)$post['intermodal_'.$key]); }
        }
        if (isset($post['intermodal_map_setting_present'])) { $data['show_map_pdf']=isset($post['intermodal_show_map_pdf']); }
        foreach (['pickup','delivery'] as $type) {
            foreach (['name','street','zip','city','country','notes'] as $field) {
                $key='intermodal_'.$type.'_'.$field;
                if (isset($post[$key]) && is_scalar($post[$key])) { $data['stops'][$type][$field]=mb_substr(trim((string)$post[$key]),0,500); }
            }
        }
        return $data;
    }

    public function saveData(PDO $pdo, array $existing, array $post, ?callable $geocode=null): array
    {
        $data=self::formData($existing,$post);
        $old=IntermodalOfferService::effectiveData($existing);
        $connectionId=(int)($post['intermodal_connection_id'] ?? ($old['rail_connection']['id'] ?? 0));
        $keepLegacy = $connectionId <= 0 && empty($old['rail_connection']['id'])
            && !empty($old['stops']['road_to_rail']['terminal_id']) && !empty($old['stops']['rail_to_road']['terminal_id']);
        if ($connectionId <= 0 && !$keepLegacy) { throw new DomainException('Bitte eine gepflegte Bahnverbindung auswählen.'); }
        if (!$keepLegacy && ($connectionId !== (int)($old['rail_connection']['id'] ?? 0) || isset($post['intermodal_refresh_connection']))) {
            $data['rail_connection']=(new IntermodalConnectionService())->snapshot($pdo,$connectionId);
        }
        if (!$keepLegacy && (empty($data['rail_connection']['segments']) || empty($data['rail_connection']['terminals']))) { throw new DomainException('Für diese Bahnverbindung fehlt ein geprüfter Streckenverlauf.'); }
        if (!$keepLegacy) {
            $terminals=$data['rail_connection']['terminals'];
            $data['stops']['road_to_rail']=$terminals[0];
            $data['stops']['rail_to_road']=$terminals[count($terminals)-1];
        }
        foreach (['road_to_rail','rail_to_road'] as $type) {
            if (isset($post['intermodal_'.$type.'_notes'])) { $data['stops'][$type]['notes']=mb_substr(trim((string)$post['intermodal_'.$type.'_notes']),0,500); }
        }
        $geocode ??= [IntermodalRoutingService::class,'geocodeAddress'];
        foreach (['pickup','delivery'] as $type) {
            $station=&$data['stops'][$type];
            $address=static fn(array $s): string=>implode(', ',array_filter(array_map(static fn($key)=>trim((string)($s[$key] ?? '')),['street','zip','city','country'])));
            $query=$address($station);
            if ($query !== $address($old['stops'][$type]) || !IntermodalMapService::stationPoint($station)) {
                $station['latitude']='';$station['longitude']='';
                if (trim((string)$station['street'].' '.(string)$station['city'].' '.(string)$station['zip']) !== '') {
                    $result=$geocode($query,(string)$station['country']);
                    if (!empty($result['ok']) && IntermodalMapService::stationPoint(['latitude'=>$result['lat'] ?? '', 'longitude'=>$result['lng'] ?? ''])) {
                        $station['latitude']=(string)$result['lat'];$station['longitude']=(string)$result['lng'];
                    }
                }
            }
            unset($station);
        }
        return $data;
    }
}
