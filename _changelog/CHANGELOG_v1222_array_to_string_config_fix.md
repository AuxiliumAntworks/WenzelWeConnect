# v1222 – Array-to-string-Warnung bei Baustein-Konfigurationen behoben

- `offer_block_config()` verarbeitet `config_json` jetzt robust, wenn der Wert bereits als dekodiertes Array vorliegt.
- Direkte lokale `config_json`-Dekodierungen beim Laden/Anlegen von Bausteinen wurden auf die zentrale Funktion umgestellt.
- Kontakt-Platzhalter speichern `placeholder_source` und `post_content` jetzt nur noch als skalare Strings; Array-Werte werden sauber abgefangen.
- Ziel: PHP Warning `Array to string conversion` beim Speichern von Angebotsbausteinen vermeiden.
