# Mandanten-PDF: Altdaten wie bisher (27.11.2026)

**Anlass:** Nach der Wenzel-Angebotsumschaltung erzeugt der Mandantenweg die PDFs. Er prüft gespeicherte Daten strenger als der bisherige Weg. Nach Befund 1–3 wurden deshalb alle rund 485 Datenprüfungen in `app/Tenancy/TenantOfferPdf*.php` lesend gegen die Wenzel-Produktivdaten ausgewertet (Nutzerentscheidung „Vorab systematisch suchen“).

**Nutzerentscheidungen 27.11.2026:**
- Die Korrekturen gelten für alle Mandanten.
- Innendienst-Signatur ohne Innendienst: Verfasser, nur lesend.
- Spot-Land: tolerieren wie bisher.
- Bilddateien lesend prüfen.

## Korrekturen (Verhalten wie im bisherigen Weg)

| # | Fall | Live betroffen | Neues Verhalten |
|---|---|---|---|
| 1 | Kontaktzuordnung ohne PDF-Rolle oder mit inaktivem Kontakt | Angebot 1 | Zuordnung wird übersprungen (wie `OfferContactAssignmentService`). Die Mandantenfreigabe der übrigen Kontakte bleibt Pflicht. |
| 2 | Spot-Land kein ISO-Kürzel („Ö“, „A“) | 112, 132 | Das Land wird nicht nachgeschlagen und so gedruckt, wie es gespeichert ist. |
| 3 | Kind-Bausteinverweise kopierter Angebote auf das Quellangebot | 1021, 794, 605, 577, 378, 310, 307, 166 | Unbekannte IDs werden ignoriert. Ein Selbstbezug bleibt unzulässig. |
| 4 | Innendienst-Signatur ohne Innendienst-Zuordnung | 48, 52, 55, 56, 68, 75, 80, 81, 86, 87, 116 | Es erscheint der Verfasser, wenn er ein aktiver, für den Mandanten freigegebener Kontakt ist. Er wird **nicht** als Innendienst gespeichert. Der bisherige Weg hat ihn dagegen gespeichert. |
| 5 | Leistungspreis oder Mindestwert als Text („15,00 €“) | 227 | Der Text wird unverändert ausgegeben. |
| 6 | Globale Textvariable `{company.name}` | 1082 | Globale Textvariablen (Einstellungen → Textvariablen) werden eingesetzt, **nur beim Bestandsmandanten**: Die Tabelle hat keinen Mandantenbezug und enthält Wenzel-Werte. Unbekannte Platzhalter bleiben als Text stehen. Platzhalter aus System-Namensräumen (`user.`, `wenzel.`, `mandant.`, `offer.`, `customer.`), die im Mandantenweg fehlen, brechen weiter ab. Sonst stünde im PDF ein anderer Text als im bisherigen Weg; live kommen sie nicht vor. |

## Ohne Abweichung geprüft

- Baustein „Unternehmen“: Alle 1.047 Wenzel-Instanzen sind leer.
- Angebote mit mehreren Matrizen je Baustein (15, 46, 92, 125, 434): Beide Wege wählen dieselbe Matrix.
- Alle übrigen Datenprüfungen: In den Wenzel-Daten gibt es keinen Treffer.

## Nachtrag 27.11.2026

- Angebot 1021 scheiterte live weiter, weil dieselbe Prüfung der Kindverweise auch in `TenantOfferCalculationAccess` steht. Diese Datei war nicht im Suchumfang (`TenantOfferPdf*`). Korrektur: `_manual/kalkulation-kindverweise-upload.json`.
- Danach sind alle übrigen Prüfungen der PDF-Vorbereitung außerhalb von `TenantOfferPdf*` per SQL gegen die Wenzel-Daten geprüft. Ergebnis: 0 weitere Treffer. Geprüft wurden Bausteinverweise, Matrizen, Zellen, Tariffreigaben (186 Tarif-IDs in Bausteindaten), Zonen und Preiszeilen, Firma, Vorlage, Kontaktfreigaben, Kundenkontakte und -adressen.

## Offen

- **Bilddateien** (Kundenlogos, Kontaktfotos, Unterschriften-SVGs, Wenzel-Listensymbol): Inhalt, Format und Größe sind nicht geprüft. Das Lesewerkzeug sperrt `storage/`, eine serverseitige Prüfbetriebsart wurde nicht freigegeben. Eine defekte Datei würde jedes PDF des betroffenen Kunden bzw. Kontakts blockieren.
- Angebot duplizieren: erledigt im Paket `duplizieren-altverweise`. Neben Angebot 1 betraf es auch die 8 kopierten Angebote.

## Prüfung

- **Lokal:** Die angepassten und neuen Tests sind grün (siehe Manifest). Alle `tenant_offer_pdf_*`-Tests ohne MariaDB entsprechen dem Ausgangsstand. Weiterhin rot wie zuvor sind `freight_spot` (Adressformat vom 26.11.), `payment_terms`, `scale` und `service_references`. Die MariaDB-Tests mit PDF-Bezug entsprechen ebenfalls dem Ausgangsstand. `composer check` ist bestanden.
- **Nicht lokal möglich:** eine durchgehende PDF-Erzeugung gegen eine Datenbank. Lokal gibt es keine Testdatenbank mit Bausteinbibliothek und Strukturregeln. Nach dem Upload deshalb die PDFs der oben genannten Angebote öffnen; das ist ein reiner Lesezugriff des Nutzers.

**Status:** hochgeladen (Hashabgleich 27.11.2026). **Upload:** `_manual/pdf-altdaten-toleranz-upload.json` (7 Dateien, keine Migration). **Sicherung:** `../WeConnect-Sicherungen/20261127-pdf-altdaten-toleranz/`.
