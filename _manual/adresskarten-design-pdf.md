# Adresskarten: Designbriefpapier und PDF-Aufnahme

Stand 20.10.2026: **Fünf Laufzeitdateien isoliert geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch kein Anschluss dieser neuen Dienste an Kartencontroller oder LeadPdfService, keine Aktivierung und keine produktive PDF-Abnahme.**

## Bestätigter Umfang

Nutzerentscheidung: „Stattdessen ausschließlich Mandanten-Designbriefpapier“. Einzel-PDFs des Kartenwerkzeugs und Kartenanhänge zum Lead verwenden im neuen Weg ausschließlich `asset:offer_letterhead_pdf` aus dem wirksamen Mandanten-Designprofil. Die bestehende ausdrückliche Profilvererbung „Grundwert / Eigene Werte“ bleibt erhalten. Firmenbriefpapier und der bisherige globale Dateifallback werden dort nicht verwendet; ein ausdrücklich leerer Wert, fehlendes Profil, falscher Medientyp oder eine nicht zum Profil gehörende/manipulierte Datei verhindert den Export. Das separate Lead-Berichtsbriefpapier bleibt unverändert.

Die Entscheidung betrifft die Briefpapierquelle, keine neue Typografie: Für Wenzel werden die sechs bisher verwendeten Schrift-/Randwerte einmal gemeinsam gelesen. Andere Mandanten verwenden ihre bereits operative PDF-Schriftgestaltung und die bisherigen Standardränder; keine Übernahme der globalen Wenzel-Werte. Nicht operative weitere Designparameter werden durch diesen Nachtrag nicht aktiviert.

`TenantAddressMapPdfContext` nimmt im bereits autorisierten Lesekontext das Design und die geprüften PDF-Bytes auf. `TenantAddressMapReader::exportForPdf()` bindet diese an die bestehende Kartenaufnahme. `TenantAddressMapPdfExport` rendert gespeicherte Bilder oder neue Listen erst nach Commit; externe Kachelarbeit hält keine Datenbanksperre. Vor Rückgabe prüft er die aktuelle Aktionsberechtigung erneut. Der direkte Export benötigt das bestätigte eigene Karten-PDF-Recht und Kundenlesezugriff; aktive globale Sysadmins behalten den Vollzugriff bei wirksamen Betriebs-/Integritätsprüfungen.

`TenantLeadPdfMaps::withCaptured()` prüft den konkreten Lead samt aktuellem Akteur, Mandant und technischer Freigabe. Alle zugeordneten Karten werden in einer gemeinsamen Abfrage mit Lesesperre bis zur Dateiübernahme aufgenommen. Fremde, unzugeordnete oder fehlende Karten und ungültige Dateipfade werden zurückgewiesen. Historische Karten desselben Mandanten bleiben auch nach Änderung des Lead-Kunden erhalten. Die bestehenden Lead-Berichtsrechte erhalten kein zusätzliches Recht des eigenständigen Kartenwerkzeugs. Kein neuer Mengenabbruch; 101 Karten sind ausdrücklich geprüft.

Eine private temporäre Datei hält Bild-/Zeilendaten bis zum Ende des Render-Callbacks; normale PHP-Temporärdatei, im Test Modus 0600, bei Erfolg und Fehler automatisch geschlossen/entfernt. Es wird jeweils ein Bild geladen. Offsets, Datenbankpuffer und Metadaten wachsen weiterhin mit der Kartenanzahl; der spätere PDF-Renderer hat eigene Speicheranforderungen. Das Iterable darf nur innerhalb des Callbacks verbraucht werden. Rechte werden nach dem Callback nochmals aktuell geprüft. Kein Rendering während der Lesetransaktion und kein dauerhafter Rechtecache. Ein Aufruf in einer fremden laufenden Transaktion wird abgewiesen, ohne diese zurückzurollen.

Der gemeinsame `AddressMapPdfService` erhält einen reinen Renderer für bereits aufgenommene Daten. Der bestehende `create()`-Aufruf behält bis zum späteren vollständigen Anschluss seinen bisherigen Vertrag. `write()` und `appendToOffer()`, Tabellen, Farben, Schriftregistrierung, Seitengeometrie und Angebotsvorlagen wurden nicht geändert.

## Prüfungen

48 neue MariaDB-Fälle, 18 Rendererprüfungen, 74 bestehende Leserfälle sowie die beiden vorhandenen Suiten `address_map_pdf_test.php` und `lead_pdf_address_maps_test.php` bestanden. Neun PHP-Dateien syntaktisch geprüft. Eigene lokale MariaDB 10.11 ohne Netzwerklistener/Events, ausschließlich synthetische Daten; private Abhängigkeits-/Schriftkopie und keine produktiven Caches, Schreibaktionen, Mails oder Links.

Geprüft: eigenes/geerbtes/fehlendes/fremdes/manipuliertes Briefpapier, Betriebsfreigaben, getrennte Karten-/Lead-Rechte, normale Benutzer, Sysadmin ohne Mitgliedschaft/Grants, Konto- und Rollenentzug, Entzug während Rendering/Kachelarbeit, Mandanten-/Dateigrenzen, historische Zuordnung, leere Leads ohne Briefpapierpflicht, konkurrierende Schreiber, unveränderte aufgenommene Bilder, temporäre Datei und Bereinigung bei späteren Fehlern, gespeicherter und ungespeicherter tatsächlicher PDF-Export.

Unveränderter Serverrenderer, kompatibler bisheriger Aufruf und neuer Aufnahmerenderer mit identischen Schriften, Einstellungen, Bild und synthetischem Briefpapier verglichen: ein und 125 Adresssätze, insgesamt eine beziehungsweise vier Seiten. Zehn Seitenpaarvergleiche pixelgleich, Text jeweils identisch. Alle fünf unterschiedlichen Seiten bei 2000 Pixeln langer Kante visuell geprüft: Titel, Kunde, Karte, Tabellen und Fortsetzung lesbar, keine beobachtete Überlagerung oder Abschneidung. Eine niedrig aufgelöste Vorschau war für die Schriftbeurteilung ungeeignet; für den Abschluss gelten die hoch aufgelösten Nachweise. Kein Webformular geändert und keine Desktop-/Mobil- oder produktive Zielabnahme behauptet.

Nachweise: `_docs/mandantenfaehigkeit/adresskarten-design-pdf-2026-10-20/`.

## Performance und Betriebsgrenzen

Identische synthetische Bilder mit je 2 MiB auf derselben isolierten Instanz. Der alte Vergleich umfasst Kartenlesen/Bildabruf; die neue Messung zusätzlich Autorisierung, Designaufnahme und temporäre Speicherung. Keine Beschleunigungszusage und kein Vergleich vollständiger PDF-Renderzeiten.

| Ablauf | Karten | SQL | ms | zusätzliche PHP-Spitze (Bytes) |
| --- | ---: | ---: | ---: | ---: |
| bisheriges Kartenlesen | 1 | 4 | 10.684 | 2278976 |
| autorisierte Aufnahme mit Design | 1 | 10 | 20.261 | 2602312 |
| bisheriges Kartenlesen | 101 | 4 | 60.516 | 18457832 |
| autorisierte Aufnahme mit Design | 101 | 10 | 295.722 | 7192048 |

Kein N+1. EXPLAIN nutzt für Lead-Zuordnungen den Primärschlüssel über `lead_id` (`ref`), Karten/Kunden jeweils Primärschlüssel (`eq_ref`). Bestehende Sortierung `created_at,id` benötigt temporäre Sortierung/Filesort. Keine neue Indexmigration. Runtime-Schemaprüfung ausschließlich über `DatabaseSchema`, einmal pro betroffener Tabelle außerhalb der Datensatzschleife.

Die 101 Bilder erzeugen rund 202 MiB temporäre Bilddaten zuzüglich JSON; parallele Exporte multiplizieren Speicherplatz und I/O. Freien privaten PHP-Temp-Speicher, Dateirechte, Bereinigung nach Prozessabbruch und tatsächliche Produktionsgrößen vor Aktivierung prüfen. Lokale Capture-Zeiten umfassen die Lesesperre; Schreibkonkurrenz kann warten. Lock-Timeout/Deadlock oder fehlender Temp-Speicher bricht vollständig ab. Keine neuen fachlichen Mengenlimits eingeführt. Produktionslast und Gesamt-PDF-Spitzenverbrauch bleiben offen.

Zugriffsschutz, Tenant-Grenzen, aktuelle Konto-/Sysadmin-Prüfung, integritätsgeprüfte Medien und Fehlerbereinigung sind die Sicherheitsmaßnahmen dieses Pakets. Keine neuen externen Laufzeitquellen oder Abhängigkeiten. Betriebliche Vorfall-/Backup-/Wiederherstellungsverantwortung nach `07-sicherheit-und-notfall.md`; keine NIS2-Konformitätsaussage aus diesen Codeprüfungen.

## Upload und Rückweg

[Manifest](adresskarten-design-pdf-upload.json), fünf Laufzeitdateien:

1. `app/Tenancy/TenantAddressMapPdfContext.php`
2. `app/Services/AddressMapPdfService.php`
3. `app/Tenancy/TenantAddressMapReader.php`
4. `app/Tenancy/TenantAddressMapPdfExport.php`
5. `app/Tenancy/TenantLeadPdfMaps.php`

Letzter lesender Serververgleich: 20.10.2026, 07:13:36 UTC. Alle vorhandenen betroffenen Dateien entsprechen dem geprüften Ausgangsstand; die drei neuen Dienste sind auf dem Server noch nicht vorhanden. Auch das vorausgehende Zweidateien-Angebotskartenpaket ist jetzt hochgeladen bestätigt. Das ist kein Nachweis ausgeführter Migrationen oder Aktivierung.

Der Nutzer führt den Upload durch. Dieses Paket enthält keine Migration, neue Route, Rechtevergabe oder Aktivierung. Vier Testdateien und die Nachweise bleiben im Repository, benötigen keinen Laufzeitupload. Der neue Reader-Hash ersetzt seinen früheren Paketstand. Vor Austausch die beiden bisherigen Laufzeitdateien sichern; solange neue Aufrufer nicht angebunden sind, ist deren Rücknahme ohne Datenbank-Restore möglich. Bei späterem Anschluss müssen Aufrufer und Dienste gemeinsam kompatibel zurückgenommen werden; keine Mandantentrennung durch einen Legacy-Fallback umgehen.

## Offene Abschlusskriterien

- Kartencontroller/Seite/JavaScript mit vollständigen bisherigen Funktionen, genehmigtem Kopf-Rücksprung und Altformularvergleich anschließen; notwendige Behandlung alter Löschformulare vor sichtbarem Zusatzschritt konkret klären.
- LeadPdfService und alten Angebots-Kartenleser an die vollständige Dateiaufnahme anbinden. Dieser Nachtrag ist nur die geprüfte Backendgrundlage.
- Eigene Kartenrechte administrierbar machen und konkrete Wenzel-Erstbelegung bestätigen; keine automatische Rollenvergabe.
- Migrationen 461/462, aktuelle geprüfte Bestandszuordnung, wirksames Designbriefpapier und alle technischen Freigaben vor Umschaltung kontrollieren. Keine neue Mandantendatei schreiben, solange ein benötigter Leser noch fehlt.
- Zielsystem: gesamte Desktop-/Mobilfläche, PDF mit tatsächlich ausgewähltem Mandantenbriefpapier und vollständiger Lead-Zusammenstellung, Rechtewechsel sowie konkret autorisierte synthetische Schreibabnahme nachweisen. Vorhandene Kundendokument-Abnahme und Grenze von drei bereits versendeten Testmails bleiben unverändert.
- Anschließend vollständige Angebots-Dokumentseite und separate Aktivierung. Der dokumentierte alte Fehler der Gesamt-Angebots-PDF-Paritätssuite bleibt getrennt offen.
