# Kundendaten je Mandant (Paket B-I)

Stand 03.11.2026. Vom Nutzer hochgeladen, Migrationen 479/480 eingespielt, lesende Nachprüfung bestanden (`nachweise/kundendaten-mandanten-20261102/produktiv-nachpruefung-20261103.txt`). **Kein Mandant freigeschaltet. Produktiv abgenommen am 03.11.2026:** Die Wenzel-Kundendetailseite ist unverändert (Nutzerbestätigung). Die Seite „Mandantenfreigaben“ zeigt die Grundausstattung und den Schalter `TENANT_CUSTOMER_READS` als nicht erfüllt (Bildschirmfoto des Nutzers). Konzept und Nutzerentscheidungen B1–B6: `_docs/mandantenfaehigkeit/paket-b-kundendaten-konzept-2026-11-02.md`. Grundlage ist Paket A (`mandantenfreigaben.md`, produktiv abgenommen).

## Was das Paket kann

Ein weiterer Mandant, zum Beispiel Global Mind, kann nach Freischaltung Kundendaten in seinem eigenen Kontext pflegen. Wenzel bleibt unverändert auf dem bisherigen Weg; die Umschaltung von Wenzel folgt gesondert als B-II.

- **Kundenmodus:** `CustomerReadMode` ist vom Angebotsmodus entkoppelt. Er gilt nur, wenn der Notschalter `TENANT_CUSTOMER_READS=1` gesetzt ist **und** der Fachbereich „Kundendaten“ für den aktuellen Mandanten freigeschaltet ist. Der globale Schalter je Bereich ist jetzt Voraussetzung auf der Freigabeseite.
- **Rechte je Mandant:** Kunden-Aktionskatalog mit Rollenstandards nach Entscheidung B2.
  - Admin, Innendienst und Kundenbetreuer lesen und bearbeiten.
  - Disponent und Leser lesen nur.
  - Löschen darf nur Admin.
  - Prüfung live, Sysadmin uneingeschränkt.
- **Grundausstattung:** neuer Abschnitt auf der Seite „Mandantenfreigaben“.
  - Er legt für jeden Mandanten die fünf Rollen, die Bereiche (geschlossen) und die Rollenstandards für Kunden und Ausschreibungen an.
  - Er legt nur Fehlendes an; bestehende Werte bleiben unverändert, Benutzer werden nicht zugeordnet.
  - Das Freischalten eines Fachbereichs öffnet dessen Bereiche, das Sperren schließt sie. Die Mailbereiche der Ausschreibungen bleiben unberührt.
- **Mandantenweg Kundenpflege:**
  - Freigegebene Seiten: Liste, Export, Detail, Formular, Suche, Telefonsuche, Logo, UID- und Dublettenprüfung, Kontakte (Übersicht, Suche, Anlegen, Bearbeiten, Archivieren, Signaturauslesung), Adressen (Übersicht, Suche, Bearbeiten, Löschen) und die Bilder zur Ladungssicherung.
  - Jeder Mandant sieht den gesamten gemeinsamen Kundenstamm; seine eigenen Werte sind leer, bis er sie pflegt.
  - Die Abschnitte der Detailseite (Leads, Angebote, Ausschreibungen, Dokumente, Umsatz) zeigen nur Daten des Mandanten.
- **Gemeinsame Stammdaten:**
  - Neues Protokoll `customer_master_audit` (Migration 480) mit Mandant, Benutzer und nur den geänderten Feldern, für Kunde, Kontakt und Adresse.
  - Im Mandantenweg erfordert die Änderung gemeinsamer Felder das Recht „Gemeinsame Stammdaten bearbeiten“.
  - Neue Kontakte speichern ihren Herkunftsmandanten (`created_tenant_id`, Anforderung A18). Das gilt auch beim Anlegen aus dem Angebot.
- **Noch gesperrt, Darstellung „deaktiviert“ (Nutzerentscheidung 02.11.2026):**
  - Bei weiteren Mandanten erscheinen diese Bedienelemente ausgegraut mit Schloss und Tooltip „Im aktuellen Mandanten noch nicht freigegeben“: Angebot anlegen, Ausschreibung anlegen (solange nicht freigeschaltet), Lead erfassen, Leads, Entfernung, Auswertung, In Angebotsliste öffnen, Adresskarten-Werkzeug sowie im Formular Preislisten, Anfrage- und Bestellzugang.
  - Der Direktaufruf zeigt die Hinweisseite. Für Wenzel ist alles unverändert.
- **Bestandsmandant statt fest codiert:** Sechs Rückfälle auf das Kürzel `wenzel` verwenden jetzt `TenantLegacyOwner` (`tenant_operation_primary`). Nur ohne diese Tabelle gilt übergangsweise das Kürzel.
- **Bestandsprüfung korrigiert:** „Mandantenwerte der Bestandskunden vollständig übernommen“ verlangt für jeden Kunden eine Beziehungszeile mit byte-gleichen Mandantenwerten. Live wird das für Wenzel als „fehlend oder abweichend“ erscheinen, denn bisher sind nur die Zahlungsdaten übernommen. Das ist der richtige Stand bis B-II.

## Upload, Migration und Freischaltung

Die Upload-Liste mit SHA-256 steht in `kundendaten-mandanten-upload.json`. Ein lesender Serverabgleich am 03.11.2026, vom Nutzer ausgeführt, hat ergeben: Alle 24 Zieldateien sind hashgleich mit dem abgenommenen Stand von Paket A, und die 9 neuen Dateien fehlen wie erwartet. Die Sicherung der 24 überschriebenen Dateien hat der Agent unter `../WeConnect-Sicherungen/20261103-kundendaten-mandanten/` angelegt, mit SHA-256-Liste und Rücksicherungsanleitung.

1. Neue, dann geänderte Laufzeitdateien hochladen. Vor den Migrationen ist der Code verhaltensgleich:
   - Fehlt das Protokoll, schreibt der Protokolldienst nichts.
   - Die Grundausstattung braucht Migration 479 erst beim Einrichten.
2. **Migration 479** (Protokollwerte der Grundausstattung) und **Migration 480** (Stammdatenprotokoll, Spalte `customer_contacts.created_tenant_id`) einzeln per phpMyAdmin einspielen. Beide sind ergänzend und wiederholbar. 480 ergänzt die Spalte mit `ALGORITHM=INSTANT`.
3. **Erst für eine Freischaltung** (gesonderte ausdrückliche Freigabe nötig):
   - `TENANT_CUSTOMER_READS=1` in der Live-`.env` setzen und lokal identisch nachziehen.
   - Danach auf der Seite „Mandantenfreigaben“ beim gewünschten Mandanten: Arbeitsbereich freischalten, Grundausstattung einrichten, Kundendaten freischalten.
   - Benutzer des Mandanten brauchen eine Mandanten-Mitgliedschaft mit Rolle. Wie bisher bei Angeboten brauchen sie außerdem die globalen Rechte `customers.view` bzw. `customers.edit` ihrer Benutzerrolle.

### Prüfabfragen nach den Migrationen (nur lesend, phpMyAdmin)

```sql
-- 479: erlaubte Werte enthalten 'setup'
SELECT CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tenant_area_release_audit';
-- 480: Protokolltabelle leer, Spalte vorhanden
SELECT COUNT(*) FROM customer_master_audit;
SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_contacts' AND COLUMN_NAME = 'created_tenant_id';
-- Freigaben unverändert (Kundendaten bei keinem weiteren Mandanten freigeschaltet)
SELECT tenant_id, area, is_released FROM tenant_area_releases ORDER BY tenant_id, area;
```

Erwartet: Beide Prüfregeln enthalten `'setup'`. Direkt nach der Migration ergibt die Zählung 0. Danach protokollieren alle Speicherwege Änderungen an Kunde, Kontakt und Adresse, auch der Wenzel-Weg; als Mandant steht dort der Bestandsmandant. Neue Wenzel-Kontakte erhalten außerdem `created_tenant_id` des Bestandsmandanten. Fachlich ändert sich für Wenzel nichts. Die Spalte ist vorhanden und `YES`. Die Freigaben sind wie vor dem Upload.

### Rückweg

Die 24 Dateien aus der Sicherung hochladen und die 7 neuen Laufzeitdateien entfernen (Liste in `LIESMICH.md` der Sicherung). Tabelle, Spalte und erweiterte Prüfregeln können bleiben, denn der bisherige Code nutzt sie nicht. Eine Datenbankrücksicherung ist nicht nötig.

## Prüfungen (lokal, isoliert)

- **Neue Tests (alle bestanden):**
  - `customer_action_permission_mariadb_test.php`: Rollenmatrix B2, Löschen nur Admin, Sysadmin, gesperrtes Konto, Mandantentrennung, Übersteuerung, Rollenentzug, Richtlinie und Arbeitsbereich.
  - `customer_master_audit_mariadb_test.php`: Migration 480, Herkunftsmandant, nur geänderte Felder, Archivieren und Löschen.
  - `tenant_area_releases_mariadb_test.php`, erweitert um Migration 479, Grundausstattung, Öffnen und Schließen der Bereiche, Notschalter sowie die Vollständigkeitsprüfung mit unterschiedlichen Sortierregeln.
  - `tenant_area_boundary_test.php`, erweitert um den Kundenmodus.
  - `tenant_customers_browser_test.js`: Ablauf mit Global Mind in der lokalen Webinstanz, zweimal hintereinander grün.
- **Ablauftest im Einzelnen:** Freischaltung, Kundenliste, Detail, Formular; Mandantenwert gespeichert; Wenzel-Werte unverändert; gemeinsame Änderung mit Mandant protokolliert; Kontakt mit Herkunftsmandant; gesperrte Bereiche 403; Handyansicht ohne seitliches Scrollen; Rückwechsel zu Wenzel.
- **Bestandstests:** Alle betroffenen Tests verhalten sich gegenüber dem abgenommenen Stand von Paket A gleich; Ergebnis in den Nachweisen. Mehrere Testvorbereitungen haben nur gewollte Routentexte und Platzhalter angepasst bekommen. Eine Regel des Tests `contact_signature_routes_test` (Signaturauslesung mit derselben Mandantengrenze wie das Anlegen von Kontakten) wurde umgesetzt, nicht aufgeweicht.
- **Befund während der Prüfung:** Die Vollständigkeitsprüfung scheiterte zunächst an unterschiedlichen Sortierregeln der Tabellen (`utf8mb4_general_ci` und `utf8mb4_unicode_ci`). Sie wurde auf byteweisen Vergleich umgestellt, und ein Test bildet den Fall jetzt nach.
- **Lokale Testdatenbank:** Ihr fehlten die Live-Migrationen 363 (Kundenarten) und 397 (Versicherungsstatus); sie wurden nur lokal nachgezogen. Im Live-System sind beide angewendet (Prüfung 02.11.2026).

## Bekannte Grenzen und offene Punkte

- **B-II (Wenzel-Umschaltung):** vollständige Übernahme der Wenzel-Mandantenwerte, Umstellung von rund 15 weiteren Lesern (Dashboard, Adressbuch-Sync, Auswertungen, Mail-Zuordnung …) und der bisherigen Schreibwege. Gesondert abzustimmen.
- **Zugänge, Preislisten, Transportpreise, Adresskarten-Werkzeug, Vorstellungsmail, Adressbuch-Sync:** für weitere Mandanten deaktiviert; eigenes Paket (Entscheidung B3).
- **„Zuletzt geöffnet“:** Die Liste in der Navigation (`/system/navigation/recent`) ist für weitere Mandanten gesperrt (Grundregel 13) und bleibt dort leer.
- **Globale Rechte:** Die Routenrechte sind weiterhin global; Benutzer weiterer Mandanten brauchen zusätzlich die globale Rolle mit `customers.*`. Das entspricht dem bisherigen Angebotsmodell.
- **Produktive Abnahme:** nach Upload und gesonderter Freischaltung offen.
