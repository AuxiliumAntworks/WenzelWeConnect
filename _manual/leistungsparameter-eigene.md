# Eigene Leistungsparameter – 19.10.2026

Status: isoliert implementiert und vor Upload geprüft; das abgegrenzte Paket ist im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Serverupload, keine produktive Migration und keine produktive Schreibprüfung. Zielabnahme nach Nutzerupload offen.

## Beauftragtes Verhalten

Unter `/system/settings/service-parameters` lassen sich globale eigene Leistungsparameter mit Bezeichnung, Betragsart **Eurobetrag oder Prozentbetrag** und freier Einheit/Bezugsgröße anlegen. Beispiel: `€ 8,50 je Palette` oder `8,50 % vom Warenwert, mind. € 25,00`. Die spätere Nutzerpräzisierung „Euro und Prozentbeträge“ ersetzt die zunächst gewählte Beschränkung auf Euro. Keine frei ausführbaren Formeln, keine neue Berechnung eines EUR-Gesamtbetrags aus einer Bezugsgröße.

Anlegen speichert gleichzeitig bearbeitete bestehende Parametertexte atomar mit. Die Betragsart eines gespeicherten eigenen Parameters bleibt fest; Bezeichnung und Einheit sind wartbar. Maximal 100 eigene Einträge, Bezeichnung/Einheit jeweils 180 Zeichen, kein HTML und keine Variablen. Der Ausgabetext wird aus Betragsart und Einheit gebildet. Bestehende Standardparameter und ihre freien Ausgabetexte bleiben unverändert. Keine Löschfunktion beauftragt.

Eigene Parameter stehen in zentralen Leistungen und Angebotsleistungen einschließlich weiterer Laufzeiten zur Verfügung. Prozentparameter unterstützen den bestehenden EUR-Mindestbetrag. Die Kundenpreisliste übernimmt eigene Eurotarife mit ihrer gespeicherten Einheit; Prozenttarife werden weiterhin nicht als EUR-Einzelpreise ausgegeben. Historische Angebotswerte, PDF-Stände und Archivdaten werden nicht migriert. Kopien und Ausgaben verwenden gespeicherte Textstände; pro Angebotsposition wird nur der tatsächlich verwendete eigene Parameter mitgeführt. Fehlende eigene Textstände werden abgelehnt, nicht als Lieferpreis interpretiert.

## Daten und Berechtigungen

Definitionen bleiben im bestehenden globalen Einstellungssatz `offer_service_parameter_texts`. Die bestätigte gemeinsame Leistungskatalog-Nutzung bleibt global; keine neue Mandantenfreigabe oder Mitgliedschaft. Aktive Konten, bestehendes Recht `offers.services`, Rollenansicht, aktuelle `SysadminAccess`-Prüfung in der Schreibtransaktion, CSRF, Revisionsvergleich und atomare Auditprotokollierung bleiben wirksam. Ein gesperrtes Konto oder Rollenentzug verhindert das Anlegen. Keine neuen Rechte, Secrets, Abhängigkeiten oder externen Runtime-URLs.

Migration 460 ergänzt ausschließlich die nullable Spalte `offer_service_options.custom_price_mode`. Das vorhandene ENUM wird nicht ersetzt. Der technisch kompatible Basismodus bleibt `absolute` für eigene Euro- bzw. `percent_freight` für eigene Prozentparameter; die neue Kennung bestimmt über die gemeinsamen Leser die tatsächliche Einheit/Bezugsgröße. **Daher nach erster Nutzung niemals alte Leser/Schreiber zurückspielen:** Sie kennen die eigene Einheit nicht. Vor Aktivierung müssen sämtliche zugehörigen Leser installiert sein.

Alte offene Parameterformulare werden bei zwischenzeitlich angelegten Einträgen mit Revisionskonflikt abgelehnt, Eingaben bleiben erhalten. Alte Katalogformulare ohne neues Formularmerkmal dürfen einen inzwischen mit eigenem Parameter versehenen Datensatz nicht überschreiben; Prüfung unter Zeilensperre. Unbetroffene alte Formulare bleiben nutzbar. Keine Wartungssperre oder Abmeldung erforderlich.

## Upload und Aktivierung

Exakter Umfang mit SHA-256: `leistungsparameter-eigene-upload.json`: **18 Laufzeitdateien plus Migration 460**. Nur diese Dateien unter ihren vorgesehenen relativen Pfaden übertragen. Tests, Vorschau und Dokumentation sind keine Web-Laufzeitdateien. Der Nutzer startet den Upload.

Die 15 geänderten Bestandsdateien wurden vor Umsetzung und unmittelbar vor Bereitstellung über die vorhandene verschlüsselte SSH-Verbindung ausschließlich gelesen und mit der Ausgangsbasis verglichen: identisch. Bei späterem Upload erneut gegen zwischenzeitliche Serveränderungen prüfen. Private Ausgangs-/Serverkopien: `/private/tmp/weconnect-custom-parameters-20261019/before/` und `server/`. Parallel vorhandene Projektänderungen sind im Paket erhalten, unbeteiligte Dateien bleiben unberührt.

1. Reguläre Sicherung der betroffenen Serverdateien und Datenbank vorhalten. Dateien vollständig unter temporärem Namen übertragen und atomar ersetzen.
2. Neue Hilfsklasse `OfferServiceCustomParameter.php`, `service-parameter-create.php` und `service-parameters.js` bereitstellen.
3. Sämtliche unterstützenden Services, Renderer, Angebots-/Katalogviews und `offer-service-options.js` aus der Liste bereitstellen. `OfferServiceParameterTexts.php` und `OfferServiceParameterSettings.php` gehören dazu. Die Hauptview `settings/service-parameters.php` und ihr Controller bleiben zunächst zurückgestellt.
4. `_database/migrations/460_offer_service_custom_parameters.sql` über den regulären Migrationsweg ausführen und registrieren. Vorher Status/Dry-run prüfen; keine ungeprüften anderen offenen Migrationen mit ausführen. Additiv, wiederholbar, `ALGORITHM=INSTANT`, fünf Sekunden Metadaten-Lock-Wartezeit. Bei fehlender Unterstützung abbrechen, keinen automatischen Tabellenkopier-Fallback ausführen. Bestehende Daten bleiben unverändert. Produktive Dauer und Sperrzeiten sind nicht gemessen.
5. Hauptview `app/Views/settings/service-parameters.php` und **zuletzt** `app/Http/Controller/OfferServiceParameterController.php` bereitstellen. Damit wird die Anlage verfügbar. Ohne Migration lehnt der Dienst die Anlage ab.
6. Normal neu laden, beide Asset-URLs mit Inhaltsversion aus der Uploadliste kontrollieren. Danach eigene Euro-/Prozentanlage, Katalog-/Angebotsauswahl, Mindestwert, Speichern/Wiederladen und PDF-Ausgabe im Zielsystem prüfen. Produktive Schreibprüfung nur mit ausdrücklich autorisiertem synthetischem Testfall; kein Versand operativer Angebote.

Vor erster eigener Parameternutzung ist ein Rückweg auf den vollständig gesicherten Ausgangs-Dateistand möglich; die zusätzliche Spalte kann bleiben. Nach Nutzung ausschließlich kompatible Vorwärtskorrektur. Keine genutzten Kennungen entfernen, keine historische Textrekonstruktion und kein pauschales Datenbank-Restore.

## Prüfungen und Nachweisgrenzen

Arbeitskopie `/private/tmp/weconnect-custom-parameters-20261019`, ohne Produktivkonfiguration. Synthetische SQLite-Daten; MariaDB 10.11 über die geprüfte lokale Instanz `/private/tmp/weconnect-mariadb-501-goodsvalue`, Netzwerk aus und Event-Scheduler aus, separate temporäre Datenbanken mit anschließender Entfernung.

- `offer_service_custom_parameters_test.php`: Katalogübernahme, echter Angebotsdatenbank-Roundtrip, Kopiernormalisierung, historische Textstände trotz globaler Umbenennung, Auswahllisten, HTML-/Text-/Mandanten-PDF-Ausgabe, Euro-Kundenpreisliste und Ausschluss von Prozentwerten, Null/leer, ungültige und fehlende Definitionen.
- `offer_service_custom_catalog_test.php`: echter SQLite-Katalogschreib-/Leseweg für Euro, Prozent/Mindestbetrag und Rückwechsel auf Standard; unbekannte Kennungen abgelehnt. Berechtigungsgrenze hier gestubbt, echte Autorisierung im MariaDB-Test.
- `offer_service_custom_transit_test.php`: Auswahl und gespeicherter Textstand beider eigenen Betragsarten bei weiteren Laufzeiten.
- `offer_service_custom_parameters_mariadb_test.php`: echte Anlage, Bearbeitung, gemeinsames Speichern bestehender Texte, Sysadmin ohne Einzelgrant, normaler berechtigter/unberechtigter Benutzer, gesperrtes Konto, Rollenentzug, Rollenansicht, Revision, Duplikat und Löschversuch, atomarer Audit-Rollback; additive Migration zweimal und Altformularschutz unter Transaktion.
- Bestehende Parametertext-, Parameterbaustein-, Ereignisparameter-, Nachnahme-/Warenwert-/Paket- und Stückgut-/Mandantengrenzen-Regressionen bestanden. Finale PHP-/JS-Syntax geprüft.
- Zwei bereits im unveränderten Ausgangsstand fehlgeschlagene Prüfungen dokumentiert: `offer_additional_transit_test.php` erwartet bei der PDF-Textprüfung eine alte HTML-Zusammenstellung; `monolith_growth_guard_test.php` meldet den vorhandenen Serviceaufruf in `app/Views/offers/pdf/styles.php`. Beide Stellen werden durch diesen Auftrag nicht verändert. Die neuen Ausgabeprüfungen vergleichen sichtbaren Text und gespeicherte Werte.
- Grafikrichtlinienprüfung: 468 bestehende projektweite Risikosignale, keine neue CSS-Gestaltung.

Produktive Parameterseite vor Eingriff auf Desktop und 390 px Mobil lesend aufgenommen. Lokale vollständige Parameterfläche, eigene gespeicherte Einträge, leere/befüllte Felder, lange Inhalte und Fehlerzustand visuell geprüft. Neue Anlage nutzt `wc-section`, `wc-form-grid` und `wc-field`: Desktop zwei Spalten, Feldpaare gleiche Oberkante und 44 px Höhe; Mobil eine Spalte, kein horizontaler Überlauf. Rücksprung unverändert einmal über `page_back_action()` im gemeinsamen Kopf. Keine Textareas hinzugefügt oder umgebaut. Enter in bestehenden Textfeldern bleibt Speichern; neue Felder verwenden die Anlageaktion.

Angebotsformular auf Desktop/Mobil mit Parameterwechsel, dynamischer Katalogübernahme, Prozent-Mindestwert sowie Null-/Leerwert geprüft. Versioniertes JavaScript geladen. Katalogauswahl/-anzeige auf beiden Breiten geprüft; bestehende schmale zweispaltige Katalogfelder können lange Auswahltexte weiterhin verkürzen. Diese Bestandsgestaltung wurde nicht umgebaut. Bestehende Editor-/Staffelbereiche und vollständige Produktivnavigation werden in der synthetischen Vorschau nicht vollständig initialisiert.

mPDF-Probe mit Eurobetrag, Prozent/Mindestbetrag und langer Einheit gerendert und visuell geprüft. Überschrift und letzte Preisspalte bleiben rechtsbündig; keine PDF-Layoutänderung. Vollständige Jahres-/Tagespreisofferten, nativer PDF-Fallback und produktive Freigabe-/Versand-/Kundenlink-/Archivabläufe nicht erneut visuell abgenommen. Keine produktiven Schreib- oder Versandtests.

## Performance und Betrieb

Keine externe Laufzeitverbindung, kein zusätzlicher Dateicache und keine Änderung der Schema-Caches. Neue Schemaprüfung über `DatabaseSchema`; keine Schemaprüfung pro Katalogeintrag. Definitionen einmal je betroffenem Katalogabruf laden, im Loop wiederverwenden. Ohne eigene Katalogparameter entfällt diese zusätzliche Abfrage. Keine neue parameterbezogene N+1-Abfrage; bestehende nicht beauftragte Katalog-/Referenzabfragen unverändert.

Isolierte SQLite-Messung, drei Läufe je Stand, 100 Katalogabrufe bei gleichem synthetischem Bestand: Median vorher 9,77 ms, nachher 10,18 ms; jeweils 100 Katalogabfragen, null Parameterabfragen, 2 MiB PHP-Spitzenspeicher. Mit eigenen Parametern jeweils zehn Abrufe: bei einer Zeile 4,20 ms / 2 MiB, bei 500 Zeilen 17,37 ms / 4 MiB; in beiden Fällen zehn Katalog- und zehn Parameterabfragen. Nur lokaler Funktions-/Skalierungsnachweis, keine Produktionslastmessung und keine behauptete Performanceverbesserung. Messdaten in der isolierten Arbeitskopie `performance.json`.

## Sicherheit und NIS2

Risikobezogen berücksichtigt: Integrität von Preisarten/Textständen, aktuelle Berechtigungen, Mandantengrenzen, CSRF, Konfliktschutz, atomare Auditierung und Verfügbarkeit bei gestufter Bereitstellung. Login-/Geräte-/MFA-Regeln unverändert. Rechtliche Grundlagen am 19.10.2026 konsultiert: [NIS2, Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) (Volltextzugriff durch JavaScript-Prüfung begrenzt) und [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) mit gestaffeltem Inkrafttreten/Übergängen. Keine neue rechtliche Betreiber-Einordnung und keine NIS2-Konformitätsbehauptung. Organisatorische Betroffenheit, Backup-/Wiederherstellungsverantwortung sowie Vorfall-/Meldeprozesse bleiben gemäß `07-sicherheit-und-notfall.md` Aufgabe des Betriebs.

Offen: Nutzerupload vollständig, Migration 460 dokumentiert, anschließende Prüfung des tatsächlich ausgelieferten Stands einschließlich versionierter Assets und autorisiertem synthetischem Speicherfall. Erst danach produktive Abnahme.
