# Translogica-Abgleich: Regel „Schreibweise VIES + Auffüllen“ und Matchcode

Stand 19.11.2026. Status Grundpaket: hochgeladen (Server-Hash aller Dateien am 19.11.2026 geprüft = Projektstand), Migration 525 ausgeführt (Spalten produktiv vorhanden), nicht produktiv abgenommen. Nachtrag „Niederlassung wird Hauptadresse“: lokal geprüft, bereitgestellt, nicht hochgeladen.

## Auftrag und Entscheidungen (Nutzer 19.11.2026)

Anlass ist der Fall TL 210414 in `/system/settings/translogica-sync?tenant=1&category=change`. Dort ist eine VIES-Adresse vorhanden, die Adresse ist gleich, nur die Schreibweise weicht ab. Daraus wird eine Regel: VIES-Schreibweise übernehmen und leere WeConnect-Daten auffüllen. Gilt für alle Mandanten. Details stehen in `_docs/translogica-datenmodell.md` Nr. 31.

- **Kriterium:** „Nur Schreibweise anders“ wird mit dem Schreibvergleich festgestellt (Straße/Str./strasse, Bindestrich, Leerzeichen, Umlaut, Akzent, Groß-/Kleinschreibung), nicht über den VIES-Wert 100 %.
- **Ausnahmen:** Ist nur die Groß-/Kleinschreibung anders, bleibt der WeConnect-Wert. Hängt VIES in Italien die Provinz an den Ort an („Milano Mi“), bleibt der WeConnect-Ort.
- **Wirkung:** Regelfälle übernimmt der spätere Import ohne Prüfung. Fälle, in denen nur aufgefüllt wird (mit VIES-Adresse), gehören auch dazu. Im Testlauf erscheint unter „Ändern“ die Zeile „Regel: Schreibweise VIES + Auffüllen – ohne Prüfung“. Sie ersetzt bei diesen Fällen die Zeile „Schreibweise: VIES“ (Darstellung freigegeben).
- **Ansprechpartner-Abweichungen**, die nur als Notiz festgehalten werden, gehören zur Regel (Nutzer 19.11.2026). Hausnummern-Schreibweisen aus VIES („10a“ → „10 a“) werden übernommen (Nutzer 19.11.2026).
- **Nicht unter der Regel:** Überschreiben vorhandener Werte (Name, Zahlungsziel, Kundenart), neue oder geänderte Niederlassungen. Diese bleiben normale „Ändern“-Fälle.
- **Matchcode:** Der TL-Matchcode (`Address.MatchCode`) wird je Adresse in WeConnect gespeichert, an der Hauptadresse und an jeder Niederlassung. Translogica ist führend. In WeConnect ist er nur lesbar und mit „aus Translogica“ gekennzeichnet. Darstellung freigegeben („Stammdaten oben“):
  - Kundenformular, Bereich „Stammdaten“: Kundenbezeichnung | Hauptkundennummer, darunter **TL-Matchcode** | Rechtlicher Name. Nur bei bestehenden Unternehmen; in der Anlegemaske bliebe das Feld immer leer.
  - Niederlassungsformular, Bereich „Translogica“: TL-/BMD-Nummer | **TL-Matchcode**.
  - Kundenübersicht „Systemnummern“: Zeile „TL-Matchcode“ je Adresse, mit Hauptadresse bzw. Name der Niederlassung.
  - Durchsuchbar sind Firmen-Livesuche (Wenzel- und Mandantenpfad), Kundenliste und Adresssuche. Die Dubletten-Suche der Lead-Erfassung (`TenantLeadWriter`) bleibt bewusst unverändert.

## Umsetzung

- `TranslogicaViesMatch::target()` bestimmt die Zieladresse feldweise; `hasProvinceSuffix()` erkennt italienische Provinzen. Das gilt nur, wenn die WeConnect-Hauptadresse VIES entspricht. Bei abweichender Adresse („VIES zieht“, Nr. 27) bleibt die bisherige Logik.
- `TranslogicaSyncComparison`: Abweichung `match_code` an Haupt- und Niederlassungen. Sie wird nur verglichen, wenn die Spalte existiert. `onlySpellingAndFill()` und `plan.rule = spelling_fill` stehen in der Payload, die Detailzeile zeigt den Match-Code von TL und WC.
- `TranslogicaSyncWeConnectData` liest `tl_match_code` (Spaltenprüfung über `DatabaseSchema`).
- Migration `525_translogica_match_code.sql`: `customers.tl_match_code`, `customer_addresses.tl_match_code`, `VARCHAR(150) NULL`, `ALGORITHM=INSTANT`, wiederholbar. Bestandsdaten bleiben unverändert.
- Wer befüllt den Matchcode: Nur der Translogica-Abgleich beim echten Import. **Der echte Import (Schreiben) ist weiterhin nicht gebaut.** Bis dahin bleibt das Feld leer, der Testlauf zeigt „Match-Code: — → …“ als Auffüllung.
- Folge nach Migration 525: Fast jedes bestehende Unternehmen zeigt im Testlauf eine Matchcode-Auffüllung und steht damit unter „Ändern“. Im Lauf 5 war „Unverändert“ bereits leer.

## Prüfungen (lokal)

- `tests/translogica_vies_spelling_rule_test.php` (neu): Zieladresse, TL 210414, Groß-/Kleinschreibung, Italien, Ansprechpartner mit Notiz, Überschreiben, Kürzel, neue Niederlassung, ohne VIES, ohne Spalte, Detailzeile.
- Weiterhin grün: `translogica_sync_comparison_test`, `translogica_sync_vies_test`, `translogica_sync_run_mariadb_test`, `translogica_sync_report_mariadb_test`, `customer_live_search_test`, `customer_address_search_service_test`, `customer_lookup_new_structure_test`, `customer_form_sections_test`, `customer_address_translogica_view_test`, `customer_detail_header_test`, `customer_primary_contact_badge_test`, `composer check`. Ergebnisse: `nachweise/translogica-vies-schreibweise-20261119/tests-paket.txt`.
- Rot wie im unveränderten Stand: `customer_form_new_structure_test`, `customer_show_new_structure_test`, `monolith_growth_guard_test`. Routentests (`router_declarative_permissions_test`, `tenant_route_policy_test`) brechen ohne Datenbankverbindung beim Verbindungsaufbau ab; keine Routenänderung in diesem Paket.
- Migration 525 gegen das produktive Schema (`SHOW CREATE TABLE`, lesend) in der isolierten MariaDB: zweimal fehlerfrei. `tools/migrate.php migrate --dry-run` erkennt 525.
- Suche auf MariaDB: Treffer über Matchcode an Unternehmen, Niederlassung und Hauptadresse; ohne Spalte (vor Migration) fehlerfrei.
- Datenprüfung mit dem produktiven Testlauf 5 (lesend, nachgespielt): 132 von 363 „Ändern“-Fällen fallen unter die Regel, davon 36 mit Schreibweise und 96 nur mit Auffüllen. Alle 36 Schreibweisen sind echt, die Ausnahmen greifen. Zusammenfassung: `nachweise/.../datenpruefung-lauf5-zusammenfassung.txt`; die Einzelliste mit Adressen liegt außerhalb des Projektordners.
- Visuell mit echtem CSS, Desktop 1440 px und Mobil 390 px, ohne horizontales Scrollen: Testlauf-Liste, Kundenformular (mit Matchcode, leer, Anlage ohne Feld), Niederlassungsformular (normal, lang, leer) und Systemnummern der Übersicht. Feldpaare fluchten (Höhe 44 px). Rücksprung „Zur Übersicht“ steht unverändert im Seitenkopf. Screenshots in `nachweise/translogica-vies-schreibweise-20261119/`.
- Nicht geprüft: Zielsystem nach Upload; echter Testlauf mit der neuen Logik (läuft erst auf dem Server).

## Upload und Reihenfolge

Manifest: `translogica-vies-schreibweise-upload.json`. Abhängigkeit: `TranslogicaSyncComparison.php` und `translogica-sync.php` enthalten auch Änderungen der bereitgestellten Pakete `translogica-eu-land`, `translogica-detailzeile` und `ansprechpartner-zusatzfelder` (Migration 521). Gemeinsam oder nach diesen hochladen.

1. Migration 525 einzeln ausführen (Inhalt der Datei, **nicht** `tools/migrate.php migrate`).
2. Dateien hochladen.
3. Neuen Testlauf starten. Prüfen: TL 210414 unter „Ändern“ mit der Zeile „Regel: …“, Match-Code-Auffüllung, Kundenformular und Niederlassungsformular.

Sicherung der Serverstände: `../WeConnect-Sicherungen/20261119-translogica-vies-schreibweise/` (`SHA256SUMS`, `LIESMICH.md`).

## Nachtrag: WeConnect-Niederlassung an der VIES-Adresse wird Hauptadresse (19.11.2026)

Anlass TL 209367, Entscheidungen in `_docs/translogica-datenmodell.md` Nr. 32 (alle Mandanten).

- `TranslogicaSyncComparison`: `promotedBranch()` (WC-Niederlassung mit Einstufung „gleich“ zur VIES-Adresse), `plan.promote_branch_id/-name`, Zieladresse feldweise aus dieser Niederlassung und VIES; eine damit verknüpfte TL-Niederlassung gilt als Hauptadresse (`role = promoted`). Bisherige Hauptadresse und gleiche neue TL-Adresse ergeben eine Niederlassung (`wc_main`-Kennzeichen, `sameAddress()`).
- Testlauf-Ansicht: Zeile „WeConnect-Niederlassung wird Hauptadresse: …“ in der Spalte „Rolle“; zusammengelegte Niederlassung „(bisherige Hauptadresse)“ bzw. „(TL-Hauptadresse, bisherige Hauptadresse)“.
- Prüfungen: `translogica_vies_spelling_rule_test` (Abschnitt 7: Übernahme, Zusammenlegung, verknüpfte TL-Niederlassung, ohne passende Niederlassung), weitere Translogica-Tests grün (`nachweise/.../tests-nl-uebernahme.txt`). Alle 445 Zeilen aus Lauf 6 mit altem und neuem Code nachgespielt: 23 Änderungen, alle nur in den Niederlassungen (8 Übernahmen, 15 Zusammenlegungen), sonst identisch. Visuell Desktop 1440/Mobil 390 ohne horizontalen Scroll (`uebernahme-nl-*.png`). Zielsystem nicht geprüft.
- Bei 209367 wird der Ort nach der Regel „VIES zieht“ (Nr. 27) zu „St.Michael/Stmk.“. Nutzer 19.11.2026: stimmt so (Ort heißt St. Michael in Obersteiermark), keine Änderung. Bei 201958 gilt „Hauptstraße 1a“ als gleich „Hauptstraße 1“ (gleiche Ziffernfolge); Nutzer 19.11.2026: richtig, Hauptadresse „Hauptstraße 1“ laut VIES, die Niederlassung „1a“ geht in der Hauptadresse auf.
- Upload: `translogica-nl-uebernahme-upload.json` (3 Dateien, keine Migration). Sicherung: `../WeConnect-Sicherungen/20261119-translogica-vies-schreibweise/server-vor-nl-uebernahme/`.

## Nachtrag: Rubrik „Unstrittig“ (19.11.2026)

- Regelfälle stehen im Testlauf in einer eigenen Rubrik „Unstrittig“ nach „Ändern“ (grünes Badge, alle Mandanten); „Ändern“ enthält nur noch die übrigen Fälle (Lauf 5/6: 231 statt 363, „Unstrittig“ 132). Die Hinweiszeile bleibt.
- Umsetzung: Kategorie `rule` in `TranslogicaSyncComparison::CATEGORIES`; Filter, Zähler und Zusammenfassung übernehmen sie automatisch. Ältere gespeicherte Läufe zeigen 0, erst ein neuer Testlauf füllt die Rubrik.
- Status: Nachträge „Matchcode/Regel“ und „Niederlassung wird Hauptadresse“ hochgeladen (Hash geprüft). Rubrik: lokal geprüft, bereitgestellt, nicht hochgeladen (`translogica-unstrittig-upload.json`).

## Nachtrag: Geplante Änderungen nach Aktion gruppiert (19.11.2026)

- Spalte „Abweichungen und Hinweise“ in allen Rubriken: „Wird angelegt“ (neues Unternehmen mit Adresse), „Wird geändert“ (vorhandener Wert durchgestrichen → neuer Wert), „Wird ergänzt“ (bisher leer), „Ansprechpartner“ (neu / vorhandene werden ergänzt) und „Niederlassungen“ (wird Hauptadresse / neu / ändern, mit Rolle) immer ausgeklappt. Hinweise (VIES, Regel/Schreibweise, gleiche UID, Zahlung TL) gedämpft unter einer Trennlinie; Prüffall-Gründe weiterhin rot oben. Darstellung freigegeben (Variante „Nach Aktion gruppiert“), alle Mandanten (gemeinsame Ansicht).
- Umsetzung: `App\Views\TranslogicaSyncChangeList::groups()` (rein, getestet in `tests/translogica_sync_change_list_test.php`), View und `translogica-sync.css` (Version über Inhalts-Hash der Seite). Die bisherigen eingeklappten Bereiche „N Niederlassungen neu/geändert“ und „N Ansprechpartner fehlen“ entfallen zugunsten der Gruppen.
- Geprüft: Desktop 1440 / Mobil 390, kein horizontaler Scroll, keine JS-Fehler (`gruppiert-*.png`). Zielsystem nicht geprüft.
- Gemeinsam mit der Rubrik „Unstrittig“ im Manifest `translogica-unstrittig-upload.json` (7 Dateien, keine Migration), nicht hochgeladen.
