# Typkategorie im Zusatzleistungsfilter – 20.10.2026

Status: isoliert umgesetzt und lokal geprüft, im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Agenten-Upload; produktive Abnahme der neuen Auswahl steht aus. Ausgangsreferenz: Angebot 669, Baustein 10477, ausschließlich lesend aufgenommen.

Nachkontrolle 21.10.2026: Alle fünf bereitgestellten Laufzeitdateien entsprechen weiterhin dem geprüften Uploadmanifest. Die frisch aufgerufene Zielseite für Angebot 669 / Baustein 10477 zeigt noch das deaktivierte Typfeld und den bisherigen Frachtart-Hilfetext. Die neue Auswahl ist dort noch nicht ausgeliefert; Nutzerupload und anschließende Zielabnahme bleiben offen. Keine Produktivdaten verändert.

## Bedienung und Bestand

Das bisher deaktivierte Feld „Typkategorie“ bietet „Zusatzleistung / Zuschläge“ (bisheriger Standard), „Zusatzleistung“ und „Zuschläge“. Wie bei der Frachtart wird die Auswahl mit „Baustein speichern“ angewendet und nur im jeweiligen Zusatzleistungsbaustein gespeichert. Kataloganzeige, Übernahme, Nachladen einzelner Katalogleistungen, gespeicherte Positionen und deren gemeinsame PDF-Ausgabe folgen derselben Auswahl. Die eigenen Zuschlagstabellen in Jahres- und Tagespreisofferte bleiben erhalten. Weitere Laufzeiten bleiben als eigener Bereich unabhängig vom Typfilter; Empfängerland und Frachtart gelten weiter.

Ausgeblendete Angebotskopien bleiben mit ihren individuellen Werten gespeichert und werden beim Rückwechsel wieder angezeigt. Der Speicherweg ersetzt nur zuvor sichtbare Positionen; eine gerade neu gewählte Kategorie wird erst danach angewendet. Übernahme aus dem Katalog verwendet die gepostete Auswahl unmittelbar. Kopien ohne explizite Typmetadaten bleiben Zusatzleistungen, auch wenn der Titel „Zuschlag“ enthält oder der aktuelle Katalog geändert wurde. Manuelle neue Zeilen erhalten beim aktiven Zuschlagsfilter dessen Typ. Ältere Formulare ohne das neue Feld behalten die aktuell gespeicherte Auswahl. Ungültige Werte werden serverseitig vor dem Schreiben abgewiesen. Keine historischen PDFs oder operativen Angebotsdaten verändert.

## Uploadumfang und Rückweg

Fünf Laufzeitdateien in dieser Reihenfolge hochladen; genaue SHA-256 in [zusatzleistungen-typfilter-upload.json](zusatzleistungen-typfilter-upload.json):

1. `app/Services/OfferAdditionalServiceFilter.php`
2. `app/Services/OfferBlockEditSaveService.php`
3. `app/Views/offers/service-options/edit-form.php`
4. `app/Services/OfferServiceOptionsService.php`
5. `app/Views/offers/service-options/filters.php` zuletzt – aktiviert die sichtbare Auswahl.

Keine Migration und keine neuen Assets. Additiver JSON-Schlüssel `additional_services_type_filter`: leer/beide, `additional_service`, `surcharge`. Vorhandene inhaltsversionierte JavaScript-Dateien bleiben unverändert. Das gesamte Paket vor Nutzung der Auswahl übertragen. Die hier genannten aktuellen Dateien ersetzen bei Überschneidungen die gleichnamigen Dateien früherer Zuschlags-/Frachtartpakete. Tests/Vorschauen nicht auf den Produktivserver hochladen.

Alle fünf Serverdateien unmittelbar vor Bereitstellung lesend mit dem lokalen Ausgangsstand verglichen: identisch. Lokale parallele Änderungen vor Übernahme erneut auf unveränderte Ausgangsbasis geprüft. Isolation und Ausgangskopien: `/private/tmp/weconnect-service-type-filter-20261020`.

Vor Upload die fünf Serverdateien sichern. Vor erstmaliger Nutzung ist Rückkehr zu diesen gesicherten Dateien möglich. Nach Speicherung eines einschränkenden Filters keine alten Leser zurückspielen, da sie wieder beide Typen ausgeben würden; stattdessen kompatible Vorwärtskorrektur. Keine Datenbankrücksicherung, kein Verlust zwischenzeitlicher Angebotsänderungen.

## Prüfung

- Neuer Integrationstest `tests/offer_service_type_filter_test.php` nutzt tatsächlichen Speicherservice, SQLite und serialisierte echte Formularfelder: Katalogübernahme mit neu gepostetem Filter, Länder-/Paketabgrenzung, Speichern/Wiederladen, beide Kategorien und Rückwechsel, individuelle Preise trotz geänderter Stammdaten, historische Metadaten, verborgene Kopien, unabhängiger Nachbarbaustein, ältere Formulare, ungültige Werte ohne Schreibwirkung, PDF-Inhalt/-Tabellen sowie Typmetadaten in Leerzeile und Hinzufügen-Vorlage. Der bestehende Frachtarttest wird dabei ebenfalls ausgeführt.
- Bestanden: Zuschlags-Katalog-/Speichertest, Zuschlags-PDF-Test für beide Vorlagen, Formularrenderer, Paketabgrenzung, individuelle Katalogparameter, individuelle Laufzeiten, Laufzeiten-Seitenumbruch einschließlich echter mPDF-/SimplePdf-Ausgabe, PDF-Reihenfolge, vorheriger Baustein/Speichern und Header-Rücksprung. Syntax der fünf Laufzeitdateien und drei neuen Test-/Vorschaudateien ohne Fehler. Bereits vorhandener PHP-8.5-Deprecation-Hinweis in `SimplePdf::text()` bleibt unverändert.
- Synthetische Browserprüfung mit tatsächlicher Bausteinview und Speicherservice: Zuschläge übernehmen, Auswahl speichern, leere Zusatzleistungskategorie, Rückwechsel zu beiden und Wiedererscheinen mit gleichem Preis. Gesamte Formularfläche auf Desktop 1440×1000 und Mobil 390×844 visuell geprüft, lange Leistungsnamen und leere Auswahl berücksichtigt. Drei Filter auf Desktop auf gleicher Oberkante, jeweils 44 px hoch; mobil gleiche Breite 342 px untereinander, Dokumentbreite 390 px ohne Überlauf. Rücksprung genau einmal im gemeinsamen Header. Vorhandene `uk-select`-Felder, Raster, `wc-accordion` und Speicherleiste erhalten. Keine CSS-/Layoutneugestaltung; vorhandene Abweichungen des Filter-/Formularbestands werden nicht nebenläufig umgebaut.
- Grafikprüfung erfolgreich, 459 bekannte Bestandsrisikosignale. Keine neuen CSS-Regeln. Nachweise in `checks.json` der isolierten Arbeitskopie; Vorschau in `tests/support/offer_service_type_filter_page.php` mit zugehörigem Router.

Grenzen: Browserfixture verwendet synthetische SQLite-/Sitzungsdaten und stubs an der Berechtigungsgrenze. Keine neue vollständige Rollen-/Mandantenabnahme, kein Produktivspeichern, kein Versand/Freigeben und keine Archivänderung. PDF-Layout selbst wurde in diesem Folgepaket nicht geändert; Auswahl/Tabellen werden fachlich getestet, bestehende beide Vorlagentests wiederholt. Die produktive Endabnahme bleibt nach Nutzerupload offen: normales Neuladen, editierbare Auswahl und gespeicherte Darstellung im freigegebenen Testfall bestätigen. Operatives Angebot 669 nicht als Schreibtest verwenden.

## Performance und Sicherheit

Typfilter ist ein linearer Durchlauf bereits geladener Positionen; keine zusätzlichen SQL-/Schemaabfragen, externen Aufrufe, Dateizugriffe, Abhängigkeiten oder persistenten Caches. Ohne Einschränkung wird die vorhandene Liste direkt zurückgegeben. Kein N+1-Zugriff und keine Schemaprüfung pro Position. Keine Behauptung einer gemessenen Beschleunigung.

Keine neuen Routen oder Zugriffswege. Bestehende aktive-Konto-/Sysadmin-, Mandanten-, Geräte-/MFA-, CSRF- und Schreibprüfungen bleiben am vorhandenen Speicherweg; Auswahl aus fester Werteliste und HTML-Escaping. Integrität der kopierten Preise und sichere Bereitstellung/Rückkehr risikobezogen berücksichtigt. NIS2-Einordnung und offizielle, am 20.10.2026 konsultierte Grundlagen siehe [Leistungstypkategorie Zuschläge](leistungen-zuschlaege.md#performance-und-sicherheit) und Betriebshandbuch `07-sicherheit-und-notfall.md`; keine neue rechtliche Betroffenheit durch diesen Filter, keine Konformitätsbehauptung. Organisatorische Pflichten bleiben beim Betrieb.
