# v1182 – Lagerlogistik als Modul-System

## Neu
- Baustein „Lagerlogistik“ auf Modul-System umgestellt.
- Module können mehrfach hinzugefügt werden.
- Unterstützte Module:
  - Einlagern
  - Auslagern
  - Lagerkosten
  - Auftragsabwicklung und Dokumentation
  - Kommissions-Auslagerung und Bereitstellung Transport
  - Seriennummernerfassung
  - Beauftragte Sonderleistungen

## Einheiten
- Einlagern/Auslagern: je Lademittel, je Vorgang
- Lagerkosten: je Lademittel, pro Tag/Woche/Monat/Jahr
- Auftragsabwicklung/Dokumentation: je Sendung, je Lademittel
- Kommissions-Auslagerung/Bereitstellung Transport: je Sendung, je Lademittel
- Seriennummernerfassung: pro Lademittel, pro Sendung
- Sonderleistungen: je angefangene 1/2-Stunde, je angefangene Stunde

## Kompatibilität
- Bestehende ältere Lagerlogistik-Daten werden weiterhin gelesen.
- Altdaten werden für Anzeige/PDF in Module überführt.
- Speicherung erfolgt kanonisch unter `data_json.warehouse.warehouse_modules`.

## PDF
- Lagerlogistik wird als strukturierte Modultabelle ausgegeben.
- Preis, Einheit, Leistungsdetails, Lagerart, Lademittel und Lagerort werden je Modul dargestellt.
