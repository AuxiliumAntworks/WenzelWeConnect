# GM-5 Schritt 1: Fehler zulasten anderer Mandanten (28.11.2026)

**Anlass:** In der Bestandsaufnahme zu GM-5 (`_docs/mandantenfaehigkeit/grundmandant-konzept-2026-11-25.md`, Abschnitt 11) wurden Sonderwege gefunden, die heute GlobalMind und WeCombi falsch behandeln oder Daten fremder Mandanten zeigen.

**Nutzerentscheidungen 28.11.2026:**
- Zuerst die Fehler, danach der Abbau toter Sonderwege, danach die für Wenzel sichtbaren Punkte einzeln.
- Die falsch zugeordneten Altdaten werden per Migration korrigiert.

## Korrekturen (alle Mandanten)

| # | Fehler | Live-Befund | Korrektur |
|---|---|---|---|
| 1 | Der TL-Import läuft ohne Arbeitsmandant. Stammdatenprotokoll und „angelegt von Mandant“ neuer Ansprechpartner landeten beim Bestandsmandanten. | GlobalMind-Läufe 4, 5, 13 und WeCombi-Läufe 6, 7, 16: 732 Protokollzeilen, 575 Ansprechpartner | `CustomerMasterAudit::within()` setzt den Mandanten für einen Ablauf. Der Import setzt je Zeile den Laufmandanten, die Rücknahme den Mandanten des zurückgenommenen Laufs. |
| 2 | Adresspflege (`/system/customer-address/edit`): Die änderbare TL-Nummer war fest die des Bestandsmandanten. | GlobalMind- und WeCombi-Benutzer ohne Sysadmin-Recht konnten die Wenzel-Nummer ändern, die eigene nicht. | Der Arbeitsmandant zählt, wie im Kundenformular. |
| 3 | Die Ausschreibungsauswertung und ihre beiden Excel-Exporte hatten keinen Mandantenfilter. | Wenzel sah 1 WeCombi-Ausschreibung mitgezählt. | Gezählt werden nur Ausschreibungen des Arbeitsmandanten. Ohne Arbeitsmandant bleibt es wie bisher. |

Migration `567_translogica_import_tenant_provenance.sql` ordnet die Altzeilen exakt über `translogica_import_log` zu (Lauf, Mandant, Tabelle, Datensatz-ID). Beim Protokoll zählen zusätzlich der auslösende Benutzer und das Zeitfenster des Laufs. Geändert werden nur Zeilen, die noch den Bestandsmandanten tragen. `created_tenant_id` wird derzeit nirgends gelesen; sichtbar ändert sich durch die Migration nichts.

**Für Wenzel sichtbar:** In der Ausschreibungsauswertung fehlt künftig die eine WeCombi-Ausschreibung.

**Geprüft, kein Fehler für andere Mandanten:** Die vier Stellen, an denen `TenantContactScope` ohne Mandant nur Wenzel-Kontakte liefert, sind nur für Wenzel erreichbar oder tot:
- Nummernkreis-Altseite
- alter Ausschreibungsweg (bei Mandantenmodus nicht geroutet)
- Kundenbetreuer-Optionen im Wenzel-Zweig
- öffentliche Signaturseite

## Prüfung

- **Lokal:**
  - Die erweiterten Tests sind grün: Protokoll mit ausdrücklichem Mandanten (verschachtelt, ausnahmesicher), TL-Import und -Rücknahme mit abweichendem Bestandsmandanten, Ausschreibungsauswertung je Arbeitsmandant, Adresspflege.
  - Die neuen Prüfungen schlagen gegen den alten Code fehl. Damit ist jeder Fehler reproduziert.
  - Regression über 23 betroffene Tests: gleich dem Ausgangsstand. Vorher schon rot und unverändert: `address_map_snapshot`, `customer_default_delivery_equipment`.
  - `composer check` ist bestanden.
  - Migration 567 auf der isolierten MariaDB mit Live-Struktur:
    - Zuordnung exakt.
    - Wenzel-Zeilen desselben Benutzers im selben Zeitfenster bleiben unberührt.
    - Dry-run ohne Änderung, zweiter Lauf ohne Änderung.
- **Nicht lokal:** ein echter TL-Importlauf. Wirksam wird die Korrektur beim nächsten GlobalMind- oder WeCombi-Lauf; danach prüfe ich lesend den Protokollmandanten.

## Ablauf

1. Die 4 PHP-Dateien und Migration 567 hochladen (siehe Manifest).
2. Migration 567 **einzeln** ausführen.

**Sicherung:** `../WeConnect-Sicherungen/20261128-gm5-tl-import-mandant/`. Sie enthält den Serverstand der Dateien, die IDs mit den bisherigen Werten und `ruecksicherung.sql`.

**Status:** hochgeladen und ausgeführt (28.11.2026: Hash gleich; lesend geprüft, keine Restzeilen beim Bestandsmandanten). Offen ist nur die Kontrolle nach dem nächsten echten TL-Importlauf von GlobalMind oder WeCombi. **Upload:** `_manual/gm5-fehler-mandant-upload.json`.

## Korrektur 28.11.2026 (Ist-Prüfung nach dem Upload)

Seit der Angebotsfreischaltung für Wenzel am 27.11.2026 06:29 ist der Angebots-Lesemodus im Wenzel-Arbeitsbereich aktiv. `TenantTenderRouteBoundary` sperrt deshalb alle Ausschreibungs-Routen ohne `tenantReady` mit 403. Dazu gehören die Ausschreibungsauswertung und ihre beiden Exporte.

- Die Lücke (fremde Ausschreibung mitgezählt) bestand bis zur Angebotsfreischaltung.
- Live ist die Auswertung für Wenzel derzeit nicht erreichbar.
- Die Korrektur greift, sobald die Auswertung wieder erreichbar ist: nach einem Rückweg oder wenn sie mandantenfähig freigegeben wird.

Die frühere Aussage „Wenzel sieht 1 WeCombi-Ausschreibung“ gilt deshalb nur für den Zeitraum vor dem 27.11.2026.
