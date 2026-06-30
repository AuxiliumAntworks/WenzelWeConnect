# v1293 – Frachtkosten SPOT: Übernahme Schnell-Preisanfrage stabilisiert

## Behoben

- Die Funktion **„Werte aus Schnell-Preisanfrage übernehmen“** im Baustein **Frachtkosten SPOT** wurde serverseitig abgesichert.
- Wenn der Browser den Button-Parameter `formaction` nicht zuverlässig an die Route `/admin/offers/price-requests/apply-to-spot-block` sendet, verarbeitet der normale Block-Edit-POST die Übernahme jetzt als Fallback.
- Der Übernahme-Button setzt nun zusätzlich `spot_takeover_action=1` und `w_save_action=apply_spot_request`, damit die Aktion eindeutig vom normalen Baustein-Speichern getrennt ist.
- `formnovalidate` ergänzt, damit leere/ungültige Direktfelder im Baustein die Übernahme nicht clientseitig blockieren.

## Fachlich korrigiert

- **Werte übernehmen** bedeutet jetzt: Transportdaten, Relationen, Positionen und vorhandene Einzelpreise werden übernommen.
- Fehlende Einzelpreise blockieren die Übernahme nicht mehr; sie bleiben im Angebotsbaustein leer.
- Ein alter Gesamtpreis wird weiterhin nicht auf mehrere Positionen verteilt. Bei mehreren Zeilen ohne echte Einzelpreise bleiben die Preisfelder leer.

## Technisch

- Gemeinsame Serverfunktion `wenzel_spot_price_request_apply_to_block()` für direkte Route und Block-Edit-Fallback ergänzt.
- Verbesserte Fehlermeldungen für fehlende Auswahl, fehlenden Zielbaustein oder nicht verwertbare Preisanfrage.
