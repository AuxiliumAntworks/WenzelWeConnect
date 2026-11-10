# Auftragskontakt: kein Lager-Platzhalter neben der Lager-Buchungsmail (09.11.2026)

## Anlass
Im Angebots-PDF (Abschnitt „Auftragskontakt“) stand für Lagerlogistik „Wird bei Beauftragung bekanntgegeben.“ und darunter trotzdem die Lager-Buchungsmail aus dem Lagerlogistik-Baustein.

## Ursache (belegt)
- Platzhalter: `OfferBookingFallbackService::rowsWhenMissing()` erzeugt je Disponenten-Abteilung ohne Auftragsmail eine Zeile. Produktiv (lesend geprüft): Abteilung „Lagerlogistik“ (ID 6, Bereich „Lagerlogistik“) hat keine Auftragsmail.
- Lager-Mail: `OfferContactDataService::warehouseBookingContacts()` aus dem Lagerbaustein.
- Beide Listen wurden ohne Abgleich zusammengeführt.

## Änderung (Nutzerentscheidung 09.11.2026, Variante A)
- Liefert der Lagerbaustein mindestens eine Buchungsmail, entfällt der Platzhalter für Abteilungen, deren Name oder zugeordneter Bereichsname ein Lager-Stichwort enthält (`OfferStructureService::WAREHOUSE_LABEL_MARKERS`: lagerlogistik, lager, warehouse, kontraktlogistik – dieselben Stichwörter wie beim bestehenden Kontaktfilter).
- Platzhalter anderer Abteilungen, vorhandene Abteilungsmails, Layout und Reihenfolge unverändert. Sind nur Lagerabteilungen betroffen, bleibt der bisherige Ablauf (keine fremden Mails, keine globalen Standardkontakte).
- Standardtext korrigiert: „Wird bei Beauftragung bekanntgegeben.“
- Performance: höchstens eine zusätzliche Abfrage je PDF und nur, wenn Platzhalter und Lagermail zusammentreffen.

## Grenzen / offen
- 438 Produktivangebote haben den alten Text mit Tippfehler als eigenen Wert gespeichert (Formular speichert die Vorbelegung mit). Diese bleiben unverändert; eine Korrektur wäre eine Datenmigration und braucht eine Nutzerentscheidung.
- Lager-Abteilungen mit Namen ohne Stichwort werden nicht erkannt.
- PDF-Sichtprobe nur mit synthetischen Daten und Testschrift (`nachweise/auftragskontakt-lager-platzhalter-20261109/`); produktive Abnahme am echten Angebot nach Upload offen.

## Stand
Lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen. Uploadliste `auftragskontakt-lager-platzhalter-upload.json`, keine Migration. Sicherung: `../WeConnect-Sicherungen/20261109-auftragskontakt-lager-platzhalter/`.
