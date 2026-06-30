# v420 – Angebot/Frachtkosten: Schritt 3 Grunddaten bearbeiten und als neue Stammmatrix speichern

## Bereich
- `/admin/offers/freight/`
- Schritt 3: Kundenspezifische Matrix bearbeiten

## Änderungen
- In Schritt 3 wurde ein eigener Bereich **Grunddaten dieser Matrix** ergänzt.
- Bearbeitbare Grunddaten:
  - Matrixname
  - Land
  - Zonenmodell
  - Lademittel / Lademittel-Bezeichnung
  - Gewicht von/bis kg
  - Geltungsbereich
  - Gültigkeit von/bis
  - Beschreibung
- Neuer Button: **Grunddaten nur im Angebot aktualisieren**
  - aktualisiert die Angebots-Frachtzeilen (`route_label`, `from_text`, `note`)
  - überschreibt keine allgemeine Stammmatrix
- Neuer Button: **Als neue allgemeine Matrix speichern**
  - legt aus der aktuellen kundenspezifischen Matrix eine neue Stammmatrix an
  - bestehende Stammmatrixen werden nicht überschrieben
  - Preise aus der Angebotsmatrix werden in die neue Stammmatrix übernommen
  - Angebotszeilen werden anschließend auf die neue Matrix referenziert

## Sicherheitslogik
- Bestehende Stammmatrix wird nicht unbeabsichtigt verändert.
- Die Funktion erzeugt eine neue Matrix-ID und verknüpft die Angebotsmatrix danach sauber mit dieser neuen Matrix.
