<?php

namespace App\Services;

final class PublicRequestValidationService
{
    /** @return list<string> */
    public function validate(
        array $data,
        bool $isOrderAccess,
        ?array $pickupAddress,
        ?array $deliveryAddress,
        array $allowedServiceCodes,
        array $allowedPackageCodes,
        string $requestKind,
        string $deliveryDateMode,
        array $post
    ): array {
        $errors = [];
        $value = static fn(string $key): string => trim((string)($post[$key] ?? ''));
        if ($isOrderAccess && (!$pickupAddress || !$deliveryAddress)) $errors[]='Der Bestellzugang hat keine gültige Adressvorauswahl. Bitte wenden Sie sich an Wenzel Logistics.';
        if ($isOrderAccess && !in_array((string)$data['service_type'],$allowedServiceCodes,true)) $errors[]='Bitte eine für diese Bestellvorlage freigegebene Leistung auswählen.';
        if ($isOrderAccess && empty($data['load_items']) && !in_array((string)$data['package_type'],$allowedPackageCodes,true)) $errors[]='Bitte ein für diese Bestellvorlage freigegebenes Lademittel auswählen.';
        if ($requestKind === '') $errors[]='Bitte die Art des Formulars auswählen.';
        $required=['company_name'=>'Firma','contact_name'=>'Ansprechpartner','service_type'=>'Leistung','pickup_zip'=>'Abhol-PLZ','pickup_city'=>'Abhol-Ort','pickup_country'=>'Abhol-Land','delivery_zip'=>'Liefer-PLZ','delivery_city'=>'Liefer-Ort','delivery_country'=>'Liefer-Land'];
        if (empty($data['load_items'])) { $required['package_type']='Lademittel'; }
        if (!$isOrderAccess) { $required['phone']='Telefon'; }
        foreach($required as $key=>$label){ if(trim((string)($data[$key] ?? ''))==='') $errors[]=$label.' ist erforderlich.'; }
        if (empty($data['load_items']) && !in_array((string)($data['stackable'] ?? ''), ['yes','no','unknown'], true)) $errors[]='Bitte angeben, ob das Lademittel stapelbar ist.';
        $deliveryMode = (string)($data['delivery_input_mode'] ?? 'time_window');
        foreach(['pickup'=>'Abholung','delivery'=>'Lieferung'] as $prefix=>$label){
            if ($prefix === 'delivery' && $deliveryMode === 'price_list') { continue; }
            foreach (['from'=>'von','to'=>'bis'] as $part=>$timeLabel) {
                if ($value($prefix.'_time_'.$part)==='') { $errors[]='Zeitfenster '.$timeLabel.' '.$label.' ist erforderlich.'; }
            }
        }
        if(($data['delivery_customer_type'] ?? 'company') === 'private' && trim((string)($data['delivery_phone'] ?? '')) === '') $errors[]='Telefon Empfänger ist bei Privatkunden erforderlich.';
        foreach (PublicRequestTransitTimeService::validate($data['pickup_date'] ?? null, $data['delivery_date'] ?? null, $data['delivery_aviso_type'] ?? null) as $error) { $errors[] = $error; }
        if(($data['delivery_customer_type'] ?? 'company') === 'private' && ($data['delivery_aviso_type'] ?? PublicRequestTransitTimeService::AVISO_NONE) === PublicRequestTransitTimeService::AVISO_NONE) $errors[]='Aviso ist bei B2C erforderlich.';
        if((!$isOrderAccess || trim((string)($data['email'] ?? '')) !== '') && !filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL)) $errors[]='Bitte eine gültige E-Mail-Adresse angeben.';
        if((float)($data['weight_kg'] ?? 0)<=0) $errors[]='Bitte das Gesamtgewicht angeben.';
        if(!$isOrderAccess && empty($data['privacy_accepted'])) $errors[]='Bitte die Datenschutzzustimmung bestätigen.';
        if(!$isOrderAccess && $requestKind === 'order' && empty($post['order_dispatch_confirmation'])) $errors[]='Bitte bestätigen, dass die beauftragte Durchführung erst nach Rückbestätigung durch die Disposition gilt.';
        if($isOrderAccess && empty($data['pickup_date'])) $errors[]='Bitte das Abholdatum angeben.';
        if($isOrderAccess && $deliveryDateMode === '') $errors[]='Bitte Regellaufzeit oder ein spezielles Lieferdatum auswählen.';
        if($isOrderAccess && $deliveryDateMode === 'specific' && empty($data['delivery_date'])) $errors[]='Bitte das spezielle Lieferdatum angeben.';
        if ($deliveryMode !== 'time_window' && empty($data['selected_services'])) $errors[]='Bitte mindestens eine Leistung aus der Preisliste auswählen.';
        if($isOrderAccess && empty($data['load_items']) && $value('package_count') === '') $errors[]='Bitte die Anzahl der Lademittel angeben.';
        return $errors;
    }
}
