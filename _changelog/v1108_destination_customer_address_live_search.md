# v1108 – Destinationen: Kundenadressen per Livesuche übernehmen

- Baustein „Destinationen“ erweitert: Abholadresse und Lieferadresse können jetzt zusätzlich zur manuellen Eingabe aus Kundenadressen übernommen werden.
- Adressauswahl als skalierbare Livesuche/AJAX-Suche umgesetzt; keine langen Dropdownlisten.
- Rechnungsadressen (`billing`) und Sonstiges (`other`) werden ausgeschlossen.
- Suche über Adresse, Kunde, Kundennummer, PLZ, Ort und Bezeichnung.
- Auswahl befüllt Bezeichnung, Name/Firma, Straße, PLZ, Ort und Land.
- Manuelle Eingabe bleibt vollständig möglich.
- Neuer JSON-Endpunkt `/admin/customer-addresses/search` inklusive physischer Fallback-Route.
- Keine Datenbankänderung.
