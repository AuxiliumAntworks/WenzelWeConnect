# Angebotsbausteine: Reihenfolge mit der Maus ändern (06.11.2026)

## Auftrag und Entscheidungen

- Auftrag: In der Angebotsansicht (`/system/offers/show?id=…#offer-blocks`) die Reihenfolge der Bausteine mit der Maus ändern können. Referenzfall Angebot 894 (WEL26-00869, Leistungsgruppen-Modus).
- Nutzerentscheidung 06.11.2026:
  - Verschiebbar sind Bausteine innerhalb einer Leistungsgruppe und ganze Leistungsgruppen untereinander.
  - Nicht verschiebbar bleiben Bedingungen (eigene, feste Druckposition) sowie Deckblatt, Einleitung und Kontakt.
  - Gezogen wird mit dem vorhandenen Griff (Gruppenkennzeichen in der Spalte „Gruppe“). Kein neues Bedienelement, ↑/↓ bleiben erhalten.

## Befund vor der Änderung

- Ziehen am Gruppenkennzeichen gab es bereits produktiv (`offer-service-groups.js`, hashgleich mit dem Server). Innerhalb einer Gruppe wirkte es aber nicht: Die Aktion `assign` schreibt nur `service_group_order`. Anzeige, Nummerierung und PDF ordnen die Bausteine einer Gruppe nach der Angebotsstruktur und übernehmen als manuelle Abweichung nur `offer_manual_order`, die die ↑/↓-Schaltflächen setzen.
- Beleg in den Produktivdaten (nur gelesen) bei Angebot 894: `service_group_order` steht auf Zustellung 10, Storno 20, Zuschläge 30. Angezeigt wird aber Zuschläge, Storno, Zustellung.
- Lokal reproduziert: Wird der letzte Baustein vor den ersten gezogen, bleibt die Reihenfolge unverändert.
- Ablage hinter dem letzten Baustein war nicht möglich, nur „Einfügen vor“.
- Die vorhandene Einfügelinie („Einfügen vor“) war nicht zu sehen, weil die UIkit-Regel `.uk-table-divider > tr:not(:first-child)` sie überdeckte.

## Umsetzung

- Neue Aktion `move_drop` (`OfferServiceGroupService`, Methode `OfferManualOrder::moveTo()`).
  - Sie verwendet dieselben Geschwisterregeln und dieselbe gespeicherte Reihenfolge (`offer_manual_order`) wie ↑/↓, nur mit beliebiger Zielposition vor oder hinter einem Geschwister.
  - Es gelten dieselbe Transaktion, Revisionsprüfung („veralteter Stand“), dieselben Rechte (inklusive Sysadmin-Live-Prüfung), Sperrprüfung und dasselbe Ereignisprotokoll (`offer_service_group_events`) wie bei den übrigen Gruppenaktionen.
  - Serverseitige Grenzen: nur innerhalb desselben Geschwisterbereichs, Leistungsgruppen nur zu Leistungsgruppen, keine Bedingungen oder sonstigen angebotsweiten Bausteine.
- Browser (`offer-service-groups.js`):
  - Liegt das Ziel im selben Bereich wie der gezogene Baustein, wird `move_drop` gesendet. Obere Zeilenhälfte heißt „Einfügen vor“, untere Zeilenhälfte „Einfügen nach“.
  - Das Ziehen in eine andere Gruppe bleibt unverändert (`assign`).
  - Ganze Gruppen nutzen jetzt ebenfalls `move_drop` statt `move_group`. Grund: gleiche Logik wie ↑/↓, Ablage auch hinter der letzten Gruppe möglich. Der Dialog „Leistungsgruppe verschieben“ (Tastaturweg) ist unverändert.
  - Der Statustext beim Zieh-Start lautet jetzt „Zielposition wählen. Escape bricht ab.“ statt „Zielgruppe wählen …“.
- CSS: Neue Einfügelinie unten (`is-drop-after`) in Farbe und Stärke wie die vorhandene obere Linie. Die obere Linie ist durch einen auf `#offer-blocks` begrenzten Selektor wieder sichtbar.
- Mandantenpfad: `move_drop` ist als POST-Aktion in `TenantOfferServiceGroupController` zugelassen. Das signierte Formular bleibt wie bisher.
- Keine Migration, keine neue Route, keine Änderung an `show.php`.

## Prüfungen (lokal)

- `php tests/offer_drop_order_mariadb_test.php` (isolierte MariaDB, synthetische Daten), mit PASS. Geprüft:
  - Ausgangsfehler reproduziert
  - Ablage vor und hinter einem Baustein, an Anfang und Ende der Gruppe
  - Neuladen und PDF-Reihenfolge
  - Inhalte unverändert, Bedingungen bleiben am Ende
  - Konsistenz mit ↑/↓
  - Gruppen vor und hinter anderen Gruppen
  - Ablehnung von fremder Gruppe, Bedingungen, Gruppe auf Baustein, Selbstablage, ungültiger Position und fremdem Baustein
  - Rechte für Editor und Benutzer ohne Recht, gesperrtes Konto, Rollenentzug, veralteter Stand, angebotsfremder Zugriff
  - Protokolleintrag und atomarer Rollback
- `node tests/offer_block_drop_order_browser_test.js` (Chrome, echte Mauszüge, Desktop 1440 und Mobil 390), mit PASS. Geprüft:
  - Markierung oben und unten sichtbar (3 px), übermittelte Felder inklusive Mandanten-Signatur
  - unveränderte Zuordnung in eine andere Gruppe
  - Gruppe lässt sich nicht auf einen Baustein ablegen
  - Escape bricht ab
  - kein horizontaler Seitenüberlauf
  - Screenshots in `_manual/nachweise/angebotsbausteine-maus-reihenfolge-20261106/`
- Vorhandene Tests unverändert grün: `offer_legacy_group_drag_test.js`, `tenant_offer_service_group_controller_test.php`, `offer_arrow_order_test.php`, `offer_service_group_structure_order_test.php`, `offer_service_group_markers_test.php`, `tenant_offer_service_group_transition_test.php`, Klassenimporte, PHP-Laufzeitrichtlinie.
- Schon im unveränderten HEAD rot und ohne Bezug zu dieser Änderung:
  - `offer_arrow_order_mariadb_test.php`: Die Fixture scheitert an der Destinations-Auswahlregel.
  - `tenant_offer_group_overview_browser_test.js`: Variante „baseline“ braucht einen Vergleichspfad.
  - `monolith_growth_guard_test.php`, `router_declarative_permissions_test.php`, `tenant_route_policy_test.php`: Testumgebung bzw. bestehende Befunde.

## Offene Punkte und Grenzen

- Nicht produktiv geprüft. Nach dem Upload muss die Mausverschiebung an einem dafür freigegebenen Angebot abgenommen werden. Operative Angebote werden nicht zu Testzwecken umsortiert.
- Der Weg ohne Leistungsgruppen (klassische Ansicht mit ↑/↓ über `/system/offers/move-block`) hat weiterhin keinen Zieh-Griff. Das war nicht beauftragt.
- Bestehende Eigenheit (unverändert): Beim Zieh-Start erscheint der Statustext über der Tabelle und verschiebt sie um eine Textzeile.

## Upload

Uploadliste und Reihenfolge stehen in `angebotsbausteine-maus-reihenfolge-upload.json`: zuerst die drei PHP-Klassen, dann `toolbar.php`, JS und CSS. Es gibt keine Migration und keine Aktivierung. Die Sicherung liegt in `../WeConnect-Sicherungen/20261106-angebotsbausteine-maus-reihenfolge/` (mit Rücksicherungsanleitung).
