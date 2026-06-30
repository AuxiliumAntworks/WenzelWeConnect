# v1161 Intermodaler Logistik-Baustein

- Neuer Bausteintyp `intermodal_route` / `intermodal.delivery`.
- Neue Einstellung `Intermodal-Umschlagplätze` unter Einstellungen → Bausteine & Preise.
- Umschlagplätze werden zentral als Stammdaten gepflegt:
  - Name/Code
  - Richtung LKW → Schiene, Schiene → LKW oder beide
  - Adresse
  - Land DE/AT/PL/RS
  - optionale Koordinaten für Kartenposition
- Im Baustein werden vier Stationen geführt:
  1. Ladestelle
  2. Verladung LKW → Schiene
  3. Verladung Schiene → LKW
  4. Abladeort
- PDF-Ausgabe mit Kartenbild, nummerierten Markern und farblicher Trennung:
  - Straße grün
  - Schiene dunkel/gestrichelt
- Umschlagplätze werden aus den Einstellungen ausgewählt und beim Speichern als Angebotskopie im Baustein gesichert.
