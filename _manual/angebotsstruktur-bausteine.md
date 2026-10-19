# Bausteine in der Angebotsstruktur – 19.10.2026

Status: isoliert umgesetzt und lokal geprüft; im Projektordner für den Nutzerupload bereitgestellt. Kein Upload durch den Agenten, keine produktive Migration oder Änderung von Angebotsdaten. Die Prüfung der ausgelieferten Ergänzung bleibt nach dem Nutzerupload offen.

## Auftrag und Verhalten

Auf `/system/settings/offer-structure` werden die nicht gelöschten Katalogbausteine unter ihrem wirksamen Einfügebereich sichtbar, einschließlich Kennzeichnung inaktiver Bausteine. Über „Baustein in die Struktur einfügen“ wird ein Baustein einem aktiven Strukturbereich zugeordnet. „Bisherige Bausteinzuordnung verwenden“ entfernt nur die zusätzliche Einfügevorgabe. Der vorhandene Strukturpflege-, Pfeil- und Standardwiederherstellungsweg bleibt bestehen; der Standard-Reset setzt die separate Einfügevorgabe nicht zurück.

Ausdrückliche Nutzerentscheidung: **nur künftig eingefügte Bausteine**. Die Einstellung wird in `offer_structure_block_defaults` gespeichert. Der Katalogdatensatz selbst, seine bisherige `structure_area_key`, Zeitstempel und alle vorhandenen Angebotsbausteine werden dabei nicht verändert. Bei einer tatsächlichen neuen Einfügung speichert `OfferBlockInstanceService::create()` die gewählte Zuordnung zusätzlich in `structure_fixed_area_key`. Das gemeinsame `OfferStructureLayout` verwendet diesen Wert unabhängig von späteren Vorgaben; Kopieren/Versionieren erhält ihn. Der Rückweg über die bisherige Zuordnung verändert bereits gespeicherte Instanzen ebenfalls nicht.

Globale Bausteine und Strukturregeln bleiben globale Kataloge (`TenantOfferResources::GLOBAL_KINDS`). Die bisherigen Berechtigungs- und Mandantengrenzen der tatsächlichen Angebotsanlage/-bearbeitung sowie explizite Leistungsgruppenzuordnungen bleiben bestehen. Diese Ergänzung beauftragt keine neue Reihenfolge bestehender Angebote, keine Änderung von PDF-Vorlagenlayouts und keinen Umbau des bisherigen Bausteineditors.

## Uploadumfang und Reihenfolge

Nur diese acht PHP-Dateien und die einzelne SQL-Migration gehören zum Laufzeitpaket; Prüffiles und diese Dokumentation sind keine Web-Laufzeitdateien. Hashes stehen in `angebotsstruktur-bausteine-upload.json`.

1. `app/Services/OfferStructureBlockSettings.php` (neu)
2. `app/Services/OfferStructureLayout.php`
3. `app/Services/OfferServiceGroupPolicy.php`
4. `app/Services/OfferCloneService.php`
5. `app/Services/OfferBlockInstanceService.php`
6. `app/Views/settings/offer-structure-blocks.php` (neu)
7. `app/Views/settings/offer-structure.php`
8. `app/Http/Controller/OfferSettingsController.php`
9. `_database/migrations/457_offer_structure_block_insert_defaults.sql` (neu)

Zuerst das zusammengehörige PHP-Paket in der genannten Abhängigkeitsreihenfolge hochladen und dessen Auslieferung sicherstellen, danach **nur Migration 457** über den bestehenden kontrollierten Migrationsweg ausführen. Andere parallel vorbereitete Migrationen sind kein Bestandteil dieses Auftrags. Ohne vollständig vorhandenes Schema bleibt die neue Zuordnung deaktiviert; vorhandene Einfügewege verwenden ihre bisherige Logik. Es gibt keine neue allgemeine Schreibsperre, Abmeldung oder Datenrücksetzung. CSS/JavaScript-Assets wurden nicht geändert, es ist daher keine neue Assetversion erforderlich.

Die Migration legt eine separate Vorgabentabelle an und ergänzt genau eine nullable Spalte an den Instanzen. Kein Backfill und keine Inhalts-/Zeitstempelupdates bestehender Angebote. `ALGORITHM=INSTANT` verhindert einen stillen Tabellenkopierlauf; Metadaten-Lockwartezeit maximal fünf Sekunden. Bei fehlender INSTANT-Unterstützung oder belegtem Schema bricht der Schritt ab und ist später wiederholbar; nicht ungeprüft auf COPY ausweichen. Zweifache Ausführung mit MariaDB 10.11 isoliert geprüft. Tatsächliche Serverversion, Last und Migrationsausführung sind beim Upload noch zu prüfen. Vorher bestehende Sicherungsroutine verwenden.

Die gemeinsame Snapshot-Normalisierung ignoriert die neue Spalte, solange sie NULL ist. Dadurch bleiben bestehende Inhaltsfingerabdrücke und Freigabebezüge nach dem additiven Schema unverändert. Die Einfügevorgaben erscheinen nicht in den PDF-Katalogständen vorhandener Angebote.

## Rechte und Integrität

Der neue Schreibweg bleibt auf derselben Route mit `settings.edit` und CSRF. Zusätzlich verlangt die Bausteinpflege `offers.blocks`. Aktive globale Sysadmins werden über `SysadminAccess` ohne Mitgliedschaft/Einzelgrant anerkannt; Rollenansicht, Kontoaktivität und die bestehenden Superadmin-Regeln bleiben erhalten. Der Service prüft die Live-Autorität innerhalb der Transaktion, sperrt den Katalogbaustein für konkurrierende Zuordnungen und prüft eine Revisionskennung. Das Audit-Ereignis `settings.offer_structure.block_assigned` enthält alten/neuen Bereich, tatsächlichen Akteur und den Umfang `future_insertions`; ein Auditfehler rollt die Zuordnung zurück.

Gelöschte Bausteine, unbekannte oder inaktive Ziele, fremd veraltete Formulare, Rollenentzug und gesperrte Konten werden abgewiesen. Wird ein eingestellter Zielbereich später deaktiviert, stoppt eine neue Einfügung mit konkreter Fehlermeldung; bereits gespeicherte Instanzen werden nicht umgeordnet.

## Prüfung und Nachweisgrenzen

Isolierte Kopie: `/private/tmp/weconnect-structure-blocks-20261019`; eigener MariaDB-Socket ohne Netzwerklistener, ausschließlich synthetische Daten. Sechs geänderte Bestandsdateien vor Übergabe erneut lesend per SFTP abgeglichen: identisch mit dem unveränderten Projektstand. Keine Serverdatei geschrieben. Parallele Projektänderungen bleiben erhalten.

Bestanden:

- `tests/offer_structure_block_defaults_mariadb_test.php`: wiederholbare Migration, Speichern/erneutes Laden/Entfernen, neue Einfügung, gespeicherte Zuordnung nach erneuter Vorgabenänderung, unveränderte alte Instanzen aus zwei Angeboten, unveränderte reale Inhaltsfingerabdrücke und PDF-Katalogstände, Revisionskonflikt, aktive/inaktive/gelöschte Ziele, Sysadmin ohne Grants, normal berechtigter Benutzer, unberechtigter/gesperrter Benutzer, Rollenentzug, eingeschränkte Rollenansicht und Audit-Rollback.
- `tests/offer_structure_block_snapshot_pdf_test.php`: alte PDF-Komposition mit NULL-Spalte unverändert, neue Zuordnung im erfassten PDF erhalten, spätere Katalogzuordnung ohne Rückwirkung, echtes PDF-Rendering ohne Live-Datenbankzugriffe.
- `tests/offer_structure_block_clone_test.php`: vorhandener Kopier-/Versionierungsregressionstest plus Erhalt der Einfügevorgabe bei Version und Duplikat. Vorhandene Testfixture protokolliert drei abgefangene Hinweise wegen fehlendem `wc.email`; die Assertions bestehen.
- Bestehende Tests für hierarchische/angebotsbezogene Nummerierung, verschachtelte Zuschläge, erfasste PDF-Struktur und Reihenfolge innerhalb der Leistungsgruppen.
- Syntax aller acht PHP-Dateien und Klassenimportprüfung.
- Grafikcheck: keine Treffer in den geänderten Ansichten; 459 bestehende globale Risikosignale unverändert außerhalb dieses Pakets.

Browserprüfung der echten Views und Assets mit synthetischem Speicherweg: 1440 × 1000 und 390 × 844, gesamte Fläche bis zu den vorhandenen Aktionen, leer/befüllt, lange Namen, inaktive Bausteine, Speichern mit Neuladen, Zurücksetzen auf bisherige Zuordnung, Konflikthinweis, Nur-Leseansicht und fehlende Migration. Neues Formular: `wc-form-grid`/`wc-field`, Desktop zwei fluchtende 44-px-Auswahlen, mobil eine Spalte. Rücksprung einmal im gemeinsamen Kopf über `page_back_action()`, unverändertes Ziel. Tabelle bleibt unverändert bedienbar und erhält bei schmaler Ansicht den bestehenden UIkit-Scrollcontainer. Die bestehende Vier-Spalten-Zeile „Neuen Strukturbereich ergänzen“ ist auf Mobil weiterhin eng; nicht Bestandteil der neuen Bausteinauswahl und nicht umgestaltet.

Zusätzlicher umfassender Test `tenant_offer_pdf_composite_parity_test.php` scheitert bereits **im unveränderten Ausgangscode** an „Page/font settings differ from existing path“. Identischer Fehler nach Rücksetzen aller betroffenen Klassen in der isolierten Kopie bestätigt; kein Auftrag zum Umbau des PDF-Layouts. Gezielte Struktur-/PDF-Tests oben bestehen. Keine allgemeine PDF- oder NIS2-Konformitätsbehauptung.

Nachweise: `_docs/pruefnachweise/angebotsstruktur-bausteine/` (Screenshots, Integrations-/Regressionsprotokoll, Grafikcheck, Ausgangsfehler des zusätzlichen PDF-Tests).

## Offene Zielabnahme und Rückweg

Nach Nutzerupload und Migration: Seite normal neu laden, tatsächliche Auslieferung der Auswahl und der Bausteinliste auf Desktop/Mobil kontrollieren, Rechte-/Fehlerzustände prüfen. Keine produktiven Angebote oder Katalogzuordnungen als Wegwerftest ändern. Ein produktiver Schreibtest benötigt einen ausdrücklich benannten Testbaustein/Testangebot; bis dahin sind Schreiben und neue Einfügung lokal geprüft, nicht produktiv abgenommen. Vorher/Nachher-PDF- und Freigabenachweise bestehender Angebote nach dem Zielupload ausschließlich lesend kontrollieren.

Bei Rücknahme zuerst neue Verwaltung/Einfügung deaktivieren (vorherigen Controller, Hauptview und `OfferBlockInstanceService` aus Sicherung wiederherstellen). **Snapshot-Leser `OfferStructureLayout`, `OfferServiceGroupPolicy` und `OfferCloneService` sowie Tabelle/Spalte beibehalten**, sobald neue Bausteine mit gespeicherter Zuordnung existieren. Kein vollständiges Zurückspielen der Datenbank und kein Löschen neuer Zuordnungswerte; sonst könnten inzwischen erstellte Inhalte umgeordnet werden. Verantwortlich für Upload, Sicherung, Migration und Zielabnahme ist der bestehende Betrieb.

## NIS2-Bezug

Geprüfte offizielle Grundlagen am 19.10.2026: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Art. 20/21/23, und [österreichisches NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Anwendungsbereich §§ 24–28 und gestufte Inkrafttretens-/Übergangsvorgaben § 51 (Hauptbestimmungen nach neun Monaten mit dem folgenden Monatsersten; besondere Übergänge u. a. für CSIRTs und Prüfstellen). Die konkrete Unternehmenseinstufung bleibt Betreiberaufgabe und wird durch diese technische Ergänzung nicht entschieden.

Maßnahmen im Auftragsumfang: isolierte sichere Entwicklung, keine neue externe Abhängigkeit/Runtime-URL, bestehende Anmeldung/MFA unverändert, Live-Zugriffsschutz und CSRF, atomare Protokollierung, Konfliktschutz, Wahrung der Angebots-/Mandantengrenzen, additive Migration und datenerhaltender Rückweg. Betriebsverantwortliche führen Sicherung/Wiederherstellung und bewerten Vorfälle/Meldepflichten gemäß `_manual/07-sicherheit-und-notfall.md`; Code allein erfüllt keine organisatorischen Pflichten.
