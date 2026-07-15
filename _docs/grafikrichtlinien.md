# Grafikrichtlinien

Diese Richtlinien gelten projektweit fuer alle neuen und geaenderten UI-Teile.

## Grundsatz

Wenzel WeConnect ist eine Arbeitsanwendung. Oberflaechen sollen ruhig,
scanbar, dicht genug fuer wiederholte Nutzung und fachlich klar sein.

## SOLL-Referenz

Die Seiten `/admin/offers/` und `/admin/leads/edit` sind die aktuellen
SOLL-Referenzen fuer das gewuenschte Admin-Design:

- `/admin/offers/` fuer Uebersichten, Filter, Listen und Tabellen
- `/admin/leads/edit` fuer Detail- und Formulararbeitsflaechen, gegliederte
  Arbeitsschritte, Livesuche und eine kompakte Zusammenfassung

In der Seite `/admin/settings/design-system/`finden sich die definierten Elemente

Die Seite `/admin/settings/design-patterns` ist die interne Musterseite fuer benannte UI-Bereiche. Sie uebersetzt die SOLL-Referenzen in konkrete Elemente wie
Seitenkopf, Toolbar, Buttons, Formulare, Tabs, Filter, Tabellen, Hinweise, Empty-State, Ladezustand, Diagramme, PDF-Elemente und die Public-Hero-Ausnahme.

Jeder Bereich und jedes Element auf dieser Musterseite ist mit einer Namensmarke versehen. Diese Namen sind das gemeinsame Vokabular fuer Review, Umsetzung und Fehlerbeschreibung.

Neue oder migrierte Admin-Bereiche sollen sich daran orientieren:

- kompakter Seitenkopf statt Marketing-Hero
- klare Toolbar mit primaeren Aktionen
- filter-, tabellen- und listenorientierte Informationsdichte
- ruhige Flaechen, saubere Abstaende, gute Scanbarkeit
- Status, Kennzahlen und Aktionen nah an den fachlichen Daten
- keine dekorativen Grafikelemente, die keinen Arbeitsnutzen haben

## PDF-Design

Der Bereich `/admin/settings/design-patterns#bereich-pdf` ist die verbindliche
Musterreferenz fuer PDF-Ausgaben. Das gilt fuer Angebote, Tagespreis-/Spot-PDFs,
Berichte, Auswertungen, Ausschreibungen und Fallback-Ausgaben.

PDFs verwenden dieselbe visuelle Sprache wie die Adminoberflaeche, werden aber
auf A4, Lesbarkeit, Druck und mPDF-/SimplePdf-Stabilitaet optimiert. Abstaende,
Signaturen, Grafiken und Tabellenbreiten werden in PDFs in mm/pt gedacht statt
als Web-Pixel-Layout.

Verbindliche PDF-Elementnamen fuer Review und Umsetzung:

- `pdf.page`
- `pdf.header`
- `pdf.title`
- `pdf.headline-1`
- `pdf.headline-2`
- `pdf.meta`
- `pdf.divider`
- `pdf.section`
- `pdf.section-title`
- `pdf.body-text`
- `pdf.text.standard`
- `pdf.text.small`
- `pdf.text.bold`
- `pdf.label-value`
- `pdf.price`
- `pdf.table`
- `pdf.table.header`
- `pdf.table.numeric`
- `pdf.note`
- `pdf.signature`
- `pdf.footer`

Die SimplePdf-Fallbacks muessen nicht jede optische Feinheit nachbauen, muessen
aber dieselbe Informationshierarchie und dieselben Inhalte beibehalten.

PDF-Typografie und Preisformat:

- Tabellenkopf `pdf.table.header`: 8 pt, fett, uppercase/kompakte Labeloptik,
  heller neutraler Hintergrund, klare Unterlinie.
- Headline 1 `pdf.headline-1`: 20 pt, fett, fuer den Dokumenttitel.
- Headline 2 `pdf.headline-2`: 13 pt, fett, fuer Abschnittstitel.
- Standardtext `pdf.text.standard`: 10 pt, normale Laufweite.
- Kleintext `pdf.text.small`: 8 pt, fuer Metadaten, Fussnoten und Hilfswerte.
- Fetter Text `pdf.text.bold`: 10 pt, Gewicht 700, fuer wichtige Werte.
- Preise `pdf.price`: immer mit Symbol vor dem Betrag, z. B. `€ 000,00`.
  Nicht verwenden: `000,00 EUR`.

## Verbindlich

- Keine dekorativen Hero-Flaechen in Admin-, Tool-, CRM- oder operativen
  Ansichten.
- Keine Gradient-Orbs, Bokeh-Bloecke, Blur-Dekorationen oder rein dekorativen
  Hintergrundgrafiken.
- Keine verschachtelten UI-Cards. Cards nur fuer wiederholte Einheiten,
  Modale oder klar gerahmte Werkzeuge.
- Custom-Cards und Panels mit maximal `8px` Radius, ausser das bestehende
  Designsystem oder eine der SOLL-Referenzen `/admin/offers/` und
  `/admin/leads/edit` definiert die konkrete Komponente anders.
- Keine sichtbaren Texte, die nur erklaeren, wie eine Oberflaeche zu bedienen
  ist. Beschriftungen, Feldlabels, Status, Fehlermeldungen und echte
  Fachinformationen bleiben erlaubt.
- SaaS-/CRM-/Admin-Seiten bleiben utilitaristisch: klare Toolbar, Tabellen,
  Formulare, Tabs, Filter, Status und kompakte Kennzahlen statt
  Marketing-Komposition.
- Icons kommen bevorzugt aus UIkit/Lucide-Quellen, nicht als handgezeichnete
  Einmal-SVGs.
- Text darf bei mobilen und Desktop-Breiten nicht ueberlappen oder aus Buttons,
  Tabs, Karten oder Tabellenzellen herauslaufen.
- Waehrungswerte verwenden im UI bevorzugt das Symbol `€` statt `EUR`, wenn
  ein Symbol fachlich eindeutig genug ist.
- Tabellenzeilen mit Aktionsspalte verwenden das globale Zeilenlink-Muster:
  Gibt es mehrere Optionen, ist `Details` das Ziel fuer die Zeilenflaeche.
  Gibt es nur eine Option, ist diese Option das Ziel. Direkte Klicks auf
  Buttons, Links, Formulare und Eingabefelder bleiben davon ausgenommen.
  Jede verlinkte Zeile muss bei Hover/Mouse-over sichtbar reagieren.
- Detailseiten mit mehreren fachlichen Aktionen verwenden den dunklen
  Fokusbereich `wc-focus-surface` nach dem Muster der Angebotsdetailseite
  `/admin/offers/show/`: Status/Fakten oben, darunter thematisch gruppierte
  Aktionen. Der Seitenkopf bleibt fuer Titel, Kontext und optionales Logo
  reserviert.
- Keine lokalen Sonderloesungen fuer Abstaende, Karten, Tabellen, Typografie
  oder Statusvarianten einfuehren. Wenn zentrale Klassen oder Muster nicht
  ausreichen, muss zuerst geklaert werden, ob die Vorgabe ins globale Design
  uebernommen oder neu definiert wird.

## Pruefung

`tools/graphics-guidelines-check.php` scannt relevante Projektteile auf
Muster, die manuell geprueft oder bereinigt werden muessen.

```bash
php tools/graphics-guidelines-check.php
```

Der Check ersetzt keine visuelle Browser-Pruefung, macht aber die wichtigsten
Risikosignale sichtbar. Treffer im Umfeld der SOLL-Referenzen sind nicht
automatisch falsch; entscheidend ist, ob das Ergebnis visuell den Mustern aus
`/admin/offers/` beziehungsweise `/admin/leads/edit` entspricht oder davon
abweicht.
