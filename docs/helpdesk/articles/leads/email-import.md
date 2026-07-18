---
slug: leads/email-import
title: E-Mail in einen Lead übernehmen
summary: Outlook-Nachricht samt Inhalt und Anhängen einem bestehenden oder neuen Lead zuordnen.
category: Leads
keywords:
  - E-Mail einlesen
  - Outlook Mail importieren
  - Anhänge
  - Lead aus Mail
related:
  - leads/mail-accounts
  - leads/detail-activities
verified_build: v1444
verified_at: 2026-07-17
---
# E-Mail in einen Lead übernehmen

![Live-Ansicht: E-Mail in einen Lead übernehmen](helpdesk:live-lead-detail-muster.png)

## Bedienreferenz

### Auf dieser Seite

- Die Postfachansicht liest Nachrichten aus verbundenen Microsoft-Konten und Shared Mailboxes.
- Nachrichtensuche und Ordnerauswahl ändern nur die angezeigte Mailmenge.
- Beim Import können Mailtext und Anhänge einem neuen oder bestehenden Lead zugeordnet werden.

### Funktionen und Schaltflächen

- **Aktualisieren** lädt die Mailansicht neu.
- **Importieren** übernimmt die gewählte Nachricht nach Prüfung der Zuordnung.
- **Mit Anhängen** übernimmt zusätzlich ausgewählte Dateien.

### Filter und Auswahlmöglichkeiten

- Konto, Postfach und Ordner bestimmen die Datenquelle.
- Suche berücksichtigt Absender, Betreff und Inhalt; **nur mit Anhängen** grenzt auf Nachrichten mit Dateien ein.
- Datums- oder Statusfilter wirken gemeinsam mit der Textsuche.

### Querverweise

- [Mailkonten konfigurieren](/admin/help/article?slug=leads%2Fmail-accounts)
- [Lead erfassen](/admin/help/article?slug=leads%2Fcreate-edit)
- [Aktivitäten dokumentieren](/admin/help/article?slug=leads%2Fdetail-activities)


## Postfach auswählen

1. Öffnen Sie **Leads → E-Mail einlesen**.
2. Wählen Sie verbundenes Konto, Postfach und Ordner.
3. Suchen Sie nach Absender, Betreff oder Inhalt.
4. Optional filtern Sie auf Nachrichten mit Anhängen.

## Import durchführen

1. Öffnen Sie die gewünschte Nachricht.
2. Wählen Sie einen bestehenden Lead oder legen Sie einen neuen Lead an.
3. Entscheiden Sie, ob nur die Mail oder zusätzlich die Anhänge übernommen werden.
4. Prüfen Sie Kunde, Ansprechpartner und Betreff.
5. Starten Sie den Import.

## Ergebnis

Die E-Mail erscheint im Lead-Verlauf. Übernommene Anhänge werden im Dokumentbereich gespeichert. Etwaige Teilfehler werden als Warnung angezeigt.

## Typische Fehler

- **Postfach nicht verfügbar:** Microsoft-Verbindung unter den Mailkonten erneuern.
- **Mail nicht ausgewählt:** Nachricht erneut öffnen.
- **Anhang fehlt:** Importmodus und Warnmeldung prüfen.
