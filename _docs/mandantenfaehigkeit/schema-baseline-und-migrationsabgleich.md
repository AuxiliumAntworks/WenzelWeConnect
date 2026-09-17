# Schema-Baseline und Migrationsabgleich

Stand: 17.09.2026. Ergebnis einer lesenden Produktiverhebung und einer lokalen Auswertung; keine Datenbankänderung oder Baseline-Buchung.

## Gesicherte Belege

- [Strukturmetadaten als JSON](schema-metadaten-2026-09-17.json): 222 Tabellen, 3.102 Spalten, 1.154 Indexspalten und 123 Fremdschlüsselspalten sowie die vier protokollierten Migrationen. Erhebungszeit, SQL und Grenzen stehen im Beleg.
- [Wiederholbare SELECT-Abfrage](schema-erhebung.sql): explizit `wenzel_db`, ohne Anwendungsbootstrap oder Migrationsrunner. Die Gruppierung begrenzt die Größe einzelner Ergebniszellen; `items` muss jeweils der Länge des JSON-Arrays entsprechen. In phpMyAdmin vollständige Texte verwenden und sämtliche 23 Ergebnisgruppen sichern. Abgeschnittenes JSON ist kein gültiger Beleg.
- [Prüfliste aller 342 Migrationen](migrationsabgleich-2026-09-17.md) und [maschinelle Auswertung mit SHA-256 je Datei](migrationsabgleich-2026-09-17.json). Letztere enthält zusätzlich den SHA-256 des eingelesenen Strukturbelegs.

Der Strukturbeleg wurde erneut erhoben und lokal gespeichert; die frühere Einschränkung „kein dauerhaft gesicherter Strukturbeleg“ ist damit für diese Metadaten behoben. Er ist **kein vollständiger DDL-Dump**: Spaltendefaults, generierte Ausdrücke, CHECK-Definitionen, Trigger, Routinen und Events fehlen. Ebenso fehlen fachliche Daten, Settingswerte und Nachweise früherer Datenänderungen. Parallel laufendes DDL ist durch diese Abfrage nicht gesperrt. Vor einem Migrationsprobelauf vollständige Definitionen unter kontrollierten Bedingungen auf einem geschützten Testbestand erfassen.

## Ergebnis des ersten Abgleichs

Vier protokollierte Dateien stimmen mit ihren lokalen Prüfsummen überein. 338 Dateien sind nicht protokolliert. Keine protokollierte Datei fehlt lokal, keine Checksumme weicht ab.

Die lokale Analyse erkennt 368 direkte Tabellen-/Spaltennamensbeobachtungen; 364 Namen sind vorhanden, vier fehlen. Sie prüft bei `CREATE TABLE` nur den Tabellennamen und bei einfachem `ALTER TABLE … ADD COLUMN` nur die erste Spalte. Sie bewertet keine vollständigen Definitionen oder nachfolgenden ALTER-Klauseln. **Vorhandener Name bedeutet nicht erfüllte Migration; fehlender Name bedeutet nicht automatisch Nachholbedarf.**

207 Dateien enthalten direkt erkannte Datenänderungen; 32 enthalten direkt erkannte dynamische SQL-/Sessionanweisungen (Überschneidungen möglich). Das sind Untergrenzen der Prüfbereiche: Datenänderungen innerhalb dynamischen SQLs werden nicht semantisch aufgelöst. Es gibt keine automatische Einstufung „vollständig angewendet“.

## Vier konkrete Abweichungen

| Migration | Live-Beleg und Codewirkung | Nächste Prüfung |
| --- | --- | --- |
| `032_wenzel_contact_signature_height.sql` | `wenzel_contacts.signature_height_px` fehlt. `signature_height_mm` ist vorhanden; Migration 034 berücksichtigt ausdrücklich Installationen ohne Pixelspalte. `OfferSignatureRenderer::graphicHeightMm()` verwendet mm vorrangig, px nur als Fallback. | Historisch abgelösten Zustand dokumentieren; Pixelspalte nicht allein zur Befriedigung der Altdatei anlegen. Werte/Definition der mm-Spalte auf Testbestand prüfen. |
| `085_offer_downloaded_at.sql` | `offers.downloaded_at` fehlt. `OfferPublicDownloadService` schreibt diesen Zeitstempel nur bei vorhandener Spalte; andere Status-/Trackingwege bleiben separat bestehen. | Spalte und zugehörigen Index als gezielte additive Reparatur prüfen. Historische Zeitpunkte nicht erfinden; bestehende Downloadprotokolle gesondert auswerten. |
| `289_newsletter_feedback_customer.sql` | Alle drei Spalten `newsletter_deliveries.customer_id`, `customer_linked_at`, `customer_linked_by` fehlen im Beleg. `NewsletterService::feedbackCustomerSchemaReady()` benötigt diese drei Spalten. Die Migration enthält außerdem Index und Fremdschlüssel. | Vollständige Definitionen, referenzierten `customers.id`-Typ und vorhandene Feedbackfelder prüfen; Kundenverknüpfung auf Testbestand abnehmen. Keine ganze Migrationsserie nachlaufen lassen. |
| `303_offer_shippingnet_order_number.sql` | `offers.shippingnet_order_number` fehlt. `OfferOperationalDataService::updateShippingnetOrderNumber()` bricht im lokalen Code ohne Spalte mit einem Migrationshinweis ab. | Spalte und Index gezielt vorbereiten; Speichern/Lesen mit bestehendem Angebot auf Testbestand testen. Keine neuen Auftragsnummern aus anderen Feldern ableiten. |

Diese Wirkungen sind aus Live-Metadaten und lokalem Code abgeleitet; es wurde kein produktiver Schreibvorgang als Funktionstest ausgeführt. Die frühere Deployment-Stichprobe belegt nicht die Version jeder hier genannten Serviceklasse.

Migration `328_deactivate_unlinked_customers.sql` zeigt, warum ein blindes Nachholen unzulässig wäre: Sie setzt aktive Kunden ohne bestimmte Beziehungen auf inaktiv. Aus einer vorhandenen Tabelle lässt sich weder ihre frühere Ausführung noch die gewünschte heutige Wirkung ableiten.

## Offline-Werkzeug

Das neue CLI-Werkzeug lädt ausschließlich lokale JSON-/SQL-Dateien. Es verwendet weder `.env`, PDO, Anwendungsbootstrap noch eine Instanz des Migrationsrunners. Den bestehenden Statement-Splitter verwendet es nur zur Textanalyse. Ausgabe erfolgt auf stdout; die folgenden Beispiele schreiben lokale Berichte nach `/tmp`:

```bash
php tools/migration-inventory.php --snapshot=_docs/mandantenfaehigkeit/schema-metadaten-2026-09-17.json > /tmp/weconnect-migrationsabgleich.json
php tools/migration-inventory.php --snapshot=_docs/mandantenfaehigkeit/schema-metadaten-2026-09-17.json --format=markdown > /tmp/weconnect-migrationsabgleich.md
php tests/migration_inventory_test.php
```

`--migrations=verzeichnis` erlaubt den Abgleich eines anderen lokalen Migrationsbestands. Für einen neuen Datenbankbeleg dieselben JSON-Gruppen `table`, `column`, `index`, `foreign_key`, `migration` als Arrays ablegen; Erhebungszeit und Grenzen mitführen. Jeder Ergebnisblock muss vollständig sein. Der CLI-Abgleich ersetzt diese Erhebungsprüfung nicht.

Der bestehende `MigrationRunner::status()` ruft über `applied()` die Methode `ensureTable()` auf und ist somit nicht garantiert rein lesend. `baseline()` protokolliert alle noch nicht eingetragenen Dateien, ohne ihre Wirkung zu prüfen. Beide sind kein Ersatz für diese Bestandsanalyse.

## Fortsetzung und Freigabekriterien

1. Vollständige Definitionen sowie Trigger-/Routine-/Eventbestand ergänzen; unabhängigen geschützten Testbestand und Wiederherstellung prüfen.
2. Für 085, 289 und 303 gezielte Reparaturen auf diesem Bestand vorbereiten und testen; 032/034 als historische Ablösung prüfen. Abhängigkeiten, Indizes und Constraints dabei vollständig vergleichen.
3. Die übrigen Dateien anhand der Prüfliste in „Wirkung bestätigt“, „historisch abgelöst“, „teilweise vorhanden“ oder „nachzuholen“ einordnen. DML benötigt fachliche Belege; unbekannte frühere Ausführung bleibt unbekannt.
4. Erst aus dem geprüften Ergebnis einen begrenzten Migrations-/Protokollierungsplan erstellen. Keine pauschale Baseline und kein pauschaler Lauf der 338 unprotokollierten Dateien.
5. Darauf aufbauend additive Mandantenstrukturen, Mitgliedschaften und Wenzel-Zuordnung entwerfen. Cronpläne, Datei-Referenzintegrität und Microsoft-Zuordnungen bleiben parallel offen.

## Nachtrag: gezielter MariaDB-Probelauf bestanden

Die [vollständigen DDL der drei Zieltabelle](reparatur-tabellen-ddl-2026-09-17.json) sind gesichert; für `offers`, `newsletter_deliveries` und `customers` wurden in der Live-Abfrage keine Trigger angezeigt. Defaults, CHECK-Ausdrücke und Fremdschlüssel dieser Tabellen sind damit gegenüber der ursprünglichen Metadatenliste ergänzt. Dies vervollständigt nicht die Definitionen aller 222 Tabellen oder den gesamten Routine-/Eventbestand.

Die ausgewählten Originalmigrationen 085/289/303 wurden auf der neuen lokalen MariaDB-10.11-Instanz mit synthetischen Daten erfolgreich ausgeführt. [Testbeleg](reparaturtest-2026-09-17.json), [Paketmanifest](../../tools/local-test/repair-manifest.json) und [Betriebsanleitung](../../_manual/29-lokaler-testserver.md) halten Umfang, Prüfsummen und Grenzen fest. Ein echter Service-Schreibtest der Shipping.net-Auftragsnummer ist enthalten; vollständige Endpunkt-/Nebenläufigkeits- und Produktionsmengentests bleiben offen.

Die 338 unprotokollierten Dateien werden dadurch nicht pauschal als ausgeführt eingetragen. Auch die drei ausgewählten Dateien wurden ausschließlich in der neu angelegten lokalen Testdatenbank protokolliert.

## Nachtrag: lokale Webkopie

Die [lokale Webinstallation](../../_manual/29-lokaler-testserver.md) verwendet 208 synthetische Tabellen mit ergänzten [Spaltendefaults und CHECK-Regeln](schema-ergaenzungen-2026-09-17.json). [HTTP- und Isolationsprüfungen](lokaler-webtest-2026-09-17.json) sind bestanden. Das ersetzt weder eine vollständige Produktionsbaseline noch die Abnahme von Mandantentrennung, Referenzkatalogen, Dashboard-Inhalt oder externen Integrationen.
