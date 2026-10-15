# Vertriebs-Auftragsmail – Arbeitspaket 14.10.2026

## Vereinbartes Verhalten

Zusätzliche Checkbox im bestehenden Bereich „Auftragsmail“. Tagespreisofferte: standardmäßig aktiviert; Jahresofferte/Ausschreibung: zunächst deaktiviert. Bewusst gespeicherte oder im Formular geänderte Auswahl wird bei Vorlagenwechseln erhalten. Mit dem vorhandenen Angebotsformular speichern.

Die gewählte Vertriebsadresse steht bei Tagespreisofferten auf dem Deckblatt zwischen Innendienst und Kundenbetreuer. Kontaktbausteine bleiben gemäß bestehender Vorlageneinstellung ausgeblendet. Bei Jahresofferten erscheint die zusätzliche Adresse unter „Beauftragung“. Andere Kontaktzuordnungen, Disponentenadressen, Empfänger, Freigaben und Versandbedingungen bleiben unverändert. Die beiden Vorlagen und diese unterschiedliche Ausgabe wurden vom Nutzer ausdrücklich bestätigt.

Die Vorauswahl und die Ausgabe unter Beauftragung beziehungsweise am Deckblatt sind im bestehenden PDF-Vorlagenbereich je Vorlage wartbar; keine fest codierte Mailadresse oder Abteilungs-ID. Verwendet werden aktive Auftragsmail-Kontakte der Abteilungen mit aktiven Kundenbetreuern, innerhalb der vorhandenen Mandantenzuordnung. Grundlage ist die bestehende Abteilungs-Auftragsmail-Konfiguration. Ein neuer Menüpunkt ist nicht erforderlich.

Auswahl mit Kontakt-ID und der im Formular gesehenen Adresse in `offers.contact_pdf_roles_json` gespeichert. Ein inzwischen ausgetauschtes Postfach wird nicht durch ein altes Formular übernommen. Alte Formulare ohne neues Auswahlfeld erhalten bestehende Werte. Vorhandene Angebote erhalten ohne Speichern keine zusätzliche Adresse; bestehende PDFs und erfasste Stände werden nicht rückwirkend geändert.

## Bereitstellung und Migration

Status: isoliert lokal geprüft; genaues Paket im normalen Projektordner bereitgestellt. **Kein Agenten-Upload, keine produktive Migration, keine produktive Abnahme.** Der Nutzer startet den Upload.

17 Laufzeitdateien und `_database/migrations/432_offer_sales_order_mail_default.sql` gemäß `vertriebs-auftragsmail-upload.json`. Tests und Dokumentation separat als lokale Nachweise geführt. Kein pauschaler Projektupload; parallele Arbeitspakete bleiben erhalten. Vorbereitungsordner mit Ausgangssicherung, Serververgleich, PDFs und Screenshots: `/private/tmp/weconnect-sales-order-mail-20261014`.

1. Aktuelle Serverdateien sichern und gegen die Manifest-Ausgangshashes vergleichen. Den letzten lesenden Vergleich am 14.10.2026 bestanden alle 17 geprüften Bestandsdateien; eine davon bleibt unverändert und gehört nicht zum Uploadpaket.
2. Migration 432 über den vorhandenen Migrationsweg ausführen. Voraussetzungen: bestehende Angebotsvorlagen-/Mandantenressourcenstruktur einschließlich `pdf_layout_key`; Kontaktbaustein-Sichtbarkeit aus Migration 429 für die bereits vereinbarte Tagespreis-Ausblendung. Migration 432 ändert diese Sichtbarkeit nicht.
3. Neue Serviceklasse zuerst, anschließend die zusammengehörigen PHP-Dateien, zuletzt JavaScript und Kontakt-Teilansicht ausliefern; Dateien jeweils vollständig/atomar ersetzen. Neue Vorlagefelder sind ohne Schema nicht sichtbar. Bis zur Migration bleibt die zusätzliche Vorauswahl deaktiviert; deshalb Schema vor dem finalen UI-Upload bereitstellen.
4. Migration fügt zwei nullable Spalten hinzu, verlangt `ALGORITHM=INPLACE, LOCK=NONE` und begrenzt Metadaten-Sperrwartezeit auf fünf Sekunden. Bei belegter Sperre abbrechen lassen und später erneut ausführen, keine Wartungssperre erzwingen. Wiederholungen erhalten bereits gesetzte Werte. Nur bislang leere Werte der Wenzel-Vorlagen werden initialisiert: daily → aktiviert/Deckblatt; annual → deaktiviert/Beauftragung. Keine Angebotsmigration.
5. Nach normalem Neuladen den neuen Inhalts-Hash von `offer-contact-departments.js` und initialisierte Auswahl prüfen. In einem ausdrücklich autorisierten synthetischen Zielangebot Vorauswahl, Abwahl, Speichern/Neuladen und beide PDF-Varianten prüfen; keine operativen Angebote als Wegwerftest verändern.

Rückweg: Nur abgegrenzte Dateidiffs nach erneutem Serververgleich zurücknehmen; neue Spalten und gespeicherte Auswahl erhalten. Kein Datenbank-Restore. Ein alter Leser zeigt die zusätzliche Vertriebsadresse nicht mehr an; vor PDF-Neuerzeugung/Versand berücksichtigen. Geänderte Vorlagewerte über den bestehenden Einstellungsweg korrigieren, keine zwischenzeitlich gespeicherten Angebote überschreiben.

## Prüfnachweise

- `offer_sales_order_mail_test.php`: Vorauswahl, echte SQLite-Speicherung/Neuladen, Abwahl, Altformulare, unveränderte Empfänger, Transaktionsrollback, gefälschte/veraltete Adresse, inaktive Kontakte, Mandantengrenzen und Kontaktfreigabe.
- `offer_sales_order_mail_settings_mariadb_test.php`: ausschließlich synthetische lokale Socket-Datenbank; Migration und Wiederholung, Vorlageneigentümer, Speichern von Vorauswahl/Position, veraltete Formulare, aktive Sysadmins ohne Einzelgrant, regulärer Benutzer, gesperrtes Konto, Rechteentzug, atomarer Audit und Rollback bestanden.
- `offer_sales_order_mail_pdf_test.php`: echte mPDF-Ausgabe und erfasster Mandanten-Renderer; Deckblattadresse trotz ausgeblendeter Kontaktbausteine, Erfassung ohne Kontaktbaustein, optionale Jahresofferten-Beauftragung, fremder Kontext abgewiesen, historischer Stand unveränderlich und ohne Live-Nachladen. Frische Quellzeilen statt bereits aufgelöster Kontakte im Test verwendet. PDF-Deckblatt und Jahresofferten-Kontaktseite gerendert und visuell geprüft.
- `offer_sales_order_mail_native_test.php`: tatsächlicher SimplePdf-Deckblattweg; Position zwischen Innendienst/Kundenbetreuer visuell geprüft. Bestehende PHP-8.5-Deprecation des unveränderten `SimplePdf::text()` bleibt separat bestehen.
- Sieben bestehende Regressionen: `offer_order_mail_pdf_test`, `tenant_offer_order_mail_pdf_test`, `offer_form_data_service_test`, `offer_form_save_service_test`, `offer_contact_pdf_selection_test`, `offer_contact_pdf_controls_test`, `offer_pdf_contact_visibility_snapshot_test` bestanden. PHP-Syntax aller Paketdateien und Node-Syntax beider Skripte bestanden.
- Browser bei 1440, 390 und 320 px: Tages-/Jahresvorauswahl, manuelle Wahl über Vorlagenwechsel, Speichern/Neuladen der Vorschau, Tastatur, leere/lange/gesperrte Felder, mindestens 44 px Klickhöhe und kein horizontaler Überlauf. Echter Speicherweg zusätzlich separat getestet. Kontaktkarte und Vorlagefelder visuell kontrolliert. Gemeinsame `wc-check`-/Checkbox- und `wc-form-grid`-/`wc-field`-/`wc-select`-Muster; Desktopfelder fluchten, mobil eine Spalte. Bestehender gemeinsamer Kopf-Rücksprung in der Einstellungsansicht genau einmal. Keine Navigation oder Formularaktionen geändert.
- Grafikrichtlinien-Checker: 468 Hinweise im vorhandenen Gesamtbestand, keine neuen Regeln/Stile in diesem Paket. Keine pauschale Richtlinienkonformität behauptet; vorhandene Karten und Ersatztext-Textarea nicht nebenläufig umgebaut.

## Offene Abnahme und Grenzen

Nach Nutzerupload fehlen die Prüfung der tatsächlich ausgelieferten Oberfläche, des Asset-Hashes, der produktiven Abteilungs-Auftragsmail-Zuordnung und des PDF-Ergebnisses im autorisierten Testfall. Der vorhandene Kontakt „Auftragsmail, Tagespreise“ in Vertrieb sowie das bestehende Deckblatt wurden lesend erfasst; keine operative Speicherung vorgenommen. Versand, Freigabe, Kundenlink und Archiv wurden nicht produktiv ausgelöst. Abschlusskriterium: normal geladene neue Auswahl und gespeichertes PDF-Verhalten beider Vorlagen im Zielsystem bestätigt.

Das alternative Deckblattlayout `stacked` besitzt im Bestand keine Metadatenzeilen für Innendienst/Kundenbetreuer. Es wird hier nicht neu gestaltet und gibt auch die neue Metadatenzeile nicht aus. Geprüfter Auftragsumfang ist das bestehende Metadaten-Deckblatt. Die vorhandene bewusste Abschaltung abgeleiteter Auftragsmail-Auswahl im nativen Mandantenformular bleibt bestehen; keine zusätzliche Mandantenaktivierung. Der native SimplePdf-Kontaktbausteinweg unterstützt dynamische Beauftragung bereits im Ausgangsstand nicht vollständig (siehe `auftragsmail-pdf-auswahl.md`); Jahresofferten-Ausgabe mit mPDF geprüft.

## NIS2 im betroffenen Umfang

Offizielle Grundlagen: [Richtlinie (EU) 2022/2555, Art. 20, 21 und 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichisches NISG 2026](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065) und [§ 51 zum Inkrafttreten](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), am 14.10.2026 geprüft. Betriebliche Betroffenheit, sektor-/größenabhängige Pflichten und Meldeprozesse bleiben organisatorisch gemäß `07-sicherheit-und-notfall.md` zu behandeln; keine Konformitätsbehauptung.

Risikogerechte Maßnahmen: isolierte synthetische Tests, keine neuen externen Dienste/Abhängigkeiten/Secrets, bestehende Anmeldung/MFA/CSRF und Angebotsrechte, explizite Mandanten-/Kontaktprüfung, live geprüfte Einstellungsrechte mit atomarem Audit, begrenzte validierte Auswahl und HTML-Escaping, kompatible additive Migration, Erhalt historischer Stände und dokumentierter Dateirückweg. Bestehende Zuständigkeiten für Incident Response, Sicherung und Wiederherstellung unverändert.

## Folgeauftrag am 14.10.2026

Die neue Tagespreis-Vorauswahl und die ausdrücklich freigegebene Berücksichtigung der Personen-Auswahl am Deckblatt sind im [Folgepaket](tagespreis-kontakt-vorauswahl.md) dokumentiert. Dessen [Uploadliste](tagespreis-kontakt-vorauswahl-upload.json) enthält die aktuellen Folgeänderungen und Migration 433. Die ursprüngliche Liste dieses Arbeitspakets ist ein historischer Nachweis und darf nicht mehr allein als aktuelle Uploadanleitung verwendet werden.
