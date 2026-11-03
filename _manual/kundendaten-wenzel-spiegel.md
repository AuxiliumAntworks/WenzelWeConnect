# Kundendaten Wenzel – Spiegelbetrieb und Übernahme (Paket B-II-a)

Stand 03.11.2026. Vom Nutzer hochgeladen, Migration 481 eingespielt, lesende Nachprüfung bestanden (`nachweise/kundendaten-wenzel-spiegel-20261103/produktiv-nachpruefung-20261103.txt`): 14/14 Dateien, Spiegel live wirksam (775 von 776 offen). **Übernahme am 03.11.2026 um 12:21:21 (Serverzeit) durch den Nutzer ausgeführt**, Begründung „Mandantenumstellung“. Die Freigabeseite zeigt „0 fehlend oder abweichend“ (Bildschirmfoto des Nutzers).

**Sicherung vor der Übernahme:** nicht erstellt, weil die Übernahme vor der vorgesehenen lesenden Sicherung ausgeführt wurde. Der vorherige Stand der 11 Felder ist nur aus dem Code abgeleitet, nicht durch Daten belegt:
- Die Wenzel-Zeilen stammten aus dem Zahlungs-Rollout, der nur Zahlungsfelder schreibt.
- Kein anderer Schreibweg hat diese Felder für Wenzel gefüllt, ausgenommen der eine seit dem Upload gespiegelte Kunde.

Für den Rückweg ist der vorherige Stand nicht nötig: Der bisherige Code liest diese Felder für Wenzel nicht, und Zahlungsdaten sowie `revision` waren nicht betroffen. Die lesende Nachprüfung nach der Übernahme (12:23, `nachweise/kundendaten-wenzel-spiegel-20261103/produktiv-nachpruefung-uebernahme-20261103.txt`) ist bestanden:
- 0 offene Kunden, genau ein Übernahmeprotokoll;
- `revision` unverändert (höchstens 2), Zahlungs-Rollout aktiv;
- keine Kundenfreigabe, keine Fehlerlogtreffer.

**Produktiv abgenommen am 03.11.2026:** Der Nutzer hat bestätigt, dass die Wenzel-Kundendetailseite unverändert aussieht. Konzept und Nutzerentscheidungen B7–B9: `_docs/mandantenfaehigkeit/paket-b2-wenzel-umschaltung-konzept-2026-11-03.md`. Grundlage ist Paket B-I (`kundendaten-mandanten.md`).

## Was das Paket kann

Für Wenzel ändert sich nichts Sichtbares. Die Kundenseiten bleiben auf dem bisherigen Weg.

- **Spiegelbetrieb (B8):** Jeder bisherige Wenzel-Schreibweg hält in derselben Transaktion die Mandantenwerte des Bestandsmandanten (`customer_tenant_relations`) gleich mit den Spalten in `customers`.
  - Betroffene Schreibwege:
    - Kundenformular (Anlegen und Bearbeiten);
    - Standard-Angebotskontakte, Zuweisung Kundenbetreuer;
    - Benutzer-Neuzuordnung;
    - ADDRESS0/BMD-Import, Sammelkunde für öffentliche Anfragen;
    - Kontaktlöschung.
  - **Gespiegelt werden:** Status, Kundenart, Verantwortlicher, Standard-Bearbeiter und -Kundenbetreuer, interne Notiz, CAS-Notiz, allgemeine Informationen, Finanzdaten mit Quelle und Datum. Die Spalten `potential_*` werden nur gespiegelt, wenn sie in `customers` existieren.
  - **Nicht gespiegelt** werden die Zahlungsdaten. Sie sind seit dem Zahlungs-Rollout in den Mandantenwerten führend.
  - `revision` bleibt unverändert, weil sie offene Zahlungsformulare vor Konflikten schützt. Andere Mandanten bleiben unberührt.
  - Ohne aktiven Zahlungs-Rollout ist der Spiegel wirkungslos. Sonst könnten gespiegelte Zeilen die Rollout-Übernahme blockieren.
- **Übernahme (B9):** Auf der Seite „Mandantenfreigaben“ steht beim Bestandsmandanten unter Kundendaten die Aktion „Bestandswerte übernehmen“, solange Werte fehlen oder abweichen.
  - Bestätigung mit Pflichtbegründung.
  - Protokoll in `tenant_area_release_audit` mit Aktion `adopt` (Migration 481).
  - Wiederholbar; geschrieben werden nur fehlende oder abweichende Zeilen.
  - Direkte Datenbankeingriffe in `customers` erscheinen danach wieder als „abweichend“ und lassen sich erneut übernehmen.
- **Vollständigkeitsprüfung:** Sie vergleicht nur die gespiegelten Felder, ohne Zahlungsdaten, byteweise.
- **Schutz vor versehentlicher Umschaltung:** Beim Bestandsmandanten bleibt „Mandantenweg für alle Funktionen umgesetzt“ für Kundendaten unerfüllt, bis B-II-b umgesetzt ist. Kundendaten lassen sich für Wenzel daher nicht freischalten.
- **Fehlerbehebungen im Mandantenweg (Nutzerentscheidung 03.11.2026):**
  1. Das Löschen eines internen Kontakts entfernt ihn als Betreuung in allen Mandantenwerten.
  2. Die Kontaktsuche für Mandantendokumente zeigt die Betreuung des aktuellen Mandanten. Beim Bestandsmandanten bleibt es bei `customers`.
  3. Benachrichtigungen zu Angeboten und Leads eines weiteren Mandanten gehen an dessen Kundenbetreuer. Ohne eigenen Betreuer gibt es keine Benachrichtigung und keinen Rückfall auf Wenzel. Wenzel und Datensätze ohne Mandant bleiben unverändert.

## Upload, Migration und Übernahme

Die Upload-Liste mit SHA-256 steht in `kundendaten-wenzel-spiegel-upload.json`. Ein lesender Serverabgleich am 03.11.2026, vom Nutzer ausgeführt, hat ergeben: Alle 13 Zieldateien sind hashgleich mit dem Stand von B-I.

Live-Fakten aus dem Abgleich:
- Der Zahlungs-Rollout ist seit 10.10.2026 aktiv.
- Gespiegelt werden dieselben 11 Felder wie lokal (`potential_*` fehlt auch live).
- 776 Kunden haben je eine Wenzel-Zeile; alle 776 weichen ab.

Die Sicherung hat der Agent unter `../WeConnect-Sicherungen/20261103-kundendaten-wenzel-spiegel/` angelegt.

1. Zuerst die neue Laufzeitdatei, dann die 13 geänderten Laufzeitdateien hochladen. Ab dem Upload spiegeln die Schreibwege.
2. **Migration 481** einzeln per phpMyAdmin einspielen. Sie ist wiederholbar und erweitert nur die erlaubten Protokollwerte. Erst danach lässt sich die Übernahme protokollieren und damit ausführen.
3. Auf „Mandantenfreigaben“ → Wenzel → Kundendaten „Bestandswerte übernehmen“ mit Begründung bestätigen. Das ist eine Schreibaktion in Produktivdaten und wird nur nach gesonderter Freigabe ausgeführt.
4. Prüfabfragen (nur lesend):

```sql
SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_tenant_area_audit_action';
SELECT tenant_id, area, action, reason, occurred_at FROM tenant_area_release_audit WHERE action = 'adopt';
SELECT tenant_id, area, is_released FROM tenant_area_releases WHERE area = 'customers';
```

Erwartet:
- Die Prüfregel enthält `'adopt'`.
- Nach der Übernahme gibt es genau einen Protokolleintrag.
- Kundendaten sind für Wenzel nicht freigeschaltet.
- Auf der Freigabeseite steht „(0 fehlend oder abweichend)“.

### Rückweg

- Die 13 Dateien aus der Sicherung hochladen und die neue Laufzeitdatei `app/Tenancy/TenantLegacyCustomerMirror.php` entfernen.
- Die bereits gespiegelten Mandantenwerte können bleiben: Für Wenzel liest der bisherige Code sie nicht; die Zahlungsdaten sind unverändert.
- Die erweiterte Prüfregel kann bleiben. Eine Datenbankrücksicherung ist nicht nötig.

## Prüfungen (lokal, isoliert)

- **Neu:**
  - `tenant_legacy_customer_mirror_mariadb_test.php` mit dem echten Schema aus Migration 396:
    - kein Spiegel ohne Rollout;
    - Zahlungsdaten, `revision`, Prüfwert des Zahlungsformulars und fremde Mandanten unverändert;
    - fehlende Zeilen werden angelegt, Wiederholung ist wirkungslos;
    - NULL und Leertext werden unterschieden;
    - konstante Anweisungszahl, Übernahme von 3000 Kunden in 42 ms.
  - `customer_activity_notification_tenant_test.php` und `tenant_customer_document_lookup_defaults_mariadb_test.php`: Fehler 3 und 2. Die Gegenprobe am alten Code scheitert an genau dieser Prüfung.
  - `tenant_legacy_customer_adoption_browser_test.js`, zweimal hintereinander grün:
    - Wenzel speichert ohne Konflikt, und der Spiegel greift in derselben Speicherung;
    - die Kundendaten bleiben für Wenzel gesperrt;
    - Übernahme mit Bestätigung und Protokoll;
    - Mobilansicht ohne seitliches Scrollen;
    - **Wenzel-Kundendetail vor und nach der Übernahme textgleich.**
- **Erweitert:**
  - `tenant_area_releases_mariadb_test.php`: Migration 481, Übernahme (nur Sysadmin, Prüfwert, Begründung, nur Bestandsmandant, Wiederholung), Zahlungsfelder außerhalb der Prüfung, Sperre bis B-II-b.
  - `tenant_contact_settings_mariadb_test.php`: Fehler 1; die Gegenprobe am alten Code scheitert. Der Test verlangt eine eigene Instanz `…-contacts-20261007`, die lokal nicht existiert. Er lief über eine temporäre Kopie auf der isolierten Hauptinstanz, im Stand B-I und im neuen Stand grün.
- **Bestandstests:** 228 betroffene Tests verhalten sich gleich wie im Stand B-I. Die Strukturtests sind unverändert; `monolith_growth_guard` und `router_declarative_permissions` waren schon vorher rot.
- **B-I-Ablauftest unter Live-Bedingungen:** erneut grün. Der erste Lauf vom 02.11.2026 fand ohne aktiven Zahlungs-Rollout statt.
- **Lokale Testdatenbank:** Ihr fehlten Teile der Migration 396; sie wurde nur lokal nachgezogen, und der Rollout wurde lokal aktiviert. Die Sicherung des vorherigen Stands liegt im Arbeitsverzeichnis des Agenten.
- **Performance:** siehe Nachweis `performance.txt`.

## Bekannte Grenzen und offene Punkte

- **B-II-b:** Umschaltung der Wenzel-Kundenseiten mit Vorher/Nachher-Vergleich und Entscheidung zu jeder Abweichung, einschließlich Rechte und Rückrichtung des Spiegels.
- **Absender der Kundenaktivitäts-Mail weiterer Mandanten:** unverändert die allgemeine Absenderwahl (`MailSenderService::context`); nicht Teil dieses Pakets.
- **Rund 30 Leser** lesen weiter aus `customers`. Für Wenzel ist das durch den Spiegel korrekt; die Umstellung erfolgt später modulweise.
- **Produktive Abnahme:** nach Upload, Migration und gesondert freigegebener Übernahme offen.
