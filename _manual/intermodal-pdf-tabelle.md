# Intermodal: PDF-Ausgabe „Tabelle“ für viele Relationen (26.11.2026)

Status: hochgeladen (Hashabgleich 26.11.2026, 13:32–13:38 UTC), produktiv nicht abgenommen. Keine Migration. Nachtrag „LMT“: siehe unten.

## Bedienung

- Baustein „Intermodale Zustellung“ → „Angebotsvariante“ → „Ausgabe im PDF“: „Detail je Relation“ (bisherige Darstellung, Standard) oder „Tabelle“. Die Auswahl gibt es nur bei Direkt. Bei Neutral wird immer die Detaildarstellung gedruckt.
- Je Relation gibt es unter Lademittel die neuen optionalen Felder „Paletten pro Sendung“, „Packungen pro Sendung“ und „Geplante Sendungen“ (ganze Zahlen).

## PDF-Tabelle

Spalten: Land (Kürzel) | Kunde | PLZ | Ort (Zustelladresse) | v.v. | Paletten pro Sendung | Packungen pro Sendung | Fahrzeug | Gewicht | Geplante Sendungen | Laufzeit | Fixplatz | Zustand | LMT | Preis je LE (Gewicht nach Fahrzeug seit 26.11.2026, Paket `_manual/intermodal-tabelle-gewicht-upload.json`).

- Spalten ohne Werte im Baustein entfallen.
- Je Zustelladresse und Preis gibt es eine Zeile.
- ADR wird wie in der Detailansicht ausgegeben.
- Fixplatz und Lademitteltausch erscheinen in der Tabelle kurz als „mit“ oder „ohne“.
- Die übrigen Angaben der Detailansicht entfallen. „Mögliche Relationen“ folgt wie bisher.

Bekannte Grenze: Sind sehr viele Spalten belegt (alle optionalen Spalten plus v.v.), wird „Kunde“ schmal und lange Firmennamen laufen über mehrere Zeilen. Feste Spaltenbreiten wurden getestet, sie führen in mPDF zu Wortbrüchen in anderen Spalten.

## Upload

Dateien und SHA-256: `_manual/intermodal-pdf-tabelle-upload.json`.
Sicherung (Serverstand per lesendem Vergleich bestätigt): `../WeConnect-Sicherungen/20261126-intermodal-pdf-tabelle/`.
Rückweg: Dateien aus der Sicherung hochladen. Bausteine mit „Tabelle“ werden dann wieder als Detail gedruckt, die Mengenfelder werden beim nächsten Speichern verworfen.

Nachweise: `_manual/nachweise/intermodal-pdf-tabelle-20261126/`.

## Nachtrag 26.11.2026: „LMT“

In der Tabelle lautet die Überschrift „LMT“. Darunter steht klein die Legende „LMT ... Lademitteltausch“ (mit „v.v. ... vice versa“ in einer Zeile, getrennt durch „ · “). Die Detailansicht ist unverändert. Paket: `_manual/intermodal-tabelle-lmt-upload.json` (nur `app/Views/IntermodalRelationPdfRenderer.php`), hochgeladen (Hashabgleich 13:43 UTC).

## Nachtrag 26.11.2026: Empfänger und Mengen je Preiszeile, Absender

- Editor: Jede Preiszeile hat eine zweite Zeile mit Empfänger, PLZ, Ort, Land, Paletten pro Sendung, Packungen pro Sendung und Geplante Sendungen. Die Mengenfelder je Relation entfallen; gespeicherte Relationswerte gelten beim Lesen als Vorbelegung.
- Tabelle: Eine Zeile je Preis. Die Spalte heißt „Empfänger“; ohne Eintrag in der Preiszeile gilt die erste Zustelladresse der Relation. Über der Tabelle steht „ABSENDER“ mit allen unterschiedlichen Abholadressen.
- Paket: `_manual/intermodal-empfaenger-je-preis-upload.json`.

## Nachtrag 26.11.2026: kombinierte Spalten, Laufzeit je Preiszeile

Spalten der Tabelle: Land | Empfänger | PLZ/Ort | v.v. | Fahrzeug/Gewicht | Pal. je Sendung | Pack. je Sendung | Gepl. Sendungen | Laufzeit | Fixplatz | Zustand | LMT | Preis je LE. Zusammengelegte Spalten sind in Kopf und Zelle zweizeilig, leere Teile entfallen. Die Laufzeit kommt aus der Preiszeile, sonst aus der Regellaufzeit der Relation. Paket: `_manual/intermodal-tabelle-kombiniert-laufzeit-upload.json`.

## Nachtrag 26.11.2026: Felder nur bei „Tabelle“, Fahrzeug einzeilig

Empfänger, Mengen und Laufzeit je Preis sind im Editor nur bei „Ausgabe im PDF: Tabelle“ (Direkt) sichtbar; die Werte bleiben gespeichert. In der Tabelle bricht die Fahrzeugbezeichnung nicht um. Paket: `_manual/intermodal-felder-nur-tabelle-upload.json`.

## Nachtrag 26.11.2026: Zwischenzeilen

Bei „Tabelle“ fügt der Button „Zwischenzeile einfügen“ am Ende der Preisliste eine Zwischenzeile ein (gespeichert als Position je Relation). Im PDF erscheint eine mittelgraue Linie über die ganze Tabellenbreite. Paket: `_manual/intermodal-zwischenzeile-upload.json`.

## Nachtrag 26.11.2026: feste Adresse je Relation, Tabelle je Relation

Je Relation „Feste Adresse in der Tabelle“: Absender (Zeile vor der Tabelle, Spalte „Empfänger“) oder Empfänger (Zeile unter der Tabelle, Spalte „Absender“). Die andere Adressseite ist bei „Tabelle“ ausgeblendet und wird nicht verwendet. Jede Relation erhält eine eigene Tabelle. Paket: `_manual/intermodal-feste-seite-upload.json`.
