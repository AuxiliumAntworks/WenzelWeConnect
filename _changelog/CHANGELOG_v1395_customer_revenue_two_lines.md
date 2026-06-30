# v1395 – Umsätze in der Kundenliste zweizeilig

## Geändert

In `/admin/customers/` werden Jahresumsatz und Gesamtumsatz nicht mehr in zwei getrennten Tabellenspalten dargestellt.

Beide Werte stehen nun kompakt in einer gemeinsamen Spalte **Umsätze**:

- `Umsatz 26` – Umsatz des aktuellen Jahres
- `Umsatz` – Gesamtumsatz über alle vorhandenen Jahre

Die zweistellige Jahreszahl wird automatisch aus dem aktuellen Jahr in der Zeitzone `Europe/Vienna` gebildet und wechselt beim Jahreswechsel selbstständig.

## Verhalten

- Jahreswert bleibt mit der Umsatzansicht des aktuellen Jahres verlinkt.
- Gesamtwert bleibt mit dem Zeitraum `Gesamt` verlinkt.
- Werte umfassen weiterhin Shipping.net und Translogica.
- Anzeige und Datenabfrage erfolgen weiterhin nur mit der Berechtigung `revenue.view`.
- Die bestehende gruppierte Abfrage und der Sitzungscache bleiben unverändert.

## Technik

- eine Umsatzspalte statt zwei Umsatzspalten
- Tabellen-Colspan für leere Ergebnislisten angepasst
- keine Datenbankmigration erforderlich
