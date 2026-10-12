# Lagerlogistik: gespeicherte Modularten im Angebotsbaustein

Stand 08.10.2026: isoliert umgesetzt und lokal geprüft; drei Laufzeitdateien im normalen Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Ursache und abgegrenzte Korrektur

Die Einstellungsseite `/system/settings/warehouse-logistics` speichert Modularten und Einheiten in `tenant_warehouse_catalogs`. Der produktive Lagerlogistikbaustein las diese beiden Werte noch aus `offer_settings`. Dadurch fehlten die neu angelegten Modularten Selbstabholung, Fotodokumentation und Belabelung der Ware in Angebot 658 / Baustein 9038.

`SettingsReader` verbindet ausschließlich `warehouse_logistics_module_types_text` und `warehouse_logistics_unit_options_text` mit dem gepflegten Mandantenkatalog. Bestehende Formularauswahl, dynamisch hinzugefügte Module, Normalisierung beim Speichern und gemeinsame PDF-Ausgabe nutzen damit dieselbe Quelle. Der bisherige operative Weg bleibt dem Wenzel-Mandanten über dessen Code zugeordnet; keine feste ID und keine Ableitung aus einem fremden Browser-Arbeitsmandanten. Explizite Mandantenaufrufe und der lokale Pilot behalten ihren eigenen Kontext. Bereits erfasste Mandanten-PDF-Kataloge bleiben unabhängig.

Standorte, Auftragsmail, inkludierte Services und Lagerarten werden in diesem Auftrag nicht auf andere Quellen umgestellt. Bestehende Preise, Titel, Beschreibungen, Datenbankinhalte, Rechte, Freigaben, Routen, Views, CSS und JavaScript bleiben unverändert. Keine Katalogzeilen oder Angebotsdaten werden migriert. Die bisherige Einheiten-Ersatzregel bei neuen Modularten ohne eigene Einheit bleibt bestehen.

Der neue Reader hält den Katalog je Verbindung und Mandant im Arbeitsspeicher. Eine erfolgreiche Einstellungsspeicherung verwirft diesen Cache. Bei installiertem Mandantenkatalog führen fehlende oder beschädigte Mandantenwerte nicht zu einem Rückfall auf globale/fremde Daten. Nur ein noch nicht migrierter alter Betrieb ohne Katalogtabelle behält seinen alten Lesepfad; der Mandantenpilot erlaubt diesen Rückfall nicht.

## Upload

Genau diese drei PHP-Dateien in dieser Reihenfolge hochladen; Prüfsummen und Ausgangsstände stehen in `lagerlogistik-modulkatalog-upload.json`:

1. `app/Services/TenantWarehouseCatalogReader.php` (neu)
2. `app/Tenancy/TenantWarehouseCatalogSettings.php`
3. `app/Services/SettingsReader.php`

Kein Projekt-Gesamtupload. Keine Migration, kein Konfigurationsschalter, keine Wartungssperre. Bereits installierte Katalogmigration 354 ist im aufgenommenen Serverstand vorhanden. Die neue Klasse muss vor ihren beiden Aufrufern vorhanden sein. Vor Upload die beiden bestehenden Dateien sichern und spätere Serveränderungen erhalten. Normales Neuladen genügt; keine Frontendassets geändert.

Rückweg vor Nutzung neuer Modularten: beide bisherigen Dateien aus der Sicherung gemeinsam zurücknehmen; die ungenutzte neue Klasse kann liegen bleiben. Sobald Angebote mit neu verfügbaren Modularten gespeichert wurden, den alten globalen Leser nicht wieder einsetzen: Er könnte unbekannte Typen bei späterer Bearbeitung normalisieren. In diesem Fall den neuen Leser beibehalten und einen gezielten Vorwärtsfix verwenden. Keine Datenbank- oder Archivwiederherstellung.

## Nachweise und Grenzen

- Tatsächlich ausgelieferte Einstellung und Angebotsauswahl im Browser lesend verglichen. Zehn relevante Serverdateien vor Umsetzung und erneut vor Übernahme ausschließlich lesend per SFTP mit dem lokalen Ausgangsstand verglichen; alle identisch. Kein Angebotsformular gespeichert und kein PDF-/Versand-/Freigabevorgang produktiv ausgelöst.
- Neuer `warehouse_catalog_runtime_test.php`: gezielte Reproduktion mit dem alten Server-Reader schlägt am veralteten Katalogzugriff fehl; Korrektur besteht. Reale PHP-Dienste und SQLite prüfen alle drei zusätzlichen Typen, Formular- und JavaScript-Katalog, Preis null/leer, eigene Titel, Speichern/Wiederladen synthetischer JSON-Bausteine und PDF-Inhalte. Explizit fremde, fehlende, ungültige und nicht eingerichtete Mandanten sowie Kompatibilität ohne Migration geprüft.
- Native MariaDB in einer frischen, markierten, nur per lokalem Socket erreichbaren Testinstanz: Einstellungs-Speichern, Cache-Aktualisierung, PDF-Katalogerfassung, Mandantentrennung, Versionskonflikt und wiederholbare Migration bestanden. Die vorhandene allgemeine Testinstanz hatte fehlende Systemtabellen; ihre Daten wurden nicht repariert oder gelöscht.
- Bestehende Regressionen bestanden: `shared_infrastructure_services_test.php`, `offer_warehouse_service_test.php`, `offer_warehouse_renderer_test.php`, `offer_warehouse_reorder_test.php`, `offer_warehouse_add_module_test.js`, `tenant_offer_pdf_warehouse_test.php`. PHP-Syntax der drei Laufzeitdateien und beiden Tests geprüft.
- Synthetische Browserprüfung bei 1440 px und 390 px: neue leere Pflichtauswahl, alle drei Optionen, Auswahlwechsel Fotodokumentation/Belabelung mit passenden Einheiten, automatische und lange eigene Bezeichnung. Gesamte betroffene Formularfläche visuell geprüft, mobil ohne horizontalen Überlauf. Gemeinsames `wc-accordion` und bestehendes Formularraster bleiben erhalten. Derselbe Katalog ergibt vor/nach Änderung identisches Formular-HTML.
- Rücksprung unverändert über `page_back_action()` im gemeinsamen Kopf; produktiven Desktop- und schmalen Mobilkopf lesend geprüft. Keine Viewänderung. Bestehender mobiler Wortumbruch des Buttons „Modul hinzufügen“ erneut gesehen; bereits in `lagerlogistik-module-akkordeons.md` dokumentiert und außerhalb dieser Datenquellenkorrektur belassen. Keine pauschale Designkonformität behauptet. Grafikrichtliniencheck ausgeführt, keine Fundstelle in den drei Laufzeitdateien.

Offene Abnahme: Nach Nutzerupload Angebot 658 / Baustein 9038 normal neu laden und die drei zusätzlichen Modularten in vorhandenen und neu hinzugefügten Auswahlfeldern auf Desktop/Mobil lesend bestätigen. Produktives Speichern nur mit einem konkret freigegebenen Testfall; lokaler Speicher-/Wiederlade-/PDF-Nachweis ist keine produktive Workflowabnahme. Upload und Zielsystemprüfung bleiben getrennte Schritte.
