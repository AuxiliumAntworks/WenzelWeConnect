# Typkategorie Zuschläge – 20.10.2026

Status: isoliert umgesetzt und lokal geprüft; abgegrenztes Paket im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Serverupload und keine produktive Abnahme. Nutzerentscheidung: eigene PDF-Tabelle in **Jahresofferte und Tagespreisofferte**.

## Verhalten

`/system/settings/services` und der bestehende Alias erhalten in Anlage/Bearbeitung und Typfilter die weitere Auswahl **Zuschläge** (`surcharge`). Vorhandene Leistungseinträge werden nicht automatisch umklassifiziert. Der gemeinsame Katalog bleibt global; vorhandene Rechte und fachliche Preisparameter bleiben unverändert.

Zuschläge stehen über den bisherigen Zusatzleistungsbaustein zur Verfügung, einschließlich Katalogübernahme, individueller Angebotskopie und Nachladen einzelner Katalogpositionen. Länder-, Frachtart- und Paket-/Stückgutfilter gelten ebenso wie für Zusatzleistungen. Die Auswahl der Laufzeiten bleibt getrennt. Der Typ wird mit der Angebotskopie gespeichert und bei Bearbeitung, Sortierung sowie Speichern mitgeführt. Alte Kopien ohne Typ bleiben in der bisherigen Zusatzleistungstabelle; keine spätere Interpretation anhand des Namens oder des aktuellen Katalogs. Archivierte PDFs werden nicht angefasst.

Im PDF folgt nach den bisherigen Zusatzleistungen eine eigene Tabelle mit Überschrift **Zuschläge**, sofern passende Positionen enthalten sind. Weitere Laufzeiten bleiben davor. Gleiches 50:50-Tabellenmuster wie bisher, Tarifspalte einschließlich Überschrift mit `pdf.table.numeric`, vollständige Beschreibungen, Länder, Staffeln und Preisangaben. Reihenfolge innerhalb jeder Kategorie bleibt erhalten. Der SimplePdf-Fallback erhält eine eigene Textsektion mit allen Werten. Bereits eingefrorene Angebotskopien übernehmen spätere Katalogänderungen nicht automatisch.

## Upload und Rückweg

**Zehn Laufzeitdateien, keine Migration.** Das bestehende `service_type VARCHAR(32)` und die vorhandenen Angebots-JSON-Daten reichen aus. Exakte SHA-256 und Reihenfolge in `leistungen-zuschlaege-upload.json`.

1. `app/Services/OfferServiceOptionsService.php`
2. `app/Services/OfferServicePieceGoodsScope.php`
3. `app/Views/OfferServiceOptionsRenderer.php`
4. `app/Views/offers/service-options/row.php`
5. `app/Views/offers/service-options/pdf.php`
6. `app/Views/offers/service-options/filters.php`
7. `app/Tenancy/TenantOfferPdfServices.php`
8. `app/Services/OfferServicesSettingsService.php`
9. `app/Views/settings/services.php`
10. `app/Services/OfferServiceCatalogService.php` **zuletzt**: aktiviert die neue Typauswahl erst nach den Lesern/Schreibern.

Nur diesen Umfang an den vorgesehenen relativen Pfaden hochladen; Tests und synthetische Vorschauen nicht ins öffentliche Webverzeichnis übertragen. Keine CSS-/JS-Änderung und daher kein neuer Assetstand erforderlich. Die bestehende inhaltsversionierte JavaScript-Komponente übernimmt das neue verborgene Metadatenfeld bereits bei Katalogübernahme und Neunummerierung.

Betroffene Serverdateien vor Bereitstellung ausschließlich lesend über die vorhandene verschlüsselte Verbindung mit der Ausgangsbasis verglichen: alle zehn identisch. Vorhandene parallele Projektänderungen bleiben erhalten. Arbeitskopie und Ausgangs-/Serverkopien: `/private/tmp/weconnect-service-surcharges-20261020`.

Vor Upload Serverdateien sichern. Vor erster Nutzung kann das gesamte Paket auf den gesicherten Ausgangsstand zurückgesetzt werden. **Nach Speicherung von Zuschlägen keine alten Leser/Schreiber zurückspielen:** Sie kennen den Typ nicht und könnten Zuschläge als Zusatzleistungen behandeln oder aus dem Katalogangebot ausfiltern. Dann kompatible Vorwärtskorrektur unter Erhalt der gespeicherten Typen; keine Datenbankrücksicherung. Offene Bestandsformulare ohne neue Metadaten bleiben für bisherige Positionen kompatibel; vollständige Paketübertragung vor erster Zuschlagsanlage erforderlich.

## Nachweise und Grenzen

Synthetische SQLite-Daten, keine Produktivschreib- oder Versandtests. Neue Tests:

- `tests/offer_service_surcharges_test.php`: echte Katalogspeicherung und erneutes Laden, Typfilter, Paketabgrenzung, Übernahme, Serialisierung der tatsächlichen Formularfelder, JSON-Speicherung/Wiederladen, historische Kopien, getrennte Tabellen, leere Kategorie, Escaping, Tarifausrichtung, Mandanten-PDF-Typvalidierung und unverändert eine Katalogabfrage.
- `tests/offer_service_surcharges_pdf_test.php`: beide Vorlagen mit echtem Dokumentrenderer/mPDF, lange Inhalte über mehrere Seiten, Euro-/Prozenttarife, Mindestbetrag und „auf Anfrage“ sowie SimplePdf-Inhalte. Drei synthetische PDFs mit insgesamt neun Seiten gerendert und vollständig visuell geprüft.
- Bestehende Tests für Leistungssuche, eigene Katalogparameter, Paketbereich, Frachtartfilter, Formularrenderer, PDF-Reihenfolge, Laufzeit-Seitenumbruch, eigene Laufzeitparameter und Parametertexte bestanden. Formularrenderer-Test zählt nun das zusätzliche verborgene Typfeld mit.
- Vier weitere Tests scheitern **identisch bereits im Ausgangsstand**: `offer_service_options_reorder_test.php` (Erwartungsdaten ohne inzwischen vorhandene `price_texts`), `offer_service_options_service_test.php` (überholte Erwartung ohne Kataloglesen im Editor), `offer_additional_transit_test.php` und `offer_additional_transit_pdf_test.php` (ungeteilten Preistext im HTML erwartet; bestehende Ausgabe trennt Betrag und Einheit). Diese Bestandsabweichungen nicht durch Änderungen fremder Fachlogik verdeckt. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.
- Syntax der zehn Laufzeitdateien und neuen Tests geprüft. Grafikcheck ausgeführt: 459 bestehende Risikosignale; keine CSS-Regel ergänzt. Beispielausgabe ohne Zuschläge vor/nach Änderung im HTML- und Textweg bytegleich.

Browser: produktiven Ausgangsstand lesend auf Desktop/Mobil aufgenommen. Isolierte neue Auswahl, Typfilter, Zurücksetzen, lange Bezeichnung und vollständige Formularfläche bei 1440 und 390 px visuell geprüft. Filterfelder und Parameter/Aufpreis am Desktop gleich hoch (44 px) und bündig; Dokumentbreite jeweils gleich Viewportbreite. Rücksprung genau einmal im gemeinsamen Seitenkopf mit unverändertem Ziel. Bestehende Formular-/Accordion-Komponenten verwendet. Synthetische Katalogposition im Browser ergänzt, Baustein gespeichert, erneut geladen und beide Zuschlagskopien in der eigenen PDF-Vorschautabelle bestätigt.

Bestehende lokale Abweichungen (u.a. 14-px-Radien/helle Filterfläche der Leistungsverwaltung gegenüber den allgemeinen Grafikregeln sowie bestehende Textarea-/Pflichtfehlermuster) bleiben außerhalb dieses Auftrags. Keine Formularneugestaltung oder neue Pflichtfelder. Vollständige Produktivnavigation, reale Rollenvarianten, produktive Editorinitialisierung und produktiver PDF-Stand sind damit nicht abgenommen. Neue Kategorien sind keine neuen Einstellungsmenüpunkte.

Offen: Nutzerupload; danach normales Neuladen und lesende Zielabnahme von Typauswahl/Filter auf Desktop/Mobil. Die neue PDF-Ausgabe im Zielsystem anhand eines ausdrücklich dafür bestimmten Angebots prüfen; keine operativen Daten zum Test umstellen. Abschlusskriterium: tatsächlich ausgelieferte Kategorie und eigene Zuschlagstabelle in beiden Vorlagen bestätigt.

## Performance und Sicherheit

Keine zusätzlichen SQL-/Schemaabfragen, externen Aufrufe, Dateizugriffe oder persistenten Caches im geänderten Ablauf. PDF-Gruppierung linear in der Positionszahl, stabile Reihenfolge; vorhandene Tabellen bleiben umbrechbar. Vergleichbarer isolierter Settings-Service-Lauf mit 5.000 synthetischen Einträgen und 20 Aufrufen (View ausgeblendet): vorher 3.325,57 ms, nachher 3.273,18 ms; beide 20 Katalogabfragen und 12 MiB Spitzenspeicher. Einzelmessung, kein Produktionsbenchmark und keine Beschleunigungsbehauptung. Details: `performance.json` in der Arbeitskopie.

Keine neuen Routen oder Berechtigungen. Bestehende Login-/Geräte-/MFA-, aktive-Konto-/Sysadmin-, Mandanten-, CSRF- und transaktionale Schreibprüfungen bleiben in ihren bestehenden Aufrufen; Auth-Grenzen in den SQLite-Fixtures gestubbt, keine neue vollständige Rollenabnahme behauptet. Typauswahl stammt aus festem Katalog, neue gespeicherte PDF-Typen werden validiert, Textausgabe bleibt escaped. Kein Secret, keine neue Abhängigkeit oder externe Runtime-URL.

NIS2 risikobezogen: sichere Ausgabe, Integrität der gespeicherten Preis-/Typstände, begrenzte Datenverarbeitung, kompatible Bereitstellung und Rückweg berücksichtigt. Offizielle Grundlagen am 20.10.2026 erneut konsultiert: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) (Volltextzugriff durch JavaScript-Prüfung begrenzt) und [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) zu gestaffeltem Inkrafttreten/Übergängen. Keine neue rechtliche Einordnung des Unternehmens durch diese Typkategorie; organisatorische Betroffenheit, Meldeprozesse und Backup-/Wiederherstellungsverantwortung bleiben gemäß `07-sicherheit-und-notfall.md` beim Betrieb. Keine NIS2-Konformitätsbehauptung.
