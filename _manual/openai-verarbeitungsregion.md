# OpenAI-Verarbeitungsregion (Global / Europäische Union)

Stand 14.10.2026: isoliert umgesetzt und lokal geprüft, im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine Umschaltung und keine produktive Abnahme durch den Agenten.

## Zweck und Verhalten

Anlass: DSGVO-Prüfung des KI-Einsatzes. Unter **Einstellungen → KI → OpenAI-Zugang → Verarbeitungsregion** wählt ein Superadmin, wohin die Erkennungen ihre Inhalte senden:

| Region | Adresse | Verwendung |
| --- | --- | --- |
| Global (Standard) | `https://api.openai.com/v1/responses` | bisheriges Verhalten |
| Europäische Union | `https://eu.api.openai.com/v1/responses` | Verarbeitung und Speicherung in der EU |

Die Auswahl gilt gemeinsam für Signaturerkennung, Lademittelimport und Angebot aus Mail. Nicht betroffen sind die Kostenabfrage (`/v1/organization/costs`, Verwaltungsendpunkt ohne Personendaten) und die Startseiten-Begrüßungen (eigener Endpunkt, keine Personendaten).

Ohne gespeicherte Auswahl bleibt die Region **Global**. Die Bereitstellung ändert das Verhalten also nicht. Formulare, die vor der Bereitstellung geöffnet wurden und das Feld noch nicht enthalten, behalten beim Speichern die gespeicherte Region. Unbekannte Werte werden beim Speichern abgewiesen. Ein beschädigter gespeicherter Wert sperrt die Erkennungen („Ungültige OpenAI-Verarbeitungsregion“). Es gibt keinen stillen Rückfall auf eine andere Region, und es wird keine Anfrage gesendet.

## Voraussetzungen vor dem Umschalten auf EU

OpenAI-Vorgaben laut [Your data – Data residency](https://developers.openai.com/api/docs/guides/your-data), Stand 14.10.2026:

1. Freigabe durch OpenAI: Zero Data Retention oder Modified Abuse Monitoring sowie eine Modified-Retention-Vereinbarung. Beides wird über den OpenAI-Vertrieb angefragt.
2. OpenAI-Projekt mit Region EU und dessen Projekt-API-Schlüssel. Den Schlüssel unter „API-Schlüssel verwalten → Neuen Schlüssel speichern“ hinterlegen.
3. Prüfen, ob die eingestellten Modelle in der EU verfügbar sind. Für Modelle ab dem 05.03.2026 berechnet OpenAI etwa 10 % Aufschlag.

Ohne diese Voraussetzungen ist mit fehlschlagenden Erkennungen zu rechnen. Die Formulare bleiben dann wie bisher manuell nutzbar. Ob OpenAI solche Anfragen ablehnt, wurde nicht mit einem echten Aufruf geprüft.

## Umschalten und Zielabnahme

1. Voraussetzungen erfüllt, EU-Projekt-Schlüssel gespeichert.
2. Verarbeitungsregion „Europäische Union“ wählen und speichern. Der Audit-Eintrag `settings.ai.updated` enthält die wirksame Region.
3. Mit einer erfundenen Signatur unter „Signaturerkennung ausprobieren“ testen. Im KI-Protokoll erscheinen Status und HTTP-Code. Bei 401/403 Schlüssel, Projektregion und Modellfreigabe prüfen.
4. Lademittelimport und Angebot aus Mail nur mit synthetischen Texten prüfen. Keine operativen Angebote verändern.

Rückweg ohne Upload: Region wieder auf „Global“ stellen. Den globalen Projekt-Schlüssel nur verwenden, wenn die Datenschutzbewertung das zulässt.

## Umsetzung

- `App\Services\OpenAiEndpoint`: zulässige Regionen und Adressen, Validierung ohne Rückfall.
- `AiSettingsService`: Feld `api_region` im vorhandenen JSON-Datensatz `contact_signature_ai_secret_config`. Keine Migration. Die Laufzeitwerte enthalten `api_region` und `responses_url`.
- `ContactSignatureAiService`, `OfferLoadingImportAiService`, `MailOfferAiService`: Adresse aus der Laufzeitkonfiguration statt fest im Code. Die Adresse wird vor dem protokollierten Anbieteraufruf ermittelt. Ein Konfigurationsfehler erzeugt deshalb keinen Eintrag im KI-Protokoll. Das KI-Protokoll speichert keine Adresse.
- `AiSettingsController`: wirksame Region im bestehenden Audit-Eintrag.
- Oberfläche `app/Views/settings/ai.php`: zwei Optionen im Designsystem-Muster `wc-radio` im vorhandenen zweispaltigen Raster `uk-grid-small` / `uk-width-1-2@m`, mobil untereinander. Beschriftung `uk-form-label wc-field__label` mit `role="radiogroup"` und `aria-labelledby`. Dazu ein Absatz im Bereich „Einrichtung und Datenverarbeitung“. Kein neues CSS/JavaScript, keine Asset-Version, keine weiteren Layoutänderungen. Die Seite hatte vorher keine Rücksprungaktion und hat auch nachher keine.

## Prüfungen (lokal, isolierte Arbeitskopie)

- Neu: `tests/openai_region_test.php`. Geprüft werden:
  - unveränderter globaler Standard und alte Formulare;
  - EU für alle drei Erkennungen über die tatsächlichen Dienste (Transport erhält die EU-Adresse);
  - ungültige Eingaben ohne Datenänderung;
  - beschädigter gespeicherter Wert: kein Transport, kein Protokolleintrag, Anzeige des Fehlers;
  - Formularwiederherstellung, Seitendarstellung und Vorauswahl.
- Gegenprobe: Eine absichtlich wieder fest verdrahtete Adresse im Mail-Dienst lässt den Test fehlschlagen.
- Bestehende Tests bestanden: KI-Einstellungen (Service, Controller, Seite, Erkennungsprofile, Anweisungsversionen/-bearbeitung), Signatur-, Lademittel- und Mail-KI samt Controller/Routen/Workflow, Kostenabfrage, KI-Protokoll, `ai_settings_browser_test.js` (Playwright 1.61.1 aus dem Projekt-Lockfile).
- Browser bei 1440 und 390 px, Vorher/Nachher des Bereichs „OpenAI-Zugang“:
  - Bestandselemente unverändert;
  - Optionen fluchten mit den Schlüsselfeldern, gleiche Zeilenkante;
  - Klickfläche ≥ 52 px, kein horizontaler Überlauf;
  - Beschriftung identisch formatiert wie „API-Schlüssel verwalten“;
  - Pfeiltastenwahl und Übermittlung `api_region=eu`; Zugänglichkeitsbaum „radiogroup Verarbeitungsregion“.
- PHP-Syntax, Design-System-Audit bestanden. Grafikprüfung: 468 Bestandshinweise, keine neuen.
- Nicht ausgeführt: native MariaDB-Speicherprüfung (`ai_settings_storage_mariadb_test.php`); Speicherung ist unverändert im selben JSON-Feld. Kein echter OpenAI-Aufruf.
- `settings_tenant_navigation_test.php` schlägt bereits im unveränderten Projektstand fehl („Wrong tenant capability classification“). Unabhängig von diesem Paket.

## NIS2 und Datenschutz im betroffenen Umfang

- Datenfluss: Die Änderung ermöglicht EU-Verarbeitung, ändert aber keinen Dateninhalt.
- Fail-closed-Validierung, Audit der wirksamen Region, keine Secrets in Protokollen. Keine neue Abhängigkeit im Laufzeitcode.
- Organisatorisch offen: AV-Vertrag, Verarbeitungsverzeichnis, Datenschutzinformation, Bewertung der Drittlandübermittlung bei Region Global. Diese Pflichten werden durch Code nicht erfüllt. Keine DSGVO- oder NIS2-Konformitätsbehauptung.

## Upload

Die sieben Laufzeitdateien aus [openai-verarbeitungsregion-upload.json](openai-verarbeitungsregion-upload.json) gemeinsam übertragen. Reihenfolge: `OpenAiEndpoint.php`, `AiSettingsService.php`, die drei Erkennungsdienste, Controller, zuletzt die View. Keine Migration, keine Aktivierung beim Upload. Vorher die Serverdateien sichern und mit dem Ausgangsstand vergleichen. Rückweg: gesicherte Dateien zurückspielen. Eine gespeicherte Region bleibt dann unbenutzt im JSON-Datensatz. Die ältere Version ignoriert sie und sendet wieder an `api.openai.com`; vor einer Rücknahme deshalb die Datenschutzlage beachten.

Nach dem Upload: Seite normal neu laden und Bereich „OpenAI-Zugang“ auf Desktop und Mobil prüfen. „Global“ muss vorausgewählt sein, die Erkennungen müssen unverändert funktionieren.
