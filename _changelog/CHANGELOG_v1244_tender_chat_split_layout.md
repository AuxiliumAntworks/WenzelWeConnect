# v1244 · Tender Chat Split Layout

## Ziel
Die Chatdarstellung im Ausschreibungsmodul wurde übersichtlicher aufgebaut.

## Änderungen
- Chatnachrichten in der Ausschreibungsdetailseite werden zweispaltig dargestellt:
  - links: Datum/Uhrzeit und User/Ansprechpartner
  - rechts: Nachricht/Antwort als lesbare Bubble
- Ergebnis-Markierung bleibt direkt bei der Nachricht erhalten.
- Öffentliche Preisanfrage-Seite (`/tender/request`) verwendet dieselbe zweispaltige Chatlogik.
- Responsive Darstellung: auf kleinen Displays werden Meta-Block und Nachricht untereinander angezeigt.

## Geänderte Dateien
- `public/index.php`

## Build
- `v1244_tender_chat_split_layout`
