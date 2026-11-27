# Adresspool Paket 3 – Systemadressen und Systemansprechpartner im Unternehmen

Stand 23.11.2026: hochgeladen, Migration 532 angewendet (Hashabgleich und lesende DB-Prüfung 23.11.2026); Oberfläche im Zielsystem noch nicht geprüft. Mehrere Dateien wurden gemeinsam mit Paket 2 (Shipping.net) weiterentwickelt, siehe `adresspool-paket-2.md`. Konzept `_docs/adresspool-konzept.md` (Designfreigabe P3-1 bis P3-7, P3-3b). Alle Mandanten.

## Was sich ändert

- **Reiter „Adressen“:** Unter der unveränderten Adresstabelle steht der Block „Systemadressen“. Spalten: Quelle (Translogica, Mandant, TL-Nummer), Adresse, Rolle (Hauptadresse, Niederlassung, Rechnungsadresse, Auftraggeber), Umsatz seit 2022 (nur mit Recht „Umsätze ansehen“), Status und Aktion (nur mit „Kunden bearbeiten“).
- **Reiter „Ansprechpartner“:** Unter der Tabelle steht der Block „Systemansprechpartner“ mit Name/Rollen, Kontakt, Systemadresse, Status und Aktion.
- **Status:**
  - „Übernommen“ (mit Link)
  - „Nicht übernommen“
  - „Geändert“ (in Translogica nach der Verknüpfung)
  - „Weicht ab“ (verknüpfte Adresse oder die TL-Hauptadresse weicht von WeConnect ab)
  - „Entfernt“ (in Translogica nicht mehr geliefert)
- **Reihenfolge:** Hauptadresse zuerst, dann nach Umsatz. Ohne Umsatzrecht wird nach der Zahl der Rechnungen und Aufträge sortiert. Die ersten 10 werden angezeigt, darunter steht „Alle N anzeigen“.
- **Übernehmen:**
  - Öffnet das bestehende Formular „Adresse anlegen“ bzw. „Ansprechpartner anlegen“, vorbefüllt. Erst beim Speichern wird der Eintrag verknüpft.
  - Bei „Geändert“ öffnet es die verknüpfte Niederlassung bzw. den verknüpften Ansprechpartner mit den TL-Werten.
  - Für die Hauptadresse gibt es kein „Übernehmen“ (P3-4).
- **Zuordnen:** Bei allen nicht entfernten Systemadressen, auch bei bereits verknüpften, damit falsche automatische Verknüpfungen korrigiert werden können (Nutzerentscheidung 23.11.2026). Neue Seite `/system/customer-source/assign`. Dort wählt man per Livesuche die Hauptadresse, eine Adresse des Unternehmens oder „Keine Zuordnung“. Die Adresse selbst wird dabei nicht geändert.
- **Automatisch (täglicher Pool-Lauf):**
  - Eine Systemadresse mit der UID des Unternehmens und gleicher Adresse wird mit der Hauptadresse bzw. der eindeutig gleichen Adresse verknüpft. Die Schreibweise wird dabei ausgeglichen wie im VIES-Vergleich.
  - Ein Systemansprechpartner wird verknüpft, wenn seine E-Mail bei genau einem nicht archivierten Ansprechpartner gleich ist (E-Mail oder E-Mail 2).
  - Es wird nur verknüpft; nichts wird geändert oder angelegt.
  - Manuelle Entscheidungen, auch „Keine Zuordnung“, überschreibt der Lauf nicht.
  - Verknüpfungen auf gelöschte Adressen bzw. archivierte Ansprechpartner werden gelöst.

## Technik

- Migration `532_customer_source_links.sql`: Spalten `link_target`, `link_source`, `linked_hash`, `linked_at`, `linked_by` (Adressen) bzw. `link_source`, `linked_hash`, `linked_at`, `linked_by` (Ansprechpartner), dazu Indizes. Nur additiv.
- `App\Services\CustomerSourceLinks`: Anzeige, automatische Verknüpfung, Vorbefüllung, Verknüpfen und Zuordnen. Der Aufruf erfolgt am Ende von `CustomerSourcePool::sync()`, sobald Migration 532 vorhanden ist.
- Sichtbarkeit je Mandant wie bei den TL-Abweichungen: Sysadmin sieht alle Mandanten, sonst gilt der Arbeits- bzw. Bestandsmandant.
- Manuelle Verknüpfungen laufen über die gemeinsame auditierte Verbindung. Die automatischen stehen nicht einzeln im Änderungsprotokoll, sondern als Zähler in `customer_source_pool_runs.counts_json` (`links_auto`, `links_removed`, `contact_links_auto`, `contact_links_removed`).
- Assets: `customer-source-pool.css` und `customer-source-assign.js`, jeweils mit Inhalts-Hash in der URL.

## Upload

Siehe `adresspool-paket-3-upload.json`.
1. Migration 532 einzeln ausführen.
2. Die 17 Dateien hochladen.

Die automatischen Verknüpfungen entstehen beim nächsten Pool-Lauf ab 0:30 Uhr.

Rückweg: `../WeConnect-Sicherungen/20261123-adresspool-paket-3/README.md`.

## Offen

- **Hinweiskarten** „Hauptadresse weicht von Translogica/VIES ab“ folgen mit Paket 4.
- **Prüfgrenzen:**
  - Die vollständige Unternehmensseite wurde im echten Layout nicht lokal geprüft, weil die lokale Webinstallation nicht vorbereitet ist.
  - Das Zielsystem ist nicht geprüft.
  - In der Prüfseite überlagert das Suchsymbol den Anfang des Platzhalters der Livesuche. Ob das auch im echten Layout so ist, ist ungeprüft (gemeinsame Komponente, unverändert).
