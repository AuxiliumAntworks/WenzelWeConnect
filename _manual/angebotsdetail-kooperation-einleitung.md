# OP-008: mandanteneigene KV-Einleitung (15.10.2026)

**Stand:** lokal vorbereitet und im Projektordner für den Nutzerupload abgegrenzt; nicht hochgeladen, nicht migriert, nicht aktiviert oder produktiv abgenommen. Die bestehende KV-Anlage und ihr globaler Textvorschlag laufen weiter. Die neue Einstellungsanzeige ist durch `OfferReadMode::enabled()` auf den isolierten lokalen Testmodus begrenzt; ein produktiver Schalter für diese Anzeige wurde nicht ergänzt.

## Fachlicher Umfang

Die bestätigten Regeln sind: ein eigener pflegbarer KV-Einleitungstext je Mandant, Wenzels bisheriger Text als exakter Anfangsstand, für neue Mandanten der bisherige neutrale Standardtext. Bearbeiten darf nur ein aktiver Benutzer mit `offers.blocks` **und** Angebots-Verwaltungsrecht der Stufe 3 für den ausgewählten Mandanten; ein aktiver globaler Sysadmin behält seinen Vollzugriff ohne Mitgliedschaft oder Einzelgrant. Im bestehenden Baustein-Editor stehen die bestätigten `wc-tenant-switcher`-Reiter direkt am bisherigen Feld; Editor.js und Variablenauswahl bleiben. Der neue Text wird mit eigener Speicheraktion und eigener Formularzuordnung gespeichert; die übrigen Bausteinwerte folgen ihrem bisherigen Speicherweg. Bestehende Vereinbarungstexte und PDFs werden nicht rückwirkend geändert.

Die additive Migration `449_tenant_cooperation_intro_settings.sql` legt nur Mandantentexte und ein Audit an. Einmaliges, versionsgebundenes Übernehmen des **aktuellen** Wenzel-Bausteintexts erfolgt getrennt nach Schemaeinspielung. Ohne diesen Schritt verweigert `templateForOffer()` Wenzels Mandantenwert, statt still einen veralteten oder neutralen Text einzusetzen. Andere Mandanten starten mit dem neutralen, bestehenden Standardtext und erhalten erst beim ersten Speichern eine eigene Zeile. Versionskonflikte belassen die Eingabe im Formular; Rechte, Kontoaktivität und Mandantenzuordnung werden beim Schreiben innerhalb der Transaktion erneut geprüft. Text und Audit werden gemeinsam gespeichert oder vollständig zurückgerollt.

## Kontrollierte spätere Bereitstellung

Vor dem Nutzerupload die fünf Laufzeitdateien im Manifest und ihren tatsächlichen Serverstand erneut abgleichen; parallele Serveränderungen zusammenführen. Schema- und Seed-Befehle sind **keine** Uploadfolge und werden erst nach gesicherter Servervorschau, Datenbanksicherung und abgestimmter Aktivierung ausgeführt. `449` muss auf dem Server eindeutig und unverändert sein. Die Migration ist additiv; `MigrationRunner::migrateSelected()` führt nur diese Datei aus und protokolliert ihre Prüfsumme. Ein Beispiel nach Prüfung auf dem Zielsystem:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-cooperation-intro.php --schema-preview
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-cooperation-intro.php --schema-apply --confirm=INSTALL_TENANT_COOPERATION_INTRO_SCHEMA
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-cooperation-intro.php --seed-preview
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-cooperation-intro.php --seed-apply --actor=<aktive-Sysadmin-ID> --expected=<version-aus-vorschau>
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-cooperation-intro.php --seed-preview
```

Vor dem Seed `app_tenants`, `offer_blocks`, `offer_settings`, beide neuen Tabellen und das Migrationsprotokoll sichern. Die Vorschau gibt nur Version, Textlänge und SHA-256 aus, keinen möglicherweise vertraulichen Text. Vor/nach dem Seed die tatsächliche Wenzel-Einleitung mit dem freigegebenen Bestandsstand vergleichen; bei Änderung seit der Vorschau bricht der Schreibschritt ab. Fehlgeschlagene neue Schreibvorgänge werden zurückgerollt. Nach produktiver Verwendung keine pauschale Datenbankrücksetzung: neue und zwischenzeitlich angelegte Mandantentexte/Auditzeilen einzeln berücksichtigen. Ein Rückweg für die Laufzeit ist die bisherige nicht aktivierte Route; die additiven Tabellen können bis zur kontrollierten Bereinigung bestehen bleiben.

## Nachweise und offene Grenzen

- Isolierte netzwerklose MariaDB: ausgewählte Migration und Wiederholung, exakter Wenzel-Snapshot, neutraler Zweitmandant, Rollen-/Mandantenrechte einschließlich Sysadmin ohne Mitgliedschaft, Entzug beim Schreiben, Versionskonflikt, Audit-Fehler mit vollständigem Rollback, keine Änderung des globalen Bausteins durch mandantenbezogene Pflege.
- View-Regressionsprüfung: Legacy-Feld vor Aktivierung, Mandantenreiter, Formularzuordnung, Editor.js-/Variablenattribute, Konfliktentwurf und deaktiviertes Wenzel-Feld vor Seed. Isolierte Headless-Chrome-Sichtprüfung auf Desktop und 390 px; die seitliche Begrenzung des synthetischen Mobilfixtures besteht bereits im Legacy-Vergleich. Die gesamte echte Einstellungsseite und der Editor wurden damit **nicht** im Zielsystem abgenommen.
- Der bestehende Rücksprung der Bausteinseite liegt unverändert über `page_back_action()` im gemeinsamen Kopf. Das gemeinsame Reitermuster wurde übernommen; übrige Gestaltung bleibt erhalten. Keine neuen CSS-/JS-Dateien oder Assetversionen.
- Ein vor der späteren Umschaltung geöffnetes globales Bausteinformular enthält keine Mandantenrevision. Sein Verhalten bei verspätetem Absenden und die GET-/POST-Anbindung der KV-Anlage müssen vor Aktivierung mit erhaltenen Eingaben geprüft werden. Die eigentliche Kooperations-PDF-Parität, gemeinsame Routenumschaltung, Desktop-/Mobilprüfung der echten Seite und Zielsystemabnahme sind ebenfalls offen. Bis dahin bleibt der alte Weg aktiv.

Risikobezogene Sicherheitsmaßnahmen dieses Pakets: ausdrückliche CSRF-Prüfung, wirksames Schreibrecht in der Transaktion, revisionsgebundene Eingabe, Audit, begrenzte Textlänge, kein Secret im CLI-Output und isolierte synthetische Tests. Organisatorische NIS2-Pflichten, insbesondere Zuständigkeit, Meldung, Backup und Wiederherstellung, bleiben Betriebspflichten; aus diesen lokalen Nachweisen folgt keine Konformitätsaussage. Rechtsgrundlagen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, Inkrafttreten 01.10.2026](https://www.ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273889/NOR40273889.html). Die konkrete Betroffenheit des Unternehmens ist nicht festgestellt.

## Kumulativer Dateistand 15.10.2026

Das später geprüfte Fracht-Geltungsbereich-Paket `_manual/fracht-grunddaten-geltungsbereich-upload.json` hat den gemeinsam verwendeten `OfferSettingsController.php` weiterentwickelt. Das KV-Einleitungsmanifest nennt nun dessen aktuellen Projekt-Hash und bewahrt den früheren Zwischenhash. Die KV-Einleitungsview sowie der synthetische MariaDB-Test für Mandanten-/Rechte-/Versions-/Auditverhalten bestehen mit der aktuellen Datei; der Fracht-Formatierungstest ebenfalls. Vor Nutzerupload sind der aktuelle Serverstand und das kombinierte Paket erneut abzugleichen.
