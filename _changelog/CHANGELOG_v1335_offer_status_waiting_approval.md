# Changelog v1335 – Warte auf Freigabe

## Neu

- Neuer Angebotsstatus `approval_pending` mit der Bezeichnung **Warte auf Freigabe**.
- Der Status steht in der fachlichen Reihenfolge direkt vor **Gesendet**.
- Beim Anfordern einer Angebotsfreigabe wird der Angebotsstatus automatisch auf **Warte auf Freigabe** gesetzt.
- Finale Angebotsstati werden durch eine spätere Freigabeanforderung nicht überschrieben.
- Wird eine Freigabe abgelehnt bzw. werden Änderungen angefordert, wechselt ein wartendes Angebot zurück auf **Prüfung**.
- Nach erfolgreichem Kundenversand setzt die vorhandene Versandlogik den Status weiterhin automatisch auf **Gesendet**.
- Wartende Angebote zählen in den Dashboard-Kennzahlen zu den offenen Angeboten.

## Technik

- Migration `157_offer_status_waiting_approval.sql`.
- Defensive Schemaergänzung für bestehende ENUM- und VARCHAR-Datenstände.
- Erweiterung der Statusfilter, Statusbadges und Angebotsstatus-Verwaltung.
- Kunden- und Außendienst-Reminder sind für **Warte auf Freigabe** standardmäßig deaktiviert.
