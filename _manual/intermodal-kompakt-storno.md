# Intermodal: kompaktes PDF, Neutral ohne Beladung, Stornogebühren mit Editor

Stand 05.11.2026 – lokal geprüft, bereitgestellt; `relation.php` und `intermodal-relations.css` bereits online,
PDF-Renderer und Migration 485 noch nicht. Uploadliste: `intermodal-kompakt-storno-upload.json`.

**PDF (nur Intermodal-Bausteine):** Kopf mit Relation, Strecke und „Anzahl × Lademittel“ (bei Direkt ergänzt
um eine definierte Beladungsart); darunter Label-Wert-Zeilen Beschreibung, Regellaufzeit, Merkmale (ADR-Text
direkt bei „Gefahrengut (ADR)“), Leistungen, Ladungssicherung, Besonderheiten; Preistabelle und Fixplätze mit
engeren Abständen. Bei Direkt bleiben Abholung/Zustellung. „Beladungsart: nicht definiert“ wird nicht ausgegeben.

**Formular:** Bei Neutral ist „Beladung“ ausgeblendet (Wert bleibt gespeichert), Beschreibung und Regellaufzeit
teilen sich die Zeile.

**Stornogebühren Intermodal:** Standard-Editor mit Variablen statt Editortyp „Tabelle“. Zeilen mit „|“ werden im
PDF als Tabelle ausgegeben (z. B. `Abfahrt Montag | Storno möglich bis …`). Migration 485 übernimmt die gepflegten
Tabellenzeilen als solche Zeilen in Vorbelegung (Baustein 66) und Baustein 12349 (Angebot 702, freigegeben).
Sicherung der Zeilen: `../WeConnect-Sicherungen/20261105-intermodal-kompakt-storno/daten/`.
Hinweis: MariaDB verschiebt eine REPLACE-Bedingung in die Unterabfrage und entfernte dabei die „|“; die
Migration filtert deshalb per REGEXP (auf MariaDB 10.11 geprüft).

**Nachtrag 05.11.2026:** Baustein 66 wurde produktiv bereits vom Nutzer auf den Standard-Editor umgestellt und
mit „**Fixplätze**“ / „**Allgemeine Buchungen**“ als Überschriften und je vier „|“-Zeilen gepflegt (Vorbelegung und
Baustein 12349). Ein Absatz ohne „|“ trennt die Tabellen; der Inhalt ergibt zwei getrennte Tabellen. Migration 485
ist produktiv nicht erforderlich (wirkt nur bei Editortyp „table“) und dient nur der Angleichung anderer Umgebungen.
Hinweis: Mini-Tabellen mit zwei Spalten haben global feste Breiten 25 %/75 %; lange Texte der ersten Spalte brechen um.

## Spaltenbreiten je Tabelle (Steuerzeile)

In jedem Editor-Text lassen sich Zeilen mit „|“ als Tabelle ausgeben. Die Breiten steuert eine eigene Zeile direkt
über der Tabelle:

```
**Allgemeine Buchungen**
[Breiten 45 | 55]
Stornierung am Vortag | es entstehen keine Kosten
Am Tag der Abfahrt bis 10:00 Uhr | € 120,- pro Stellplatz
```

- Werte in Prozent, eine Zahl je Spalte, Summe 100 (Komma und „%“ erlaubt, z. B. `[Breiten 32,5 | 67,5 %]`).
- Gilt nur für die direkt folgende Tabelle; die Zeile selbst erscheint weder im PDF noch in der Textfassung.
- Ohne Steuerzeile bleibt alles wie bisher (zwei Spalten 25 %/75 %, sonst gleich breit). Passt die Spaltenzahl
  nicht oder ist die Summe nicht 100, gelten ebenfalls die bisherigen Breiten.
- Wirkt im Wenzel- und im Mandanten-PDF (`OfferMiniTableRenderer`). Test: `tests/offer_mini_table_widths_test.php`.
