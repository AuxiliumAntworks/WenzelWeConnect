# Angebotsdetail: einmalige Kontaktkatalog-Vorbereitung

Stand: 12.10.2026. Nutzerentscheidung: „Einmalige Pflege bei Bereitstellung“. Lokal geprüftes Paket; noch nicht hochgeladen oder produktiv ausgeführt.

## Wirkung

Die bisher beim Öffnen wiederholte Pflege der globalen Bausteine `wenzel.contact_group` und `wenzel.booking_contact_placeholder` sowie ihrer Gruppen erfolgt durch einen ausdrücklichen Bereitstellungslauf. Der bestehende Detaildienst ruft diese Pflege anschließend nicht mehr auf. Automatische Struktur und Einleitung sowie deren Bearbeitungsrecht, Sperrprüfung, Reihenfolge und Fehlerrückmeldungen bleiben erhalten.

Das Werkzeug verwendet die bestehenden, gegen den Server verglichenen Standardwerte. Es verändert keine Angebote, Angebotsinstanzen, historischen PDFs, Kontakte, Mitgliedschaften oder Berechtigungen. Vor erfolgreicher Vorbereitung verhalten sich bestehende Initialisierungsaufrufe wie bisher. Danach erkennen auch die vorhandenen Baustein-/PDF-Initialisierungsaufrufe den Abschlussnachweis und überschreiben den Katalog nicht erneut. Ihre fachliche Instanzanlage bleibt erhalten.

`OfferContactCatalogPreparation` besitzt keine HTTP-Route. Der CLI-Einstieg lädt keine Web-Bootstrap-, Sitzungs- oder Benachrichtigungshooks. Die Vorschau arbeitet in einer schreibgeschützten Momentaufnahme und gibt nur Paketkennung, Abschlussstatus, Prüfwert und IDs aus. Die Ausführung vergleicht den Vorschau-Prüfwert unter Datensatzsperren; zwischenzeitliche Änderungen führen zum Abbruch. Parallele Werkzeugaufrufe werden durch eine datenbankspezifische Sperre ausgeschlossen. CLI-Wartezeiten für Metadaten- und Zeilensperren sind auf fünf Sekunden begrenzt; keine Wartungsphase oder Abmeldung vorgesehen.

## Übergabe in zwei Stufen

Vorhandene Dateien und betroffene Katalogzeilen nach dem üblichen Betriebsvorgehen sichern. Ausschließlich dieses Paket bereitstellen; kein kumulativer Projekt-Komplettupload.

1. Zuerst `app/Services/OfferContactCatalogPreparation.php`, danach `app/Services/OfferContactCatalogService.php` und `tools/prepare-offer-contact-catalog.php` hochladen. Den bisherigen Detaildienst vorerst belassen.
2. Im Projektverzeichnis auf dem Server die lesende Vorschau ausführen:

   ```sh
   php tools/prepare-offer-contact-catalog.php
   ```

3. Den ausgegebenen Wert `expected` unverändert einsetzen und den einmaligen Lauf ausführen:

   ```sh
   php tools/prepare-offer-contact-catalog.php --apply --expected=<Prüfwert>
   ```

   Nur bei Exit 0 und `completed: true` fortfahren. Bei geändertem Katalog neue Vorschau lesen; kein erzwungenes Überschreiben. Ein erneuter erfolgreicher Aufruf liefert `applied: false` und erhält spätere Anpassungen.
4. Erst danach `app/Services/OfferShowMaintenanceService.php` hochladen. Anschließend im Zielsystem bestehende Angebotsansicht und übliche Bearbeitung prüfen. Keine operativen Teständerungen oder Nachrichten ohne konkreten autorisierten Testfall.

Es gibt keinen pauschalen Migrationslauf. Das Werkzeug legt ausschließlich die additive InnoDB-Tabelle `offer_contact_catalog_preparations` an. Sie enthält Paketkennung, vollständige Vorher-/Nachherstände der betroffenen Katalogzeilen und Kategorien, Datenbankakteur und Zeitpunkt. Die Katalogänderungen und der Abschlussdatensatz werden gemeinsam transaktional geschrieben. Ein fehlgeschlagener Erstlauf kann eine leere Nachweistabelle hinterlassen; er darf weder Teilkatalog noch Abschlussdatensatz hinterlassen. Fehlendes Schema, fehlende Kategorien oder nicht transaktionale Tabellen führen zum Abbruch. Keine `.env`-Änderung erforderlich; Geschäftszeitzone stammt wie bisher aus `APP_TIMEZONE` (Standard Europe/Vienna).

## Rückweg und Betrieb

Bei fehlgeschlagener Vorbereitung bleibt der bisherige Detaildienst aktiv. Erfolgreiche Vorbereitung wiederholt nichts; Abschlussdatensatz und Katalog nicht zum vermeintlichen „Reset“ löschen. Falls der Detaildienst zurückgesetzt werden muss, kann seine vorherige Datei mit dem neuen vorbereitungsfähigen Katalogdienst weiterverwendet werden: dessen Abschlussprüfung unterbindet erneute Standardüberschreibungen. Die neue Vorbereitungsklasse muss dabei erhalten bleiben. Ein Rücksetzen auch des Katalogdienstes auf die alte Fassung würde die alte wiederholte Pflege reaktivieren und ist kein sicherer pauschaler Rückweg.

Keine vollständige Datenbank zurückspielen. Falls eine einzelne vorbereitete Katalogänderung fachlich zurückzunehmen ist, gespeicherte Vorher-/Nachherstände mit dem dann aktuellen Datensatz vergleichen; spätere Änderungen erhalten. Das Paket bietet bewusst keinen pauschalen automatischen Daten-Restore.

## Prüfnachweise

- Sechs native Vergleiche gegen die eingefrorene aktuelle Serverimplementierung: neue/vorhandene Kataloge und Kategorieauswahl Kontakt/Bedingungen/sonstige Kategorie. Bestehende IDs, historische Angebots-/Instanzdaten und nicht verwaltete Felder bleiben erhalten.
- Schreibfreie Vorschau, alte Initialisierungsaufrufe nach Abschluss, Wiederholung nach manueller Änderung, veralteter Prüfwert, konkurrierender Operator und gesperrte Katalogzeile geprüft. Fehler im zweiten Katalogschritt und beim Abschlussprotokoll rollen den gesamten Datenlauf zurück; Wiederholung danach erfolgreich.
- Tatsächlicher CLI-Einstieg mit ausschließlich synthetischer Socket-Konfiguration: Hilfe, ungültige Optionen, Vorschau, veralteter Prüfwert, Ausführung und Wiederholung. Normale PDO- und produktiv verwendete AuditedPDO-Verbindung geprüft.
- 35 Kontrollflussfälle des Detaildienstes und fünf weitere bestehende Kontakt-/Baustein-/Einleitungsregressionen bestanden; sieben PHP-Dateien syntaktisch geprüft.

Isolierte Arbeitskopie/Evidenz: `/private/tmp/weconnect-offer-catalog-deployment-20261012/evidence/`. Keine produktiven Schreibtests, kein Versand, kein Upload durch den Assistenten. Serverdateien vor Umsetzung und vor Übergabe ausschließlich lesend verglichen. Die neue Mandantenansicht bleibt ausgeschaltet; ihre vollständige Pflege-/Aktionsanbindung steht weiterhin aus.

Keine View, kein Asset und kein PDF-Layout geändert. Vorhandener gemeinsamer Seitenkopf/`page_back_action()` bleibt erhalten. Keine neue visuelle Desktop-/Mobil- oder produktive Abnahme durchgeführt; diese ist weiterhin Teil der späteren Gesamtanbindung. Laufende alte PHP-Anfragen und das Verhalten unter tatsächlicher Produktionslast sind durch die isolierten Tests nicht produktiv abgenommen.

## NIS2 im betroffenen Umfang

Technisch berücksichtigt: sichere Wartung, enger Änderungskreis, konsistente Vorher-/Nachhernachweise, minimale Sperrzeiten mit Abbruch, atomare Wiederholung, Erhalt von Historie und Mandantenzuordnung. Die globale Katalogpflege ist eine Betreiber-CLI mit Datenbankzugang, keine neue Benutzerberechtigung oder Sysadmin-Ausnahme im Web. Keine Änderung an MFA, Secrets, Versand oder Runtime-Abhängigkeiten. Nachweistabelle mit den bestehenden Datenbanksicherungen schützen und sichern. Die heute geprüften offiziellen Grundlagen und Einordnungsgrenzen stehen in `angebotsdetail-kommentare-disponenten.md`; organisatorische Pflichten, Vorfälle und Wiederherstellung in `07-sicherheit-und-notfall.md`. Keine NIS2-Konformität oder rechtliche Betreiberbetroffenheit behauptet.
