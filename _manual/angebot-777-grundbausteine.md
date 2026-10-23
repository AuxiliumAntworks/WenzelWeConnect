# Angebot 777: Grundbausteine und ausgeschaltete Gruppenfunktion

Stand 22.10.2026. Die bestehende Gruppenfunktion ist nach ausdrücklicher Nutzerfreigabe produktiv wieder eingeschaltet und ihre Anzeige lesend geprüft. Die zusätzliche Codekorrektur ist isoliert geprüft und im normalen Projektordner bereitgestellt, noch nicht hochgeladen oder produktiv abgenommen.

## Belegte Diagnose

- Angebot 777 wurde am 22.10.2026 um 13:02:22 neu angelegt; `source_offer_id` ist NULL. Die ursprüngliche Erklärung, es könne ein Altangebot sein, war nicht belegt und wurde zurückgenommen.
- Die Serverkonfiguration enthielt bei der Diagnose keinen Schlüssel `OFFER_SERVICE_GROUPS`. `OfferServiceGroupPolicy::ready()` war falsch. Der bestehende Neuanlagecode rief die Grundausstattung nur bei eingeschalteter Gruppenfunktion auf. Ein isolierter MariaDB-Test reproduzierte exakt null Grundbausteine bei ausgeschaltetem Schalter.
- Alle sechs Grundbausteine waren im produktiven Katalog aktiv verfügbar. Fehlende Katalogeinträge waren somit nicht die Ursache.
- Die Funktion war zuvor in Gebrauch: 319 gespeicherte Gruppenereignisse seit 08.10.2026, zuletzt am 22.10.2026 um 09:51:50. Das Zugriffsprotokoll bestätigt den entsprechenden erfolgreichen POST. Alle 38 Laufzeitdateien aus dem Gruppenmanifest waren vorhanden und identisch mit dem lokalen Ausgangsstand; alle vier Freigabe-Schemavoraussetzungen bestanden.
- Um 13:02:30 und 13:02:42 wurden zwei verschiedene POST-Aufrufe an den alten Vorlagen-Ladeweg protokolliert. Die erste Aktion fügte drei Instanzen ein, die zweite zwei weitere und übersprang eine. Der zweite Aufruf kam mit der nach dem ersten Laden angezeigten Erfolgsseite als Referenz. Der konkrete Auslöser dieses zweiten Aufrufs ist nicht nachgewiesen; daraus folgt keine Behauptung eines bewussten Benutzerklicks oder eines automatischen Browserfehlers.
- Der alte Ladeweg erzeugt alte Logistiküberschriften. Der bestehende Gruppen-Löschdialog gehört zu verwalteten Leistungsgruppen. Deshalb stand er für die während des Ausfalls angelegte zweite Altgruppe nicht zur Verfügung. Der Schalterverlust erklärt den Wechsel zum alten Ablauf.
- Der Nutzer ergänzte die fehlenden Grundbausteine ab 13:16 selbst und entfernte die zweite Gruppe einzeln. Später stand Angebot 777 wieder auf `sent`. Keine Reparatur dieser inzwischen bearbeiteten Instanzen durchgeführt.

Die bedingte Initialisierung ist in der Git-Historie seit `b35b92b9` vom 12.10.2026 sichtbar. Das belegt die Codeentwicklung, nicht den Zeitpunkt oder Verursacher des späteren Konfigurationsverlusts. Die vor der Wiederherstellung gelesene `.env` hatte den Änderungszeitpunkt 22.10.2026 13:14:34; daraus lässt sich der konkrete Inhalt einer früheren Fassung nicht ableiten. Das Übertragungsprotokoll `/var/log/plesk/xferlog` war für den vorhandenen Serverzugang nicht lesbar.

## Ausgeführte Konfigurationsänderung und lokaler Abgleich

Nach konkreter Nutzerbestätigung wurde online ausschließlich `OFFER_SERVICE_GROUPS=1` ergänzt. Die bisherigen Bytes wurden erhalten, vor der atomaren Ersetzung wurde auf parallele Änderungen geprüft. Private Sicherung außerhalb des Webverzeichnisses: `/var/www/vhosts/weconnect.wenzel-logistics.com/.weconnect-config-backups/env-before-offer-groups-20261022-qxmjxp9t`.

Der Eintrag wurde zunächst nur online ergänzt; das entsprach nicht dem erwarteten synchronen lokalen Übergabeweg. Er wurde anschließend auch lokal ergänzt. Ein vollständiger schreibfreier Schlüsselvergleich ergab zunächst allein `APP_ENV` als Unterschied: lokal `local`, online `production`. Beim anschließenden lokalen Änderungsversuch war der Wert bereits parallel auf `production` geändert; die Schutzprüfung brach ohne Überschreiben ab. Der abschließende schreibfreie Vergleich bestätigte **44 gleiche Schlüsselwerte und bytegenau identische `.env`-Dateien**, einschließlich `APP_ENV=production` und `OFFER_SERVICE_GROUPS=1`. Keine Secrets oder Wertefingerabdrücke wurden ausgegeben oder dokumentiert.

Die Nutzerregel wurde global in `~/.codex/AGENTS.md` und im Projekt gespeichert: Online schreiben ausschließlich nach ausdrücklicher Zustimmung auf konkrete Nachfrage, dieselben Änderungen lokal durchführen und danach abgleichen. Ohne Online-Freigabe erfolgt ausschließlich die lokale Bereitstellung zum Nutzerupload. Auch die Fakten- und Prüfpflicht ist in beiden Anweisungsdateien verankert. Die vorhandene SFTP-Konfiguration schließt `.env` und `.env.*` vom regulären Upload aus; diese Ausschlüsse bleiben bestehen.

## Zusätzliche lokale Codekorrektur

`OfferInitialBlocksService` fügt bei einer neuen Formularanlage die sechs vorhandenen Grundbausteine unabhängig vom Gruppenschalter innerhalb der Anlagetransaktion ein. Vorlagentexte und vorhandene Instanz-Erzeugung bleiben maßgeblich. Die Kontaktgruppe erhält ihre drei Kindbezüge. Aktuelle Akteursberechtigung und Initialisierungsprotokoll gehören zur Transaktion. Fehlt ein aktiver, nicht gelöschter Grundbaustein, wird kein unvollständiges neues Angebot gespeichert; die Formularfehlerbehandlung erhält die Eingaben.

Der Formular-Aufrufer aktiviert diese Initialisierung ausdrücklich. Direkte Aufrufer des unteren Speicherdienstes, insbesondere Mailentwürfe mit eigener Vorlagenerzeugung, behalten ihren bisherigen Ablauf. Bearbeiten und PDF-Vorlagenwechsel füllen bestehende Angebote nicht auf. Beim ersten späteren Laden einer Tagespreis-Leistung zählen bereits vorhandene Grundbausteine nicht als vorherige Leistungseinrichtung, damit die vorhandene Bearbeiterinitialisierung erhalten bleibt. Mehrfaches Vorlagenladen bleibt fachlich möglich; der ungeklärte zweite Aufruf wird nicht durch eine unbelegte Sperrregel behandelt.

Keine Änderungen an Views, CSS, JavaScript, Navigation, PDF-Layout, Berechtigungsmodellen oder Mandantenaktivierung. Keine neue Migration, externe Abhängigkeit oder Cronaufgabe.

## Prüfungen und Grenzen

- Native isolierte MariaDB: Neuanlage Jahres-/Tagespreis bei Gruppenschalter fehlend, `0` und `1`; jeweils exakt sechs Grundbausteine, vollständige Kontaktbezüge, keine Leistungsgruppe. Auch deaktivierte PDF-Auswahl, inaktiver/gelöschter Grundbaustein, Initialisierungsauditfehler, äußere Transaktion und Rollback geprüft.
- Bestehende Writer-Prüfungen bestehen: PDF-Auswahl/-wechsel, historische/unveränderte Vorlagen, bytegleiche vorhandene Instanzdaten, Sysadmin und normaler Editor, gesperrtes Konto und Rollenentzug, fachliche Sperre, Audit-/Nummernrollback, Benachrichtigung erst nach Commit. Direkter Speicherdienst bei ausgeschalteter Gruppenfunktion unverändert.
- Bestehender Gruppen-MariaDB-Test besteht: Vorlagen, Gruppenzuordnung/-reihenfolge, Löschen und Wiederherstellen einschließlich Bedingungen, Kopieren, individuelle Inhalte, alte Gruppen, parallele Revisionen, Rechte und atomare Fehler. Nur der lokale Testadapter erhielt für diesen Lauf einen Pfad zur isolierten Datenbank; diese Adapteränderung wird nicht bereitgestellt.
- Formular-, Bausteinvorlagen-, Tagespreis-Kontakt-, Kopier- und Gruppen-PDF-Regressionen bestehen. Der Kopiertest protokollierte drei abgefangene Fehler seiner unvollständigen Benachrichtigungsfixture (`wc.email` fehlt); er ist daher kein Versandnachweis. Kein echter Nachrichtenversand.
- PHP-Syntax der vier Laufzeitdateien und des geänderten Integrationstests geprüft. Alle drei geänderten Bestandsdateien unmittelbar vor Übernahme erneut mit dem Server verglichen; parallele Projektänderungen erhalten.
- Produktiv nach normalem Neuladen: Gruppenkennzeichen wieder sichtbar; `ready=1`. Bestehender Löschdialog für Gruppe 10703 in Entwurf 767 zeigt Gruppe und 15 Bausteine einschließlich Bedingungen. Desktop und schmale Ansicht lesend geprüft, Rücksprung im gemeinsamen Kopf und Löschaktion vorhanden. Keine Löschung ausgelöst. Die mobile Browseremulation lieferte effektiv 355 CSS-Pixel trotz angeforderter 390; Dokumentbreite 341, Löschbutton innerhalb des Viewports. Keine neue Oberflächengestaltung vorgenommen.
- Performance: feste sechs Grundinstanzen, ein gemeinsamer Katalogabruf, gesammelter Abruf der neuen Instanzen und eine gemeinsame Kinderzuordnung; keine neuen externen Aufrufe, keine Arbeit beim Bearbeiten vorhandener Angebote. Schemaprüfungen über `DatabaseSchema`. Keine Last-/Parallelitätsmessung und keine behauptete Performanceverbesserung.

Nicht durchgeführt: produktive Test-Neuanlage, produktive Löschung/Wiederherstellung oder Freigabe-/Versandtests, vollständiger visueller PDF-Vorher/Nachher-Vergleich der neuen Initialisierung. Die lokalen Schreibtests verwenden ausschließlich synthetische Daten in einer separaten MariaDB mit deaktiviertem Netzwerk und Event-Scheduler.

## Nutzerupload und Rückweg

Genau vier Laufzeitdateien in dieser Reihenfolge hochladen; Hashes und Ausgangshashes stehen in `angebot-777-grundbausteine-upload.json`:

1. `app/Services/OfferInitialBlocksService.php`
2. `app/Services/OfferBlockActionService.php`
3. `app/Services/OfferFormSaveService.php`
4. `app/Services/OfferCreationTemplateWriter.php`

Die neue Klasse zuerst, der aktivierende Writer zuletzt. Die zusätzliche optionale Speicheroption lässt alte Aufrufer kompatibel. Den vorhandenen Gruppenschalter unverändert auf `1` belassen. Kein Gesamtprojektupload, keine Migration und kein erneuter `.env`-Upload erforderlich. Tests und Anweisungsdateien sind keine Servervoraussetzung.

Vor Upload die drei bisherigen PHP-Dateien sichern. Rückweg: zusammenhängenden vorherigen Dateistand wiederherstellen; die neue, dann unbenutzte Klasse kann zunächst liegen bleiben. Keine Angebotsdaten oder Datenbank zurückspielen. Die wiederhergestellte Betriebsfreigabe nicht als Rücknahme des Codepakets ausschalten. Konfigurationssicherung nur für einen gesondert geprüften, autorisierten Rückweg verwenden; inzwischen entstandene Einstellungen nicht überschreiben.

## Sicherheit und offene Abschlusskriterien

Technischer Beitrag: transaktionale Vollständigkeit, aktuelle Akteursprüfung, atomarer Audit, private Konfigurationssicherung, Schutz vor parallelem Überschreiben und vollständiger Konfigurationsabgleich. Bestehende Anmeldung/Geräteprüfung, CSRF, Mandantengrenzen und Fachsperren bleiben erhalten. Betriebsverantwortliche verfolgen ungeklärte Konfigurationsänderungen über Plesk-/Übertragungsprotokolle; Vorfallablauf siehe `07-sicherheit-und-notfall.md`.

Offizielle Grundlage: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), deren erneuter Volltextabruf durch eine Browserprüfung begrenzt war, sowie [NISG 2026, RIS-Fassung 22.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). Anwendungsbereich §§ 24–28 und Übergangsbestimmungen § 51 geprüft. Keine neue Betreiber-Einstufung und keine Konformitätsbehauptung; organisatorische Zuständigkeiten und Meldepflichten werden durch dieses Codepaket nicht erfüllt.

Offen: Herkunft des entfernten Schalters durch autorisierte Auswertung der administrativen Protokolle belegen; Auslöser des zweiten Vorlagenaufrufs anhand zusätzlicher Browser-/Bediennachweise klären; nach Nutzerupload tatsächlichen neuen Code prüfen und einen ausdrücklich autorisierten Neuanlagefall abnehmen. Die beiden ungeklärten Ursachen werden nicht als gelöst gemeldet.
