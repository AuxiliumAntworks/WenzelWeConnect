# v1399 – Tagespreis-Mehrfachadressen, Angebotssperre und PDF-Originalarchiv

## Frachtkosten Tagespreis / Schnell-Preisanfragen
- Stückgut, LTL und FTL unterstützen pro Relation beliebig viele Absender-/Abholstellen und Empfänger-/Zustellstellen.
- Je Adresse: Bezeichnung/Firma, Straße, Land, PLZ und Ort.
- Adressen können direkt hinzugefügt und entfernt werden.
- Schnell-/Spot-Preisanfragen speichern, bearbeiten, übertragen und versenden die Mehrfachadressen.
- Beim Übernehmen einer Preisanfrage in den Angebotsbaustein bleiben alle Adressen erhalten.
- Bestehende Datensätze mit einzelnen Absender-/Empfängerfeldern bleiben kompatibel und werden als erste Adresse übernommen.
- Detailansicht, E-Mail-Zusammenfassung und Angebots-PDF listen Mehrfachadressen vollständig auf.

## Angebotsstatus und Bearbeitungssperre
- Status ist direkt auf `/admin/offers/show?id=...` änderbar.
- Bearbeitbar: Entwurf, Kalkulation, Prüfung.
- Gesperrt: Warte auf Freigabe, Gesendet, Angenommen, Abgelehnt, Abgelaufen, Storniert, Archiviert sowie weitere unbekannte/finale Stati.
- Die Sperre wird serverseitig auf Angebots- und Bausteinrouten geprüft; alte offene Formulare können gesperrte Angebote nicht nachträglich speichern.
- Beim bewussten Zurücksetzen eines gesperrten Angebots in einen bearbeitbaren Status wird eine frühere Freigabe zurückgesetzt, da sie für geänderte Inhalte nicht mehr gültig ist.

## PDF-Originalarchiv
- Bei erteilter Freigabe wird automatisch ein PDF-Originalstand erzeugt.
- Bei Kundenversand per PDF oder Portal-Link wird automatisch ein PDF-Originalstand erzeugt.
- Beim manuellen Statuswechsel auf `Gesendet` wird ebenfalls ein PDF-Originalstand erzeugt.
- Ablage: `storage/offer_pdf_archive/YYYY/MM/<offer_id>/`.
- Dateiname enthält Angebotsnummer, Ereignis, Datum, Uhrzeit, SHA-256-Kurzcode und Kollisionsschutz.
- Archivdateien werden append-only angelegt und nicht überschrieben.
- Metadaten, Dateigröße, Ereignis, Statussnapshot, Archivzeit und SHA-256 werden in `offer_documents` gespeichert.
- Originalstände sind auf der Angebotsdetailseite sichtbar und nur berechtigt downloadbar; beim Download wird die SHA-256-Prüfsumme kontrolliert.

## Installation
Migration ausführen:

`_database/migrations/174_offer_pdf_archives.sql`
