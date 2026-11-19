# Laufzeit je Angebot bearbeitbar (12.11.2026)

## Auftrag und Entscheidungen

Nutzerauftrag 12.11.2026: „Egal, ob einfache Regellaufzeit oder Staffelwert, ist im Angebotsbaustein zu bearbeiten.“

- Gilt für alle Mandanten, gemeinsamer Code ohne Schalter.
- Feld „Laufzeit“ über der Staffel-Datenbasis der enthaltenen Leistung, vorbelegt mit dem Wert aus der Angebotskopie des Katalogs.
- Angebot 781 (Baustein 13572): Die dort gespeicherte Staffelzeile „48 - 72 Stunden“ bereinigt der Nutzer nach dem Upload selbst.

Anlass: Der Wert „3-4 Werktage“ der Leistung „Regellaufzeit Deutschland“ war im Baustein nicht änderbar. Bearbeitbar war nur die Staffel-Datenbasis.

## Verhalten

- Gespeichert wird nur eine Abweichung, unter `transit_time_overrides` je Leistungs-ID in den Bausteindaten. Unverändertes Speichern friert den Katalogwert nicht ein.
- Ein bewusst geleertes Feld bleibt leer. Im PDF erscheint dann wie bei einer Katalogleistung ohne Laufzeit „gemäß Vereinbarung“.
- Ältere offene Formulare ohne das Feld behalten einen gespeicherten Wert.
- Nur das Feld der gewählten Leistung ist aktiv und wird gesendet. Beim Wechsel der Leistung schaltet der vorhandene `transit-scale-editor.js` um (unverändert).
- Editor, PDF und Textausgabe verwenden den Angebotswert über `OfferTransitScaleService::apply()`. Der zentrale Katalog bleibt unverändert.
- PDF-Layout unverändert; nur der ausgegebene Wert stammt aus dem Angebot.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/offer_transit_time_override_test.php` (neu): Vorbelegung, Platz über der Staffel, unverändertes Speichern, Speichern und erneutes Laden, PDF, Text, alte Formulare, bewusst leer, zusammen mit Staffel, ungültige Eingaben, Katalog unverändert.
- Regression: 86 Tests zu Laufzeit, Bausteindaten und Bausteinspeicherung, Ausgangsstand und neuer Stand parallel. Ergebnis identisch, bis auf den neuen Test (grün). 16 Tests sind schon im Ausgangsstand rot, darunter `offer_additional_transit_test.php` und `monolith_growth_guard_test.php`. Listen siehe Nachweise.
- Sicht: Desktop 1400 px und Handy 390 px mit langer Bezeichnung, vorher und nachher. Das Feld fluchtet mit den Staffelfeldern, kein seitliches Scrollen. Wechsel der Leistung im Browser geprüft: Nur das Feld der gewählten Leistung ist aktiv und wird gesendet.
- Nicht geprüft: Darstellung im ausgelieferten Zielsystem (nach Upload) und ein echtes Angebots-PDF aus der vollständigen Pipeline. Ein synthetisches mPDF liegt in den Nachweisen.

## Upload und Rückweg

Upload: 4 Dateien laut `laufzeit-je-angebot-upload.json`, keine Migration.
Sicherung: `../WeConnect-Sicherungen/20261112-laufzeit-je-angebot/`.
