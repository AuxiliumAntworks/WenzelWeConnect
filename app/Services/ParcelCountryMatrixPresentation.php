<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Interprets captured column metadata without a live tariff/country lookup. */
final class ParcelCountryMatrixPresentation
{
    public static function apply(array $group, string $json): array
    {
        $layout=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if (($layout['version']??null)!==1 || !is_array($layout['columns']??null) || count($layout['columns'])<2 || count($layout['columns'])>20) throw new DomainException('Ungültige Paketspalten im Angebotsstand.');
        $group['tariff_basis']=FreightMatrixCountryParcelStorage::BASIS;
        $group['first_column_label']='Land';
        $known=[];
        foreach ($group['zones'] as $key=>$zone) $known[(int)($zone['zone_number']??$zone['id'])]=$key;
        $expectedNumber=1;
        $lastShippingWeight=0.0;
        foreach ($layout['columns'] as $number=>$column) {
            // The Rückholer (collection) column is optional; if present it must be the last column.
            $kind=$column['kind'] ?? '';
            if ((int)$number!==$expectedNumber++ || !($kind==='shipping' || ($kind==='collection' && (int)$number===count($layout['columns'])))) throw new DomainException('Uneindeutige Paketspalten.');
            if (!in_array($column['kind']??'', ['shipping','collection'],true) || !is_numeric($column['weight_to_kg']??null) || (float)$column['weight_to_kg']<=0) throw new DomainException('Ungültige Paket-Gewichtsgrenze.');
            if ($column['kind']==='shipping') {
                if ((float)$column['weight_to_kg']<=$lastShippingWeight) throw new DomainException('Ungeordnete Paket-Gewichtsgrenzen.');
                $lastShippingWeight=(float)$column['weight_to_kg'];
            }
            $label=FreightMatrixCatalogService::weightTierLabel(null,(float)$column['weight_to_kg']);
            if ($column['kind']==='collection') $label='Rückholer · '.$label;
            $key=$known[(int)$number]??'parcel_column_'.$number;
            $group['zones'][$key]=($group['zones'][$key]??[])+['id'=>(int)$number];
            $group['zones'][$key]['label']=$label;
            $group['zones'][$key]['plz']='';
            $group['zones'][$key]['sort']=(int)$number;
        }
        if (array_diff(array_keys($known),array_keys($layout['columns']))) throw new DomainException('Unbekannte Paketspalte im Angebotsstand.');
        uasort($group['zones'],static fn($a,$b)=>$a['sort']<=>$b['sort']);
        uasort($group['rows'],static fn($a,$b)=>($a['sort']<=>$b['sort'])?:($a['id']<=>$b['id']));
        return $group;
    }
}
