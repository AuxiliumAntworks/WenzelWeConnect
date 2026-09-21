<?php
declare(strict_types=1);
namespace App\Services;

final class InternalTransportRequestFields
{
    public const MODES = ['general_cargo'=>'Stückgut', 'ltl'=>'LTL / Teilladung', 'ftl'=>'FTL / Komplettladung', 'sea'=>'Seefracht', 'air'=>'Luftfracht', 'rail_intermodal'=>'Schiene / Intermodal', 'warehouse'=>'Lagerlogistik', 'other'=>'Sonstiges'];

    /** Definitions shared by rendering and server-side validation. */
    public static function sections(): array
    {
        return [
            'road'=>['Straßentransport', ['general_cargo','ltl','ftl'], [
                'vehicle_type'=>['Fahrzeug / Aufbau', 'text'],
                'vehicle_count'=>['Anzahl Fahrzeuge', 'number'],
                'loading_type'=>['Beladung', 'select', ['rear'=>'Hinten','side'=>'Seitlich','top'=>'Oben','other'=>'Sonstiges']],
                'exchange_pallets'=>['Palettentausch', 'select', ['yes'=>'Ja','no'=>'Nein','open'=>'Noch offen']],
                'road_requirements'=>['Zufahrt, Hebebühne und besondere Anforderungen', 'textarea'],
            ]],
            'sea'=>['Seefracht', ['sea'], [
                'sea_load'=>['Versandart', 'select', ['fcl'=>'FCL / Vollcontainer','lcl'=>'LCL / Sammelladung'], true],
                'origin_port'=>['Abgangshafen', 'text', [], true],
                'destination_port'=>['Bestimmungshafen', 'text', [], true],
                'container_type'=>['Containertyp (z. B. 20′ DV / 40′ HC)', 'text'],
                'container_count'=>['Anzahl Container', 'number'],
                'sea_scope'=>['Transportumfang', 'select', ['door_door'=>'Door–Door','door_port'=>'Door–Port','port_door'=>'Port–Door','port_port'=>'Port–Port']],
                'cargo_ready'=>['Ware bereit ab', 'date'],
                'shipping_requirements'=>['Reederei, Cut-off, Vor-/Nachlauf und Besonderheiten', 'textarea'],
            ]],
            'air'=>['Luftfracht', ['air'], [
                'origin_airport'=>['Abgangsflughafen', 'text', [], true],
                'destination_airport'=>['Zielflughafen', 'text', [], true],
                'air_service'=>['Service', 'select', ['standard'=>'Standard','express'=>'Express','charter'=>'Charter']],
                'chargeable_weight'=>['Frachtpflichtiges Gewicht (kg), falls bekannt', 'number'],
                'air_requirements'=>['Sicherheitsstatus und besondere Anforderungen', 'textarea'],
            ]],
            'rail'=>['Schiene / Intermodal', ['rail_intermodal'], [
                'origin_terminal'=>['Abgangsterminal', 'text', [], true],
                'destination_terminal'=>['Zielterminal', 'text', [], true],
                'loading_unit'=>['Ladeeinheit / Container / Trailer', 'text'],
                'unit_count'=>['Anzahl Ladeeinheiten', 'number'],
                'rail_requirements'=>['Vor-/Nachlauf und Umschlag', 'textarea'],
            ]],
            'warehouse'=>['Lagerlogistik', ['warehouse'], [
                'warehouse_location'=>['Gewünschter Lagerort', 'text', [], true],
                'storage_from'=>['Lagerung ab', 'date'], 'storage_until'=>['Lagerung bis', 'date'],
                'storage_places'=>['Benötigte Stellplätze', 'number'],
                'warehouse_services'=>['Ein-/Auslagerung, Kommissionierung und Zusatzleistungen', 'textarea', [], true],
            ]],
            'extra'=>['Zusätzliche Transportdaten', array_keys(self::MODES), [
                'reference'=>['Kundenreferenz / Projektnummer', 'text'],
                'incoterm'=>['Incoterm und benannter Ort', 'text'],
                'customs'=>['Zollabwicklung / Export / Import', 'textarea'],
                'temperature'=>['Temperaturbereich / Kühlung', 'text'],
                'insurance'=>['Transportversicherung', 'select', ['yes'=>'Gewünscht','no'=>'Nicht gewünscht','open'=>'Noch offen']],
                'response_due'=>['Rückmeldung benötigt bis', 'date'],
                'pickup_contact'=>['Kontakt Abholung / Telefon', 'text'],
                'delivery_contact'=>['Kontakt Warenempfänger', 'text'],
            ]],
        ];
    }
}
