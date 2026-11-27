# Wenzel-Umschaltung Kunden

Stand 26.11.2026:
- Die 4 Dateien und Migration 562 sind hochgeladen; die Migration ist ausgeführt (per Hash und lesender DB-Abfrage geprüft).
- Rechte wie entschieden: Die Gegenprobe zeigt nur das bewusst ausgelassene `customers.delete`. Benutzer 19 ist Administrator, die 2 Karten gehören Wenzel.
- Freigeschaltet am 26.11.2026 durch den Nutzer (Protokoll 21–23, Begründung „Start“): 17:19 „Kunden“, 17:20 „Leads“, 17:20 „Umsätze“.
- „Leads“ war nicht Teil dieses Pakets. Live haben alle Leads eine Mandanten-ID; die Wenzel-Rollen haben Leads-Stufe 3 (Lesender Zugriff 2). Für die Lead-Liste gab es keinen gesonderten Vorher/Nachher-Vergleich; den Leads-Reiter der Kundenseite hat der Vergleich abgedeckt.
- Nach der Freischaltung lesend geprüft:
  - Bereiche, Kundenrichtlinie, Leads und Umsätze sind eingeschaltet.
  - Die Kundendaten sind in beiden Speicherorten gleich (0 abweichend).
  - 13 Benutzer haben die Umsatz-Leserechte.
- Die Oberfläche hat der Agent nicht selbst angesehen; eine Sichtprüfung durch den Nutzer steht aus.

## Entscheidungen

Bestandsaufnahme und Begründungen: `_docs/mandantenfaehigkeit/wenzel-umschaltung-vorbereitung-2026-11-26.md`.

- **W1:** Kein Wenzel-Benutzer verliert Rechte; die Rollenrechte werden ergänzt. Ausnahme: `action.customers.delete` wird bewusst nicht ergänzt. Im Mandantenweg löschen nur Administratoren Ansprechpartner und Adressen.
- **W2:** Benutzer 19 erhält „Administrator“; die beiden anderen abweichenden Benutzer bleiben unverändert.
- **W4:** Erst Kunden, Angebote folgen in einem eigenen Paket.
- **W5:** Der Formularhinweis „Kunde und Mandantenbeziehung …“ erscheint auch für Wenzel.
- **W6:** „Umsätze“ wird gemeinsam mit „Kunden“ freigeschaltet.
- **W7:** Die 2 Adresskarten ohne Mandant gehören Wenzel.

## Inhalt

- `TenantAreaReleases`: „Kunden“ ist für den Bestandsmandanten freigebbar; „Angebote“ bleibt gesperrt.
- `TenantLegacyCustomerMirror::reverse()`: Schreibt der Mandantenweg Werte des Bestandsmandanten (Kundenformular, Zuständigkeit), werden dieselben Felder in derselben Transaktion nach `customers` übernommen. Der bestehende Spiegel lief nur in die andere Richtung. Ohne diese Ergänzung würden die rund 30 Leser der Altspalten (u. a. der bisherige Angebotsweg) veralten, und Bestandsschreiber könnten neuere Werte überschreiben. Zahlungsfelder bleiben ausgenommen.
- Migration 562: Rollenrechte (W1), Benutzer 19 (W2), Altkarten (W7).

## Live-Voraussetzungen (lesend geprüft, 26.11.2026)

- Mandantenwerte der Bestandskunden: 0 abweichend.
- Zahlungsrollout aktiv.
- Grundausstattung nach den Zählregeln vollständig.
- Angebote, Ausschreibungen, Leads und Kundendokumente haben überall eine Mandanten-ID. Ohne Mandanten-ID sind nur die 2 Karten (W7) und die Newsletter-Kampagnen (über die Newsletter-Bindung Wenzel zugeordnet).

## Ablauf

1. Die 4 Code-Dateien hochladen. Ohne Freischaltung ändert sich für Wenzel nichts.
2. Migration 562 einzeln ausführen.
3. „Mandantenfreigaben“ → Wenzel → „Kunden“ freischalten (Sysadmin, Begründung).
4. Danach „Umsätze“ freischalten.
5. Prüfung des Live-Stands durch den Agenten.

**Rückweg:** Die Bereiche auf derselben Seite wieder sperren. Wenzel nutzt dann den bisherigen Weg; die Daten sind in beiden Speicherorten gleich. Sicherung: `../WeConnect-Sicherungen/20261126-wenzel-umschaltung-kunden/` (Dateien und die betroffenen Datensätze).

## Lokal geprüft

- **Vorher/Nachher der Wenzel-Kundenseiten** (Liste, Detail mit allen Reitern, Bearbeiten, Neuanlage, Ansprechpartner, Adressen; Desktop und Mobil): gleich bis auf den Hinweis (W5), den Umsatz-Reiter (W6) und Datensätze ohne Mandanten-ID (live nur W7).
- **Migration 562:** zweimal ausgeführt, gleiches Ergebnis. Rechte nur ergänzt, `customers.delete` nicht gesetzt, andere Mandanten unberührt.
- **Rückrichtung:** MariaDB-Test (Kopie, Zahlungsfelder ausgenommen, Vorwärtsspiegel behält neue Werte, andere Mandanten nie, Transaktion nötig). Dazu ein Browserdurchlauf: Wenzel speichert die Zuständigkeit im Mandantenweg, die Werte stehen danach in beiden Speicherorten.
- **Nicht geprüft:**
  - Die Freischaltung selbst über die Oberfläche (lokale Grundausstattung synthetisch unvollständig).
  - Die Rechte einzelner echter Wenzel-Benutzer im Browser (lokal nur Sysadmin); belegt über die Rechteberechnung.
