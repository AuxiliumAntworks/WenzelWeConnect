# Nummernkreise und Angebots-Grundwerte je Mandant

Stand: 05.10.2026. Lokal umgesetzt und geprüft; Bereitstellung im Projektordner für den Nutzerupload. Noch nicht hochgeladen oder produktiv abgenommen.

## Umfang und Bestand

`/system/settings/offer-numbering` verwaltet Angebote, Kundennummern, Kooperationsvereinbarungen, Gültigkeit, Währung und Standard-Ansprechpartner im ausdrücklich gewählten Mandanten. Die vorhandenen Formularabschnitte, Vorschauen und Speicheraktionen bleiben erhalten. Mandantenreiter verwenden `w-tabs-nav wc-tenant-switcher` und `aria-current="page"`, der Rücksprung den gemeinsamen Seitenkopf. Bestehende Spaltenaufteilung bleibt im Sinne des Design-Bestandsschutzes erhalten; keine zusätzlichen CSS-/JavaScript-Dateien und keine neuen lokalen Stile.

Der Abschnitt „Anbietende Unternehmen“ sowie dessen Schreibweg entfallen auf dieser Einstellungsseite. Bestehende Unternehmensdatensätze, Briefpapiere, Leistungsregeln, Signaturen, Angebotsbezüge und historische Nummern werden nicht gelöscht oder umgeschrieben. Die Entfernung ist keine Migration historischer Angebote auf andere Mandanten. Benutzerentscheidung 05.10.2026: **WeCo nur historisch erhalten, künftig nicht auswählbar**; Migration 379 setzt ausschließlich diese bisherige Firma inaktiv. Bestehende Angebote mit unveränderter Firmenzuordnung bleiben bearbeitbar; inaktive Firmen bleiben für die historische Darstellung lesbar.

Seit 09.11.2026 (bereitgestellt, nicht hochgeladen) gehört zu den Angebots-Grundwerten zusätzlich „Angebote ohne Ansprechpartner erlauben“ (`offer_contact_optional`, Grundwert aus). Details: [angebot-ohne-ansprechpartner.md](angebot-ohne-ansprechpartner.md).

## Wirksamer Speicher im laufenden Betrieb

Der lesende Produktivabgleich am 05.10.2026 ergab Wenzel als einzigen aktiven Mandanten und noch globale Zähler: Angebote zuerst 607, bei der späteren Ansicht bereits 608; Kunden 15736; Kooperationen 3. Die vorbereiteten Mandantenbereiche standen bei 585/15726/3, der vorbereitete KV-Präfix bei `WEL-KV`, während der laufende Altpfad `KV` ausgibt. GlobalMind und WeCombi hatten noch keine Nummernkreise. Diese Momentwerte sind **keine Migrationswerte**.

Solange der vorhandene Wenzel-Altpfad läuft (`OfferReadMode::enabled() === false`), liest die neue Verwaltung dessen aktuelle Werte. Sie zeigt das tatsächlich wirksame Angebotspräfix des Wenzel-Standardabsenders (`WEL`) statt der bisher angezeigten globalen Ersatzvorgabe (`AN`). Speichern aktualisiert in einer Transaktion die laufenden globalen Wenzel-Werte, den eindeutig zugeordneten Kompatibilitätsabsender und den vorbereiteten Wenzel-Nummernkreis. Bei Kooperationen bleibt das globale Format mit ausgeschriebenem Präfix kompatibel zum vorhandenen Generator. Der aktive Altpfad und seine Nummernvergabe werden durch dieses Paket nicht umgeschaltet.

Migration 379 bindet den vorhandenen Standardabsender einmalig über den nachgewiesenen gleichen Namen an den Mandanten `wenzel`. Fehlt diese eindeutige Zuordnung, wird die Verwaltung gesperrt; es gibt keine Suche nach einer beliebigen Ersatzfirma. Spätere Namensänderungen am Mandanten lösen die gespeicherte Identitätszuordnung nicht auf.

Andere Mandanten verwenden ausschließlich `tenant_number_ranges` und `tenant_offer_numbering_defaults`. Fehlende Bereiche werden mit editierbaren Vorschlägen angezeigt und erst beim bewussten Speichern eingerichtet. Dabei werden weder Zugänge, Arbeitsbereiche, Mitgliedschaften, Versandfreigaben noch Angebotsbetrieb aktiviert. Neue Angebotsentwürfe im bestehenden Mandantenpfad lesen Gültigkeit und Währung aus diesem Profil; Kopien/Versionen lesen dessen Gültigkeitsdauer. Die Standard-Signaturkontaktauflösung verwendet den Angebotsmandanten; vorhandene konkrete Kontaktzuordnungen behalten Vorrang.

Eine spätere Aktivierung des operativen Mandanten-Angebotswegs bleibt ein gesondertes Paket mit erneutem Abgleich aller inzwischen weitergelaufenen Zähler und Formate. Die Einstellungen allein geben diesen Weg nicht frei.

## Rechte und Parallelbetrieb

Die bestehende Route behält `offers.templates` und die Modulbereitschaftsprüfung. Zusätzlich gelten die vorhandenen mandantenbezogenen Nummernkreis-Berechtigungen aus `TenantOperationSettings`; aktive globale Sysadmins benötigen keine Einzelgrants oder Mitgliedschaften. Ansichtswechsel bleiben gesperrt. Autorität und Kontoaktivität werden beim Schreiben innerhalb der Transaktion erneut geprüft. Kontakte müssen aktiv und dem Zielmandanten zugeordnet sein.

CSRF und ein signierter Benutzer-/Mandanten-/Versionsbezug sichern Formulare. Ein zwischenzeitlich unverändert gelassener Zähler wird aus dem aktuellen gesperrten Datenbankstand übernommen; eine parallel reservierte Nummer wird dadurch nicht zurückgesetzt. Explizites Zurücksetzen wird als Konflikt abgewiesen. Änderungen an Konfiguration oder Profil machen ältere Formulare ungültig. Alte Firmenformulare und die frühere Nummernkreis-Verwaltung unter `tenant-operations` können nicht am neuen Schreibweg vorbei speichern; der alternative GET-Einstieg führt zur gemeinsamen Seite. Pro Speicherung entsteht ein atomarer Auditbeleg.

## Upload und Migration

Der genaue Laufzeitumfang mit SHA-256-Prüfsummen steht in `nummernkreise-mandanten-upload.json` im Projektstamm. Tests und die synthetische Vorschau nicht produktiv hochladen. Alle Dateien liegen an ihren vorgesehenen relativen Pfaden im Projektordner.

1. Betroffene Serverdateien sowie `offer_settings`, `offer_companies`, `tenant_number_ranges`, `tenant_company_identity_assignments`, `tenant_offer_numbering_defaults` (falls vorhanden) und `tenant_operation_audit` vor der Übertragung sichern. Zwischenzeitliche Änderungen erhalten; kein pauschales Datenbank-Restore.
2. Migration `379_tenant_offer_numbering_defaults.sql` über den bestehenden Migrationsweg ausführen. Voraussetzungen sind die bereits vorhandene Mandanten-/Nummernkreisstruktur und Migration 350 zur Firmenidentität. Die Migration ist wiederholbar, ergänzt ein kleines Profilregister, übernimmt Wenzels vorhandene Grundwerte einmalig und deaktiviert WeCo. Sie verändert keine Zähler, Angebote, PDFs oder Archive. Kein ALTER und keine Sperre großer Geschäftstabellen.
3. Zusammengehörige Laufzeitdateien gemäß Manifest hochladen, neue Service-/Controllerdateien und die neue View `settings/tenant-offer-numbering.php` vor den geänderten Einstiegspunkten. Die alte View bleibt als unveränderter Ausgangsstand erhalten, damit ein noch nicht umgestellter Controller während der Übertragung weiterhin vollständig rendern kann. Kein `.env`-Wechsel, keine operativen Freigaben, kein Cronjob und kein Cache-Hard-Reload erforderlich.
4. Nach normalem Neuladen die tatsächlich ausgelieferte Seite lesend prüfen: Mandantenreiter, effektive Wenzel-Vorschau gegen den dann aktuellen Zähler, Ansprechpartnerquelle, entfallene Firmenverwaltung, Desktop/Mobil und Menüeinstieg. Keine echten Nummern reservieren oder Angebote/Freigaben/Versand zu Testzwecken auslösen. Ein produktiver Schreibtest benötigt einen konkret autorisierten Testfall.

Bei Rückbau zunächst zwischenzeitlich gespeicherte Profile und Auditstände sichern. Wenzels Altwerte bleiben durch die Brücke aktuell. Weitere Mandantenprofile, Zähler und Reservierungen erhalten; keine rückwirkende Zählerkorrektur. WeCo bleibt gemäß Nutzerentscheidung inaktiv. Ein Rückbau auf die globale Firmenverwaltung darf diese Entscheidung und Mandantengrenzen nicht umgehen.

## Nachweise und Grenzen

- Vor Bereitstellung alle sieben geänderten vorhandenen Laufzeitdateien über die ausdrücklich autorisierte Plesk-Codeansicht lesend mit dem lokalen Ausgangsstand abgeglichen; identische Länge und Inhaltsfingerabdruck. Die Datenbank wurde ausschließlich mit SELECT gelesen.
- Eigene MariaDB-Regression: wirksame Altzähler, parallele Fortschreibung, tatsächliche Präfixverwendung, getrennte Einrichtung/Reservierung, historische WeCo-Zeilen, Wiederholung der Migration, Fremdmandanten/Kontakte, Sysadmin ohne Grant, gesperrtes Konto, Rollenentzug, Versionskonflikt, Präfixkollision und vollständiger Audit-Rollback.
- Eigene HTTP-Regression mit echtem Controller, View und Services über synthetische lokale Sitzung: Speichern/Neuladen, CSRF 419, veraltete Formulare 409, Mandantenmanipulation 409, ungültige Eingabe 422, abgewiesene alte Firmen-POSTs. Der Vorschau-Login ist ausschließlich eine Testattrappe; reale Autorität wird separat im Service-/Datenbanktest geprüft.
- Bestehende Regressionen für Nummernservice, Nummernstruktur, Angebotsformular/-speicherung, Kopieren, Kontaktzuordnung, Einstellungsnavigation, mandantenbezogene Betriebs-/Nummernkreise und den vollständigen vorhandenen Mandanten-Angebotsworkflow bestanden. Die ältere Kontakt-Testfixture erhielt das bislang fehlende Kontoaktivitätsfeld; Produktionslogik wurde für den Test nicht vereinfacht.
- Browserprüfung mit 1440 und 390 Pixeln: gesamte Formularfläche, Feldkanten, lange Ansprechpartnernamen, leere/gewählte/entfernte Auswahl und Mandantenwechsel. Mobil kein horizontaler Seitenüberlauf; Mandantenreiter behalten die gemeinsame horizontal scrollbare Navigation. Globale CSS-/JavaScript-Komponenten bleiben unverändert. Syntax, Klassenimporte, PHP-Laufzeitrichtlinie und Grafikprüfung ausgeführt; der Grafikscanner meldet vorhandene projektweite Altsignale, keine in der geänderten View.
- **Offen bis Nutzerupload:** produktive Ausführung der Migration, tatsächlicher Upload und Abnahme der neu ausgelieferten Oberfläche. Keine produktiven Daten wurden durch die Umsetzung geschrieben.

Reproduktion lokal: `bash tools/local-test/numbering-mariadb.sh start`, `php tests/tenant_offer_numbering_settings_mariadb_test.php`. Für die Browser-/HTTP-Fixture: `php tests/support/numbering_preview.php`, dann `php -S 127.0.0.1:8928 -t public tests/support/numbering_preview.php` und `python3 tests/tenant_offer_numbering_http_test.py`. Bereinigung: `php tests/support/numbering_preview.php drop`, danach die ausschließlich zu diesem Auftrag gehörende Testinstanz stoppen.
