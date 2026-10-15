# Tagespreisofferte: Kontakt-Vorauswahl – 14.10.2026

## Bestätigter Umfang

Nutzer bestätigt: Bei Tagespreisofferten nur Vertriebs-Auftragsmail und Innendienst vorauswählen; Disponenten-Auftragsmails, Kundenbetreuer, Disponent und Bereichsleitung abwählen. Anschließend ausdrücklich bestätigt: Nur bei Tagespreisofferten berücksichtigt auch das Deckblatt die Ansprechpartner-Auswahl. Jahresofferten/Ausschreibungen bleiben unverändert.

Die Vorgaben gelten für noch nicht ausdrücklich gespeicherte PDF-Auswahlen. Bereits gespeicherte Ausnahmen bleiben erhalten; im offenen Formular manuell geänderte Auswahlen werden durch einen Vorlagenwechsel nicht überschrieben. Auch bei einem Disponenten-Abteilungswechsel bleiben neu angezeigte Disponenten-Auftragsmails zunächst abgewählt. Ansprechpartner-Zuordnungen, Empfänger, Freigaben und Versandbedingungen unverändert.

Nach Speichern zeigt das Tagespreis-Deckblatt mit der neuen Vorauswahl Innendienst und Vertriebs-Auftragsmail. Ein bewusst wieder aktivierter Kundenbetreuer erscheint ebenfalls. Kontaktbausteine bleiben entsprechend der bisherigen Vorlage ausgeblendet. Keine Neugestaltung: vorhandene Deckblattzeilen und Checkbox-/Formularmuster werden verwendet. Das alternative `stacked`-Layout besitzt weiterhin keine Kontakt-Metadaten; es wird nicht erweitert.

## Technik und Administration

Neue optionale Spalte `offer_templates.pdf_contact_defaults_json`. Die fünf Vorauswahlen und „Ansprechpartner-Auswahl am Deckblatt beachten“ sind im vorhandenen PDF-Vorlagenbereich je Vorlage mit „Bisherige Vorgabe“, „Aktiviert“ und „Deaktiviert“ wartbar. Gemeinsame `wc-form-grid`-/`wc-field`-/`wc-select`-Komponenten; keine neue Navigation und keine neuen Rechte. Die bestehenden Vertriebs-Auftragsmail-Einstellungen bleiben erhalten.

Migration 433 setzt ausschließlich für bisher unkonfigurierte Wenzel-Tagespreisvorlagen Innendienst=1, übrige Personenrollen=0, Disponenten-Mail=0 und Deckblatt-Auswahl=1. Jahresofferten, fremde Vorlagen und bestehende Vorgaben werden nicht überschrieben. Nullable, additiv, wiederholbar; `LOCK=NONE`, `ALGORITHM=INPLACE` und fünf Sekunden Metadaten-Sperrwartezeit. Keine Änderung gespeicherter Angebote oder alter PDFs. Ein älterer erfasster PDF-Stand ohne neue Deckblattoption behält seine Darstellung; neu erzeugte Tagespreis-PDFs mit aktivierter Option beachten die gespeicherten Auswahlwerte.

Die Formulardaten werden nach der bestehenden Vorlagen-Vorauswahl aufbereitet. PHP liefert initiale Werte; JavaScript aktualisiert nur unberührte Felder bei Vorlagenwechseln. Alte Formulare ohne neue Einstellungsfelder erhalten bestehende Vorlagenwerte. Fehlgeschlagene Angebotsanlage schützt erneut angezeigte Eingaben vor einer neuen automatischen Vorauswahl. Script-URL weiterhin über Inhalts-Hash versioniert.

## Upload und Rückweg

**Status: isoliert lokal geprüft und zum Nutzerupload bereitgestellt. Kein Agenten-Upload, keine produktive Migration, keine Zielsystemabnahme dieses Folgepakets.**

13 Laufzeitdateien plus `_database/migrations/433_offer_contact_pdf_defaults.sql`, genau aufgelistet in `tagespreis-kontakt-vorauswahl-upload.json`. Voraussetzung ist das vorherige Vertriebs-Auftragsmail-Paket einschließlich Migration 432. Die 12 betroffenen vorhandenen Laufzeitdateien wurden vor der Änderung und abschließend lesend mit dem Serverstand abgeglichen. Kein pauschaler Projektupload; parallele Arbeitspakete erhalten.

Uploadfolge: neue Klasse zuerst, zusammengehörige PHP-Dateien vollständig/atomar ersetzen, anschließend Migration 433 im bestehenden Migrationsweg ausführen, zuletzt Kontakt-Teilansicht und JavaScript bereitstellen. Bis zur Migration gelten unveränderte Vorauswahlen und unveränderte Deckblattregeln; danach wird die neue Vorlagekonfiguration wirksam. Bei belegter Metadaten-Sperre Migration abbrechen lassen und erneut versuchen, keine allgemeine Wartungssperre einführen. Tests/Vorschauseiten und temporäre Artefakte nicht produktiv hochladen.

Nach normalem Neuladen geladenen JavaScript-Hash und initialisierte Auswahlen prüfen. Zielabnahme in einem ausdrücklich autorisierten synthetischen Angebot: Tagespreis-Vorauswahl, manuelle Abweichung, Speichern/Neuladen, Deckblatt sowie unveränderte Jahresofferte. Keine operativen Angebote als Wegwerftest verändern. Versand/Freigabe/Kundenlink wurden nicht allein zur Prüfung ausgelöst.

Rückweg: aktuelle Serverdateien sichern, nur abgegrenztes Dateipaket beziehungsweise Diffs zurücknehmen. Neue Spalte und gespeicherte Auswahl beibehalten; kein Datenbank-Restore. Alternativ neue Vorlagewerte auf „Bisherige Vorgabe“ setzen. Beim Rückbau beachtet das alte Deckblatt die Personen-Auswahl wieder nicht; vor PDF-Erzeugung/Versand berücksichtigen.

Ausgangssicherungen, Testdaten und PDF-/Browsernachweise liegen in `/private/tmp/weconnect-daily-contact-defaults-20261014`. Die Tests werden zusätzlich im normalen Projektordner übergeben. Das vorherige Uploadmanifest `vertriebs-auftragsmail-upload.json` ist ein historischer Paketnachweis und verweist nun auf dieses Folgepaket; nicht mehr allein als aktuelle Uploadliste verwenden.

## Lokale Prüfungen

- SQLite: Tages-/Jahresvorauswahl, unveränderte historische Ausgabe vor Speichern, Speicherung/Neuladen, manuelle Ausnahmen, Rollback, unveränderte Zuordnungen, Eingabevalidierung, Fehler-Postback und null-kompatible erfasste Vorlagen.
- Synthetische MariaDB ausschließlich über lokalen Socket: Migration/Wiederholung/Eigentümergrenzen, beide Arten von Einstellungen, veraltete Formulare, aktive globale Sysadmins, reguläre Berechtigung, gesperrtes Konto/Rollenentzug sowie atomarer Audit-Rollback.
- Browser 1440/390/320 px: Tages-/Jahreswechsel, manuell berührte Rollen und Mailadressen, Speichern/Neuladen, Zurücksetzen, Abteilungswechsel, lange/leere/gesperrte Felder, Tastatur, keine horizontalen Überläufe. Neue Vorlagenfelder und bestehende Kontaktbereiche visuell geprüft; Desktopzweispaltigkeit, Mobilumbruch und gemeinsamer Kopf-Rücksprung erhalten. Der vollständige produktive Formular-Header auf Mobil wurde nicht erneut abgenommen.
- Echte mPDF- und native SimplePdf-Ausgabe: Innendienst/Vertriebs-Auftragsmail vorhanden, Kundenbetreuer mit neuer Auswahl nicht vorhanden. Tagespreis-Deckblatt visuell geprüft. Jahresofferten-Deckblatt unverändert; bewusst aktivierter Kundenbetreuer berücksichtigt. Erfasster Renderer ohne Live-Nachladen und alte erfasste Deckblattregeln erhalten. Bestehende SimplePdf-PHP-8.5-Deprecation außerhalb des Auftrags unverändert.
- Zehn gezielte PHP-Regressionen plus neue MariaDB-, Browser-, PDF- und native Tests bestanden; PHP-/JavaScript-Syntax bestanden. Grafikrichtlinien-Checker: 468 unveränderte Bestandsmeldungen, keine neuen CSS-Stile. Keine pauschale Richtlinienkonformitätsaussage.

Offen: Nutzerupload, Migration und Prüfung des tatsächlich ausgelieferten Stands. Abschlusskriterium: normale Asset-Neuladung, gespeicherte Auswahl und beide PDF-Vorlagen im Zielsystem bestätigt.

## NIS2 im betroffenen Umfang

Offizielle Grundlagen und betriebliche Einordnung wie im am selben Tag geprüften Arbeitspaket [Vertriebs-Auftragsmail](vertriebs-auftragsmail.md#nis2-im-betroffenen-umfang): [NIS2, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), [Inkrafttreten § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html). Keine Konformitätsbehauptung.

Risikogerechte Maßnahmen: isolierte Tests, keine neuen Dienste/Dependencies/Secrets, vorhandene Anmeldung/MFA/CSRF und Angebotsrechte, unveränderte Mandantengrenzen, Live-Einstellungsberechtigung mit Audit und Versionsprüfung, validierte Auswahl, HTML-Escaping, additive Migration und dokumentierter Rückweg. Erfasste PDFs lesen ausschließlich autorisierte erfasste Daten; historische Stände werden nicht aus aktuellen Einstellungen rekonstruiert. Betriebliche Zuständigkeiten und Meldewege bleiben gemäß `07-sicherheit-und-notfall.md` separat zu behandeln.
