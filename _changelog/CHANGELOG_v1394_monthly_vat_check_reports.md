# v1394 – Monatliche UID-Prüfung mit Prüfbericht

## Neu

- Monatlicher VIES-Prüflauf für alle Unternehmen mit hinterlegter UID.
- Unternehmen ohne UID werden nicht geprüft und nicht verändert.
- Automatischer Cron-Endpunkt `/cron/monthly-vat-check?key=...`.
- Täglicher Cron-Aufruf möglich; WeConnect startet automatisch höchstens einen erfolgreichen Regellauf pro Kalendermonat.
- Konfigurierbarer Prüfungstag 1–28.
- E-Mail-Verteiler aus aktiven WeConnect-Benutzern und zusätzlichen Adressen.
- HTML-Zusammenfassung und vollständiger CSV-Prüfbericht als Anhang.
- Gespeicherte Prüfläufe mit Detailansicht, CSV-Download und erneutem Mailversand.
- Auswertung von UID-Gültigkeit, VIES-Erreichbarkeit, Firmenname und Hauptadresse.
- Ergebnisse werden zusätzlich im bestehenden UID-Prüfprotokoll des Unternehmens gespeichert.
- Griechenland-Präfix für VIES auf `EL` normalisiert.

## Berechtigung

Konfiguration, manueller Gesamtlauf und Berichte sind ausschließlich für Superadmins verfügbar.

## Datenbank

Migration ausführen:

`_database/migrations/173_monthly_vat_check_reports.sql`
