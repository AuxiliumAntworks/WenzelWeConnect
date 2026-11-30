# Grafik- und Designregeln

Stand: 2026-09-30

Wenzel WeConnect ist eine Arbeitsanwendung. Oberflächen sollen ruhig, scanbar, dicht genug für wiederholte Nutzung und fachlich klar sein.

Diese Datei fasst die zentralen grafischen und gestalterischen Vorgaben aus `_docs/changelogs.md` und dem bestehenden `_readme/DESIGN_SYSTEM.md` zusammen. Sie ist die einzige verbindliche Grundlage für neue Oberflächen, UI-Anpassungen, PDF-Ausgaben und grafische Detailentscheidungen in WeConnect. Die frühere separate Datei `_docs/grafikrichtlinien.md` wurde am 2026-07-28 hier eingearbeitet und entfernt, um keine zweite Wahrheit für dieselben Regeln zu führen.

## Quellen

- `_docs/changelogs.md`
  - v123, v132-v148: PDF-Layout, Deckblatt, Ansprechpartner, Aufzählungsicons
  - v144, v180, v203, v234-v242: Dashboard, Responsive Design, Navigation, Einstellungsseiten
  - v248-v259, v267-v269, v405-v431: PDF-Destinationen, Firmenkontakt, Frachtmatrix, Laufzeiten
  - v1041, v1347-v1349, v1377-v1378: Farben, öffentliches Formular, globales Design-System, Diagramme
  - v1401-v1405, v1408: Angebotsaktionen, Aktionsfläche, Kontrast
  - v1423, v1426-v1428: Lead-Workflows, Livesuche, Arbeitsoberflächen
  - v1431-v1438: Tagespreis-PDF, mPDF-Regeln, Sticky-Aktionsleisten, Farbsemantik
- `_readme/DESIGN_SYSTEM.md`
- Technische Basis: `public/assets/design-system/wc-design-system.css`, `app/Admin/Ui.php`, `/admin/settings/design-system`

## Grundsatz

Bei jeder Umstellung – einschließlich Mandantenfähigkeit, Migrationen, Refactorings, Sicherheits- und Backendänderungen – bleibt das bestehende Design unverändert. Eine Designänderung ist dabei nur zulässig, wenn sie notwendig ist und der Nutzer sie vor der Umsetzung ausdrücklich genehmigt hat. Technische Notwendigkeit und die Angleichung an das Designsystem ersetzen diese Genehmigung nicht. Vor einer Ausnahme sind Ursache, betroffene Ansichten, konkreter Änderungsumfang und vorgeschlagene Lösung zu erläutern. Layout, Navigation, Beschriftungen, sichtbare Informationen und Bedienabläufe bleiben bis zur genehmigten Änderung erhalten.

Neue Oberflächen werden nicht isoliert gestaltet. Zuerst ist zu prüfen, welche globale Komponente, welches Token oder welche bestehende Seitenstruktur verwendet werden kann.

Verbindliche SOLL-Referenzen fuer Adminoberflaechen:

- `/admin/offers/` fuer Uebersichten, Filter, Listen und Tabellen
- `/admin/leads/edit` fuer Detail- und Formulararbeitsflaechen, gegliederte
  Arbeitsschritte, Livesuche und eine kompakte Zusammenfassung

Die interne Musterseite `/admin/settings/design-patterns` uebersetzt diese
Referenzen in benannte, wiederverwendbare UI-Elemente.

- Neue UI-Komponenten verwenden bevorzugt `wc-*`.
- Bestehende `w-*`- und UIkit-Komponenten bleiben kompatibel. Eine sichtbare Angleichung an das globale Design-System erfolgt nur im Rahmen ausdrücklich beauftragter Oberflächenänderungen; bei Umstellungen gilt der vorstehende Bestandsschutz.
- Neue Inline-Styles, neue Einzel-Hexfarben und seitenlokale Sonderlösungen sind zu vermeiden.
- Bedienoberflächen müssen auch mit langen echten Daten, vielen Einträgen und auf mobilen Geräten funktionieren.
- Farbe darf nie der einzige Statusindikator sein.

## Mandantenumschaltung in Einstellungen

- Mandantenreiter verwenden die gemeinsame Kennzeichnung `wc-tenant-switcher` an der Navigation, kombiniert mit der globalen Tab-Komponente.
- Der aktive Mandant erhält einen hellblauen Hintergrund über `--wc-color-record-highlight` und einen Rand über `--wc-color-record-accent`; die Schrift bleibt dunkel. Diese Markierung bleibt auch beim Hover erhalten.
- Die aktive Auswahl wird zusätzlich mit `aria-current="page"` ausgezeichnet; Tastaturfokus bleibt sichtbar. Inaktive Mandanten verwenden die neutrale Tab-Darstellung.
- Reiter sind bündig mit dem Seiteninhalt und haben den Abstand der globalen Tab-Komponente. Keine lokalen Farbwerte oder grünen Primärbuttons für die Mandantenauswahl.
- Die Regel gilt für Unternehmensvorgaben, Mandantendesign/Musterseiten, Menüstruktur und operative Mandanteneinstellungen.
- Nutzerauftrag 06.10.2026: Mandantenleisten docken beim Scrollen direkt unter der Hauptnavigation an (`wc-tenant-toolbar`). Ihre Höhe folgt der tatsächlichen Navbar, auch mobil. Reiter bleiben horizontal scrollbar; rechts steht bei vorhandener direkter Speicheraktion ein fest erreichbarer Icon-Button (`wc-button--icon`, Lucide Save), mindestens 44 × 44 px, mit `aria-label` und Tooltip „Speichern“.
- Nutzerpräzisierung 06.10.2026: Ist eine Mandantenleiste vorhanden, schließt sie ohne vertikalen Abstand an die vorherige Fläche an. Nur ihre oberen und die unteren Ecken der vorherigen Fläche sind gerade; die äußeren Radien bleiben erhalten. Dies ist die ausdrücklich beauftragte Ausnahme vom allgemeinen Tab-Abstand. Der Anschluss wird auch nach dem Schließen einer vorgeschalteten Meldung aktualisiert.
- Nur vorhandene direkte Speicheraktionen werden über `data-tenant-save` angebunden. Seiten mit vorgeschalteter Vorschau oder ohne seitenweite Speicheraktion erhalten keinen zusätzlichen Speicherbutton. Die bestehenden Buttons, Formulare, Validierungen, Rechte und Bestätigungsschritte bleiben erhalten.

## Grundwerte und Vererbung

- Gemeinsame Vorgaben stehen im ersten Reiter „Grundwert“ vor den Mandanten. Die aktive Auswahl folgt derselben hellblauen Markierung wie die Mandantenreiter.
- Grundwerte werden vererbt, solange ein Mandant keine eigene Vorgabe festgelegt hat. Änderungen wirken auf erbende Mandanten; explizit gespeicherte Mandantenwerte bleiben bestehen, auch wenn sie zufällig dem Grundwert entsprechen.
- Die Oberfläche zeigt die Quelle ausdrücklich mit „Grundwert verwenden“ oder „Eigene Werte“. Bei Vererbung werden die wirksamen Werte angezeigt und die lokalen Eingaben deaktiviert. Ein Wechsel wird erst durch Speichern wirksam.
- „Grundwert verwenden“ stellt die laufende Vererbung wieder her; es ist keine einmalige Kopie. Zusammengehörige kleine Einstellungsgruppen dürfen gemeinsam umgeschaltet werden (z. B. Zahlungsziel/Fakturenlauf), ansonsten ist die Quelle je Einstellung auszuweisen.
- Bereits gespeicherte Geschäftsdaten werden durch eine Grundwertänderung nicht umgeschrieben. Zugangsdaten, Berechtigungen und Nummernkreis-Zähler sind von allgemeiner Vererbung ausgeschlossen.
- Gemeinsame Grundwerte ändern nur ausdrücklich berechtigte Administratoren; bei den Unternehmensvorgaben SYSADMIN. Formularbindung und Versionsprüfung schließen die Version des Grundwerts ein.

## Globale Hilfsicons

- Unterstützende Icon-Aktionen wie Schreibtisch-Plus und kontextbezogene Hilfe verwenden gemeinsam `wc-helper-icon` aus dem globalen Design-System.
- Die Grundfläche verwendet `--wc-helper-icon-background` (bisheriger Hover-Hintergrund `--wc-color-surface-muted`). Bei Hover wird sie über `--wc-helper-icon-background-hover` neutral dunkler; keine fachliche Signalfarbe verwenden.
- Kleine, dezente Symbole, kleine abgerundete Ecken, keine Rahmen oder dauerhaften Schatten. Klickfläche über `--wc-click-target-min`, sichtbarer Tastaturfokus über `--wc-focus-ring`; Textsymbole verwenden `wc-helper-icon__symbol`.
- Jede Aktion braucht einen zugänglichen Namen (`aria-label`) und einen erklärenden Tooltip. Im Seitenkopf stehen Hilfsicons auf Desktop gemeinsam unter vorhandenen Aktionsbuttons. Auf ausdrücklichen Nutzerauftrag vom 01.10.2026 stehen Hilfe und Anheften bis 960 px als kleine 24-px-Iconflächen mit 44-px-Tippzielen rechts oben im festen Seitenkopf; die eigentlichen Aktionen darunter sind kompakt.

## Technische Quellen

- Design-Tokens und globale Komponenten: `public/assets/design-system/wc-design-system.css`
- PHP-Komponenten: `App\Admin\Ui`
- UI-Katalog: `/admin/settings/design-system`
- Markenwerte: `/admin/settings/design`
- Aktionsfarben: `/admin/settings/project-colors`
- Designprüfung: `php tools/design-system-audit.php`

## Marken- und Grafikgrundlagen

### Markenwerte

Primärfarbe, dunkle Farbe, Hintergrund, Textfarbe, Schrift, Logo, Icons und PDF-Grafiken werden zentral verwaltet. Seiten oder Module dürfen diese Werte nicht eigenständig duplizieren.

### Farben

- Wenzel-Grün steht für fachlich positive oder primäre Geschäftsaktionen.
- Dunkle Flächen dienen als visuelle Zentren für wichtige Arbeits- oder Aktionsbereiche.
- Neutrale Verwaltungs- und Navigationszustände sollen nicht grün wirken, damit sie nicht wie Geschäftsentscheidungen erscheinen.
- Statusfarben müssen mit Text, Icon oder Beschriftung kombiniert werden.
- Geänderte Werte in Vorschauen (Nutzerfreigabe 11.11.2026, z. B. neue Preise der Preiserhöhung) verwenden `wc-text--changed` (Token `--wc-color-danger`, fett) und stehen immer unter einer Beschriftung wie „Neu“. Katalog: `/system/settings/design-system#geaenderte-werte`.
- Aktionsfarben:
  - `positive`: annehmen, bestätigen, fachlich abschließen
  - `review`: prüfen, Änderung, Freigabeprozess
  - `negative`: ablehnen, schließen ohne Speichern, löschen
  - `neutral`: keine Entscheidung, sekundäre Aktion

### Diagrammfarben

Diagrammfarben für Umsatz, Deckungsbeitrag und Teamreihen werden zentral als Designwerte gepflegt. Diagramme müssen:

- Tooltips für vollständige Werte besitzen,
- Tastatur- und Pointer-Bedienung unterstützen,
- lange Labels und Legenden lesbar halten,
- mobile horizontale Scrollbereiche berücksichtigen.

## Layout

### Seitenstruktur

- Jede Administrationsseite besitzt genau einen Seiten-Header und genau eine H1.
- Reihenfolge im Header: Kicker, Titel, Untertitel, optionale Hauptaktion.
- Filter, Tabellen, Meldungen und Fachinhalte stehen unter dem Header.
- Rücksprungaktionen wie „Zurück zur Übersicht“ stehen über `page_back_action()` im gemeinsamen Kopfbereich, nicht in fachlichen Aktionsflächen. Bei jeder Seitenbearbeitung vor und nach der Änderung auf Desktop und Mobil prüfen (Nutzerauftrag 07.10.2026); Linkziel, Tooltip, Datenattribute und Navigationsverhalten erhalten. Speicher-/Schließen-Aktionen der Formularleiste bleiben bestehen.
- Mobil stehen die eigentlichen Headeraktionen kompakt unter dem Titel; Hilfe und Anheften sind rechts oben angeordnet (Nutzerentscheidung 01.10.2026).
- Operative Seiten sind ruhig, dicht und scanbar. Keine Marketing-Heroes, keine dekorativen Großflächen ohne funktionalen Zweck; der nachfolgend definierte Standard-Seitenheader mit Wenzel-Motiv ist ausdrücklich zulässig.

### Standard-Seitenheader mit Wenzel-Motiv

Das Headerdesign der Ansprechpartnerübersicht ist das zulässige gemeinsame Standardmuster für Admin-, Tool-, CRM- und operative Seiten:

- Helle, standardmäßig weiße Fläche mit dezenter neutraler Umrandung und dem globalen Flächenradius `--wc-radius-surface`.
- Links stehen ein kleiner, kräftiger Kicker in Großbuchstaben, darunter der dunkle, fette Seitentitel als einzige H1 und anschließend ein ruhiger Untertitel in der zentralen Sekundärtextfarbe. Die Dachzeile benennt den fachlichen Bereich, beispielsweise „Leads“ über „Meine Leads“ oder „Ansprechpartner“ über der Kontaktübersicht. „Admin-Bereich“ ist als Dachzeile grundsätzlich unpassend. Die Zuordnung erfolgt zentral in `App\Admin\PageHeaderContext` anhand des URL-Bereichs; explizite fachliche Dachzeilen (etwa das anbietende Unternehmen) haben Vorrang. „WeConnect“ dient nur als Rückfall für unbekannte Bereiche.
- Rechts liegt das originale Wenzel-Icon als übergroßes, sehr hellgraues Hintergrundmotiv. Es darf an den Headergrenzen beschnitten werden; seine Proportionen und originale Geometrie bleiben erhalten. Markenasset und Farben werden zentral eingebunden, nicht pro Seite nachgezeichnet oder dupliziert.
- Die gemeinsame Headerhöhe beträgt 160 px am Desktop und 220 px bis einschließlich 960 px Ansichtsbreite. Die daraus entstehende freie Fläche ist Teil des Standardmusters und kein Designverstoß.
- Für kurze Einstellungsformulare ist die ausdrücklich aktivierte Variante `wc-page-header--compact` zulässig: inhaltsabhängige Höhe, kompakter Token-Abstand, unveränderte Titel-/Aktionsstruktur. Aktivierung über `page_start(..., compact: true)`; andere Seiten behalten die gemeinsame feste Headerhöhe.
- Lange Titel, Untertitel und optionale Aktionen bleiben ohne Überlagerung erreichbar. Auf ausdrücklichen Nutzerauftrag vom 01.10.2026 gibt es im mobilen Seitenkopf keine interne Scrollfläche: lange Titel werden auf höchstens zwei Zeilen gekürzt, der Volltext ist als Tooltip per Touch und Tastatur zugänglich. Gleiches gilt für überlange Dachzeilen und reine Beschreibungstexte; Status-Badges bleiben sichtbar. Hilfe/Anheften stehen mobil rechts oben, der Rücksprung und weitere Aktionen kompakt darunter. Die feste Höhe von 220 px bleibt erhalten; Desktop behält das bisherige Verhalten.
- Das Motiv bleibt rein dekorativ, ist für assistive Technik ausgeblendet und fängt keine Zeigerereignisse ab. Textkontrast, Fokusmarkierungen und Bedienbarkeit dürfen nicht beeinträchtigt werden.
- Filter und fachliche Inhalte folgen außerhalb des Headers. Das Motiv ist ausschließlich im gemeinsamen Seitenheader zugelassen, nicht als Dekoration weiterer Karten oder Arbeitsflächen.

Dieses Standardmuster ist eine ausdrücklich erlaubte Ausnahme vom Verbot dekorativer Hintergrundgrafiken. Es erlaubt keine zusätzlichen Marketing-Heroes, Verläufe, Orbs, Bokeh- oder Blur-Dekorationen.

### Abstände

- Alle Abstände basieren auf dem globalen 4-px-Raster.
- `--wc-gap-inline` (8 px) verbindet Icon und Text sowie kompakte Aktionen.
- `--wc-gap-field` (12 px) trennt zusammengehörige Felder und kleine Gruppen.
- `--wc-gap-block` (16 px) ist der Standardabstand zwischen gleichrangigen sichtbaren Blöcken.
- `--wc-gap-section` (24 px) trennt größere fachliche Gruppen.
- `--wc-gap-page` (32 px) trennt Hauptbereiche einer Seite.
- Innerhalb eines gemeinsamen Rasters werden horizontal und vertikal dieselben semantischen Abstandswerte verwendet.

### Karten

- Karten dienen für einzelne wiederholte Einheiten, Detailzusammenfassungen, modale Inhalte oder klar abgegrenzte Werkzeuge.
- Keine Karten in Karten.
- Paginierungen stehen als eigenständiger Bereich außerhalb der Filter- und Inhaltskarten; maßgeblich ist das Muster der Leadübersicht im Abschnitt „Paginierung“.
- KPI-Karten benötigen stabile Mindesthöhen und ein Layout, das unterschiedliche Textlängen ausgleicht.
- Sticky Seitenkarten sind sinnvoll für Zusammenfassungen, Status, nächste Schritte und Kontaktkontext.

### Sections

- Sections sind optisch abgegrenzte Inhaltsblöcke, die mit einem eigenen Überschriftenbereich beginnen.
- Die globale Struktur besteht aus `wc-section`, `wc-section__header`, `wc-section__heading` und `wc-section__body`.
- Der Überschriftenbereich enthält eine fachliche Überschrift und optional ein Icon sowie eine kurze Erklärung.
- Sections bündeln zusammengehörige Formularfelder oder Detailinformationen und werden nicht ineinander verschachtelt.
- Wiederholte Einzeldatensätze bleiben Karten; Sections strukturieren größere fachliche Bereiche einer Seite.

### Akkordeons

Verbindlicher globaler Standard ist seit Nutzerfreigabe vom 07.10.2026 die kompakte, leichte Gestaltung der Zusatzleistungen. Sie gilt direkt für alle Inhaltsbereiche mit `wc-accordion`, einschließlich der Ansprechpartnerseite (`/system/settings/contacts`). Das ausführbare Muster steht unter `/system/settings/design-system#akkordeon`.

- Die gemeinsame Komponente `wc-accordion` aus `public/assets/design-system/wc-design-system.css` verwenden. Kopf und Inhalt bilden eine zusammenhängende Fläche mit globalem Rahmen, Radius und Abstand.
- Der hinterlegte Kopf (`wc-accordion__summary`) enthält links ein fachliches Icon (`wc-accordion__icon`), den Titel (`wc-accordion__title`) und rechts ein Chevron (`wc-accordion__chevron`). Eine kurze Erklärung ist optional und wird mit dem Titel in `wc-accordion__heading` zusammengefasst. Icon und Chevron sind dekorativ und erhalten `aria-hidden="true"`.
- Hintergrund, Farben, Abstände, Radius und Fokusdarstellung stammen aus den globalen Tokens. Keine lokalen Ersatzfarben, eigenen Kopfvarianten oder duplizierten Accordion-Styles ergänzen.
- Nutzerauftrag 07.10.2026, Zusatzleistungen und Lagerlogistik: In ausdrücklich sortierbaren Listen wird das führende fachliche Icon zum `wc-accordion__handle` (Button mit 44 × 44 px Klickfläche, zugänglichem Namen und Tooltip). Dies ist die gezielte Ausnahme für ein Bedienelement im Summary; das innere Icon bleibt dekorativ. Titel und Chevron klappen weiterhin auf, der Griff verschiebt ausschließlich innerhalb seiner Liste. Gemeinsame Technik: `public/assets/admin/accordion-sort.js`; Maus-/Pointerbedienung und Tastaturalternative, Abbruch mit Escape. Reihenfolge über den bestehenden Formular-Speicherweg persistieren; Felder, Öffnungszustände und Rechte erhalten. Andere Inhaltsakkordeons werden dadurch nicht automatisch sortierbar.

- Der Inhalt steht in `wc-accordion__body`. Der gesamte Kopf ist anklickbar; natives `details`/`summary` liefert Enter-/Leertastenbedienung und den zugänglichen Öffnungszustand. Das Chevron zeigt den Zustand sichtbar an. Lange Titel müssen auf Mobilgeräten ohne Überlagerung umbrechen können.
- Bestehende Öffnungszustände, Sprungziele, Formularwerte und fachliche Interaktionen erhalten. Bereiche mit Validierungsfehlern oder direktem Sprungziel müssen erreichbar sein und sich öffnen. Eine automatische gegenseitige Schließung oder Änderung der Startzustände ist nicht Teil der Formatierung.
- Neue Strukturen flach halten; vorhandene fachliche Verschachtelungen werden durch eine reine Stilanpassung nicht umgebaut. Vergleiche, die gleichzeitige Sichtbarkeit benötigen, nicht auf getrennte geschlossene Bereiche verteilen.
- Die Vorgabe gilt für Inhaltsakkordeons. `details`-basierte Auswahlelemente wie der Tag-Picker behalten ihre eigene globale Komponente. Deshalb keine pauschalen CSS-Regeln oder automatischen DOM-Umbauten für sämtliche `details`/`summary`-Elemente einführen.
- Nutzerfreigabe 07.10.2026: `wc-accordion` verwendet global Titel mit 16 px/600, neutrale 20-px-Icons ohne Kacheln, keinen Schatten oder Farbstreifen und kompakte Token-Abstände. Benachbarte Akkordeons und `wc-accordion-list` haben 8 px Abstand. Titel und optionale Zusatzinformation stehen auf breiten Ansichten nebeneinander, bis 800 px untereinander; Titel ohne Zusatzinformation nutzen die volle verfügbare Breite. Der gesamte Kopf bleibt mindestens 44 px hoch. Hinterlegter Kopf, Chevron, Inhalt, Fokus und native Bedienung bleiben erhalten. `wc-accordion--compact` ist nicht mehr erforderlich; bestehende Verwendungen bleiben kompatibel, `wc-accordion-list--compact` bleibt Alias der gemeinsamen Liste. Muster: `/system/settings/design-system#akkordeon`.
- Bestehende `wc-accordion`-Komponenten übernehmen die freigegebene globale Gestaltung über das gemeinsame CSS. Abweichende Altkomponenten werden erst bei beauftragten Überarbeitungen strukturell angepasst; keine pauschale Bestandsmigration. Die Übernahme mit Desktop-/Mobilprüfung, Tastatur, Sprungzielen und gegebenenfalls Formularvalidierung absichern.

- Nutzerentscheidung 08.10.2026: In der Angebotsbausteintabelle bleiben „Logistik-Leistungen“ als Tabellenzeilen erhalten und klappen ihre Unterbausteine über einen Aufklapppfeil in der Gruppenzeile auf/zu. Diese ausdrücklich gewählte Ausnahme verwendet statt eines Umbaus auf `wc-accordion` das gemeinsame Hilfsicon-Muster: auf Folgeauftrag vom 08.10.2026 ein dezenter 14-px-Chevron ohne Kachel direkt rechts neben dem Gruppenkennzeichen, mit 44-px-Klickfläche und sichtbarem Tastaturfokus. Der Schalter steht in der Gruppenspalte; Gruppen- und Logistikbausteinnamen beginnen bündig. Der Klappzustand bleibt je Angebot im aktuellen Browser-Tab auch nach einer Bausteinzuordnung erhalten. Gruppenkennzeichen stehen ohne unterschiedliche Einrückung in einer eigenen Tabellenspalte. Bestehende Aktionen, Nummerierung und separat ausgegebene Bedingungen bleiben erhalten.

### Tabellen und Listen

- Stehen innerhalb derselben Fläche Elemente oberhalb einer Tabelle (z. B. Zeitraum-Buttons oder Überschriften), hat der Tabellencontainer oben links und rechts keinen Radius und erhält oben eine Trennlinie (`1px solid var(--wc-color-border)`) wie unter dem grauen Kopfbereich der Leadliste. Ohne vorgelagerte Elemente bleibt die Rundung erhalten und die zusätzliche obere Linie entfällt; die unteren Ecken bleiben unverändert.

- Datensatzmarkierungen (Hover, Tastaturfokus und temporäre Hervorhebung nach Rücksprung/Speichern) verwenden helles Blau über `--wc-color-record-highlight` und `--wc-color-record-accent`. Grün bleibt für fachliche Statusanzeigen und Marken-/Aktionsfarben verfügbar.

- Breite Tabellen sind zu vermeiden, wenn Informationen sinnvoll gruppiert werden können.
- Zusammengehörige Informationen werden in einer Zelle gebündelt, zum Beispiel Name plus E-Mail oder Status plus letzter Login.
- Lange Namen dürfen gemäß der folgenden globalen Regel mit Auslassungszeichen gekürzt werden. Andere lange Inhalte wie Adressen, Rollen und Beträge müssen umbrechen oder in eine kompakte Mehrzeilendarstellung wechseln.
- Leere Tabellen erhalten einen klaren leeren Zustand.
- Mobile Tabellen werden als Karten oder Einspaltenansicht dargestellt, nicht als unbedienbare horizontale Wand.

### Tabellenkopfvarianten und Datensatzmarkierung

Verbindliche Muster: `/admin/settings/design-patterns#bereich-tabellenkopf`.

- `table.header.standard`: neutral hellgrauer Spaltenkopf über `.wc-table` (bestehende UIkit-Tabellen erhalten den gemeinsamen Standard). Spaltenüberschriften verwenden `th scope="col"`.
- `table.header.sortable`: derselbe Kopf mit `.wc-table__sort` für den Sortierlink oder -button. Sortierrichtung durch Pfeil und `aria-sort` am aktiven Spaltenkopf kennzeichnen; bestehende Sortierparameter und Filter beibehalten.
- `table.header.attached`: vorgelagerter Titel-/Metadatenbereich mit `.wc-table-heading` und `.wc-table-heading__title`. Die unmittelbar folgende `.wc-table-wrap` schließt oben ohne Rundung und mit Trennlinie an. Ohne vorgelagerten Bereich bleiben die oberen Ecken rund.
- `table.row.highlight`: hellblaue Hintergrundfarbe `--wc-color-record-highlight` (`#e7f2ff`), ergänzender Randakzent `--wc-color-record-accent` (`#649bd6`). Hover, Tastaturfokus und Hervorhebung nach Speichern/Rücksprung verwenden diese globalen Tokens, auch auf mobilen Tabellenzellen. Keine lokalen Ersatzfarben.
- `.wc-record-highlight` kennzeichnet eine explizit hervorgehobene Tabellenzeile; die Anwendung ergänzt einen verständlichen Text wie „Zuletzt gespeichert“. Die Markierung ist kein fachlicher Erfolgsstatus. Temporäre Rücksprungmarkierungen verwenden das bestehende `:target`-Muster mit Rücksicht auf reduzierte Bewegung.

### Lange Namen und Auslassungszeichen

- In allen Bedienoberflächen dürfen zu lange Personen-, Kontakt-, Firmen-, Unternehmens- und Ortsnamen bei begrenztem Platz mit Auslassungszeichen (`…`) gekürzt werden. Dies gilt global für Tabellen, Listen, Karten, Suchtreffer und kompakte Zusammenfassungen auf Desktop, Tablet und Mobil.
- Eine solche Kürzung ist ausdrücklich richtlinienkonform; ein Zeilenumbruch oder eine Mehrzeilendarstellung ist für diese Namen optional, nicht verpflichtend.
- Die Kürzung erfolgt ausschließlich in der Darstellung, vorzugsweise über die gemeinsame CSS-Ellipsis-Darstellung. Der vollständige Name bleibt in den Daten und für assistive Technik erhalten.
- Der vollständige Name muss zugänglich bleiben, etwa über einen per Maus und Tastatur erreichbaren Tooltip oder eine direkt erreichbare Detailansicht. Auch auf Touch-Geräten muss der vollständige Wert erreichbar sein; ein reiner Hover-Tooltip genügt dafür nicht.
- Auslassungszeichen machen die Kürzung sichtbar. Namen dürfen weder unmarkiert abgeschnitten werden noch benachbarte Inhalte oder Bedienelemente überlagern.
- Die Regel betrifft Namen in Bedienoberflächen. Die Anforderungen an vollständige Namen und saubere Umbrüche in PDF-Ausgaben bleiben bestehen.

### Filter und Suche

- Verbindliche Verlaufsvorlage ist ausschließlich „Aktionsbereich“ auf der Design-Musterseite (`w-offer-action-surface.tone-info`): dunkelblauer 145°-Verlauf (`#111429`, `#171d38` bei 65 %, `#202746`) mit blauem radialem Lichtakzent (`#4da3ff`, 25 %) rechts oben. Kein grüner Auslauf und keine statusabhängigen Hintergrundvarianten.
- Der gemeinsame Token `--wc-surface-action-background` steuert Detail-Aktionsbereiche, Aktionsflächen (`w-actionbar`), Filterbereiche (`wc-filter-surface`), Design-Bereich und Public-Hero-Muster. Statusfarben bleiben auf ihre Statuskennzeichnungen beschränkt.

- Suche und Filter wirken auf den Gesamtbestand; erst danach wird paginiert.
- Treffer, Einträge pro Seite und Seitennavigation stehen in dieser Reihenfolge.
- Livesuchen zeigen strukturierte Trefferkarten mit Zusatzinformationen.
- Trefferlisten müssen mit Tastatur bedienbar sein: Pfeiltasten, Enter, Escape.
- Ausgewählte Datensätze werden als eindeutige Auswahlkarte dargestellt und können direkt entfernt oder geöffnet werden.

### Paginierung

Verbindliches sichtbares Muster: `/admin/settings/design-patterns#bereich-paginierung`. Globale Klassen: `.wc-pagination`, `__meta`, `__size`, `__select`, `__links`, `__link` und `__ellipsis`; bestehende `.w-paginationbar` bleibt kompatibel. Aktuelle Seite mit `aria-current="page"`, nicht verfügbare Buttons mit `disabled`, Seitengrößenauswahl mit zugeordnetem Label und Navigation mit verständlichem `aria-label` auszeichnen.

- Die Leadübersicht („Meine Leads“) ist das verbindliche Referenzmuster: Die Paginierung bildet einen eigenständigen, optisch losgelösten Bereich zwischen Filter-/Aktionsfläche und Liste.
- Sie steht außerhalb der Inhaltskarte und wird weder in den Filterbereich noch in die Tabellen- oder Listenkarten eingebettet. Die Reihenfolge lautet: Filter-/Aktionsfläche, Paginierung, Liste.
- Der Bereich erhält eine eigene helle Fläche mit dezentem Rahmen und Schatten sowie den globalen Rundungen und Innenabständen. Er verwendet keinen dunklen Verlauf.
- Paginierung, Filterbereich und Liste sind links und rechts bündig. Der Abstand zu den benachbarten Bereichen folgt `--wc-gap-block` (16 px).
- Links stehen Trefferbereich und Gesamtzahl, danach „Einträge pro Seite“ mit Auswahl. Rechts folgen „Zurück“, Seitenzahlen und „Weiter“. Die aktive Seite ist dunkel hervorgehoben; nicht verfügbare Aktionen sind sichtbar deaktiviert.
- Wird die Paginierung zusätzlich unter der Liste angezeigt, steht auch diese als eigenständiger Bereich außerhalb der Inhaltskarte. Nachgeladene Suchergebnisse behalten dieselbe Struktur und Gestaltung.
- Auf schmalen Bildschirmen dürfen die Gruppen untereinander umbrechen. Reihenfolge, erreichbare Bedienelemente und sichtbare Fokusmarkierungen bleiben erhalten; horizontaler Seitenüberlauf ist zu vermeiden.

## Navigation und Aktionen

### Navigation

- Hauptnavigation bleibt kompakt und fachlich gruppiert.
- In der mobilen Navbar stehen Logo, Mandantenumschaltung und Hauptmenü-Schalter. Die übrigen Aktionsicons stehen im mobilen Hauptmenü; beim Wechsel zum Desktop kehren dieselben Bedienelemente in die Navbar zurück. Das Logo bleibt innerhalb der verfügbaren Breite, alle Aktionsflächen sind mindestens 44 × 44 px groß. Menüeinträge und Berechtigungen bleiben unverändert; auch die Mandantenauswahl öffnet innerhalb des Viewports.
- Nutzerentscheidung 09.11.2026, verknüpfte Mandantenkonten: Hat das angemeldete Konto verknüpfte Konten anderer Mandanten, ersetzt ein Wechsel-Icon das Mandantenkürzel an derselben Stelle (`wc-tenant-label wc-tenant-jump`, Lucide „Arrow Left Right“ mit dem Kürzel des **Ziel**mandanten, mindestens 44 × 44 px, Tooltip „Zu … wechseln“). Genau ein Ziel ohne weitere Auswahl: Klick springt direkt; sonst bestehende Auswahlliste mit „Verknüpfte Konten“ oben. Ohne Verknüpfung bleibt das bisherige Kürzel unverändert. Details: `_manual/verknuepfte-mandantenkonten.md`.
- Mobile Hauptpunkte verwenden kompakte dunkle Menüzeilen (`wc-mobile-nav`) mit kleinen Icons, dezenter Trennung und eingerückten Unterpunkten. Dashboard, WeMail und Umsätze sind gleichwertige direkte Hauptpunkte. Aufklappbare Navigationsgruppen bleiben native `details`/`summary`; die hellen `wc-accordion`-Inhaltskarten werden hier gemäß der beauftragten Menügestaltung nicht verwendet.
- Die Navbar bleibt auf Desktop und Mobilgeräten am oberen Viewportrand stehen; der Seiteninhalt scrollt darunter durch. Sie behält im normalen Layout ihren Platz, damit der Seitenanfang sichtbar bleibt. Untermenüs öffnen unterhalb der Navbar; mobile Offcanvas-Menüs liegen darüber. Die gemeinsame Umsetzung liegt in `public/assets/admin/navigation-panel.css`.
- Nutzerauftrag 10.10.2026: Beim Herunterscrollen erhält die gemeinsame Navbar eine kompakte Darstellung mit geringerer Höhe, kleinerem Logo und kompakteren Buttons. Ab mehr als 80 px Scrollposition aktivieren; bei Rückkehr auf höchstens 16 px die unveränderte Ausgangsgröße wiederherstellen. Den Platz im Dokument erhalten, damit Seiteninhalt und Scrollposition nicht springen. Untermenüs und angedockte Mandantenleisten folgen der tatsächlichen Navbarhöhe.
- **Ausdrücklich freigegebene Ausnahme für die kompakte Scrollansicht (10.10.2026, Folgeauftrag „Buttons noch kleiner“):** Über 600 px Viewportbreite sind die Aktionsbuttons in der kompakten Navbar mindestens 32 × 32 px groß; Navbarhöhe 40 px, Logo maximal 24 px hoch. Bis einschließlich 600 px dürfen die Klickflächen 28 × 28 px groß sein; Navbarhöhe 36 px, Logo maximal 22 px hoch. Die Ausnahme schafft mehr sichtbare Inhaltsfläche und gilt ausschließlich im Scrollzustand der Navbar. Sie ersetzt die zuvor festgelegten Scrollgrößen 52/40 px und Klickflächen 44/32 px. Am Seitenanfang, in aufgeklappten Menüs und außerhalb dieser Navbar bleiben die bisherigen Mindestgrößen bestehen. Zugängliche Namen, sichtbarer Tastaturfokus, Linkziele, Rechte und Menüeinträge bleiben erhalten. Gemeinsame Umsetzung in `navigation-panel.css` und `navigation-panel.js`; keine seitenlokalen Varianten.
- Administrative Detailpunkte gehören in Einstellungen oder in fachlich passende Unterbereiche.
- Seltene oder administrative Aktionen werden in einen getrennten Verwaltungsbereich oder ein geordnetes Mehr-Menü verschoben.

### Untermenüs: leichtgewichtige Aktion „In neuem Tab öffnen“

- Jeder Navigationslink in einem Untermenü erhält ganz rechts eine separate Icon-Klickfläche mit UIkit `push` und Tooltip **In neuem Tab öffnen**. Der Menütext öffnet im aktuellen Tab, das Icon dasselbe Ziel in einem neuen Tab/Fenster (`target="_blank"`, `rel="noopener"`).
- Das Icon wird **randlos, ohne Schatten und ohne dauerhafte Hintergrundfläche** dargestellt. Keine Umrandung, Trennlinie oder optisch hervorgehobene Button-Kachel; die Aktion bleibt dem Menütext untergeordnet.
- Hover erhält nur eine dezente Hintergrundtönung. Ein sichtbarer Tastatur-Fokusindikator bleibt ausdrücklich erhalten und ist keine dauerhafte Button-Umrandung.
- Die unsichtbare Klickfläche bleibt mindestens 38 × 38 px auf Desktop und 44 × 44 px mobil. Rechtsbündige Ausrichtung, Tooltip und aussagekräftiger zugänglicher Name bleiben erhalten.
- Vertikale Trennlinien zwischen Untermenüspalten reichen bis zur letzten Zeile der längsten Spalte. Die Spalten werden auf gleiche Höhe gestreckt; in einspaltiger Darstellung entfallen vertikale Trennlinien.
- Menüs dürfen für lange Beschriftungen verbreitert werden, müssen aber innerhalb des Viewports bleiben. Diese Vorgabe gilt für Hauptnavigation-Untermenüs, Benutzermenü und mobile Navigation. Abmelden bleibt eine einzelne Aktion.

### Public Hero

- Der Musterbereich „Public Hero“ (`w-public-hero-pattern`) verwendet denselben Verlauf wie die Aktionsfläche über `--wc-surface-action-background`.
- Helle Überschrift und Beschreibung, Kicker und Hauptaktion bleiben auf dem Verlauf lesbar und auf schmalen Bildschirmen ohne Überlagerung erreichbar.

### Design-Bereich

- Der „Design-Bereich“ am Anfang der Design-Musterseite übernimmt denselben dunklen Verlauf wie die Aktionsfläche. Er verwendet `w-actionbar` und damit den gemeinsamen Hintergrundtoken `--wc-surface-action-background`.
- Titel, Beschreibung und Verknüpfungen zu Designwerten, Design-System und Aktionsfarben bleiben auf der dunklen Fläche lesbar. Die Verknüpfungen umbrechen auf schmalen Bildschirmen.

Die Aktionsfläche „Lead im Überblick“ auf `/system/leads/show` verwendet `w-actionbar` mit dem gemeinsamen dunklen Aktionshintergrund und heller Schrift. Sie ist kein Fokusbereich.

### Fokusbereiche

Wichtige Detailseiten dürfen höchstens einen zentralen Fokusbereich für ihre wesentliche fachliche Information verwenden. Die globale Komponente heißt `wc-focus-surface`.

- Der Fokusbereich ist eine helle Inhaltsfläche: Hintergrund über `--wc-color-record-highlight`, Rahmen und verstärkter linker Rand über `--wc-color-record-accent`. Damit verwendet er dasselbe Hellblau wie Datensatzmarkierungen. Keine eigenen Farbwerte, kein Verlauf und kein Flächenschatten.
- Überschrift, Kerninformation, Beschreibung und ergänzende Angaben sind dunkel und gut lesbar. Die Überschrift benennt die konkrete Information, etwa „Enthaltene Leistung“. Farbe ist nur eine zusätzliche Hervorhebung.
- Fachlich notwendige Auswahlfelder stehen direkt bei der Information; helle Eingabeflächen, sichtbarer Tastaturfokus und bestehende Button-Semantik bleiben erhalten.
- Informationen haben Vorrang vor Aktionen. Zugehörige Aktionen dürfen ergänzend sichtbar bleiben; administrative Sonderfunktionen werden separat gruppiert.
- Aktionsflächen und Seitenköpfe behalten ihre eigene Gestaltung. Der Fokusbereich verwendet ausdrücklich nicht `--wc-surface-action-background` und ersetzt weder Seiten-Header noch Filterbereich.
- Keine verschachtelten Karten oder zusätzlichen dunklen Kopfstreifen im Fokusbereich. Bestehende Statuskennzeichnungen behalten ihre Semantik.
- Auf Tablet und Mobil umbrechen Inhalte und Aktionen sauber; wesentliche Informationen bleiben direkt sichtbar.
- Ausnahme (Nutzerentscheidung 26.11.2026): Im Intermodal-Baustein steht die Auswahl „Feste Adresse in der Tabelle“ je Relation als `wc-focus-surface`, auch wenn dadurch mehrere Fokusflächen im Formular stehen. Sie ist nur bei „Ausgabe im PDF: Tabelle“ (Direkt) sichtbar und schließt links und rechts bündig mit dem Rand der Relation ab, ohne Rundung (Nutzerentscheidung 26.11.2026).
- Ebenso schließen im Intermodal-Baustein die Köpfe „Preise“ und „Enthaltene Leistungen“ samt Liste bündig mit der Relation ab, ohne Rundung; die Köpfe tragen links eine 4-px-Linie in `--wc-color-record-accent` (Nutzerentscheidung 26.11.2026) und haben einen hellblauen Hintergrund in `--wc-color-record-highlight` wie die Fokusfläche (Nutzerauftrag 27.11.2026, alle Mandanten). Jede Preiszeile darunter trägt an derselben Stelle eine graue 4-px-Linie über ihre ganze Höhe: weiße Zeilen #c3cad3 (Grau der Zwischenzeilen-Linie), grau hinterlegte Zeilen dunkler in `--wc-color-border-strong` (Nutzeraufträge 28.11.2026, alle Mandanten).

### Button- und Aktionssemantik

Nutzerauftrag 09.10.2026 – Kundenversand in der Angebotsansicht: Bei ausdrücklich gespeicherter Unternehmenspräferenz ist der passende Versandbutton grün (`is-primary`), der alternative Weg orange (`is-alternative`). Die vorhandene gemeinsame `w-offer-action-button`-Komponente und zentrale `--wc-button-alternative-*`-Tokens verwenden. Beide Wege bleiben wählbar; bei fehlender Freigabe bleibt die bisherige gesperrte Darstellung erhalten. Direkt darunter nennt ein Hinweis die im Unternehmensstamm hinterlegte Versandart. Ohne Präferenz unveränderte Bestandsdarstellung und kein Präferenzhinweis. Diese beauftragte Farbsemantik betrifft ausschließlich diese Versandwahl.

- Primäraktionen sind eindeutig hervorgehoben.
- Sekundäraktionen bleiben visuell ruhiger.
- Destruktive Aktionen verwenden eine klare negative Semantik.
- Klickflächen sollen mindestens 44 px hoch/breit sein.
- Jede Bedienkomponente braucht einen sichtbaren Tastaturfokus.

Für Bausteinbearbeitung gilt die etablierte Reihenfolge:

1. Schließen
2. Baustein speichern
3. Speichern und zur Übersicht
4. Speichern und zurück
5. Speichern und weiter
6. Fertig, Speichern und weiter

Nutzerauftrag 08.10.2026: Die sechs Aktionen der Baustein-Speicherleiste verwenden das gemeinsame `wc-button--icon`-Muster und bleiben auf Desktop und Mobil in einer Zeile (gezielte Ausnahme zur allgemeinen mobilen Umbruchregel). Reihenfolge, Aktionsfarben und Speicherverhalten bleiben erhalten. Icons: Schließen, Lucide Save wie in der Mandantenleiste, Übersicht, Pfeil links, Pfeil rechts, Fertig-Haken. Vollständige Aktionsnamen bleiben für Screenreader, Erläuterungen als Tooltip erhalten; Klickflächen mindestens 44 × 44 px. Die Statusauswahl steht am Desktop daneben, bis 700 px darüber.

Nutzerpräzisierung 08.10.2026, alle Angebotsbausteine einschließlich Frachtbearbeitung: In jeder Baustein-Speicherleiste steht „Speichern und zurück“ direkt vor „Speichern und weiter“, mit linkem Pfeil und derselben dunkelblauen Navigationsfarbe. Tooltip: „Speichert mit aktuellem Status und öffnet den vorigen Baustein“. Alle sechs Iconaktionen bleiben mit 44 × 44 px in einer Zeile. Der ungespeicherte Rücksprung bleibt separat im gemeinsamen Seitenkopf.

Nutzerauftrag 12.11.2026 (PDF-Icon): In beiden Baustein-Speicherleisten steht „Speichern und PDF öffnen“ (Icon `file-pdf`, neutral hell mit Rahmen) ganz links vor „Bearbeitungsstatus“; bis 700 px rechts neben der Status-Auswahl. Die Iconleiste rechts bleibt unverändert. Die Aktion speichert wie „Baustein speichern“ und öffnet danach das Angebots-PDF im benannten Tab. Umsetzung: `App\Views\OfferSaveDockPdfAction`, Details `_manual/bausteinleiste-pdf.md`.

Farbsemantik der Bausteinbearbeitung:

- Rot: Schließen ohne Speichern
- Blau: aktuellen Baustein speichern
- Orange: speichern und zur Übersicht wechseln
- Dunkelblau: speichern und vorigen beziehungsweise nächsten Baustein öffnen
- Wenzel-Grün: Baustein fachlich abschließen, speichern und weiter

### Links in E-Mails

- In HTML-E-Mails werden alle Links als verständlich beschriftete Buttons im bestehenden gemeinsamen Mailstil dargestellt. E-Mail-Adressen dürfen normale Textlinks (`mailto:`) bleiben.
- Das vorhandene Mail-Buttonmuster und die zentralen Mailfarben verwenden; Linkziele und fachliche Bedingungen unverändert erhalten. Buttons müssen auf Desktop und Mobilgeräten lesbar und bedienbar bleiben.
- Reine Textfassungen enthalten weiterhin lesbare URLs, da sie keine Buttons darstellen können.
- Die globale Vorgabe vom 01.10.2026 betrifft ausschließlich E-Mails, nicht die Linkdarstellung in der Weboberfläche.

## Formulare

- Für beauftragte Formularüberarbeitungen gelten zusätzlich die verbindlichen Abnahmekriterien in `AGENTS.md`, Abschnitt „Verbindliche Abnahme von Formularen und ausgelieferten Oberflächen“: kompakte Zweispaltigkeit, fluchtende Feldpaare, geprüfte Auswahlzustände, Inhaltsversionierung von Assets und Prüfung des tatsächlich ausgelieferten Stands.

- Zusammengehörige Felder verwenden `wc-form-grid` mit `wc-field`. Labels, Eingaben und optionale Hilfetexte teilen sich je Zeile die Rasterhöhen (Subgrid), damit mehrzeilige Beschriftungen Eingaben nicht gegeneinander verschieben. Standard: zwei Spalten ab 800 px, darunter eine Spalte; `wc-form-grid__quarter`, `wc-form-grid__third`, `wc-form-grid__wide` und `wc-form-grid__full` bilden Viertel-, Drittel-, Zweidrittel- und volle Breite (Viertelbreite: Nutzerentscheidung 25.11.2026, erstmals für Länge/Breite/Palettenhöhe/Zusatz Palettenhöhe in den Matrix-Grunddaten). Nicht editierbare Werte verwenden `wc-field__value` und dürfen mehrzeilig umbrechen.
- Bausteinbearbeitung: gemeinsame Sections für Position und Textbereiche, separate Akkordeons für Vorlagen/Texthilfen/Einstellungen. Intermodal (Nutzerfreigabe 05.11.2026) gliedert sich in die Section „Angebotsvariante“ (Direkt/Neutral für den ganzen Baustein) und die Section „Komplettladung-Daten“ mit einem `wc-accordion` je Relation (Nutzerentscheidung 05.11.2026: Kopf „Relation N“ mit Kurzinfo Terminalpaar · Lademittel · Preisanzahl; gespeicherte Relationen eingeklappt, neue aufgeklappt; „Relation entfernen“ unten im Inhalt; kompakte Zeilen über Container-Queries, Absender/Empfänger nebeneinander nur im Intermodal-Baustein): Terminalpaar und vice versa, Vor-/Nachlauf (nur Direkt), Lademittel/Anzahl, Beladung/Beschreibung/Regellaufzeit, Preise (Fixplatz × Zustand), Fixplätze Mo–Fr (nur bei Fixplatz-Preis), ADR, enthaltene Leistungen, Ladungssicherung und Besonderheiten (Editor.js mit Variablen). Tabellen als `wc-table--responsive`; keine Karte und kein Transportdiagramm. Keine äußere Formular-Karte um diese Sections. Die Speicherleiste behält Aktionsreihenfolge und Farbsemantik, verwendet jedoch eine deckende Fläche ohne Unschärfe.
- Baustein „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026) folgt dem Intermodal-Muster. Die Section „Transporte“ hat ein `wc-accordion` je Transport mit Kopf „Transport N“ und der Kurzinfo „Ort Ladestelle → Ort Entladestelle · Betrag“; gespeicherte Transporte sind eingeklappt, neue aufgeklappt. Lade- und Entladestelle stehen ab 1001 px nebeneinander (Nutzerauftrag 26.11.2026, kompakt), mobil untereinander, je mit kleiner Überschrift ohne Kopfzeile: „Adresse übernehmen“ (gemeinsame Firmenauswahl, ohne Hinweistext), Standortname, Straße, dann PLZ 3 | Ort 5 | Land 4. Danach Daten und Genehmigungsdauer je Drittel, Transportgut als Editor in voller Breite, Anzahl, Gewicht und Maße je Viertel, Preisbezeichnung, Betrag und Zusatz je Drittel, Hinweis als Editor. Listenpunkte wie die Zusatzleistungen (Nutzerauftrag 26.11.2026): je Punkt ein eingeklapptes `wc-accordion` mit `wc-accordion__handle` (accordion-sort.js). Ausdrücklich gewählte Ausnahme: zusätzlich der Haken „Im PDF“/„Standard“ als 44-px-Spalte im Kopf (Griff | Haken | Titel | Chevron). Im Inhalt: Bezeichnung 8 | Aufpreis 2 | Einheit 2, darunter Text als Editor, „Punkt entfernen“ unten. Die Katalogseite in den Einstellungen nutzt denselben Listenbaustein. Details: `_manual/projekt-sondertransporte.md`.
- Formulare werden in klare Arbeitsschritte gegliedert, wenn der Prozess mehr als eine fachliche Entscheidung enthält.
- Direkte visuelle Auswahlkarten sind einem schwer erfassbaren Dropdown vorzuziehen, wenn die Anzahl der Optionen überschaubar ist.
- Eingabeflächen, Abstände und Gruppen müssen konsistent bleiben.
- Eingabefelder, Auswahllisten und Textareas verwenden im gemeinsamen Grundstil einen weißen Hintergrund über `--wc-color-surface`, damit sie auch auf grauen Formularflächen klar erkennbar sind. Deaktivierte Felder und Fehlerzustände behalten ihre eigene Kennzeichnung.
- Inline-Validierung muss verständlich und in der Nähe des betroffenen Feldes erscheinen.
- **Globaler Pflichtfeldfehler (20.10.2026):** Fehlende erforderliche Angaben am sichtbaren Eingabefeld rot umranden und direkt dort erläutern. Auf derselben Formularseite bleiben, Eingaben erhalten, erforderlichenfalls den Bereich öffnen und zum ersten fehlerhaften Feld in Formularreihenfolge scrollen sowie den Fokus setzen. Bei Livesuchen das sichtbare Suchfeld statt des versteckten Wertes verwenden. Nach gültiger Korrektur die Kennzeichnung entfernen. Gemeinsames Muster: `aria-invalid="true"`, verknüpfte Meldung über `aria-describedby` und `--wc-color-danger`; der rote Rand bleibt auch beim Fokus erhalten. Serverseitig erneut prüfen; keine zusätzliche fachliche Pflicht aus der Darstellungsregel ableiten. Umsetzung und Abnahmeumfang: `_manual/fracht-import-pflichtfelder.md`.
- Optionale Zusatzdaten können einklappbar sein, dürfen den Hauptprozess aber nicht verdecken.

### Länderauswahl: gemeinsames Öffnungsverhalten

- Ergänzung 19.10.2026: Dynamisch aus Formularvorlagen eingefügte Länderfelder müssen vor ihrer ersten Bedienung den vollständigen fachlich zulässigen Katalog erhalten. Die Initialisierung der Suchoberfläche allein genügt nicht. Regressionen über die tatsächlichen Hinzufügen-/Kopieraktionen mit Suche, Auswahl und erneutem Anzeigen prüfen; bestehende Felder und deren Werte dabei erhalten. Nachweis: `_manual/spot-zusatzadressen-laender.md`.

- Nutzerauftrag 19.10.2026: `public/assets/admin/country-select.js` und die bestehende `w-country-combobox` verwenden. Ein Klick öffnet eine geschlossene Liste auch bei bereits fokussiertem Suchfeld, nach Auswahl sowie nach Escape. Schneller erneuter Fokus hebt einen ausstehenden Schließvorgang auf; tatsächliches Verlassen schließt weiterhin wie bisher.
- Öffnen und Schließen ändern keinen gespeicherten Länderwert. Suchfunktion, Tastaturauswahl, deaktivierte Optionen, Pflichtprüfung und bestehende `input`-/`change`-Ereignisse erhalten. Dieselbe Regel gilt für dynamisch ergänzte Felder und alle Seiten mit dieser Komponente; abweichende Feldnamen über `data-country-select="1"` kennzeichnen.
- Skript einmal über das gemeinsame Layout mit Inhaltsversion einbinden. Keine zusätzlichen unversionierten Seiten-Skripte oder kopierte Öffnungslogik. Beim ersten Klick nicht durch Fokus plus Klick doppelt rendern; keine zusätzliche Serverabfrage für den vorhandenen Katalog auslösen.
- Regression auf Desktop und Mobil: Wiederöffnen nach Auswahl/Escape, schneller Fokuswechsel, Maus/Touch/Tastatur, dynamische Felder, lange Bezeichnungen und unveränderte Fachwerte. Bestehende Gestaltung erhalten. Details und Abnahmegrenzen: `_manual/laenderauswahl-klick.md`.

### Textarea-Felder: Editor und Variablenauswahl

- Nutzerentscheidung 14.10.2026: Auch das strukturierte Feld „Staffel-Zeilen“ der Treibstoffzuschläge darf für den Tabellenimport mit Vorschau und Übernahme ein reines Einfügefeld ohne Texteditor und Variablenauswahl bleiben (wie LVS/SVS). Ausschließlich dieser Importbereich; Einleit-/Ausleittext und andere Textfelder behalten ihre Editoren. Siehe `_manual/treibstoff-excelimport.md`.

- Nutzerentscheidung 08.10.2026: Das vorhandene Feld „Staffel-Zeilen“ in der LVS-/SVS-Angebotsbausteinbearbeitung bleibt für den Excel-Import ein reines Tabellen-Einfügefeld ohne Texteditor und Variablenauswahl. Gilt ausschließlich für dieses strukturierte Importfeld; Einleit-/Ausleittext und andere Textarea-Felder bleiben von der Ausnahme unberührt.

- Jedes Textarea-Formularfeld ist mit einem Editor und einer Variablenauswahl umzusetzen. Diese globale Vorgabe gilt für neue und bestehende Felder.
- Vor der jeweiligen Umsetzung den Nutzer fragen, welcher Editor verwendet werden soll. Keine eigenmächtige Editorwahl; eine bereits ausdrücklich getroffene Entscheidung für den betroffenen Umfang bleibt gültig.
- Nutzerentscheidung 12.11.2026 – Quelltextansicht: Jedes bearbeitbare Editor.js-Feld hat rechts in der gemeinsamen Editorleiste (`.w-editor-variable-toolbar`, neben „{ } Variablen“) einen neutralen Umschalter „</>“ (32 px sichtbar, 44 px Klickfläche, `aria-pressed`). Die Quelltextansicht zeigt bearbeitbares HTML in Monospace mit Hinweis zu den übernommenen Formaten; „Variablen“ ist dort deaktiviert. Gespeichert bleibt Editor.js-JSON. Felder ohne Variablen erhalten dafür dieselbe Leiste; schreibgeschützte Editoren keinen Umschalter. Gilt nur für Editor.js – Jodit-Editoren und der alte Mail-Editor sind nicht umfasst. Umsetzung zentral in `editorjs-init.js`, keine seitenlokalen Kopien. Details: `_manual/editor-quelltextansicht.md`.
- Die Regeldefinition vom 02.10.2026 beauftragt für sich allein keinen pauschalen Umbau bestehender Formulare. Bei der jeweiligen Umsetzung Inhalte, Berechtigungen und fachliche Abläufe erhalten und die verbindliche Formular- und Layoutprüfung aus `AGENTS.md` durchführen.

## Status, Badges und Hinweise

- Allgemeine Zustände verwenden zentrale Badge-Komponenten.
- Aktions-Badges enthalten immer Icon und Verb.
- Status-Badges müssen ausreichend Kontrast haben, insbesondere auf dunklen Aktionsflächen.
- Toasts bestätigen kurzfristige Benutzeraktionen; dauerhafte Hinweise bleiben als Alert im Inhalt.
- **Angebotsprüfung (Nutzerfreigabe 10.11.2026):** Ampelkopf mit Status-Badge und Zählern (`wc-badge`), darunter eine weiße Liste: zuerst „Blockierende Punkte“ (immer vollständig), dann „Hinweise“ (ab dem vierten über „N weitere Hinweise anzeigen“ eingeklappt). Titel und Texte ungekürzt, Aktion rechts ohne Umbruch, mobil in voller Breite darunter; 44-px-Klickflächen. Teilansicht `app/Views/offers/validation-panel.php`, Stile `.w-validation-panel*` in `admin-pro.css`, Test `tests/offer_validation_panel_browser_test.js`.
- UIkit-Hinweisfelder (`uk-alert` und die Varianten `primary`, `success`, `warning`, `danger`) erhalten global 16 px Innenabstand auf allen Seiten über `--w-alert-padding` in `admin-pro.css`, auch ohne UIkit-JavaScript-Initialisierung und auf Mobilgeräten.
- Toasts:
  - maximal vier gleichzeitig,
  - unten rechts,
  - mobil mit seitlichem Sicherheitsabstand,
  - Pause bei Hover und Tastaturfokus,
  - `danger` mit `role="alert"`, sonst `role="status"`.

## Arbeitsoberflächen

Moderne Detailseiten sind fokussierte Arbeitsoberflächen statt langer Datensammlungen.

- Wichtige Aktionen, Kontakte, Status und nächste Schritte müssen ohne langes Scrollen erreichbar sein.
- Primäraktion ist direkt erreichbar.
- Sekundäre Funktionen werden geordnet, nicht gleichwertig verstreut.
- Chronologien sind kompakt, suchbar und mit Ergebnis-/Wiedervorlage-Badges versehen.
- Kontaktkontext wird sticky oder klar seitlich zusammengefasst.
- Registerkarten strukturieren längere Detailseiten in fachliche Bereiche.

## Responsive Regeln

- Alle Verwaltungsseiten müssen für Desktop, Tablet und Mobil entworfen werden.
- Aktionsleisten wechseln von mehreren Spalten auf kleinere Spaltenanzahl und mobil auf eine Spalte.
- Tabellen, Karten, Filter und Buttonleisten dürfen keine horizontalen Überlagerungen erzeugen.
- Text darf Bedienelemente nicht sprengen; lange Wörter und Werte müssen umbrechen oder verkleinert werden. Namen dürfen alternativ gemäß der globalen Regel mit Auslassungszeichen gekürzt werden.
- Mobile Ansichten brauchen dieselbe fachliche Reihenfolge wie Desktop, nur vertikal sortiert.
- Angebotslisten (Nutzerauftrag 04.11.2026): `/system/offers` und der Kunden-Tab „Angebote & Ausschreibungen“ nutzen denselben Baustein `app/Views/offers/list-table.php` und sind inhaltlich gleich; im Kunden-Tab entfällt nur der Kundenname (Spalte „Projekt / Angebot“, mobile Kartenüberschrift = Projekt | Titel). Wird eine mobile Angebotskarte schmal (Innenbreite ≤ 300 px, z. B. im Kunden-Tab), stehen „Vom“/„Bis“ untereinander statt mit Verbindungslinie (Container-Abfrage `wc-offer-card` in `mobile-entity-lists.css`).

## PDF- und Grafikregeln

### Geltungsbereich von Vorlagenänderungen

Nutzerauftrag 13.10.2026: Vor jeder PDF-/Bausteinlayoutänderung ausdrücklich fragen, ob sie auch andere PDF-Vorlagen betrifft. Betroffene Vorlagen und Umfang nennen; gemeinsame Renderer nicht ohne diese Entscheidung vorlagenübergreifend ändern. Bereits erteilte konkrete Entscheidungen gelten weiter. Jahresofferte und Tagespreisofferte starten beide mit dem bisherigen Layout; Unterschiede werden anschließend je Vorlage festgelegt. Alle Bausteine sind in beiden Vorlagen zulässig.

### Allgemein

- Die PDF-Musterreferenz liegt auf `/admin/settings/design-patterns#bereich-pdf`.
- Neue oder geaenderte PDF-Ausgaben werden gegen diese Musterseite und die dort
  benannten PDF-Elemente geprueft.
- PDF-Ausgaben folgen denselben fachlichen Strukturen wie die Adminansicht, sind aber auf Lesbarkeit und mPDF-Stabilität optimiert.
- Layoutwerte in PDFs bevorzugt in Millimeter definieren, nicht in Pixel.
- mPDF und SimplePdf-Fallback müssen bei zentralen Ausgaben fachlich konsistent bleiben.
- PDF-Inhalte dürfen nicht durch starre Tabellen oder unteilbare Container mehrseitige Inhalte blockieren.

### PDF-Elementnamen

Diese Namen sind das gemeinsame Vokabular fuer PDF-Review, Umsetzung und
Fehlerbeschreibung:

- `pdf.page`: A4-Seite mit Seitenrand, Hintergrund und Grundtypografie
- `pdf.header`: Kopfbereich mit Logo/Absender und optionaler Dokumentnummer
- `pdf.title`: Haupttitel des Dokuments
- `pdf.headline-1`: Headline 1, 20 pt, fett
- `pdf.headline-2`: Headline 2, 13 pt, fett
- `pdf.meta`: kompakter Metadatenblock, zum Beispiel Kunde, Datum, Nummer
- `pdf.divider`: fachliche Trennlinie, bevorzugt in der Primaerfarbe
- Nutzerauftrag 15.10.2026: Präzisierung für Jahresofferte und Tagespreisofferte ausdrücklich bestätigt: Hauptüberschriften (1., 2. usw.) ohne Linie; „Trennlinie 02 – Baustein“ nur unter den untergeordneten Logistik-/Kontaktbausteinüberschriften (1.1, 1.2, 2.3 usw.) verwenden. Farbe/Stärke zentral unter Design & PDF → Linienarten, Zuordnung je PDF-Vorlage wartbar. Eingefrorene frühere PDF-Stände erhalten ihre ursprüngliche Darstellung. Die Kundendatenlinie 01 bleibt separat zugeordnet.
- `pdf.section`: inhaltlicher Abschnitt
- `pdf.section-title`: Abschnittsueberschrift
- `pdf.body-text`: normaler Fliesstext
- `pdf.text.standard`: Standardtext, 10 pt
- `pdf.text.small`: Kleintext, 8 pt
- `pdf.text.bold`: fetter Text, 10 pt, Gewicht 700
- `pdf.label-value`: kompakte Label-Wert-Darstellung
- `pdf.price`: Preisformat mit Waehrungssymbol vor dem Betrag
- `pdf.table`: umbrechbare Datentabelle
- `pdf.table.header`: Tabellenkopf, 8 pt, fett, uppercase/kompakte Labeloptik,
  neutral heller Hintergrund, klare Unterlinie
- `pdf.table.numeric`: rechtsbuendiger Zahlen- oder Waehrungswert
- Nutzerauftrag 09.10.2026: Die letzte Preis-/Tarifspalte in PDFs einschließlich Überschrift rechtsbündig ausrichten; Aufschläge, Prämien und Texttarife wie „auf Anfrage“ eingeschlossen. Bereits rechtsbündige weitere Preisfelder erhalten. In strukturierten Tabellen erfolgt die Markierung in `offers/blocks/table-pdf.php` über die Preis-/Tarifüberschrift und `pdf-table-numeric`; eigenständige Hinweiszeilen bleiben erhalten.
- Nutzerauftrag 26.11.2026: In der PDF-Tabelle der Zusatzleistungen und Zuschläge (`app/Views/offers/service-options/pdf.php`) steht die Spalte „Leistung“ links bündig mit dem Textrand und „Aufpreis / Hinweis“ rechts bündig, ohne äußeren Innenabstand. Das gilt für Kopf, Trennlinie, Folgezeilen und Staffeln, in allen Vorlagen und für alle Mandanten; Weitere Laufzeiten sind rechts ebenfalls bündig.
- `pdf.note`: fachlicher Hinweis
- `pdf.signature`: Signaturbereich mit getrenntem Bild/Text
- `pdf.footer`: Fussbereich mit Seitenzahl und optionalen Pflichtangaben

Preise in PDFs werden als `€ 000,00` ausgegeben. Die Schreibweise
`000,00 EUR` ist in neuen oder geaenderten PDF-Ausgaben nicht zu verwenden.

Alle PDF-Renderer sollen diese Struktur fachlich abbilden. Der SimplePdf-
Fallback darf reduzierter aussehen, darf aber keine Hierarchie, Werte oder
Hinweise verlieren.

### Deckblatt und Ansprechpartner

- Deckblatt enthält Titelbereich, Trennlinie und Informationsblock in klarer Reihenfolge.
- Zwischen Titelblock, grüner Linie und Detailblock gelten explizite 10-mm-Abstände.
- Ansprechpartner werden neutral dargestellt; Rollenbegriffe wie Innendienst oder Außendienst werden nicht als sichtbare Labels ausgegeben.
- Unterschriftsbilder gehören nicht in die Ansprechpartnerstruktur des Deckblatts.

### Signaturgrafiken

- Signaturgrafik und Signaturtext sind getrennt zu behandeln.
- Die Höhe der Signaturgrafik wird in Millimeter gepflegt.
- Offset und Ausrichtung dürfen die tatsächliche Grafikgröße nicht verändern.
- PDF-Signaturen müssen in mPDF größenstabil bleiben.

### Listenicons

- Ungeordnete Editor.js-Listen verwenden das zentral hinterlegte Design-Icon.
- Die PDF-Icongröße wird über `pdf_list_icon_size_mm` gesteuert.
- Sicherheitsbereich: 1,0 mm bis 12,0 mm.
- Icons dürfen nicht verzerrt werden: Höhe ist führend, Breite wird proportional berechnet.
- SimplePdf-Fallback bleibt textbasiert, wenn Bildicons nicht gerendert werden können.

### Tabellen und Seitenumbrüche

- Nutzerauftrag 09.10.2026: Der Zeilenabstand der Treibstoffzuschläge ist das globale wiederverwendbare PDF-Muster `pdf.table.rows.compact`: Datenzellen haben oben und unten jeweils 0,7 mm Innenabstand. Zentrale Definition: `table.data.data-rows-compact td` in `app/Views/offers/pdf/styles.php`; Auswahl über `OfferBlockEditorRegistry::hasCompactPdfRows()`. Mehrkosten verwenden dasselbe Muster in beiden PDF-Ausgabewegen, einschließlich älterer Bausteinzuordnungen und getrennter Kopf-/Inhaltstabellen. Schrift, Spalten, horizontale Abstände und Tabellenkopf bleiben erhalten. Vorhandene kompakte SVS-/LVS-, Längen- und Lade-/Entladetabellen bleiben angebunden. Weitere Tabellen nur bei ausdrücklichem Auftrag umstellen.

- Große Tabellen und Relationslisten müssen frei umbrechbar bleiben.
- `page-break-inside: avoid` nur gezielt einsetzen, nicht um große Tabellen- oder Modulbereiche.
- Keine unteilbaren Wrapper um komplette mehrseitige Logistik- oder Tagespreisbausteine.
- LTL-/FTL-Positionstabellen dürfen regulär auf die nächste Seite umbrechen.
- mPDF-kritische Kombinationen vermeiden:
  - dynamische `colspan`-Konstruktionen am Seitenende,
  - mehrfach verschachtelte Tabellen mit Border-Collapse,
  - automatisches Skalieren großer Tabellen,
  - `autosize` auf großen Positionstabellen.
- Kleine Kopf- und Metatabellen dürfen gesondert optimiert werden.

### Fracht, Destinationen und Laufzeiten

- Destinationen werden nicht als breite Tabelle ausgegeben, sondern als kompakte Blöcke für Abholung und Lieferung.
- Lange Firmen und Adressen umbrechen sauber.
- Merkmale wie Rampe, Stapler oder Ladebordwand werden als kompakte Werteübersicht dargestellt.
- PLZ- und Zonenwerte in Matrizen sind rechtsbündig und numerisch sinnvoll sortiert.
- Laufzeiten und Zusatzleistungen sollen im PDF kompakt, aber lesbar bleiben.
- Nutzerauftrag 08.10.2026, gewählte Laufzeit im Angebots-PDF: Laufzeitname mit größerer Schrift und schmalem Akzent in der bestehenden PDF-Markenfarbe, Laufzeitangabe direkt darunter; Beschreibung vollständig erhalten. Zugehörige Detailblöcke im vorhandenen Dreispaltenraster mit kleinerer Labelhierarchie, gleichmäßigen Abständen und neutraler Trennlinie. Gemeinsame PDF-Styles und Staffel-View nutzen; lange Inhalte umbrechbar lassen. Zusatzleistungen und weitere Laufzeiten außerhalb dieses Bausteins bleiben unverändert.

## Barrierearmut und Bedienbarkeit

- Alle interaktiven Elemente brauchen sichtbaren Fokus.
- Mindestens 44 px Klickfläche für wichtige Bedienkomponenten.
- Freigegebene Navbar-Ausnahme gemäß „Navigation“: im kompakten Scrollzustand 32 × 32 px über 600 px und 28 × 28 px bis 600 px. Keine allgemeine Verkleinerung anderer Bedienelemente.
- Diagrammknoten, Trefferlisten und Live-Komponenten müssen per Tastatur bedienbar sein.
- Tooltips und ARIA-Beschriftungen müssen vollständige Werte liefern.
- Kontrast auf dunklen Flächen ist gesondert zu prüfen.
- Farbe wird immer durch Text, Icon, Position oder Statuslabel ergänzt.

## Implementierungsregeln

- Für jede Bearbeitung einer neuen oder bestehenden Oberfläche gilt der verpflichtende Ablauf in `AGENTS.md`, Abschnitt „Verbindliche Layoutprüfung bei jeder Oberflächenbearbeitung“: Richtlinien und gemeinsame Muster vorab prüfen, Abweichungen von sich aus benennen, Konflikte oder zusätzliche Änderungsumfänge vor der Umsetzung klären und das Ergebnis auf Desktop und Mobilgeräten prüfen. Das gilt auch für kleine Layoutkorrekturen; ein Nutzerhinweis ist keine Voraussetzung.
- Vor neuen Styles globale Tokens und Komponenten prüfen.
- Neue UI-Komponenten im UI-Katalog dokumentieren.
- Keine neuen Inline-Styles.
- Keine neuen direkten Hex-Farben außerhalb der Token-Datei.
- Keine neuen individuellen Button-, Feld-, Checkbox-, Badge- oder Statusvarianten ohne Design-System-Erweiterung.
- Cache-Busting der betroffenen CSS-/JS-Assets bei sichtbaren Designänderungen erhöhen.
- Bei PDF-Änderungen mPDF- und Fallback-Verhalten prüfen.
- Bei Layoutänderungen reale lange Inhalte, mobile Breiten und leere Zustände testen.
- Keine dekorativen Hero-Flächen in Admin-, Tool-, CRM- oder operativen Ansichten. Zulässig sind der oben definierte Standard-Seitenheader mit Wenzel-Motiv und der Public-Hero-Bereich (`w-public-hero` / `public-hero`); daraus folgt keine Freigabe weiterer dekorativer Großflächen.
- Keine Gradient-Orbs, Bokeh-Blöcke, Blur-Dekorationen (`blur(...)` auf `filter`/`backdrop-filter`) oder sonstige rein dekorative Hintergrundgrafiken; ausgenommen ist das oben definierte Wenzel-Motiv im gemeinsamen Seitenheader.
- Custom-Cards und -Panels verwenden maximal `8px` Radius, außer das bestehende Designsystem oder eine der SOLL-Referenzen `/admin/offers/` und `/admin/leads/edit` definiert die konkrete Komponente anders.
- Icons kommen bevorzugt aus UIkit-/Lucide-Quellen, nicht als handgezeichnete Einmal-SVGs.
- Keine sichtbaren Texte, die nur erklären, wie eine Oberfläche zu bedienen ist. Beschriftungen, Feldlabels, Status, Fehlermeldungen und echte Fachinformationen bleiben erlaubt.
- Text darf bei mobilen und Desktop-Breiten nicht überlappen oder aus Buttons, Tabs, Karten oder Tabellenzellen herauslaufen.
- Tabellenzeilen mit Aktionsspalte verwenden das globale Zeilenlink-Muster (`public/assets/admin/row-link.js`): Gibt es mehrere Optionen, ist `Details` das Ziel der Zeilenfläche; gibt es nur eine Option, ist diese Option das Ziel. Direkte Klicks auf Buttons, Links, Formulare und Eingabefelder bleiben davon ausgenommen. Jede verlinkte Zeile muss bei Hover/Mouse-over sichtbar reagieren.
- Keine lokalen Sonderlösungen für Abstände, Karten, Tabellen, Typografie oder Statusvarianten einführen. Wenn zentrale Klassen oder Muster nicht ausreichen, muss zuerst geklärt werden, ob die Vorgabe ins globale Design übernommen oder neu definiert wird.
- Als technischer Prüfpunkt läuft `php tools/graphics-guidelines-check.php`; er scannt `app/Admin`, `app/Views`, `public/admin` und die Admin-Assets auf Hero-, Gradient-, Blur-, Orb-/Bokeh- und Radius-Muster. Der Check ersetzt keine visuelle Browser-Prüfung, macht aber die wichtigsten Risikosignale sichtbar.

## Prüfcheckliste

- Nutzt die Änderung zentrale Tokens oder bestehende Komponenten?
- Gibt es genau einen Seiten-Header und eine klare Titelhierarchie?
- Steht die Rücksprungaktion genau einmal im gemeinsamen Kopfbereich, auf Desktop und Mobil, mit unverändertem Ziel und Verhalten?
- Sind Haupt-, Neben- und Verwaltungsaktionen eindeutig getrennt?
- Sind Status und Aktionsfarben semantisch korrekt?
- Funktioniert die Oberfläche mobil ohne Überlagerung?
- Bleiben lange Namen lesbar oder werden sie erkennbar mit Auslassungszeichen gekürzt und vollständig zugänglich gehalten? Bleiben Adressen, Rollen, Beträge und Labels lesbar?
- Haben Buttons und interaktive Elemente sichtbaren Fokus und ausreichende Klickfläche?
- Steht die Paginierung entsprechend der Leadübersicht als eigener heller Bereich außerhalb von Filter- und Inhaltskarten, mit bündigen Kanten und einheitlichen Abständen?
- Sind leere Zustände vorhanden?
- Ist die PDF-Ausgabe stabil umbrechbar?
- Wurde bei sichtbaren Assetänderungen das Cache-Busting bedacht?
- Entspricht der Seitenheader dem Standardmuster mit zentralem Wenzel-Motiv, korrekter Höhe und zugänglichen Inhalten?
- Fehlen dekorative Hero-/Gradient-/Orb-/Blur-Elemente außerhalb der dokumentierten Ausnahmen für Standard-Seitenheader und Public-Hero? Die Header-Ausnahme gilt nur für das Wenzel-Motiv.
- Halten Custom-Cards/-Panels die 8-px-Radiusgrenze ein?
- Stammen neue Icons aus UIkit/Lucide statt aus Einmal-SVGs?
- Nutzen verlinkte Tabellenzeilen das globale Zeilenlink-Muster (`Details` bzw. einzige Option, Hover-Feedback)?


### Intermodal-Relationen im Angebots-PDF

Nutzerentscheidung 05.11.2026: Karte und Transportdiagramm entfallen im Intermodal-Baustein generell, auch bei neu erzeugten PDFs bestehender Angebote; versendete und archivierte PDFs bleiben unverändert. Gilt nur für Angebote mit Intermodal-Bausteinen, unabhängig von der PDF-Vorlage (Jahres- oder Tagespreisofferte).

Jede Relation hat links eine senkrechte Linie in der Primärfarbe (je Teilblock gesetzt) und beginnt mit einem kompakten Kopf („Relation 01“, Startterminal → bzw. bei vice versa ⇄ Zielterminal) ohne dicke Akzentlinie (Nutzerentscheidung 05.11.2026, ebenso bei Tagespreis-Relationen und -Touren), Richtungssymbol vergrößert; nur dieser Kopf bleibt zusammen. „Anzahl × Lademittel“ steht vorne in jeder Preiszeile; bei Neutral entfallen Beladungsart und B2B/B2C. Bei Direkt folgen Abholung/Zustellung wie bei Tagespreisen. Danach Anzahl/Lademittel/Beladungsart mit Beschreibung, Regellaufzeit, ADR-Text und Leistungsmerkmalen, die Preistabelle „Preisvariante | Preis“ (`pdf.table.numeric`, ADR je Relation wahlweise als Zuschlagszeile oder Endpreis inkl. ADR, kein Gesamtpreis), Fixplätze je Werktag (nur bei Fixplatz-Preis), enthaltene Leistungen sowie Ladungssicherung und Besonderheiten mit aufgelösten Variablen. Alle Tabellen sind umbrechbar; Renderer: `App\Views\IntermodalRelationPdfRenderer` (Wenzel- und Mandantenweg gemeinsam).

Seitenumbruch je Relation (Nutzerentscheidung 10.11.2026, alle PDF-Vorlagen): Auswahl wie im SPOT-Baustein – „Kein Umbruch“ (Standard), „Vor der Relation“, „Nach der Relation“, „Vor und nach der Relation“; benachbarte Umbrüche werden nur einmal gesetzt, eine Relation auf neuer Seite beginnt mit dem Abstand der ersten Relation. Im Editor steht das Feld „Seitenumbruch im PDF“ in Drittelbreite oben im Relationsinhalt vor dem Terminalpaar. Die Linie unter den Tabellenköpfen „Preisvariante | Preis“ und „Fixplätze je Werktag“ ist mittelgrau `#c3cad3` (Nutzerentscheidung 10.11.2026) und als HR-Zeile im Tabellenkopf umgesetzt, weil mPDF `simpleTables` in beiden PDF-Wegen Zellrahmen ignoriert.

PDF-Schalter je Relation (Nutzerentscheidungen 10.11.2026, alle PDF-Vorlagen): „Fixplatz im PDF“ steht als `wc-check` rechts in der Titelzeile „Preise“ (`table.header.attached`, auf allen Geräten, weil der Spaltenkopf mobil ausgeblendet ist), Standard ein. Seit 26.11.2026 steht daneben „Lademitteltausch im PDF“ (Standard ein). Die Preispositionen sind seit 26.11.2026 Formularkarten im Standardraster `wc-form-grid`/`wc-field` mit sichtbaren Labels (ab 1001 px: Gewicht 2 | Fixplatz 2 | Zustand 2 | Lademitteltausch 3 | Preis 3, Empfänger 4 | PLZ 2 | Ort 3 | Land 3, Mengen je 3 | Entfernen 3; darunter Standardspalten). Hover/Fokus markieren die ganze Position mit `--wc-color-record-highlight`. Preis und Mengen werden beim Verlassen deutsch formatiert. Beide Schalter liegen in einem gemeinsamen `wc-actions`-Container: auf dem Desktop rechts auf Titelhöhe, mobil untereinander unter dem Titel (Nutzerentscheidung 26.11.2026). Ausgeschaltet entfallen die Spalte „Fixplatz“ und die Tabelle „Fixplätze je Werktag“. „Merkmale im PDF“ steht als `wc-check` in einer eigenen Zeile unter ADR/B2C/Aviso/Lademitteltausch. Ausgeschaltet entfällt die Zeile „Merkmale“, bei Neutral ist der Schalter standardmäßig aus.

Intermodal-Zuschläge (Nutzerentscheidung 05.11.2026): In der Zuschlagstabelle des Bausteins „Zusatzleistungen/Zuschläge“ bleibt der Satz in der Zeile des Zuschlags; bei „je Relation berechnen“ folgen direkt darunter Zeilen „Relation 01: Start → Ziel · Preisvariante“ in Beschreibungsschrift mit Betrag in der Preisspalte (`pdf.table.numeric`), Trennlinie erst nach der letzten Zeile. Im Formular steht die Auswahl „Berechnung“ als vierte Spalte neben Parameter, Aufpreis und Mindestwert (nur in Leistungsgruppen Intermodal).

Die Pflege der LKW-/Lok-Symbole (Design → PDF-Ausgabe → Intermodal-Icons), Streckenabschnitte, Bahnverbindungen, Kartendienste und die Terminal-Adresssuche sind seit 05.11.2026 aus der Oberfläche entfernt; Einstellungen → Intermodal enthält nur noch Firmensperre und „Enthaltene Leistungen“.
