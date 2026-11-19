# Translogica-Abgleich: Einträge aufklappen (19.11.2026)

Nutzerauftrag 19.11.2026: In der Ergebnistabelle von **Einstellungen → Translogica-Abgleich** lässt sich jeder Eintrag aufklappen und zeigt dann alle Details.

## Entscheidungen

- **Umfang:** vollständig Translogica und WeConnect.
- **Bedienung (Stand 19.11.2026):** Ein Klick auf die Übersichtszeile oder auf den Pfeil-Button klappt auf und zu. Der aufgeklappte Bereich reagiert nicht auf Klicks, damit sich Inhalte markieren und kopieren lassen. Verlauf: zuerst ganze Zeile, dann vorübergehend nur der Button, jetzt Zeile und Button.
- **Mandanten:** gilt für alle Mandanten (gemeinsamer Code, Reiter je Mandant).

## Verhalten

- Ein Klick auf die Übersichtszeile oder auf den Pfeil-Button rechts neben dem Namen öffnet darunter eine Detailzeile über die volle Breite; ein zweiter Klick schließt sie. Ist in der Zeile Text markiert, klappt sie nicht um. Klicks in den aufgeklappten Bereich bewirken nichts; Text lässt sich dort markieren und kopieren.
- Die vorhandenen Aufklappbereiche „Niederlassungen …“ und „Ansprechpartner fehlen …“ funktionieren unverändert.
- Der Pfeil ist ein Schalter mit 44 px Klickfläche und `aria-expanded`. Mit der Tastatur bedient man ihn über Tab und Enter bzw. Leertaste.
- **Translogica (links):** alle gelesenen Adressen der TL-Nummer, also Hauptadresse, verrechnete Niederlassungen und weitere Adressen ohne Rechnung (nicht übernommen). Je Adresse gezeigt werden:
  - Name, Name 2, Match-Code, Adresse, UID, EU-Land, Kundenart, FiBu-Export
  - Rechnungen seit 01.01.2022 mit der letzten Rechnung
  - Zahlungsbedingung mit Netto, Monatsende, Skonto 1/2 und TL-Adress-ID
  - aktive Ansprechpartner mit Zuständigkeit, E-Mail, Telefon und Mobil
- **WeConnect (rechts):** das zugeordnete Unternehmen (Link), Stammdaten, UID, Kundenart, TL-Nummern, Zahlungsziel und Skonto des angezeigten Mandanten, die WeConnect-ID, alle Niederlassungen und die Ansprechpartner mit Position, E-Mail, Telefon und Mobil. Sind mehrere Unternehmen zugeordnet, erscheinen sie als Liste mit Links.
- **Feldweise Gegenüberstellung (Nachtrag 19.11.2026, ersetzt die beiden Spalten):** Je Adresspaar gibt es eine Tabelle mit den Spalten Feld, Translogica und WeConnect. Gleiche Felder stehen in derselben Zeile, und abweichende Werte sind auf beiden Seiten farbig hinterlegt. Im Kopf jedes Paars stehen der Status („in beiden“, „nur TL“, „nur WeConnect“) und die Zahl der Abweichungen.
  - **Paare:** TL-Hauptadresse ↔ WeConnect-Unternehmen (mit „Unternehmen öffnen“). TL-Niederlassungen und weitere TL-Adressen ↔ WeConnect-Niederlassung, zugeordnet über die TL-Adress-Verknüpfung, sonst über Straße und PLZ wie im Testlauf. Übrige WeConnect-Niederlassungen stehen allein.
  - **Gemeinsame Felder:** Name, Name 2, Straße, PLZ, Ort, Land. Bei der Hauptadresse zusätzlich UID, Kundenart, TL-Nummer, Zahlungsziel (Tage netto) und Skonto. Zahlungsziel und Skonto sind die Werte des angezeigten Mandanten.
  - **Felder nur in einem System:** Diese folgen darunter, auf der anderen Seite steht „—“. Nur TL: Match-Code, EU-Land, FiBu-Export, Rechnungen, Zahlungsbedingung (Titel), Monatsende, TL-Adress-ID. Nur WeConnect: WeConnect-ID.
  - **Mobil:** Der Feldname steht als Überschrift, darunter TL und WeConnect nebeneinander.
  - **Technik:** `TranslogicaSyncComparison::addressPairs()` und `fieldRows()` erzeugen die Paare und Feldzeilen beim Anzeigen aus den gespeicherten Detaildaten. Ein neuer Testlauf ist dafür nicht nötig.
- **VIES-Spalte (Nachtrag 19.11.2026):** Die Tabelle der Hauptadresse hat zusätzlich die Spalte VIES. Sie zeigt Name, Straße, PLZ, Ort und Land aus VIES, bei der UID „gültig“ bzw. „ungültig“ bzw. „Prüfung ausstehend“ und in der Zeile „VIES-Prüfung“ das Prüfdatum.
  - **Markierung mit VIES:** Liegt eine zerlegte VIES-Adresse vor, ist VIES maßgeblich. Markiert werden dann TL- und WC-Werte, die von VIES abweichen. Groß-/Kleinschreibung, Umlaute und „Straße/Str.“ zählen dabei nicht, wie beim VIES-Abgleich (`TranslogicaViesMatch::key`).
  - **Markierung ohne VIES-Adresse:** Ohne VIES-Adresse (ausstehend, DE/ES/Drittland, nicht zerlegbar) bleibt die Markierung TL ↔ WC. Ein Hinweis über der Tabelle nennt den Fall. Bei ungültiger UID ist die TL-UID markiert.
  - **Akzent-Unterschiede sind keine Abweichung (Nutzer 19.11.2026):** „TUDMANA“ = „TUĐMANA“, „Policnik“ = „Poličnik“. Deutsche Umlaute gelten in beiden Schreibweisen als gleich („München“ = „Muenchen“ = „Munchen“). Das gilt im gesamten Translogica-Abgleich (`TranslogicaViesMatch`): Markierung, Einstufung gleich/Prüffall/abweichend, Ortsvergleich, Niederlassungszuordnung und Prozentwert.
    - Den Prozentwert rechnet der Abgleich zusätzlich akzentfrei; der höhere Wert gilt. `VatComparisonService` (UID-Prüfung bei Unternehmen) bleibt unverändert.
    - Abweichende Hausnummern bleiben ungleich.
    - Wirkt ab dem nächsten Testlauf; Fälle wie TL-Nr. 260747 fallen dann nicht mehr unter „VIES abweichend“ bzw. Prüffall.
    - Server ohne intl: gleiche Ersetzung über eine Unicode-Tabelle, per Test abgesichert.
    - Laufzeit: 4.000 Vergleiche 1,30 s statt 1,34 s, also nicht messbar verändert.
  - **Niederlassungen:** Sie haben keine VIES-Spalte.
  - **Mobil:** TL, WC und VIES stehen je Feld untereinander.
  - **Technik und Datenstand:** Der Testlauf speichert dafür zusätzlich den VIES-Namen (`customer_vat_checks.vies_name`, gelesen in `TranslogicaViesQueue::latestResults`) und die zerlegten VIES-Felder in `payload.vies`. Sichtbar wird das ab dem nächsten Testlauf. Ältere Läufe zeigen die VIES-Adresszeile im Hinweis und den UID-Status.
- **Ansprechpartner (Nachtrag 19.11.2026):** Unter beiden Seiten steht über die volle Breite eine Abgleichliste. Jede Zeile zeigt eine Person, links Translogica und rechts WeConnect, dazu den Status „in beiden“, „nur TL“ oder „nur WeConnect“. Der Kopf zählt die Personen je Status.
  - **Zuordnung:** wie beim Erkennen fehlender Kontakte. Zuerst gleiche E-Mail (ohne Groß-/Kleinschreibung), ohne E-Mail gleicher Vor- und Nachname. Personen, die bei mehreren TL-Adressen stehen, erscheinen einmal mit allen Adressen.
  - **Vergleich:** Name, E-Mail, Telefon und Mobil. Abweichende Werte sind farbig hinterlegt und unter „abweichend“ aufgezählt. Telefonnummern werden nur nach Ziffern und führendem „+“ verglichen; Leerzeichen gelten also nicht als Abweichung.
  - **Nur angezeigt, nicht verglichen:** TL-„Zuständig für“ und WeConnect-Position.
  - Die bisherigen Kontaktlisten in den Spalten entfallen. Mobil stehen TL, WeConnect und Abgleich untereinander.
- **Kein Unternehmenslink in der Übersichtszeile (Nachtrag 19.11.2026):** In der Spalte „Zuordnung“ steht der WeConnect-Name nur als Text. Vorher öffnete der Link das Unternehmen, während die Zeile selbst aufklappbar war. Den Link „Unternehmen öffnen“ gibt es nur noch in der Detailzeile.
- **Ältere Testläufe:** Sie enthalten nur die Kurzfassung. Die Detailzeile zeigt dann die gespeicherten Adressen und einen Hinweis. Die vollständigen Details gibt es ab dem nächsten Testlauf.

## Technik

- `TranslogicaSyncComparison` speichert je Eintrag zusätzlich `payload.details`. Kategorien, Planung und Abweichungen bleiben unverändert, und der Test sichert das ab.
- `TranslogicaSyncWeConnectData` liest bei den Kontakten zusätzlich Position, Telefon und Mobil. Die Spalten werden über `DatabaseSchema::columns()` geprüft.
- `TranslogicaSyncComparison::contactPairs()` ordnet die Ansprechpartner beim Anzeigen aus den gespeicherten Detaildaten zu. Das braucht keine zusätzlichen Daten im Testlauf.
- Die Ansicht liegt in `app/Views/settings/translogica-sync-detail.php`, das Verhalten in `public/assets/admin/translogica-sync.js`. Die Version von JS und CSS ergibt sich aus dem Dateiinhalt.
- **Speicherbedarf:** Je Eintrag sind es etwa 2,5-mal so viele Daten (Beispiel: 1,6 auf 4,0 KB). Produktiv hat ein Lauf 3.820 Einträge und bisher 4,35 MB, künftig geschätzt 11–13 MB. Es werden 5 Läufe behalten. Damit ein Speicherblock sicher unter `max_allowed_packet` (16 MB) bleibt, werden jetzt 100 statt 300 Zeilen je INSERT geschrieben.
- Es gibt keine Migration und keine neue Route.

## Upload

Siehe `translogica-detailzeile-upload.json`. **Voraussetzung:** das Paket `translogica-vies-abgleich` (einschließlich Nachträgen und Migration 520). Die Dateien hier enthalten dessen Stand bereits. Sie gehören also in denselben Upload oder in einen Upload danach.

**Seit 19.11.2026 außerdem:** das Paket `ansprechpartner-zusatzfelder` (Migration 521). Es hat die gemeinsamen Dateien erweitert, die jetzt dessen Klassen `TranslogicaContactFill` und `ContactLanguageCatalog` verwenden. Das Paket gehört ebenfalls in denselben Upload oder in einen Upload davor.

## Prüfung

- Unit- und MariaDB-Tests des Translogica-Abgleichs laufen grün (mit neuen Abschnitten für die Detaildaten). Der Klassenimport-Check ist in Ordnung.
- Sichtprüfung mit synthetischen Daten, gerendert aus der echten Ansicht mit den Stylesheets der Anwendung: Desktop 1440 px und Mobil 390 px, jeweils zu und offen. Kein horizontaler Überlauf. Nachweise liegen in `nachweise/translogica-detailzeile-20261119/`.
- **Nicht geprüft:** das Zielsystem und ein echter Testlauf gegen Translogica.

## Sicherung

`../WeConnect-Sicherungen/20261119-translogica-detailzeile/` enthält:
- `server/`: den Serverstand der überschriebenen Dateien, lesend geholt
- `lokal-vorher/`: den Projektstand vor der Übernahme

Prüfsummen stehen in `SHA256SUMS.txt`, die Anleitung in `LIESMICH.md`.
