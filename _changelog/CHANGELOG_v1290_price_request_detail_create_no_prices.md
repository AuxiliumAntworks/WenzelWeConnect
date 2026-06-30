# v1290_price_request_detail_create_no_prices

## Preisanfragen – Detailseite neu strukturiert
- Detailseite `/admin/offers/price-requests/show` neu aufgebaut.
- Ruhige Arbeitsansicht mit Status-/Preis-Kopfbereich, Meta-Kacheln, Transportdaten, Preisantwort, Disponenten und Kontext.
- Technische Rohdaten-/Tabellenwirkung reduziert.
- Sperrhinweis als dezenter Status-Chip statt dominanter Alert-Darstellung.
- LTL-Positionen und FTL-Relationen fachlich lesbarer dargestellt.

## Neue Preisanfrage – Preise ausgeblendet
- Auf `/admin/offers/price-requests/create` werden keine Preisfelder mehr angezeigt.
- LTL-Positionspreis-Spalte auf der Create-Seite entfernt.
- FTL-Preisfeld auf der Create-Seite entfernt.
- Live-Preisantwort/Summenblock auf der Create-Seite entfernt.
- Preise/Konditionen werden erst in der Bearbeitung der bestehenden Preisanfrage gepflegt.

## Technische Anpassungen
- Formularfunktionen für LTL-/FTL-Relationen um optionales Preis-Rendering erweitert.
- Bestehende Bearbeitungsseite bleibt mit Einzelpreisfeldern und Live-Summe erhalten.
- CSS für professionelle Preisanfrage-Detailansicht ergänzt.
