# Mehrere interne und externe Lagerorte

Stand: 15.10.2026. Lokal geprüft und für den Nutzerupload vorbereitet. Upload, Aktivierung und Prüfung im Zielsystem stehen aus.

## Bestätigter Umfang

Im Angebotsbaustein zwei getrennte Mehrfachauswahlen für interne und externe Lagerorte. Die externe Stammliste wird in den bestehenden Lagerlogistik-Einstellungen separat gepflegt: Name, Adresse und Anlieferzeiten. Interne Auftragsmails haben je ausgewähltem Lager zwei unabhängige Schalter: „Auftragsmail im Lagerbaustein anzeigen“ und „Auftragsmail im Kontaktbereich anzeigen“. Bestehende Einzelauswahlen starten mit beiden Anzeigen eingeschaltet. Mailadresse und Anzeigename bleiben sichtbar; die Stammdatenpflege bleibt im bisherigen Einstellungsbereich.

Alle PDF-Vorlagen mit diesem Baustein verwenden die erweiterte reguläre mPDF-Ausgabe. Pro internem Standort erscheinen Name, gegebenenfalls Auftragsmail und vorhandene Anlieferzeiten. Pro externem Standort erscheinen Name, Adresse und vorhandene Anlieferzeiten. Keine erfundenen Zeiten bei fehlenden Angaben. SimplePdf bleibt auf ausdrücklichen Nutzerwunsch unverändert.

Das vorhandene Label-Wert-Muster und die Leistungs-/Preistabelle bleiben erhalten; die letzte Tarifspalte bleibt rechtsbündig. Die Oberfläche verwendet `wc-form-grid`, `wc-field`, `wc-check` und die bestehende `wc-accordion`-Standortkarte. Desktop: zwei Lagerauswahlen nebeneinander; Mobil: untereinander. Rücksprung bleibt im gemeinsamen Kopfbereich. Keine neue Route oder Einstellungsnavigation.

## Speicherung und Bestandsschutz

Zusätzliche Angebotswerte `warehouse_locations` und `warehouse_external_locations` liegen im vorhandenen Baustein-JSON. Die bisherigen Einzelfelder werden aus dem ersten internen Lager weitergeführt. Die externe Stammliste liegt als optionaler Schlüssel `external_locations_json` in `tenant_warehouse_catalogs.values_json`. **Keine neue Datenbankmigration.** Voraussetzung ist die bereits vorhandene Lagerkatalogfunktion einschließlich Tabellen aus Migration 354.

Interne und externe Namen werden getrennt aufgelöst; derselbe Name darf in beiden Kategorien vorkommen. Neue Auswahlen stammen ausschließlich aus dem Katalog des vorhandenen Mandantenkontexts. Bereits gespeicherte Orte, Mailadressen und Adressen bleiben bei erneuter Speicherung erhalten, auch wenn der Stammsatz inzwischen geändert/entfernt wurde. Ein bewusstes Entfernen und erneutes Speichern kann die Auswahl löschen; eine spätere neue Auswahl übernimmt aktuelle Stammdaten. Erfasste PDF-Stände enthalten den passenden Katalog einschließlich Zeiten, ohne spätere Live-Abfragen. Bestehende Archive/PDF-Dateien werden nicht neu geschrieben.

Alte/partielle Formulare ohne Mehrfachauswahl-Marker erhalten neue Auswahlfelder und den externen Katalog. Eine widersprüchliche Änderung des einzelnen Lagers aus einem alten Formular nach bereits gespeicherter Mehrfachauswahl wird mit gezieltem Neuladehinweis abgewiesen. Leere neue Listen ersetzen Vorlagenwerte vollständig; entfernte Lager werden nicht durch rekursives Mischen wieder eingefügt. Die üblichen Angebots-, Versions-, CSRF- und Mandantenprüfungen bleiben bestehen. Versand und Freigabe werden durch die Anzeige-Schalter nicht verändert.

## Upload und Rückweg

Die vollständige Liste mit SHA-256 und Reihenfolge steht in [lagerorte-mehrfachauswahl-upload.json](lagerorte-mehrfachauswahl-upload.json). **18 Laufzeitdateien** an ihren vorhandenen relativen Pfaden im Projektordner; drei davon neu. Tests, Nachweise und Handbuch nicht als Laufzeitdateien hochladen. Das Manifest ist eine Liste, kein Filter für „Upload Changed Files“.

Vorher betroffene Serverdateien sichern. Ausschließlich dieses Paket übertragen; parallele Änderungen anderer Aufträge erhalten. Die Reihenfolge ist für den laufenden Betrieb vorbereitet:

1. Neue Katalogklassen, kompatibler Katalogleser, PDF-Katalog und Katalog-Schreibservice.
2. Daten-/Kontakt-/PDF-Services und Renderer. Der Renderer unterstützt während des Übergangs auch die alten Views.
3. Neue Auswahl-Teilview, Standortkarte, beide JavaScript-Dateien, PDF-View, Angebotsformular und zuletzt die Einstellungsview.

Neue JavaScript-Dateien unterstützen auch die alten ausgelieferten Formulare. Bestehende Inhalts-Hashes in den Script-URLs werden automatisch aktualisiert. Alle Dateien vollständig übertragen, bevor erstmals externe Lager gepflegt oder neue Mehrfachauswahlen produktiv gespeichert werden. Es gibt keinen zusätzlichen Feature-Schalter und keine Wartungs-/Schreibsperre. Nach vollständigem Upload normales Neuladen und tatsächlich geladene Asset-URLs prüfen.

**Rückweg:** Solange noch keine neuen Werte gespeichert wurden, ist der gesicherte zusammengehörige Ausgangsstand wiederherstellbar. Sobald externe Katalogdaten oder Mehrfachauswahlen bestehen, darf nicht pauschal auf alte Leser/Schreiber zurückgerollt werden: alte Katalogparser kennen den zusätzlichen Schlüssel nicht. Kompatible Leser und datenerhaltende Schreibservices aus Phase 1/2 behalten; bevorzugt vorwärts korrigieren. Ein vorübergehender UI-Rückweg zeigt nur das erste Lager und ist keine vollständige fachliche Wiederherstellung der Mehrfachauswahl. Kein Datenbankrestore, kein Löschen neuer JSON-Werte, keine Änderung zwischenzeitlich entstandener Angebote oder Archive. Betriebliche Entscheidung und Prüfung vor einem solchen eingeschränkten Rückweg erforderlich.

## Prüfungen und Nachweise

Isolierte Arbeitskopie `/private/tmp/weconnect-warehouse-multiple-20261015/work`, keine Produktiv-`.env`, ausschließlich synthetische SQLite-/MariaDB-Daten. Betroffene Bestandsdateien vor Umsetzung und vor Bereitstellung lesend per SFTP GET mit strikter Hostschlüsselprüfung mit dem lokalen Ausgangsstand verglichen. Alle 18 abgefragten Dateien stimmten überein; davon 15 in diesem Paket geändert. Lokale Änderungen vor Übernahme erneut gegen den gesicherten Ausgangsstand geprüft.

Bestanden:

- Syntax aller Laufzeit- und Testdateien; acht passende PHP-Regressionen für Lagerdaten, Renderer, Blockdaten, Kontakte, Anlieferzeiten, Katalog und erfasste PDFs.
- `offer_warehouse_multiple_test.php`: zwei Gruppen, gleiche Namen, persistiertes JSON/Wiederladen, unabhängige Mail-Schalter, vollständiges Leeren, Vorlagenwerte, Altformulare, fremde Auswahlwerte, HTML-Escaping und eingefrorene PDF-Daten.
- `tenant_warehouse_catalog_mariadb_test.php`: tatsächlicher Katalog-Schreibservice auf lokaler netzwerkloser MariaDB, externer Katalog/Adresse/Zeiten, Wiederladen, alte Formulare, Versionskonflikt, ungültige Zeiten, aktiver Sysadmin ohne Mitgliedschaft/Einzelgrant, normaler berechtigter/nicht berechtigter Benutzer, gesperrtes Konto, Rollenentzug, gewählte Rollenansicht und atomarer Abbruch bei Auditfehler.
- `offer_warehouse_multiple_pdf_test.php`: tatsächliches mPDF für Jahres-/Tagespreisofferte, zwei interne und zwei externe Lager, Mail-Schalter, leere Auswahlen gegen Vorlagenwerte, sehr lange Namen/Adressen und acht externe Lager mit zwölf Zeitfenstern je Werktag. Je Vorlage zwei bzw. fünf Seiten; alle unterschiedlichen Rasterseiten visuell geprüft, keine abgeschnittenen Inhalte/Überlagerungen, null Live-Abfragen im erfassten PDF-Pfad.
- `warehouse_multiple_browser_test.cjs`: Desktop 1440 px/Mobil 390 px, gesamte Formularfläche, lange Namen, Auswahl/Entfernen, Suche/keine Treffer, unabhängige Schalter, Speichern/Wiederladen, externe Adresse und mehrere Zeitfenster, Überschneidungsfehler/Behebung, fluchtende Suchfelder, kein horizontaler Überlauf und genau ein Kopfrücksprung.
- `warehouse_multiple_transition_browser_test.cjs`: alte Views mit finalen Services und Assets, alte Einzelauswahl und alte Katalogpflege weiter bedienbar. Finaler Renderer mit alter PDF-View ebenfalls geprüft.
- Design-System-Audit für geänderte Views und Einstellungs-JS bestanden. Gesamter strenger Audit meldet ausschließlich den unveränderten HTML-Escape-Text `&#039;` in `offer-warehouse.js` fälschlich als Hex-Farbe. Grafikrichtlinien-Check: keine Treffer in geänderten Webdateien; bestehende projektweite Warnungen separat protokolliert.

Nachweise liegen unter `_docs/pruefnachweise/lagerorte-mehrfachauswahl/`. Browserfixture verwendet echte Views/Services/Assets und synthetische lokale Endpunkte, nicht den vollständigen produktiven Auth-/HTTP-Pfad. Die Katalog-Schreibberechtigung wird zusätzlich mit dem echten MariaDB-Service geprüft. Testfixture und SQLite-Dateien niemals produktiv bereitstellen.

Reproduktion: lokale synthetische MariaDB über `bash tools/local-test/mariadb.sh start`, danach PHP-Tests. Browserfixture in isolierter Kopie mit `WAREHOUSE_MULTI_BROWSER_DB=/private/tmp/weconnect-warehouse-multiple-20261015/browser.sqlite php -S 127.0.0.1:8097 -t public tests/support/warehouse_multiple_router.php`; Playwright/Chrome mit `NODE_PATH` auf die lokale Playwright-Installation und `WAREHOUSE_MULTI_SCREENSHOTS` auf ein Verzeichnis unter `/private/tmp/weconnect-warehouse-multiple-…`. Übergangstest ausschließlich mit vorübergehend eingesetzten alten vier Warehouse-Views in isolierter Kopie; anschließend finale Views wiederherstellen.

## Offene Abnahme und bekannte Grenzen

- Nach Nutzerupload: tatsächliche Einstellungen und Angebotsbaustein 658/9038 auf Desktop/Mobil lesend prüfen, geladene Assets bei normalem Neuladen kontrollieren und reguläres mPDF prüfen. Keine operativen Angebote als Test ändern; produktive Schreib-/Versandtests nur mit gesondert autorisiertem Testfall. Kein Upload und keine produktive Abnahme durch diesen Auftragsschritt.
- Produktive Browseransicht war nicht authentifiziert verfügbar. Referenz: Nutzerscreenshot und tatsächlich ausgelieferte Serverdateien; visuelle Vergleiche erfolgten in der isolierten Fixture. Vollständige produktive Anlage/Kopie/Version/Freigabe/Versand/Kundenlink-/Archivkette nicht erneut ausgeführt. Keine neue Versand-/Statuslogik.
- Bestehender Modulbutton „Modul hinzufügen“ bricht auf 390 px ungünstig um; im Vorher-/Nachherbild unverändert, außerhalb der Lagerauswahländerung. Ebenso vorhandener doppelter Einstellungstitel und strukturierte Textfelder außerhalb der Standortkarten nicht umgestaltet. Keine pauschale Design-Konformitätsbehauptung.
- Bereits im unveränderten Ausgangsstand nachgewiesener unabhängiger Fehler `tenant_offer_pdf_logistics_parity_test.php` → `tenant_offer_pdf_settings_parity_test.php:62` („Page/font settings differ from existing path“) bleibt separat offen; nicht als bestanden gezählt.
- Sehr lange Lagerangaben dürfen innerhalb der vorhandenen Metadaten-Tabelle auf Folgeseiten umbrechen. Fehlende Zeiten bleiben leer; SimplePdf unterstützt die Erweiterung auf ausdrücklichen Nutzerentscheid nicht.

## Sicherheit und NIS2

Betroffene Risiken: mandantenfremde Auswahlen, eingeschleuste Ausgabetexte, Datenverlust bei Altformularen, Rechteentzug zwischen Anzeige und Speicherung, nicht nachvollziehbare Stammdatenänderungen und inkompatibles Zurückrollen. Maßnahmen: bestehender Mandantenresolver, serverseitige Katalogbindung, begrenzte/typgeprüfte JSON-Felder, Zeitfenstervalidierung, HTML-Escaping, datenerhaltende Übergangslogik, aktuelle Account-/Rollenprüfung innerhalb der Schreibtransaktion mit gemeinsamem `SysadminAccess`, Versionsprüfung und atomare Katalog-Protokollierung. Negativtests und Rückweg oben dokumentiert. Keine neuen Abhängigkeiten, externen URLs, Secrets, Jobs oder Änderungen an MFA/Geräteprüfung. Keine Nachrichten versandt.

Rechtliche Grundlage und am selben Tag geprüfter offizieller Quellenstand: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28, 31–35 und 51; [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Art. 20/21/23. Siehe Quellen-/Abrufgrenzen im Vorgängerpaket `lager-anlieferzeiten-pdf.md`. Konkrete organisatorische Betroffenheit, Betriebsverantwortung, Meldeprozesse und Backup-Verantwortung verbleiben beim Betreiber gemäß `07-sicherheit-und-notfall.md`. Keine Behauptung einer NIS2-Konformität durch diese Codeänderung.
