# Mandantendesign: Grundwerte und Vorschauen

Stand: 02.10.2026. Auftrag: Verwaltung, Musterseite und PDF-Bildschirmvorschau vervollständigen. Eine zusätzliche Anbindung operativer Arbeitsseiten oder PDF-Erzeuger ist ausdrücklich nicht Teil dieses Pakets.

## Bedienung

Der erste freigegebene Reiter heißt **Grundwert**, danach folgen die berechtigten Mandanten. Die gemeinsame Navigation `wc-tenant-switcher` bleibt erhalten. Ohne explizite Auswahl bleibt die bestehende Auswahl des ersten berechtigten Mandanten wirksam; `scope=0` öffnet den Grundwert.

Je Einstellung bedeutet **Eigene Werte**: Häkchen gesetzt, lokale Eingabe aktiv. Ohne Häkchen steht **Grundwert verwenden**, der aktuell wirksame Grundwert ist sichtbar und die Eingabe gesperrt. Das gilt auch für Schriftwahl und Logo. Beim Zurückwechseln im selben Formular wird die zuvor eingegebene eigene Text-/Schriftauswahl wiederhergestellt. Ein ausgewählter Logo-Upload wird beim Wechsel zur Vererbung verworfen; er wird nicht stillschweigend übernommen. Die Gesamtrücksetzung bereitet Vererbung für alle Werte vor.

Alle Quellwechsel werden erst über **Änderungen als Vorschau prüfen → Design speichern** gespeichert. Eine explizit eigene leere Zeichenfolge oder ein eigener Wert, der dem Grundwert entspricht, bleibt eine eigene Einstellung. Kopieren bleibt eine unabhängige Kopie. Die Historie und Wiederherstellung bleiben erhalten. Ändert sich zwischenzeitlich der Grundwert oder das Profil, müssen Vorschau und Speichern neu auf dem aktuellen Stand vorbereitet werden.

Grundwerte und beide Versionsstände werden gemeinsam gelesen. Schreibrechte, Live-Sysadmin-Prüfung einschließlich Sperre/Rollenentzug, CSRF und signierte Formularbindung bleiben bestehen. Es werden keine Berechtigungen oder Mitgliedschaften angelegt.

Die vollständigen bisherigen Einstellungen unter `/system/settings/design` bleiben erreichbar. Die bisher vorbereitete automatische Weiterleitung auf die kleinere Mandantendesign-Verwaltung entfällt. Ein zusätzlicher Link in der Designnavigation führt berechtigte Benutzer zu diesen globalen Einstellungen.

## Bestand und Wirkungsgrenze

Dieses Paket ändert keine gespeicherten Designprofile, globalen Designwerte, Angebote, Archive oder Briefpapiere. Es führt keine neue operative Designanbindung ein. Neue, erbende Profile verwenden weiterhin den vorhandenen neutralen Kataloggrundwert: WeConnect-Bezeichnung, kein Wenzel-Logo und keine Wenzel-Firmenangaben. Vorhandene eigene Mandantenwerte bleiben erhalten.

**Bereits vorhandene Verbraucher beachten:** `TenantOfferPdfDesign` und `TenantTenderOverview` lesen bestehende Designprofile. Ein späteres bewusstes Speichern von Grundwerten oder Mandantenwerten kann diese bereits angebundenen Ausgaben beeinflussen. Die Verwaltung ist daher kein von allen operativen Verbrauchern abgetrennter Testbereich. Bereits erzeugte/archivierte PDFs werden durch dieses Paket nicht neu erzeugt oder überschrieben. Keine produktiven Profiländerungen allein zur Abnahme vornehmen.

## Bereitstellung und Aktivierung

Der Nutzer lädt ausschließlich die acht Laufzeitdateien aus `mandantendesign-grundwerte-upload.json` an ihre vorhandenen relativen Pfade hoch. Controller, Service, Views und beide Assets bilden ein gemeinsames Paket. Die Asset-URLs enthalten Inhalts-Hashes. Tests gehören zur lokalen Projektübergabe und müssen nicht auf den Produktivserver.

Keine neue Migration. Voraussetzung sind die vorhandenen Design-/Menütabellen aus Migrationen 344 und 345 sowie das vorhandene vollständige Grundprofil. Diese historischen Migrationen nicht bearbeiten oder als Daten-Reset wiederholen. Vor Aktivierung die installierten Migrationen und vorhandenen Profile einschließlich Wenzel lesend abgleichen; keine vorhandenen Werte durch Katalogdefaults ersetzen.

Am 02.10.2026 wurde ausschließlich lesend festgestellt: `TENANT_PERMISSION_UI=1`, kein gesetztes `TENANT_DESIGN_UI`. Deshalb zeigt die produktive Musterseite bisher keine Mandantenreiter. Nach gemeinsamem Upload und Prüfung der bestehenden Profile ist für die vorhandene Designverwaltung `TENANT_DESIGN_UI=1` erforderlich. Dieser bestehende Schalter schaltet auch die bereits vorbereitete Menüverwaltung frei; das Paket ändert dort keine Konfiguration. Die Aktivierung wurde nicht ausgeführt.

Vor Austausch Serverfassungen sichern und erneut auf zwischenzeitliche Änderungen vergleichen. Beim Rückweg den vorherigen Schalterzustand wiederherstellen und das zusammengehörige Dateipaket zurücknehmen; gespeicherte Profile, Historie und zwischenzeitliche Geschäftsdaten behalten, keinen Datenbank-Restore durchführen.

## Prüfung und offene Abnahme

Isolierte Arbeitskopie: `/private/tmp/weconnect-design-inheritance-20261002/work`. Synthetische Datenbank ausschließlich über die markierte lokale Unix-Socket-Instanz.

- MariaDB-Regression mit echtem Designservice und Controller: Vererbung, fehlende deaktivierte POST-Felder, Vorschau ohne Speicherung, Speichern/erneutes Lesen, gleichlautende und leere eigene Werte, Wiederaufnahme der Vererbung, Versionskonflikte, ungültige Eingaben, fremde Mandanten, reine Leser, gesperrtes Konto, Sysadmin ohne Grant und Rollenentzug, Kopieren, Wiederherstellung und Audit-Rollback bestanden.
- PHP-Syntax, JavaScript-Syntax, Musterseiten-Viewtest, Verwaltungsfreigaben und bestehender Designbutton-Test bestanden.
- Im Browser die echte Formular-View mit synthetischen Daten vollständig bei 1440 und 390 px visuell geprüft: eigene/geerbte und leere Werte, lange Mandantenbezeichnung, Logoanzeige, Schriftwechsel und Rücksetzung, Leserechte sowie Grundwertformular. Desktop-Feldpaare einschließlich Schrift/Textgröße und Logo-Höhe/Upload haben gleiche Oberkanten und Höhen. Gemeinsames `wc-form-grid` mit zwei Spalten, mobil eine Spalte. Inhalts-Hash-URLs nach normalem Neuladen geprüft.
- Bestehende Musterseiten- und PDF-Bildschirmvorschau mit gemeinsamer Reiternavigation geprüft. Keine tatsächliche PDF-Erzeugung geändert.
- Der gezielte Design-Audit meldet weiterhin genau die schon vorhandene Regel `font-family: inherit` in `tenant-design.css`; die hinzugefügten Regeln bringen keine neuen Auditmeldungen. Keine Umgestaltung unbeteiligter Komponenten.

Offen bis zum Nutzerupload: produktiver Schema-/Profilabgleich, Aktivierung und Abnahme der tatsächlich ausgelieferten Ansichten auf Desktop/Mobil mit normalem Neuladen. Der neue Stand ist lokal geprüft und im Projektordner bereitgestellt, nicht hochgeladen, nicht aktiviert und noch nicht produktiv abgenommen. Der aktualisierte eigenständige Playwright-Test und der bestehende HTTP-Gesamttest wurden in dieser Arbeitskopie nicht als vollständige Testprogramme ausgeführt; die geänderten Abläufe wurden über den Browser beziehungsweise den isolierten Controller-/MariaDB-Test geprüft.
