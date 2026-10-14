<?php
declare(strict_types=1);
namespace App\Services;

/** Editable company terminology, not inferred facts about an individual shipment. */
final class MailOfferDefinitionService
{
    public static function fields(): array
    {
        return [
            'definition_ftl'=>['label'=>'Komplettladung','default'=>'Komplettladung = LKW-Komplettladung mit Sattelzug oder Motorwagen mit Anhänger. Betriebliche Standarddefinition: maximal 24 t Nutzlast. Das ist eine Kapazitätsgrenze, niemals ein vorbelegtes Ladungsgewicht. Fahrzeugart, tatsächliches Gewicht, Fahrzeuganzahl und Beladungsart aus der Anfrage ermitteln; bei fehlenden oder widersprüchlichen Angaben nachfragen. Mehr als 24 t oder abweichende Fahrzeuganforderungen zur Klärung markieren. Komplettladung nicht allein aus einer Menge ableiten.'],
            'definition_ltl'=>['label'=>'Teilladung und Stückgut','default'=>'Teilladung und Stückgut als angefragte Transportart unterscheiden und die Kundenbezeichnung erhalten. Anzahl und Art der Lademittel, Maße, Gesamtgewicht je Position, Stapelbarkeit und gegebenenfalls Lademeter erfassen. Keine festen Mengen- oder Gewichtsgrenzen zur automatischen Zuordnung erfinden. Bei fehlender Abgrenzung gezielt nachfragen.'],
            'definition_tariff'=>['label'=>'Einmaliger Transport / laufender Tarif','default'=>'Eine konkrete einmalige Transportanfrage von einem wiederkehrenden Transport oder einer Tarifvereinbarung unterscheiden. Für laufende Tarife Relationen bzw. Gebiete, Mengenstaffeln, Häufigkeit und Gültigkeitszeitraum erfragen. Tagespreis nicht automatisch als laufenden Tarif behandeln.'],
            'definition_additional'=>['label'=>'Zusatzleistungen / weitere Leistungsarten','default'=>'Ausdrücklich angefragte Lagerung, Umschlag, Kommissionierung, Zollabwicklung und sonstige Zusatzleistungen getrennt benennen. ADR, Temperaturführung, Hebebühne, Aviso, Zeitfenster, Palettentausch und besondere Be-/Entladung als Anforderungen erfassen, wenn erwähnt. Unbekannte Leistungen oder eine fehlende passende Vorlage zur Klärung markieren. Keine Zusatzleistungen als bestellt annehmen.'],
            'definition_questions'=>['label'=>'Pflichtangaben und Rückfrageregeln','default'=>'Für Transportangebote Abhol- und Lieferort einschließlich Land und PLZ, Termin bzw. Zeitraum, Ware, tatsächliche Mengen und Gewichte sowie Fahrzeug-/Ladeanforderungen prüfen. Fehlende Angaben mit konkreten Rückfragen benennen. Nicht erwähnte Sonderanforderungen sind unbekannt, nicht automatisch ausgeschlossen. Unklare Leistung, widersprüchliche Angaben oder mehrere mögliche Leistungsarten niemals stillschweigend entscheiden. Nur vollständige Angebotsvorlagen verwenden; die KI darf keine Pflichtbausteine entfernen oder eigene Bausteine erfinden.'],
        ];
    }
    public static function instructions(array $profile): string
    {
        $parts=['Fachliche Definitionen für die Angebotserstellung:'];
        foreach(self::fields() as $key=>$field){
            $value=trim((string)($profile[$key]??$field['default']));
            if($value!=='')$parts[]=$field['label'].":\n".$value;
        }
        return implode("\n\n",$parts);
    }
}
