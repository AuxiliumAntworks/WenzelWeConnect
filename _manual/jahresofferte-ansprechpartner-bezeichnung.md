# Jahresofferte: Bezeichnung der zuständigen Kontaktperson – 14.10.2026

Status: isoliert lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration, keine Zielsystemabnahme.

## Auftrag und Verhalten

Ausdrücklich bestätigt: Nur im Ansprechpartner-Baustein der Jahresofferte ersetzt „Zuständige Kontaktperson für dieses Angebot“ die Rollenüberschrift „Innendienst“. Tagespreisofferten, Deckblatt, Bearbeitungsformulare und technische Rollenkennungen behalten ihre Beschriftungen. Kontaktdaten, Auswahl, Sortierung, Berechtigungen und PDF-Formatierung bleiben erhalten. Vorhandene PDF-Dateien und erfasste historische PDF-Stände werden nicht umgeschrieben.

Die Beschriftung wird in `offer_templates.pdf_contact_defaults_json` als `processor_label` gespeichert und im vorhandenen Kontaktbaustein unter dem jeweiligen PDF-Vorlagenreiter gepflegt: „Innendienst-Bezeichnung im Ansprechpartner-Baustein“. Leer bedeutet die bisherige Bezeichnung „Innendienst“. Maximal 160 Zeichen, keine Steuerzeichen; Ausgabe HTML-escaped. Die vorhandenen Vorauswahlen bleiben getrennt wirksam. Alte offene Einstellungsformulare ohne dieses Feld erhalten die gespeicherte Bezeichnung. Aktuelle Rechte, Mandanteneigentümerprüfung, signierter Formularbezug, Versionskonflikte und atomare Auditprotokollierung bleiben zuständig.

Migration 440 ergänzt ausschließlich bei Wenzel-eigenen Vorlagen mit `pdf_layout_key='annual'` den noch nicht vorhandenen Schlüssel. Bereits ausdrücklich gespeicherte Werte einschließlich leerer Werte, andere JSON-Einstellungen, fremde Vorlagen und Vorlagen ohne Eigentümer bleiben erhalten. Keine Schemaänderung und keine Änderung von Angebotsdaten. Wiederholbar; maximale InnoDB-Sperrwartezeit fünf Sekunden, danach Wiederholung über den bestehenden Migrationsweg. Voraussetzung: Migration 433.

## Nachweise

Arbeitskopie und vollständige lokale Nachweise: `/private/tmp/weconnect-annual-contact-label-7oej04ix`. Der vom Nutzer gezeigte PDF-Ausschnitt und die ausschließlich lesend vor Beginn und vor Übergabe abgeglichenen neun Serverdateien bilden die Referenz; alle neun waren mit dem lokalen Ausgangsstand identisch. Bei der Übernahme wurde eine inzwischen lokal ergänzte unabhängige Jahresofferten-Deckblattprüfung in `OfferPdfTemplateSettings.php` erhalten und der zusammengeführte Vorlagendienst erneut gegen die synthetische MariaDB geprüft.

- Synthetische mPDF-Ausgabe vor/nach Änderung und erfasster Mandanten-PDF-Weg geprüft. Vollständige Kontaktseite visuell verglichen. Die gewünschte Beschriftung bleibt einzeilig; Seitenzahl und Koordinaten sämtlicher unveränderter Wörter sind identisch. HTML unterscheidet sich ausschließlich an der gewünschten Rollenüberschrift.
- Jahres-/Tagesvorlage, fehlende technische Kontakt-Children, alternative Personenpräsentation, historische erfasste Vorlagen ohne neuen Schlüssel, unveränderliche erfasste Ausgabe trotz späterer Einstellungsänderung, keine Live-Abfragen im erfassten Renderer, leere Kontakte, Eingabevalidierung und Escaping geprüft.
- Isolierte MariaDB über lokalen Unix-Socket: Migration/Wiederholung, fremde/eigentümerlose Vorlagen, bestehende/leer gesetzte Werte, Speichern/Neuladen, alte Formulare, regulärer Benutzer, globaler Sysadmin, gesperrtes Konto, Rollenentzug, Versionskonflikt und Audit-Rollback geprüft. Erweiterter Test baut auf dem bestehenden Vorlageneinstellungstest auf.
- Reale Einstellungsview mit gemeinsamem `wc-form-grid`, `wc-field` und `wc-input` bei 1440 und 390 px geprüft; leeres, befülltes und langes Textfeld, Formularserialisierung, zwei Desktopspalten/eine Mobilspalte, Feldhöhen und genau ein gemeinsamer Kopf-Rücksprung. Screenshots visuell geprüft. Kein neuer Navigationspunkt, kein CSS-/JavaScript-Asset geändert. Vollständige produktive Einstellungsseite noch nicht abgenommen.
- Bestehende Kontakt-Renderer-, Rollen-/Bereichs-, Kontaktvorauswahl- und Kontaktgruppen-Paritätstests bestanden; PHP-Syntax der neun Laufzeitdateien und neuen PHP-Tests bestanden. Grafikchecker: 468 Bestandsmeldungen, keine neuen Styles.
- SimplePdf-Ersatzweg tatsächlich ausgeführt: Bereits im vorhandenen Code werden die Kontaktplatzhalter nur als Überschriften ohne Kontaktinhalt ausgegeben. Dieser bestehende Funktionsumfang bleibt unverändert; keine Behauptung einer vollständigen Kontaktparität mit mPDF. Der alternative HTML-Personenrenderer wurde mit neuer Beschriftung separat geprüft. Bestehende PHP-8.5-Deprecation in SimplePdf bleibt außerhalb des Auftrags.

## Upload, Aktivierung und Rückweg

Nur die neun PHP-Dateien plus Migration 440 aus `jahresofferte-ansprechpartner-bezeichnung-upload.json` hochladen. Andere parallele Arbeitspakete nicht pauschal mit übertragen. Tests und Test-Router nicht produktiv hochladen.

1. Aktuelle betroffene Serverdateien und den Vorlagenwert sichern.
2. Zuerst `OfferContactPdfDefaults.php`, anschließend das vollständige zugehörige PHP-Paket bereitstellen. Bestehenden OPcache-Deploymentablauf verwenden.
3. Erst nach vollständiger Codebereitstellung und Abschluss noch mit altem Code laufender Requests Migration `440_annual_offer_processor_label.sql` ausführen. Frühere Codeversionen kennen den neuen JSON-Schlüssel nicht. Keine allgemeine Schreibsperre oder erzwungene Abmeldung erforderlich.
4. Nach normalem Neuladen Vorlageneinstellung und ein zulässiges neu erzeugtes Jahresofferten-PDF prüfen; Tagespreisofferte und Deckblatt unverändert gegenprüfen. Keine operativen Angebote allein zur Prüfung verändern und keine Freigabe/Versandaktion auslösen.

Rückweg bevorzugt über das Vorlagenfeld: Bezeichnung leeren und speichern; die kompatiblen PHP-Dateien behalten. Bei vollständigem Coderückbau zuerst ausschließlich den hinzugefügten JSON-Schlüssel aus den betroffenen Vorlagen entfernen, andere aktuelle Einstellungen erhalten, danach zusammengehöriges gesichertes Dateipaket zurücknehmen. Kein pauschales Datenbank-Restore. Den neuen Schlüssel nicht bei noch laufendem altem Code verwenden.

Offene Arbeit: Nutzerupload und Migration, danach Prüfung des tatsächlich ausgelieferten mPDF- und Einstellungsstands. Abschlusskriterium: neue Bezeichnung ausschließlich im gewünschten Jahresofferten-Baustein sichtbar und gespeicherte Vorlageneinstellung bestätigt. Die bekannte SimplePdf-Kontaktlücke ist unveränderter Bestand außerhalb dieses Auftrags.

## Sicherheit / NIS2

Betroffener Umfang: sichere Wartung, Integrität der Vorlageneinstellung und ihrer PDF-Ausgabe. Vorhandene Zugriffs-/Mandantenkontrollen und atomare Protokollierung getestet, Eingabe begrenzt, Ausgabe escaped, historische erfasste Daten ohne Live-Nachladen, isolierte Tests und dokumentierter Rückweg. Keine neuen Dienste, Abhängigkeiten, Secrets, Jobs, Versandaktionen oder produktiven Testschreibzugriffe.

Offizielle Grundlagen am 14.10.2026 geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [Bundesamt für Cybersicherheit – Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Die Behörde nennt das vollständige Inkrafttreten des österreichischen NISG 2026 und die Umsetzungspflicht ab 01.10.2026. Die konkrete organisatorische Betroffenheit wird durch diese Textänderung nicht neu festgestellt; keine NIS2-Konformitätsbehauptung. Betriebliche Zuständigkeiten, Meldeprozesse, Sicherung und Wiederherstellung bleiben gemäß `07-sicherheit-und-notfall.md` separat zu behandeln.
