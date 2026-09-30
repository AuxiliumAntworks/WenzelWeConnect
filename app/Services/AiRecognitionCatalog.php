<?php
declare(strict_types=1);
namespace App\Services;

/** Registry of supported recognition tasks; shared credentials never belong to a task. */
final class AiRecognitionCatalog
{
    public static function all(): array
    {
        return [
            'contact_signature'=>[
                'title'=>'Signaturerkennung', 'icon'=>'user', 'service'=>ContactSignatureAiService::class,
                'description'=>'Anrede, Titel, Name, Position, Abteilung, E-Mail, Telefon und Mobilnummer.',
                'context'=>'Nur der eingefügte Signaturtext wird übergeben. Keine Kundendaten aus der Datenbank.',
                'example'=>'Zum Beispiel: Abteilungsbezeichnungen ohne das Wort „Abteilung“ übernehmen.',
                'options'=>[
                    'infer_salutation'=>['label'=>'Anrede aus eindeutigem Vornamen vorschlagen','default'=>true,'versioned'=>true],
                    'normalize_phone'=>['label'=>'Telefon- und Mobilnummern formatieren','default'=>true,'versioned'=>true],
                ],
            ],
            'offer_loading'=>[
                'title'=>'Lademittelerkennung', 'icon'=>'truck', 'service'=>OfferLoadingImportAiService::class,
                'description'=>'Anzahl, Lademittelart, Maße, Gewicht und Hinweise aus Mailtexten; zusätzlich Absender und Empfänger.',
                'context'=>'Eingefügter Mailtext und Lademittelkatalog. Kundenadressen werden nur bei aktivierter Kontextoption übergeben.',
                'example'=>'Zum Beispiel: „am Stück“ bei Lademetern als Hinweis auf durchgehenden Platzbedarf erhalten.',
                'options'=>[
                    'use_customer_addresses'=>['label'=>'Adressen des Angebotskunden zur Absender-/Empfängerzuordnung übergeben','default'=>true],
                ],
            ],
            'mail_offer'=>[
                'title'=>'Angebot aus Mail', 'icon'=>'mail', 'service'=>MailOfferAiService::class,
                'description'=>'Leistungsdefinitionen, Vorlagenzuordnung, Transportdaten und Rückfragen aus Kundenanfragen.',
                'context'=>'Mailtext, Klarstellung, aktive Vorlagen-/Bausteinbezeichnungen und Lademittelkatalog. Keine Kundendatenbank oder Preise.',
                'example'=>'Zum Beispiel: Bei unklarer Unterscheidung zwischen Tagespreis und laufendem Tarif gezielt nachfragen.',
                'options'=>[],
                'text_fields'=>MailOfferDefinitionService::fields(),
            ],
        ];
    }

    public static function profiles(array $legacy): array
    {
        $profiles = [];
        foreach (self::all() as $key=>$definition) {
            $profile = ['instructions'=>'','enabled'=>true,'model'=>$legacy['model'],'additional_instructions'=>$key === 'contact_signature' ? $legacy['additional_instructions'] : ''];
            foreach ($definition['options'] as $option=>$metadata) {
                $profile[$option] = $key === 'contact_signature' ? ($legacy[$option] ?? $metadata['default']) : $metadata['default'];
            }
            foreach ($definition['text_fields'] ?? [] as $field=>$metadata) { $profile[$field] = $metadata['default']; }
            $profiles[$key] = $profile;
        }
        return $profiles;
    }

    public static function instructions(array $profiles): array
    {
        $instructions = [];
        foreach (self::all() as $id=>$definition) {
            $instructions[$id] = $definition['service']::instructions($profiles[$id]);
        }
        return $instructions;
    }
}
