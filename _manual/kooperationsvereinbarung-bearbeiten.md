# Kooperationsvereinbarung: Einleitung nachträglich bearbeiten

Stand: 17.10.2026. Lokal implementiert und geprüft; nach abschließendem Abgleich für den Nutzerupload im Projektordner bereitgestellt. Kein Upload, keine Produktivänderung und keine produktive Abnahme durch den Agenten.

## Bedienung und Umfang

Im angenommenen Angebot unter **Dokumente & Portal → KV bearbeiten** die bestehende Vereinbarung öffnen. Der vorhandene Einleitungstext wird im vom Nutzer am 17.10.2026 bestätigten **Editor.js mit Variablenauswahl** geladen. **Speichern und schließen** speichert die Einleitung und führt zum Angebot zurück. **Schließen** verlässt die Maske ohne Speichern. Der Rücksprung steht über `page_back_action()` im gemeinsamen Kopf; der PDF-Knopf öffnet ausdrücklich den gespeicherten Stand.

Nur `intro_text`, `updated_by` und `updated_at` der gewählten Vereinbarung werden geändert. Nummer, ursprüngliche Angebotsreferenz, Unterzeichner, Angebot und Angebotsstatus bleiben erhalten. Keine Neuanlage, Nummernreservierung, Freigabe, Nachricht oder automatische Aktualisierung anderer Vereinbarungen. Die globale Einleitungsvorlage wird nicht geändert. Bereits gespeicherte Versandkopien einschließlich PDF-Bytes bleiben unverändert. Neu erzeugte KV-PDFs verwenden den geänderten Text über den unveränderten Renderer; keine PDF-/Bausteinlayoutänderung.

## Zugriff, Konflikte und Fehler

GET und POST sind deklarativ unter `/system/offers/cooperation-edit` mit `offers.edit` registriert. Bestehende Anmeldung, MFA/Geräteprüfung und technische Angebotsfreigaben bleiben im Router. Eigene Rollenansicht, aktueller aktiver Benutzer und aktuelle globale Sysadmin-Berechtigung werden geprüft; kein Schreibzugriff bei Rollenansicht/Impersonation. Mandantenbetrieb verlangt die vorhandenen Aktionen `cooperation.open` und `cooperation.create` sowie Objektzugriff und aktuellen Arbeitsmandanten. Die KV-Bearbeitung verwendet damit dieselbe Schreibberechtigung wie die KV-Anlage; keine neuen Grants oder Mitgliedschaften. Aktive globale Sysadmins behalten ihren Vollzugriff ohne Einzelgrant oder Mitgliedschaft. Der bisherige Annahmebezug bleibt erforderlich.

CSRF und eine einstündige Signatur binden Akteur, Angebot, Vereinbarung, Mandant, Arbeitsbereich und gelesenen Stand. Die serialisierbare Schreibtransaktion prüft Konto/Rechte, Datensatzbezug und Versionsfingerprint erneut unter Sperre. Ein inzwischen geänderter Stand wird nicht überschrieben. Der eingegebene Text bleibt im Konfliktformular kopierbar; „Aktuellen Stand neu öffnen“ öffnet ein zweites Fenster, ohne den Entwurf zu verwerfen. Fehler erhalten den ursprünglichen Formularbezug, statt einen veralteten Entwurf neu zu autorisieren. Ein unveränderter Text erzeugt keine zusätzliche Änderung. Leerer Editorinhalt, ungültiges UTF-8, falscher Eingabetyp und mehr als 1 MB Text werden abgewiesen.

Änderung und `offer.cooperation.intro.updated` sind atomar. Der explizite Audit enthält tatsächlichen Akteur, Mandant, Vereinbarung und Vorher-/Nachher-Hashes; die bestehende generische Änderungsprotokollierung bleibt erhalten. Bei Protokollierungsfehler wird die Änderung zurückgerollt. Kein neuer Cronjob, externer Dienst, Secret oder Bibliotheksbedarf.

## Nutzerupload und Rückweg

Maßgeblich ist [kooperationsvereinbarung-bearbeiten-upload.json](kooperationsvereinbarung-bearbeiten-upload.json). Fünf Laufzeitdateien in dieser Reihenfolge übertragen:

1. `app/Services/CooperationIntroEditor.php`
2. `app/Http/Controller/CooperationEditController.php`
3. `app/Views/offers/cooperation-edit.php`
4. `app/Http/routes.php`
5. `app/Views/offers/show.php`

**Gemeinsame Routendatei:** Während dieser Arbeit wurde im Projektordner das separat beauftragte [Kundendokument-Vollanschlusspaket](kundendokumente-vollanschluss-upload.json) bereitgestellt. Dessen Änderungen bleiben vollständig enthalten. Der zuletzt gelesene Server hatte diese Routenänderung noch nicht. Deshalb die gemeinsame Routendatei erst zusammen mit den zugehörigen Laufzeitdateien dieses bereits vorbereiteten Pakets hochladen; nicht isoliert als einziges Update neben den vier KV-Dateien. Dessen Migrations-/Aktivierungsanforderungen gelten gesondert. Die KV-Erweiterung selbst benötigt **keine Migration und keinen neuen Aktivierungsschalter** und aktiviert keinen Mandantenbetrieb.

Vor Upload Bestandsdateien und aktuelle Datenbanksicherung nach bestehendem Betriebshandbuch sichern; Manifest-Hashes mit zwischenzeitlichen Änderungen abgleichen. Neue Klassen/View vor Route und Einstieg übertragen. Keine Wartungssperre oder Abmeldung erforderlich. Nach normalem Neuladen die Aktion und den vollständig initialisierten Editor auf Desktop/Mobil lesend prüfen. Die vorhandenen versionierten Editor-/Variablenassets werden weiterverwendet; keine CSS-/JS-Datei geändert. Ein produktiver Schreibtest ist erst mit einem konkret autorisierten Datensatz zulässig. Anschließend speichern, erneut öffnen und gespeicherte PDF-Ausgabe prüfen; kein Versand zur Prüfung nötig.

Rückweg: nur die KV-Einstiegsaktion, Erfolgsmeldung und zwei neuen KV-Routen mit einem Gegenpatch entfernen, anschließend unbenutzte neue Klassen/View zurücknehmen. Parallele Dokumentrouten erhalten. Bereits gespeicherte Einleitungen, Auditdaten und Versandnachweise bleiben erhalten; keine pauschale Datenbank-Rücksicherung. Fachlich erforderliche Textkorrekturen separat und bewusst vornehmen.

## Prüfnachweise und Grenzen

Isolierte Arbeitskopie `/private/tmp/weconnect-cooperation-edit-20261017/work`, native netzwerklose lokale MariaDB mit ausschließlich synthetischen Datenbanken:

- `cooperation_intro_editor_mariadb_test.php`: Speichern/Wiederöffnen, ursprüngliches Angebot und unveränderte KV-Felder, historische Versandkopien, veraltetes Parallelformular, No-op, Eingabeprüfung, fremde KV/Mandanten, Konto-/Rollen-/Rechteentzug beim Schreiben, atomarer Audit-Rollback mit echter `AuditedPDO`.
- `cooperation_intro_editor_tenant_mariadb_test.php`: beide Mandanten, fremde Kind-ID, Arbeitsmandantenwechsel, Sysadmin ohne Mitgliedschaft, normaler Benutzer und Entzug von Konto/Rolle/Aktionsrecht. Beide nativen Tests auch mit den zwischenzeitlichen gemeinsamen Projektänderungen bestanden.
- `cooperation_edit_controller_test.php`: echte Controllerlogik, GET/POST und 303-Rückkehr, CSRF, manipulierte/abgelaufene Signatur und falscher Vereinbarungsbezug, Konflikt-/Validierungs-/Speicherfehler mit Texterhalt. Authentifizierung und Speicherdienst werden hier gezielt ersetzt; deren reale Dienstprüfungen sind separat nativ abgesichert. Die fremde Dokument-Betriebsfreigabe wird für die reine Routenregistrierungsprüfung ersetzt.
- `cooperation_edit_view_test.php`, `cooperation_edit_actions_test.php`: echter ViewRenderer, Editor/Variablen, Kopf-Rücksprung, Schließen/Speichern, escaped Konfliktentwurf, unveränderte vorhandene Dokumentlinks und Ausblendung ohne Schreibrecht bzw. bei Rollenansicht.
- `cooperation_intro_editor_pdf_test.php`: bestehende KV-PDF-Paritätsprüfung plus geänderter Richtext durch den vorhandenen mPDF-Renderer, erhaltene Identität/Unterzeichner und unveränderte Angebotsdaten. Keine Änderung der Rendererdateien; kein neuer produktiver PDF-Pixelvergleich behauptet.
- PHP-Syntax aller Paket-PHP-Dateien; strenger Design-System-Audit der neuen View bestanden. `graphics-guidelines-check.php` meldet 468 bestehende projektweite Risikosignale. Keine neuen einschlägigen CSS-/Layoutmuster eingeführt; die Gesamtanwendung wird dadurch nicht als richtlinienfehlerfrei bestätigt.

Browserprüfung über die echte lokale View und bestehende Styles/Editorassets bei 1440 und 390 px: vollständig initialisierter Editor, normale/leere/lange Texte, Fehler und Konflikt, Variable einfügen, korrekte Editor.js-Serialisierung beim Absenden, Öffnen und Schließen ohne Speicherung. Kein horizontaler Seitenüberlauf; Formularaktionen am Desktop 44 px hoch, mobil untereinander. Das einzige Textfeld nutzt wegen seines Inhalts volle Breite; es gibt keine nebeneinanderstehenden Eingabepaare. Dokumentaktionsbereich vor/nach Ergänzung auf beiden Breiten verglichen. Screenshots im [Prüfordner](../_docs/pruefnachweise/kooperationsbearbeitung/).

Die Browserfixture nutzt synthetische Daten und einen nachgebildeten gemeinsamen Kopf; die Angebotsprüfung rendert den echten betroffenen Dokumentaktionsabschnitt. Sie ersetzt keine vollständige Zielsystemabnahme. Der Browser-POST prüft die tatsächliche Editorserialisierung, schreibt selbst aber keine Datenbank; Speichern/Wiederladen und Berechtigungen sind in den nativen Integrationstests abgesichert. Die vollständig ausgelieferte neue Oberfläche, normal geladene Assets und produktives Speichern/Wiederladen bleiben bis nach Nutzerupload offen. Die davor lesend aufgenommene Live-Ansicht bot KV-PDF, Versand und Löschen, aber keine Bearbeitung; keine operativen Datensätze wurden zum Test geändert.

## Sicherheits- und Betriebsbezug

Am 17.10.2026 herangezogene offizielle Grundlagen: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, aktuelle konsolidierte Fassung](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Risikomanagement, Zugriffsschutz, Nachweise und Vorfallbehandlung. Die konkrete Unternehmensbetroffenheit und einschlägige Übergangsregelungen bleiben nach dem Sicherheits-/Notfallhandbuch betrieblich einzuordnen; dieser Auftrag entscheidet keine neue rechtliche Frage.

Umgesetzt/geprüft im betroffenen Umfang: aktuelle Rechte, Mandantentrennung, unveränderte MFA/Geräteprüfung, CSRF/Formsignatur, Konfliktschutz, atomare Protokollierung, Schutz historischer Versandkopien, isolierte Tests und datenbewahrender Rückweg. Backup-/Restore-Nachweise, Zuständigkeiten und Meldungen bleiben beim Betreiber gemäß [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md). Keine NIS2-Konformitätsaussage.
