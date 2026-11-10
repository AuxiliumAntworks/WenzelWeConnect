# Angebotsprüfung: neue Gestaltung (10.11.2026)

## Auftrag und Freigabe

Nutzerauftrag 10.11.2026: Angebotsprüfung optisch professioneller, vor allem bei vielen Punkten. Gestaltung am 10.11.2026 anhand der Screenshots freigegeben.

## Umsetzung

- Teilansicht `app/Views/offers/validation-panel.php` (aus `show.php` ausgelagert; `show.php` bindet sie ein). Gilt für Wenzel- und Mandantenpfad.
- Kopf: Ampelfläche (rot/gelb/grün) mit Titel, Zusammenfassung, Status-Badge „Rot · Versand blockieren“ usw. und Zählern „N blockierend“/„N Hinweise“ (zentrale `wc-badge`). Grün: nur Kopf mit Status.
- Liste: weiße Fläche, Gruppe „Blockierende Punkte“ (immer vollständig), danach „Hinweise“ (ab dem vierten über „N weitere Hinweise anzeigen“ eingeklappt, per Tastatur bedienbar). Je Punkt Icon, vollständiger Titel und Text, Aktion rechts ohne Umbruch; mobil (≤ 780 px) Aktion in voller Breite darunter. Klickflächen 44 px.
- Entfallen: Einzel-Badge „Rot/Gelb“ je Zeile (ersetzt durch Gruppe, Icon und Farbstreifen), Kürzung von Titeln/Texten.
- Unverändert: Prüflogik, Texte der Prüfpunkte, Aktionsziele und -beschriftungen, Baustein-hinzufügen-Formulare inkl. CSRF, Mandantenfreigabe-Sperre, Bearbeitungsrecht, Sprungziel `#validation`.
- Stile `.w-validation-panel*` am Ende von `admin-pro.css`, nur Design-Tokens. Versionierung über Dateiinhalt/mtime (Layout), kein manueller Versionssprung nötig.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/offer_validation_panel_browser_test.js` (rendert die echte Teilansicht mit synthetischen Daten): Desktop 1280 px und Mobil 390 px; ein Punkt, nur Hinweis (ohne Ansprechpartner), grün, 9 Punkte; Reihenfolge, Zähler, Einklappen per Tastatur, keine gekürzten Texte, keine umbrechenden Buttons, keine Überbreite, 44-px-Ziele, Aktionsposition, Formulare/CSRF, gesperrte Aktion, ohne Bearbeitungsrecht keine Aktionen. Ergebnis: bestanden. Nachweise: `nachweise/angebotspruefung-gestaltung-20261110/`.
- Angebotsansicht-Tests, Guard, `composer check`, `tools/graphics-guidelines-check.php`, `tools/design-system-audit.php`: Ergebnis identisch zum Basisstand (`monolith_growth_guard_test` und `offer_multiple_dispatchers_test` bereits im Basisstand rot, Ausgabe gleich).

## Offen

- Nicht geprüft: Darstellung innerhalb der vollständigen echten Angebotsseite (nur Teilansicht mit gemeinsamem CSS). Nach dem Upload eine Angebotsansicht mit roten und gelben Punkten bei normalem Neuladen auf Desktop und Mobil kontrollieren.
- Komponente nicht im Designsystem-Katalog `/system/settings/design-system` aufgenommen (gesondert abstimmen).
