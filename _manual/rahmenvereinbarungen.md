# Angebotsbaustein Rahmenvereinbarungen

Stand 12.10.2026: Umsetzung lokal geprüft und bereitgestellt. Katalogbaustein im Zielsystem aktiv vorgefunden; eigene Unterstruktur am 12.10.2026 auf Nutzerauftrag produktiv gespeichert und nach Neuladen geprüft. Vollständige fachliche Angebotsabnahme bleibt offen.

## Verwendung

Der optionale Baustein **Rahmenvereinbarungen** steht unter **Allgemein** zur Verfügung. Beschreibung: „Ergänzende Vereinbarungen, die in keinem anderen Baustein erfasst wurden.“ Er startet mit leerem Inhalt und verwendet die bestehende Textbausteinbearbeitung mit **Editor.js** und der gemeinsamen Variablenauswahl. Er ist wiederholbar und für alle Leistungsarten verwendbar; die vorhandene Gruppenzuordnung bleibt erhalten. Er wird keinem bestehenden Angebot und keiner Standardvorlage automatisch hinzugefügt.

Technische Kennung: `custom.text.rahmenvereinbarungen`; Editor `free_text`; fachliche Kategorie `terms`; aktuelle Struktur `framework_agreements` unter `general` (siehe Folgeauftrag unten). Migration 409 legt zunächst `general` an und erhält spätere administrative Zuordnungen. Die Auswahl „Allgemein“ bedeutet spartenübergreifend einsetzbar, nicht automatisch angebotsweiter Basisbaustein. Die vorhandenen Speicher-, Kopier-, Freigabe-, Versand-, Archiv- und PDF-Wege werden unverändert verwendet. Keine zusätzlichen Editorpakete, Runtime-URLs, Rechte, Einstellungen oder Jobs.

## Upload und Aktivierung

Zum Laufzeitumfang gehört ausschließlich `_database/migrations/409_offer_framework_agreements.sql`. Begleitdateien und SHA-256 stehen in `rahmenvereinbarungen-upload.json`. Testdateien dienen der Nachprüfung und benötigen keinen produktiven Aufruf. Der Git-gesteuerte Upload über Control–Option–U umfasst weiterhin auch andere geänderte Projektdateien; dieses Manifest filtert ihn nicht.

1. Reguläre Datenbanksicherung sicherstellen. Migration 409 und Begleitdokumentation hochladen.
2. Mit `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` die offene Liste prüfen. Andere offene Migrationen gehören nicht zu diesem Auftrag und dürfen nicht ungeprüft mit ausgeführt werden.
3. Die geprüfte offene Liste über `php tools/migrate.php migrate` anwenden; anschließend `php tools/migrate.php status --check` prüfen. Der Runner registriert die Ausführung.
4. Angebotsübersicht normal neu laden: „Rahmenvereinbarungen (Allgemein)“ muss in der Bausteinauswahl erscheinen. Kein neuer Asset-Stand erforderlich, da keine CSS-/JavaScript-Dateien geändert wurden.

Die Migration ergänzt nur einen Katalogeintrag und dessen Spartenverknüpfung. Keine Schemaänderung, keine Umschreibung von Angebotsinstanzen, historischen PDFs, Freigaben oder bestehenden Katalogeinträgen. Zwei gezielte Inserts, durch eindeutigen Code bzw. vorhandene Spartenabbildung begrenzt; kein Tabellenumbau oder Vollbestandsupdate. Wiederholte Ausführung erhält spätere individuelle Inhalte, Spartenwahl und Deaktivierung. Nur ein Migrationsprozess gleichzeitig. Produktionslast und tatsächliche Sperrzeiten wurden nicht gemessen.

Rückweg: neuen Katalogbaustein bei Bedarf über die bestehende Administration deaktivieren. Bereits angelegte Angebotsinstanzen samt Inhalt erhalten; kein Löschen des Katalogdatensatzes und kein pauschaler Datenbank-Restore. Ein Dateirückbau allein entfernt keinen bereits angelegten Katalogeintrag.

## Prüfungen und Nachweisgrenzen

- Entwicklung isoliert unter `/private/tmp/weconnect-framework-agreements-20261012`, ohne produktive Umgebungskonfiguration und ohne Datenkopie. Keine produktiven Schreib-, Freigabe- oder Versandtests.
- Produktiven Ablauf am 12.10.2026 lesend an Angebot 695 und dessen Textbaustein 9620 aufgenommen: Bausteinauswahl, Editor.js, Variablen, Kopf-Rücksprung und sechs Speicheraktionen. Acht beteiligte Serverdateien per SFTP GET mit strikter Hostschlüsselprüfung vor Umsetzung und vor Übergabe verglichen. Keine Laufzeitdateien verändert.
- `tests/offer_framework_agreements_mariadb_test.php`: reale Katalog-DDL in eigener synthetischer MariaDB-Datenbank; Migration zweimal, genau ein Eintrag, leere Inhalte, optionale Wiederholbarkeit, Sparte, alle Leistungsarten, Bestandserhalt sowie spätere individuelle Anpassung/Deaktivierung und erneute Ausführung geprüft. Keine produktive Verbindung; Socket-only-Instanz und abgeschaltete Events verifiziert.
- `tests/offer_framework_agreements_save_test.php`: echter bestehender Speicherservice mit SQLite, Editor.js-JSON einschließlich Formatierung, Variable und Umlauten unverändert gespeichert/neu geladen; Statusvarianten, Navigation und Schreibfehler geprüft. Fixture ersetzt unabhängige Firmenrichtlinie; kein vollständiger HTTP-/CSRF-Integrationstest.
- `tests/offer_framework_agreements_pdf_test.php`: neue Instanz mit leerem Inhalt; Variablenauflösung, Absätze, Liste und echte PDF-Erzeugung. Beide PDF-Seiten visuell geprüft. Synthetisches lokales Branding-Icon verwendet, da die isolierte Testdatenbank keine produktiven Branding-Dateien enthält.
- Bestehende Tests für Bausteininstanzen, Kopieren, Editor.js-HTML-Sicherheit, Variablenkatalog und Kopf-Rücksprung bestanden. Kopiertest enthält bestehende Hinweise zu fehlender Fixture-Spalte `wc.email`; Test selbst erfolgreich.
- `sysadmin_global_access_mariadb_test.php` bestanden: aktiver Sysadmin ohne Einzelgrant/Mitgliedschaft, normaler Benutzer, gesperrtes Konto, Rollenentzug, Mandantengrenzen, Rollenansicht und technische Sperren. Keine neuen Zugriffspfade durch die Katalogmigration.
- Tatsächliche bestehende View mit synthetischen Rahmenvereinbarungen auf 1440 und 390 px visuell geprüft: langer Inhalt, leerer Editor, Variablenmenü und erfolgreiche Einfügung von `{customer.name}`, gesamte Formularfläche und Speicherleiste. Gemeinsame `wc-section`, Editor-Variablenkomponente, `wc-accordion`, Kopf über `page_back_action()` und sechs `wc-button--icon`-Aktionen. Ein Kopf-Rücksprung, kein horizontaler Überlauf; Desktop-Felder jeweils 44 px hoch mit identischer oberer Kante, mobile Aktionen je 44 × 44 px in einer Reihe. Bestehende mobile Editoreinrückung erhalten. Keine Seiten-/CSS-Änderung.
- `php tools/graphics-guidelines-check.php`: 468 Bestands-Risikosignale, keine neuen Styles. Keine pauschale Richtlinienkonformität behauptet.
- Bekannter unveränderter Testfehler: `offer_block_editor_registry_test.php:43` erwartet 12 Optionen; aktuelle unveränderte Registry enthält 13 einschließlich FTL-Preisliste. Keine Korrektur außerhalb des Auftrags.

## Sicherheit und NIS2

Risikoumfang ist eine additive Katalogkonfiguration. Bestehende Mandantentrennung, Live-Sysadmin-Prüfung, Anmeldung/Gerätepflicht, CSRF und fachliche Freigaben bleiben wirksam. Keine neue Abhängigkeit, externe Datenübertragung oder Secret-Verarbeitung. Editor-Inhalte bleiben über die vorhandene sichere Ausgabe verarbeitet; zugehörige HTML-Sicherheitstests bestanden. Die Migration wird vom regulären Runner protokolliert; die vorhandenen Angebotsprotokolle bleiben zuständig für nachfolgende Benutzeraktionen.

Offizielle Grundlagen am 12.10.2026 geprüft: [NIS2, insbesondere Art. 20, 21 und 23](https://eur-lex.europa.eu/legal-content/EN/TXT/PDF/?uri=CELEX%3A32022L2555), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) und [Bundesamt für Cybersicherheit: Inkrafttreten/Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Das NISG 2026 gilt vollständig seit 01.10.2026; § 51 enthält besondere organisatorische Übergangsregeln. Die konkrete rechtliche Betroffenheit je Betreiber/Mandant bleibt laut Betriebshandbuch offen; sie wird durch diesen technischen Baustein nicht entschieden. Keine Konformitätsbehauptung. Betriebsverantwortliche bleiben für Sicherung, Wiederherstellung und Vorfall-/Meldeprozesse nach `07-sicherheit-und-notfall.md` zuständig.

## Offene Abnahme

Nach Nutzerupload und Migration: Auswahl unter Allgemein sowie Editorinitialisierung bei normalem Neuladen im Zielsystem lesend kontrollieren. Ein produktiver Schreibtest benötigt einen ausdrücklich benannten nicht operativen Testfall. Dann Hinzufügen, Speichern/Neuladen, Kopieren und PDF anhand dieses Testfalls prüfen, Desktop/Mobil vergleichen. Freigabe, Versand, Kundenlink und Archiv wurden nicht durch Echtaktionen geprüft; deren bestehende Wege wurden nicht geändert. Bis zur Zielsystemprüfung ist das Paket bereitgestellt, nicht produktiv abgenommen.

## 12.10.2026 – Live-Prüfung der Strukturzuordnung

Folgeauftrag: Baustein in der Angebotsstruktur registrieren; Nutzerpräzisierung „in general“. Lesende Live-Prüfung von `/system/settings/offer-structure` und `/system/settings/blocks`: Baustein 62 (`custom.text.rahmenvereinbarungen`) ist bereits aktiv, wiederholbar und ausdrücklich „Allgemein / Sonstige Bausteine“ (`general`, Strukturnummer 40) zugeordnet. Die Kataloganlage ist damit im Zielsystem sichtbar; Ausführung/Protokollierung der Migration wurde nicht separat geprüft.

Der Bereich `general` ist derzeit kein Überbaustein. Auch „Zoll“ wird im Katalog über seinen Fallback diesem Bereich zugeordnet. Eine zusätzliche eigene Strukturzeile unter `general` würde deshalb eine Änderung der gemeinsamen Hierarchie benötigen. Zunächst wurde die Nutzerentscheidung zwischen bestehender Zuordnung und eigenem Unterbereich angefragt; die anschließende ausdrückliche Freigabe und Umsetzung stehen im folgenden Abschnitt. Kein produktiver Angebotsschreibtest und keine Änderung operativer Datensätze.

## 12.10.2026 – Eigener Unterbereich produktiv registriert

Ausdrückliche Nutzerentscheidung: „Eigene Unterzeile; general als Überbaustein verwenden“. Umsetzung über die bestehenden, angemeldeten Verwaltungsformulare im Zielsystem:

- `general` / „Allgemein / Sonstige Bausteine“ als Überbaustein aktiviert; Hauptposition 40 erhalten.
- Neuen aktiven Unterbereich `framework_agreements` / „Rahmenvereinbarungen“ mit Parent `general`, Strukturnummer 410 und eingeschalteter Nummernanzeige angelegt; selbst kein Überbaustein.
- Baustein 62 `custom.text.rahmenvereinbarungen` diesem Unterbereich zugeordnet. Sparte Allgemein, Freitext/Editor.js, optional, wiederholbar und Ausgangsstatus offen erhalten.

Nach normalem Neuladen sind die Strukturzeile und im Katalog „Rahmenvereinbarungen → Allgemein / Sonstige Bausteine“ sichtbar. Desktopdarstellung der Unterzeile visuell geprüft. Vorher-/Nachhervergleich der Strukturformularwerte: alle bestehenden Bereiche außer dem genehmigten Überbausteinflag von `general` unverändert; eine neue Unterzeile hinzugekommen. Keine Laufzeitdateien, CSS oder JavaScript geändert. Die bestehende schmale Spaltendarstellung kürzt lange Eingabewerte sichtbar; kein Layoutumbau. Mobile Strukturansicht und operative Angebots-/PDF-Auswirkungen dieser Hierarchieänderung wurden nicht gesondert geprüft.

Die Katalogverwaltung wendet geänderte Strukturzuordnungen laut ihrem bestehenden Verhalten auch auf Instanzen dieses Bausteins an und berechnet deren Nummerierung neu; kein zusätzlicher manueller Angebots-, Freigabe- oder Versandtest. Der genehmigte gemeinsame Überbaustein kann bei der strukturellen Darstellung auch den weiterhin `general` zugeordneten Zollbaustein betreffen; dessen Katalogzuordnung wurde nicht verändert.

Die Registrierung ist bereits produktiv gespeichert; hierfür ist kein weiterer Upload und keine neue Migration notwendig. Migration 409 nicht verändern oder erneut als Korrektur ausführen. Bei einer Neuinstallation nach Migration 409 dieselben drei Verwaltungsschritte durchführen. Rücknahme ausschließlich abgestimmt über die vorhandene Administration: Zuordnung zurück auf `general`, neuen Unterbereich deaktivieren und Überbausteinflag von `general` zurücknehmen, sofern inzwischen keine weiteren Unterbereiche hinzugekommen sind; keine Angebotsinhalte löschen oder Datenbank zurückspielen.
