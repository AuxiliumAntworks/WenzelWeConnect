# Changelog v1337 – Kundenakt mit globalem Registerkarten-Design

## Kundenakt

- Die Kundendetailseite `/admin/customers/show` wurde auf ein Registerkarten-Design umgestellt.
- Registerkarten:
  - Übersicht
  - Leads
  - Angebote
  - Ansprechpartner
  - Adressen
  - UID
  - Beziehungen
  - Routen
- Mengenanzeigen in den Registerkarten zeigen die vorhandenen Datensätze je Bereich.
- Die aktive Registerkarte wird im URL-Hash geführt und kann direkt verlinkt werden.
- Bestehende Sprungziele wie `#vat-check-log`, `#customer-routes` und `#customer-leads-activities` öffnen automatisch die passende Registerkarte.
- Tastaturbedienung mit Pfeiltasten, Pos1 und Ende wurde ergänzt.
- Mobil ist die Registerkartennavigation horizontal scrollbar.

## Angebote im Kundenakt

- Die neuesten bis zu 100 aktiven Angebote des Unternehmens werden in einer eigenen Registerkarte angezeigt; die Gesamtzahl bleibt in der Registerkarte sichtbar und die vollständige Liste ist direkt verlinkt.
- Angezeigt werden Angebotsnummer, Titel/Projekt, Angebotsdatum, Gültigkeit, Status und letzte Änderung.
- Livesuche und Statusfilter arbeiten ohne Neuladen.
- Direkte Aktionen zum Öffnen und Bearbeiten des Angebots sind vorhanden.
- Ausgeblendete Angebote aus dem Papierkorb werden nicht angezeigt.

## Ansprechpartner und Adressen

- Ansprechpartner und Adressen wurden in eigene Registerkarten getrennt.
- Telefonnummern und E-Mail-Adressen der Ansprechpartner sind direkt verlinkt.
- Adresstyp, Standardkennzeichnung und vollständige Anschrift werden strukturiert dargestellt.

## Globale Designsteuerung

Unter **Einstellungen → Design & PDF → Registerkarten** stehen neue globale Optionen zur Verfügung:

- Stil:
  - Modern / segmentiert
  - Linie / reduziert
  - Karten / hervorgehoben
- Ausrichtung:
  - Links, natürliche Breite
  - Über die gesamte Breite verteilt
- Größe:
  - Standard
  - Kompakt

Die Einstellungen werden zentral über `design_settings` geladen und gelten für wiederverwendbare Registerkartenbereiche im Backend.

## Technik

- Neue Designschlüssel:
  - `tab_design_style`
  - `tab_design_alignment`
  - `tab_design_size`
- Migration: `_database/migrations/159_global_tab_design.sql`
- Globales Registerkarten-CSS in `public/assets/admin/admin-pro.css`.
- Cache-Version der Admin-CSS auf `v=1337` erhöht.
