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
            'freight_matrix'=>[
                'title'=>'Frachtmatrizenimport', 'icon'=>'table', 'service'=>FreightMatrixAiService::class,
                'default_model'=>'gpt-5.4-mini',
                'description'=>'Zonen, Mengen, Lademeter, Gewichtsstaffeln und Preise aus Excel-Tabellen, CSV und Screenshots erkennen.',
                'context'=>'Die ausdrücklich übergebene Tabelle oder der Screenshot einschließlich sichtbarer Kopftexte sowie gewählte Preisbasis, Land und Lademittel (im neuen Importablauf zusätzlich die gewählten Zonenangaben) werden an OpenAI gesendet. Keine zusätzlichen Kundendaten. Import nur nach Vorschau und Bestätigung; Bildlesefehler anhand des Screenshots prüfen.',
                'example'=>'Zum Beispiel: Hinweise auf Zuschläge getrennt ausweisen; keine fehlenden Preise ergänzen.',
                // Nutzerentscheidung 09.11.2026 (E10): Testschalter für den neuen Importablauf, standardmäßig aus.
                'options'=>[
                    'use_layout_import'=>['label'=>'Neuen Importablauf verwenden (Lageerkennung, Testphase)','default'=>false],
                ],
                // Nutzerentscheidung 09.11.2026 (E9/E10): eigene, versionierte Anweisung als reiner Text.
                'text_fields'=>[
                    'layout_instructions'=>['label'=>'Anweisung Lageerkennung','default'=>FreightMatrixAiLayout::DEFAULT_INSTRUCTIONS, 'rows'=>14],
                ],
                'text_fields_title'=>'Anweisung Lageerkennung (neuer Importablauf)',
                'text_fields_intro'=>'Gilt nur, wenn „Neuen Importablauf verwenden“ unter „Weitere Einstellungen“ eingeschaltet ist. Die KI bestimmt damit nur, wo Zonen, Zeilenbezeichnungen und Preise stehen; Bedeutung und Prüfung übernimmt WeConnect. Die Anweisung wird gemeinsam mit der bisherigen Anweisung versioniert; die zusätzlichen Regeln unter „Weitere Einstellungen“ gelten für beide Abläufe.',
            ],
            'mail_offer'=>[
                'title'=>'Angebot aus Mail', 'icon'=>'mail', 'service'=>MailOfferAiService::class,
                'description'=>'Leistungsdefinitionen, Vorlagenzuordnung, Transportdaten und Rückfragen aus Kundenanfragen.',
                'context'=>'Mailtext, Klarstellung, aktive Vorlagen-/Bausteinbezeichnungen und Lademittelkatalog. Keine Kundendatenbank oder Preise.',
                'example'=>'Zum Beispiel: Bei unklarer Unterscheidung zwischen Tagespreis und laufendem Tarif gezielt nachfragen.',
                'options'=>[],
                'text_fields'=>MailOfferDefinitionService::fields(),
            ],
            'offer_address'=>[
                'title'=>'Adresserkennung', 'icon'=>'location', 'service'=>OfferAddressAiService::class,
                'description'=>'Firma, Straße, Land, PLZ und Ort für einzelne Absender und Empfänger im Tagespreisbaustein.',
                'context'=>'Nur der ausdrücklich eingefügte Adresstext wird übergeben. Keine Kundenadressen, Angebotsdaten oder Preise aus der Datenbank.',
                'example'=>'Zum Beispiel: Hausnummernzusätze unverändert in das Straßenfeld übernehmen.',
                'options'=>[],
            ],
            'european_holidays'=>[
                'title'=>'Europäische Feiertage', 'icon'=>'calendar', 'service'=>EuropeanHolidayAiService::class,
                'description'=>'National gültige Feiertage für das laufende und die nächsten drei Kalenderjahre recherchieren.',
                'context'=>'Nur Land, Kalenderjahr und vorhandene öffentliche Feiertagsnamen/-daten. Webrecherche mit Quellen; keine Kunden- oder Personendaten.',
                'example'=>'Zum Beispiel: Nur kompakte amtliche Kalenderzeilen mit vollständigem Datum verwenden.', 'options'=>[],
            ],
        ];
    }

    public static function profiles(array $legacy): array
    {
        $profiles = [];
        foreach (self::all() as $key=>$definition) {
            $profile = ['instructions'=>'','enabled'=>true,'model'=>$definition['default_model'] ?? $legacy['model'],'additional_instructions'=>$key === 'contact_signature' ? $legacy['additional_instructions'] : ''];
            foreach ($definition['options'] as $option=>$metadata) {
                $profile[$option] = $key === 'contact_signature' ? ($legacy[$option] ?? $metadata['default']) : $metadata['default'];
            }
            foreach ($definition['text_fields'] ?? [] as $field=>$metadata) { $profile[$field] = $metadata['default']; }
            if ($key === 'european_holidays') { $profile['official_sources'] = EuropeanHolidaySourceSettings::defaults(); }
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
