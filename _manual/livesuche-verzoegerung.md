# Livesuche-Verzögerung einheitlich und einstellbar

Stand 26.11.2026 · Status: **im Projektordner bereitgestellt, lokal geprüft, nicht hochgeladen**

## Auftrag und Entscheidungen (Nutzer, 26.11.2026)

- Alle Livesuchen auf 300 ms vereinheitlichen und den Wert in den Einstellungen wartbar machen.
- Ein globaler Wert für alle Mandanten, keine Abweichung je Mandant.
- Eigene Einstellungsseite „Livesuche“.
- Nur aktive globale Sysadmins dürfen die Einstellung sehen und ändern.
- Umfang: alle Livesuchen mit Serversuche, einschließlich Kundenliste, Schreibtisch-Suche, Routenberechnung und Dublettenprüfung beim Anlegen eines Kunden.
- Erlaubter Bereich 100–1000 ms. Der Bereich stand in der Rückfrage und wurde nicht beanstandet.

## Verhalten

- Seite `/system/settings/live-search` (Einstellungen → System → „Livesuche“). Der Eintrag erscheint in der Einstellungsübersicht und in beiden Menüs (Desktop/Mobil), weil alle drei denselben `SettingsNavigationCatalog` nutzen. Anderen Benutzern wird der Eintrag nicht angezeigt.
- Speicherort: `offer_settings.live_search_delay_ms`. Ohne Eintrag, bei ungültigem oder inaktivem Wert gilt der Grundwert 300 ms. Online ist noch kein Wert gespeichert, nach dem Upload gilt daher sofort 300 ms.
- Das Layout schreibt den wirksamen Wert als `data-live-search-delay` an das `<html>`-Element. Die Livesuchen lesen ihn beim Tippen; fehlt er oder ist er ungültig, gilt 300 ms.
- Jede neue Eingabe setzt die Wartezeit zurück, wie bisher. Die Mindestzeichenzahl und die übrigen Abläufe sind unverändert.
- Schutz: Anzeige und Speichern prüfen `SysadminAccess`. Beim Speichern wird innerhalb der Transaktion erneut mit Sperre geprüft. Außerdem gelten CSRF-Prüfung und die Sperre im Ansichtswechsel/Impersonation. Jede Änderung wird atomar in `audit_logs` protokolliert (`settings.live_search_delay.updated`, vorher/nachher).
- Fehlerhafte Eingabe: Das Feld wird rot umrandet und fokussiert, die Meldung steht direkt am Feld, die Eingabe bleibt erhalten. Die Prüfung erfolgt serverseitig.

## Betroffene Livesuchen (vorher → jetzt einstellbar)

| Stelle | Datei | vorher |
| --- | --- | --- |
| Gemeinsame Firmen-, Kontakt- und Adressauswahl (Tippen und Fokus) | `public/assets/admin/company-picker.js` | 180 ms |
| Angebot anlegen: Kunde, Ansprechpartner | `public/assets/admin/offer-create-livesearch.js` | 180 ms |
| Kundendokumente | `public/assets/admin/customer-document-livesearch.js` | 180 ms |
| Lead aus Mail anlegen | `public/assets/admin/lead-mail-create.js` | 180 ms |
| Ausschreibungsportale | `public/assets/admin/tender-portals.js` | 180 ms |
| WeMail-Zuordnung: Leads | `public/assets/admin/wemail-assignment.js` | 200 ms |
| Lead-Detail: Suche, Kunde, Kontakt | `public/assets/admin/lead-detail-workspace-v1442.js` | 220 ms |
| Ausschreibung: Ansprechpartner | `app/Views/TenderRenderer.php` | 220 ms |
| Newsletter: Systemempfänger | `public/assets/admin/newsletters.js` | 220 ms |
| Kundenliste | `public/assets/admin/customer-list.js` | 220 ms |
| Schreibtisch-Suche | `public/assets/admin/workspace.js` | 220 ms |
| Routenberechnung: Adresssuche | `public/assets/admin/route-distance.js` | 260 ms |
| Kunde anlegen: Dublettenprüfung | `public/assets/admin/customer-creation-validation.js` | 400 ms |

Nicht betroffen: Länderauswahl (filtert lokal ohne Wartezeit), Filterspeicher (`filter-memory.js`), Schließ-Timer beim Verlassen von Feldern. Die nicht mehr geladenen Altversionen `lead-detail-workspace-v1440/1441.js` bleiben unverändert.

Asset-Versionen: `customer-list.js` und `tender-portals.js` hatten eine feste Version (`?v=3`, `?v=3-system1`) und werden jetzt mit Inhaltsversion geladen, damit die Änderung ohne Cache-Problem ankommt. Alle anderen geänderten Skripte waren bereits über Inhalt oder mtime versioniert.

## Performance

Eine zusätzliche Abfrage je Seitenaufruf, über den eindeutigen Schlüssel `setting_key`. Laut Produktiv-`EXPLAIN` (lesend, 26.11.2026) ist das ein const-Zugriff. Das Ergebnis wird je Request und Verbindung zwischengespeichert. Eine Laufzeitmessung unter Produktivlast wurde nicht durchgeführt.

## NIS2 / Sicherheit

Zugriff nur für aktive Sysadmins, mit Live-Prüfung auch in der Schreibtransaktion. Änderungen werden protokolliert. Der Wert ist auf 100–1000 ms begrenzt und wird als Ganzzahl ausgegeben, eine Skripteinschleusung über das Attribut ist damit nicht möglich. Keine neuen externen Aufrufe, keine Secrets.

## Prüfungen (lokal, 26.11.2026)

- `tests/live_search_delay_settings_mariadb_test.php` (isolierte MariaDB): Grundwert, Grenzen, Ablehnung für Superadmin, gesperrten Sysadmin, normalen Benutzer und nach Rollenentzug, atomares Protokoll, Rückfall bei ungültigem/inaktivem Wert, ein Zugriff je Verbindung – grün.
- `tests/live_search_delay_wiring_test.php`: alle 13 Stellen nutzen die Einstellung, keine alten festen Werte, Layout, Route, Katalog, Sysadmin-Prüfung und Asset-Versionen – grün. Gegen den Ausgangsstand ausgeführt meldet er 35 Fehler; damit ist belegt, dass er die Änderung erkennt.
- `tests/live_search_delay_browser_test.cjs` (Chromium): gemessene Wartezeit der echten `company-picker.js` 102/302/601 ms bei Einstellung 100/300/600 ms, 302 ms ohne bzw. mit ungültigem Attribut. Nach schnellem Tippen startet genau eine Suche. Die Einstellungsseite wurde auf Desktop 1280 und Mobil 390 in den Zuständen Standard, Fehler und Gespeichert geprüft: kein Überlauf, eine H1, Rücksprung genau einmal im Seitenkopf, Fehlerfeld rot, fokussiert, `aria-invalid`, Meldung am Feld.
- Regressionsvergleich der 70 thematisch betroffenen Tests: Ausgangsstand und neuer Stand identisch (51 grün, 19 schon vorher rot, u. a. `router_declarative_permissions_test.php` wegen `/system/login/device-request` und `monolith_growth_guard_test.php`). `composer check` grün. Grafikregel-Check unverändert (470 Signale vorher wie nachher).
- Nachweise: `_manual/nachweise/livesuche-verzoegerung-20261126/`.

Nicht geprüft: die Einstellungsseite im vollständigen Layout mit Anmeldung (die Sichtprüfung lief mit dem gemeinsamen Seitenkopf im Testrahmen), die Laufzeitmessung der übrigen 12 Livesuchen im Browser (dort gilt der statische Nachweis) und der Produktivstand nach dem Upload.

## Upload

Manifest: `_manual/livesuche-verzoegerung-upload.json`. Keine Migration. Sicherung: `../WeConnect-Sicherungen/20261126-livesuche-verzoegerung/` (18 überschriebene Dateien, Server = lokaler Stand per Hash).

Kontrolle nach dem Upload: Als Sysadmin Einstellungen → System → „Livesuche“ öffnen, der Wert zeigt 300. Im Seitenquelltext steht `data-live-search-delay="300"`. In einer Firmenauswahl tippen, die Trefferliste erscheint nach etwa 0,3 s.
