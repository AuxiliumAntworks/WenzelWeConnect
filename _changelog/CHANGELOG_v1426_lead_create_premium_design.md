# v1426 – Lead-Erfassung Premium-Redesign

## Neuer Aufbau
- Die Lead-Anlage und Lead-Bearbeitung wurden vollständig als dreistufiger Workflow aufgebaut:
  1. Kunde und Ansprechpartner
  2. Aktivität
  3. Zeit, Status und nächster Schritt
- Dunkler WeLead-Kopfbereich mit direkten Aktionen zur Lead-Liste und zum Kalender.
- Visuelle Fortschrittsanzeige mit automatisch erkannten erledigten Schritten.
- Ruhige Kartenstruktur, größere Eingabeflächen, konsistente Abstände und vollständig responsive Darstellung.

## Unternehmen und Ansprechpartner mit Livesuche
- Unternehmen werden über Firmenname, Kundennummer, Straße, PLZ, Ort und Land durchsucht.
- Ansprechpartner werden über Name, E-Mail, Funktion, Telefon und Unternehmen durchsucht.
- Treffer erscheinen als strukturierte Karten mit Initialen und Zusatzinformationen.
- Auswahl eines Ansprechpartners setzt das zugehörige Unternehmen automatisch.
- Bereits gewählte Datensätze werden als eindeutige Auswahlkarte angezeigt und können direkt entfernt werden.
- Tastaturbedienung der Trefferlisten mit Pfeiltasten, Enter und Escape.

## Weitere Verbesserungen
- Leadarten werden als direkte Auswahlkarten mit Icon und Kurzbeschreibung dargestellt.
- Sticky Zusammenfassung mit Unternehmen, Ansprechpartner, Leadart, Verantwortlichem, Status und Beginn.
- Live berechnete Vollständigkeitsanzeige.
- Terminort und Microsoft Teams werden nur bei Leadart „Termin“ eingeblendet.
- Wiedervorlage wird statusabhängig geführt.
- Teilnehmer und Dokumente befinden sich in einem optionalen, einklappbaren Bereich.
- Verständliche Inline-Validierung für Unternehmen und Betreff.

## Technik
- Bestehende Feldnamen, Speicherung, Outlook-Synchronisierung, Teilnehmerlogik, Dokumentenupload und Berechtigungen bleiben unverändert.
- Ansprechpartner-Abfrage wurde schema-tolerant um Funktion, Telefon und Mobiltelefon erweitert.
- Keine Datenbankmigration erforderlich.
