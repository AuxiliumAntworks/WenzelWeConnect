# Mandantenfähigkeit – Bestandsaufnahme und Übergabe

Stand: 17.09.2026. Dieses Arbeitspaket ergänzt Dokumentation und ein lokales Offline-Prüfwerkzeug. Mandantentrennung, Datenmigration und Produktivaktivierung sind damit noch nicht umgesetzt.

## Erstellte Unterlagen

- [Schema-Baseline und Migrationsabgleich](../_docs/mandantenfaehigkeit/schema-baseline-und-migrationsabgleich.md): gesicherte Kernmetadaten, Offline-Prüfliste aller 342 Dateien, vier konkrete Namensabweichungen und Grenzen. Das CLI `tools/migration-inventory.php` arbeitet ohne Datenbankverbindung; Anwendung und Beispiele stehen im Bericht.

- [Live-Abgleich vom 17.09.2026](../_docs/mandantenfaehigkeit/live-abgleich-2026-09-17.md): 222 Tabellen, Migrationsprotokoll, zusätzliche Zuordnungen und aggregierter FTP-Dateibestand; verbleibende Beleggrenzen.
- [Bestandsmatrix und Codebereiche](../_docs/mandantenfaehigkeit-bestandsmatrix.md): gemeinsame, mandantenbezogene und ausdrücklich freigegebene Daten; Einstellungen, Dateien, Zugänge, Jobs und Integrationen.
- [Auswirkungsregister](../_docs/mandantenfaehigkeit-auswirkungsregister.md): 24 offene Einträge mit Bestandsschutz, Vorbereitung, Abnahmekriterien und datenerhaltendem Rückweg.
- [Tabelleninventar](../_docs/mandantenfaehigkeit/tabellen.md): 204 im Code bzw. historischen Schema belegte Tabellennamen.
- [HTTP-/Einstiegspunktinventar](../_docs/mandantenfaehigkeit/zugriffswege.md): 657 Registrierungen der Hauptanwendung, 4 des Kontakttools, 80 physische PHP-Dateien unter `public/` und 2 zusätzliche Root-Fallbacks; Methoden, Controlleraktionen und deklarierte Rechte.
- [Einstellungsbelege](../_docs/mandantenfaehigkeit/einstellungen.md): 236 statisch erkennbare Schlüssel/Präfixe ohne Werte; dynamische Schlüssel und JSON-Inhalte sind zusätzlich nach Familien zu prüfen.

## Grenzen des Nachweises

Die Erhebung bezieht sich auf den lokalen Quellcode `21a351f`. Der bisherige Datenbankauszug ist vom 30.06.2026 und enthält 129 Tabellen; die größere Inventarliste bezieht spätere Migrationen und Laufzeit-Schemaerzeugung ein. Sie ersetzt keinen aktuellen Schemaabgleich. Die erste Phase war rein statisch. Im folgenden Live-Abgleich wurden Produktivmetadaten und FTP-Verzeichnisbestände lesend erhoben. Kein Cron wurde ausgelöst und keine Migration ausgeführt. O01/O02 sind teilweise belegt; Details und noch fehlende Nachweise stehen im Live-Bericht.

Vor der technischen Umstellung erheben Entwicklung und Betrieb gemeinsam:

1. Tatsächliche Tabellen, Spalten, Indizes, Constraints, Migrationsstand und Einstellungsschlüsselnamen, ohne Secretwerte weiterzugeben. Abweichungen und zusätzliche Tabellen in die Bestandsmatrix aufnehmen.
2. Vorhandene Dateien und Metadatenreferenzen, fehlende/verwaiste Dateien, historische öffentliche Ablagen, Symlinks und tatsächliche Dokumentwurzeln/Serverregeln.
3. Aktive Cronpläne und CLI-Skripte einschließlich Aufrufart, Laufkonto, Zeitplan, Warteschlangen, Fehlerständen und zuständiger Person. Die Routenliste ist kein Nachweis installierter Zeitpläne.
4. Microsoft-Verbindungen, Zielpostfächer, Kalender, Absenderrechte und geplante Firmenprofile anhand interner Zuordnungen; keine Tokens oder personenbezogenen Zugangsdaten in die Projektdokumentation übernehmen.
5. Belastbare Referenzsummen und Beziehungen der Wenzel-Vorgänge sowie Hash-/Metadatenvergleiche historischer Dokumente auf geschütztem Testbestand.

Besonderer Prüfpunkt A24: Physische Diagnosepfade besitzen teils keinen im jeweiligen Skript sichtbaren Logincheck; ihre tatsächliche Erreichbarkeit hängt auch von der Serverkonfiguration ab. Der Befund ist dokumentiert, aber in diesem Dokumentationspaket weder produktiv getestet noch technisch verändert.

## Vorgaben für die spätere Durchführung

Alle bisherigen operativen Vorgänge gehören Wenzel. `offer_company_id`, Firmennamen/Präfixe und Microsoft-`tenant_id` sind keine Ersatzregel für WeConnect-Mandanteneigentum. Gemeinsame Kundenstammdaten gewähren keinen Zugriff auf alle Angebote, Dokumente, Preislisten oder Umsätze dieses Kunden.

Wenzel arbeitet während der Einführung weiter. Zuerst kompatible Strukturen und korrekte neue Schreibpfade, danach fortsetzbare Bestandszuordnung. Offene Formulare, parallele Tabs, öffentliche Links und bereits wartende Jobs sind im Probelauf ausdrücklich zu prüfen. Neue Firmen bleiben bis zur durchgängigen Trennung gesperrt.

Der Rückweg muss zwischenzeitliche Arbeit und Mandantentrennung erhalten. Ein altes Vollbackup zurückzuspielen ist kein regulärer Rückfallplan; nach Anlage fremder Firmendaten darf keine Version ohne Mandantentrennung aktiviert werden. Die konkrete Produktivstrategie wird erst auf Basis der erhobenen Betriebsdaten festgelegt.

## Lokaler Probelauf

Der [lokale MariaDB-Testserver](29-lokaler-testserver.md) ist eingerichtet. Das begrenzte Paket 085/289/303 wurde auf synthetischen Daten geprüft; vollständige Produktionsfreigabe, Gesamtbaseline und Mandantentrennung bleiben offen.
