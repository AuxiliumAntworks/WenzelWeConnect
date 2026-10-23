# Leistungen: EU-Länder gemeinsam auswählen

Stand: 19.10.2026. Lokal geprüft und im normalen Projektordner für Nutzerupload bereitgestellt. Nicht hochgeladen; produktive Abnahme der Änderung offen.

## Verhalten und Umfang

In `/system/settings/services` (und der bestehenden Kompatibilitätsansicht `/system/offers/services`) steht unmittelbar vor dem Länder-Suchfeld der sekundäre Button „Alle EU-Länder auswählen“. Er markiert alle im jeweiligen Katalog vorhandenen, aktivierbaren EU-Länder, auch ausgefilterte Treffer. Bereits ausgewählte Nicht-EU-Länder bleiben erhalten. Erneuter Klick hebt nichts auf; manuelles Abwählen bleibt möglich. Kein automatisches Speichern. Der vorhandene POST mit `countries[]`, Validierung und Speicherweg bleiben erhalten.

EU-Zuordnung mit 27 ISO-Codes am 19.10.2026 anhand der offiziellen [EU-Länderliste](https://european-union.europa.eu/principles-countries-history/eu-countries_de) einschließlich zweiter Ergebnisseite geprüft. Keine externe Runtime-Abfrage. Bei einer Änderung der Mitgliedschaft den Satz im gemeinsamen Skript und Regressionstest anpassen.

## Design und Bestand

Gemeinsamer sekundärer UIkit-Button `uk-button uk-button-default`, 44 px Höhe, `type="button"`, vorhandene Abstände. Keine CSS-Änderung. Richtlinien: `_docs/grafik-und-designregeln.md`, „Button- und Aktionssemantik“, „Formulare“, „Seitenstruktur“ und „Implementierungsregeln“. Rücksprung in der Produktivseite einmal im gemeinsamen Kopf bestätigt; lokales Referenzlayout verwendet `page_back_action()`.

Die gesamte gerenderte synthetische Seite ist nach Normalisierung des CSRF-Tokens bis auf den ergänzten Button unverändert. Die drei bereits vorhandenen Radiusmeldungen der View und sonstige vorhandene Layoutgestaltung bleiben unverändert; kein begleitender Umbau von Preisfeldern oder Textareas. Grafikrichtlinien-Check vor/nachher identisch.

## Prüfnachweise

- `node tests/country_checkbox_eu_selection_test.js`: vollständige EU-Auswahl, bestehende Auswahl, ausgefilterte Länder, erneuter Klick, manuelles Abwählen und erneutes Auswählen, deaktivierte Felder, eingeschränkter Katalog, Kleinschreibung, genau einmalige `input`-/`change`-Ereignisse und unveränderte andere Länderfilter bestanden.
- `php tests/offer_services_eu_countries_save_test.php`: realer bestehender Service schreibt 27 EU-Länder plus Schweiz in isolierte SQLite-Datenbank; anschließender GET liest sie zurück und tatsächliche View zeigt dieselben Häkchen. Authentifizierung/CSRF sind Testgrenzen, keine erneute Sicherheitsabnahme dieser unveränderten Wege.
- `php tests/offer_services_settings_new_structure_test.php` bestanden; PHP-/JS-Syntax bestanden.
- Browser: tatsächliche View mit synthetischen Daten, leerer und befüllter Zustand, langer Leistungs-/Ländername, Desktop 1440 px sowie schmale 390-px-Ansicht (375 px Inhaltsbreite mit Scrollbar), Auswahl trotz Deutschland-Filter, Enter/Leertaste, Speichern/erneutes Anzeigen. Gesamte Formularfläche visuell geprüft. Button 44 px hoch, kein Überlauf im betroffenen Formularbereich, Rücksprung einmal im gemeinsamen Kopf. Keine explizite Touch-Geräteemulation ausgeführt.
- Vorher-/Nachher-Bilder unter `_docs/leistungen-eu-laender/`. Produktiv nur lesend: 193 vorhandene Länder, davon alle 27 EU-Staaten verfügbar; bisheriger Länderbereich und Kopf-Rücksprung bestätigt. Keine produktiven Datensätze gespeichert.
- Beide Serverdateien per ausschließlich lesendem SFTP vor Bereitstellung exakt mit dem lokalen Ausgangsstand abgeglichen. Hashes in `leistungen-eu-laender-upload.json`.

## Sicherheit und Performance

Nur bereits ausgegebene Checkboxen im eigenen Länderbereich werden geändert. Keine neuen Endpunkte, Datenbank-/Schemaabfragen, Rechte, Mandantenpfade, Abhängigkeiten, externen URLs zur Laufzeit oder automatische Schreibvorgänge. Bestehende Konto-/Rollen-/CSRF-Prüfungen bleiben im unveränderten Service. Die Auswahl verwendet einen Set-Abgleich und einen Durchlauf durch die vorhandenen Checkboxen; kein Serveraufruf pro Land. Keine Aussage über gemessene Gesamtsystem-Beschleunigung.

NIS2 im betroffenen Umfang: sichere begrenzte Frontendänderung, Schutz vorhandener Zugriffswege, isolierte Testdaten und reversibles Dateipaket berücksichtigt. Keine Änderung rechtlicher/organisatorischer Pflichten und keine NIS2-Konformitätsaussage.

## Upload und Rückweg

Nur diese zwei Laufzeitdateien hochladen, zuerst das Skript, dann die View:

1. `public/assets/admin/country-select.js`
2. `app/Views/settings/services.php`

Keine Migration oder Einstellung nötig. `app/Admin/Layout.php` versioniert das gemeinsame Skript bereits per Inhalts-Hash; keine zusätzliche Layoutdatei nötig. Bestehende parallele Änderungen sind in den bereitgestellten Dateien erhalten. Tests und Dokumentation sind kein Runtime-Upload.

Nach Nutzerupload: normal neu laden, neue Hash-URL und den Button im Zielsystem auf Desktop/Mobil prüfen; ohne produktives Speichern die Auswahl prüfen und ungespeicherte Häkchen verwerfen. Diese Zielabnahme steht noch aus. Rückweg: nur den ergänzten Button und dessen opt-in JavaScript-Listener zurücknehmen bzw. abgeglichene Vorversionen der zwei Dateien verwenden, sofern keine späteren Änderungen vorliegen. Keine Datenbank zurücksetzen.
