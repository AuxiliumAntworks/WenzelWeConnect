# Leistungsgruppe mit Titel „Frachtkosten …“ ist kein Frachtbaustein

Nutzermeldung 12.11.2026: Eine neu angelegte Leistungsgruppe wurde wie ein Frachtbaustein behandelt (Angebot 816).

## Befund (lesend geprüft)

- `OfferBlockEditorRegistry::isFreightMatrix()` erkennt Frachtbausteine unter anderem am Titel („frachtkosten“, „frachtmatrix“, „transportkosten“, „fracht“ + „kosten/matrix/tarif“). Leistungsgruppen (`logistics.services`, Art `logistics_group`) waren davon nicht ausgenommen.
- Folgen bei Gruppentiteln wie „Frachtkosten DEU“:
  - Der Stift „Baustein bearbeiten“ leitete in die Frachtbearbeitung um (`OfferController`, block-edit).
  - In der Bausteinliste erschien zusätzlich der Button „Fracht“.
  - Die Angebotsprüfung meldete „Reguläre Frachtkosten falsch eingeordnet“.
  - Der Frachtzeilen-Fallback `OfferFreightPdfDataService::anyRowsForOffer()` zählte zwei Frachtbausteine.
- Produktiv betroffen: 2 aktive Gruppen, beide in Angebot 816 (13552 „Frachtkosten Österreich“, 13553 „Frachtkosten DEU“). Gruppenzuordnungen und Daten sind korrekt; es ist keine Datenkorrektur nötig.

## Entscheidung

Nutzerentscheidung 12.11.2026: Korrektur für alle Mandanten (gemeinsamer Code, kein Schalter).

## Umsetzung

`isFreightMatrix()` liefert für Bausteine der Art `logistics_group` immer `false`. Echte Frachtbausteine werden unverändert erkannt, auch über Titel und Bibliotheksnamen. Strukturbereich, Nummerierung und Gruppenlogik bleiben unverändert.

## Prüfungen (lokal)

- `tests/offer_service_group_freight_title_test.php` (neu): ohne Korrektur rot, mit Korrektur grün.
- 424 Tests zu Fracht, PDF, Prüfung, Struktur, Logistik, Leistungsgruppen, Editor, Kontaktrollen und Angebotsansicht (ohne MariaDB-Tests) liefen mit und ohne Korrektur. Einziger Unterschied ist der neue Test. Die übrigen 95 roten Tests sind auch ohne die Korrektur rot (fehlende MariaDB-Instanzen, parallele Arbeitsstände).
- PDF-HTML-Vergleich mit dem Aufbau aus Angebot 816 (Gruppe mit Destinationen, Frachtmatrix mit Frachtzeile und Bedingungen), jede Variante in einem eigenen Prozess:
  - „Frachtkosten DEU“ und ein neutraler Titel ergeben vorher wie nachher dasselbe HTML.
  - Mit neutralem Titel ist das HTML vorher und nachher byte-gleich.
  - Nach der Korrektur zählt die Prüfung nur noch die Frachtmatrix, und `anyRowsForOffer` findet sie wieder.
- Nicht durchgeführt: Sichtprüfung der Angebotsansicht im Browser. Der Button „Fracht“ und die Umleitung des Stifts hängen direkt an der korrigierten Funktion und sind über den Unit-Test abgedeckt.

## Upload

1 Datei laut `leistungsgruppe-frachttitel-upload.json`, vom Nutzer hochgeladen (Hashabgleich 12.11.2026: Server = lokaler Stand, mtime 13:54 UTC). Keine Migration, keine `.env`-Änderung. Vor der Übergabe stimmte der Serverstand per Hashabgleich mit dem Ausgangsstand überein. Sicherung: `../WeConnect-Sicherungen/20261112-leistungsgruppe-frachttitel/`.

Offen: produktive Prüfung an Angebot 816. Erwartet wird, dass der Stift der Gruppe „Frachtkosten DEU“ die Gruppenbearbeitung öffnet, der Button „Fracht“ an der Gruppe fehlt und die Prüfung „Reguläre Frachtkosten falsch eingeordnet“ für die Gruppen verschwindet.
