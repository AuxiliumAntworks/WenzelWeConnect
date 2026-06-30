# v1261 · Baustein-Standardstatus

## Fachliche Änderung
- In den Baustein-Einstellungen kann je Baustein ein Standard-Bearbeitungsstatus für neue Angebotsbausteine definiert werden.
- Optionen: offen, fertig, übersprungen.
- System-/Rahmenbausteine wie Deckblatt, Kontaktbausteine, Logistik-Überbaustein und Bedingungen werden ohne manuelle Vorgabe automatisch als fertig erkannt.

## Angebot
- Beim Laden eines Bausteins in ein Angebot wird `offer_block_instances.edit_status` aus der zentralen Baustein-Vorgabe gesetzt.
- Pflichtprüfung berücksichtigt dadurch korrekt, dass fertige Systembausteine nicht manuell bearbeitet werden müssen.

## Einstellungen
- Neuer Bereich im Baustein-Editor: „Status beim Laden ins Angebot“.
- Optional kann der gewählte Status auf bereits vorhandene Angebotsbausteine dieses Stammdaten-Bausteins angewendet werden.
- Die Bausteinliste zeigt die Vorgabe als Badge an.

## Technik
- Keine neue Datenbankspalte notwendig.
- Speicherung erfolgt im bestehenden `offer_blocks.default_data_json` als `default_edit_status`.
- Build-ID: `v1261_block_default_edit_status`.
