# Grafikrichtlinien

Diese Richtlinien gelten projektweit fuer alle neuen und geaenderten UI-Teile.

## Grundsatz

Wenzel WeConnect ist eine Arbeitsanwendung. Oberflaechen sollen ruhig,
scanbar, dicht genug fuer wiederholte Nutzung und fachlich klar sein.

## SOLL-Referenz

Die Seite `/admin/offers/` ist die aktuelle Referenz fuer das gewuenschte
Admin-Design.

Die Seite `/admin/settings/design-patterns` ist die interne Musterseite fuer
benannte UI-Bereiche. Sie uebersetzt die SOLL-Referenz in konkrete Elemente wie
Seitenkopf, Toolbar, Buttons, Formulare, Tabs, Filter, Tabellen, Hinweise,
Empty-State, Ladezustand und die Public-Hero-Ausnahme.

Jeder Bereich und jedes Element auf dieser Musterseite ist mit einer
Namensmarke versehen. Diese Namen sind das gemeinsame Vokabular fuer Review,
Umsetzung und Fehlerbeschreibung.

Neue oder migrierte Admin-Bereiche sollen sich daran orientieren:

- kompakter Seitenkopf statt Marketing-Hero
- klare Toolbar mit primaeren Aktionen
- filter-, tabellen- und listenorientierte Informationsdichte
- ruhige Flaechen, saubere Abstaende, gute Scanbarkeit
- Status, Kennzahlen und Aktionen nah an den fachlichen Daten
- keine dekorativen Grafikelemente, die keinen Arbeitsnutzen haben

## Verbindlich

- Keine dekorativen Hero-Flaechen in Admin-, Tool-, CRM- oder operativen
  Ansichten.
- Keine Gradient-Orbs, Bokeh-Bloecke, Blur-Dekorationen oder rein dekorativen
  Hintergrundgrafiken.
- Keine verschachtelten UI-Cards. Cards nur fuer wiederholte Einheiten,
  Modale oder klar gerahmte Werkzeuge.
- Custom-Cards und Panels mit maximal `8px` Radius, ausser das bestehende
  Designsystem oder die SOLL-Referenz `/admin/offers/` definiert die konkrete
  Komponente anders.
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

## Pruefung

`tools/graphics-guidelines-check.php` scannt relevante Projektteile auf
Muster, die manuell geprueft oder bereinigt werden muessen.

```bash
php tools/graphics-guidelines-check.php
```

Der Check ersetzt keine visuelle Browser-Pruefung, macht aber die wichtigsten
Risikosignale sichtbar. Treffer im Umfeld der SOLL-Referenz sind nicht
automatisch falsch; entscheidend ist, ob das Ergebnis visuell dem
`/admin/offers/`-Muster entspricht oder davon abweicht.
